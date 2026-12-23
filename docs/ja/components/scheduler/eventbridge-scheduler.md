# EventBridgeScheduler コンポーネント

[English](../../../components/scheduler/eventbridge-scheduler.md) | 日本語

**パッケージ:** `wppack/eventbridge-scheduler`
**名前空間:** `WPPack\Component\Scheduler\Bridge\EventBridge\`
**Category:** Substrate (Async & Delivery)

Scheduler コンポーネントの Amazon EventBridge Scheduler バックエンド実装。WP-Cron に依存しない高信頼性のスケジューリングを提供し、EventBridge → SQS → Lambda の連携で正確なタイミングでのメッセージ処理を実現します。

## インストール

```bash
composer require wppack/eventbridge-scheduler
```

## EventBridge Scheduler とは

[Amazon EventBridge Scheduler](https://docs.aws.amazon.com/scheduler/latest/UserGuide/what-is-scheduler.html) は、AWS のフルマネージドなスケジューリングサービスです。

WP-Cron との比較:

| | WP-Cron | EventBridge Scheduler |
|---|---------|----------------------|
| トリガー方式 | ページアクセス時に発火 | AWS がサーバーサイドで発火 |
| 精度 | アクセスがなければ遅延 | 秒単位の精度 |
| 信頼性 | アクセス依存 | AWS SLA 保証 |
| サーバーレス | 非対応 | ネイティブ対応 |
| スケーラビリティ | 単一プロセス | 自動スケーリング |
| コスト | 無料（サーバー負荷） | スケジュールあたりの課金 |

## アーキテクチャ

### SchedulerInterface 経由（直接利用）

```
┌─ WordPress ────────────────────────────────────────┐
│  EventBridgeScheduler::schedule($id, $message)     │
│  ↓                                                  │
│  EventBridgeScheduleFactory: Trigger → Expression   │
│  SqsPayloadFactory: Message → SQS ペイロード         │
│  ↓                                                  │
│  SchedulerClient::createSchedule()                  │
└────────────────────┬───────────────────────────────┘
                     ↓
┌─ EventBridge Scheduler ───────────────────────────┐
│  rate() / cron() / at() スケジュール               │
└────────────────────┬───────────────────────────────┘
                     ↓ スケジュール実行時
┌─ Amazon SQS ───────────────────────────────────────┐
│  メッセージキュー                                    │
└────────────────────┬───────────────────────────────┘
                     ↓ Lambda トリガー
┌─ Lambda (Bref) ────────────────────────────────────┐
│  SqsEventHandler → MessageBus → Handler            │
└────────────────────────────────────────────────────┘
```

### WP-Cron インターセプション（Full Intercept + Local State）

既存の WP-Cron API をそのまま使いながら、バックエンドを EventBridge に差し替えます。Cavalcade（humanmade/Cavalcade）と同じアプローチです。

```
wp_schedule_event($timestamp, 'hourly', 'my_hook', $args)
  ↓ pre_schedule_event フィルター（WpCronInterceptor がインターセプト）
  ↓ wp_options.cron に書き込み（DB first — 必ず永続化）
  ↓ EventBridge に rate(1 hour) スケジュール作成（best-effort — 失敗時はログ出力して継続）
  ↓ return true（WP は正常にスケジュールされたと認識）

EventBridge が指定時刻に発火
  ↓ SQS に WpCronMessage ペイロード送信
  ↓ Lambda SqsEventHandler（既存、変更不要）
  ↓ MessageBus が WpCronMessage をディスパッチ
  ↓ WpCronMessageHandler:
     - do_action_ref_array($hook, $args) ← 既存コールバックが動く
     - wp_options.cron の次回実行時刻を更新
```

**設計方針:**
- **Write**: `pre_*` フィルターでインターセプト → DB first（`wp_options.cron` に必ず永続化）+ EventBridge best-effort（失敗時はログ出力して継続）
- **Read**: `wp_options.cron` から直接読み取り（高速、管理ツール互換）
- **Execution**: `pre_get_ready_cron_jobs` で空配列返却 → ローカル実行を無効化、EventBridge が sole executor
- **初回実行**: `rate()` のスケジュールには `StartDate` を付け、WordPress が予定した時刻（過去の場合は次の予定時刻）から始める
- **Recovery**: EventBridge 作成失敗時は `synchronize()` で DB 状態をもとに一括リカバリ可能

## EventBridgeScheduler

`SchedulerInterface` の EventBridge 実装。`schedule()` / `unschedule()` / `has()` で EventBridge スケジュールを CRUD 管理します。

```php
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduler;
use WPPack\Component\Scheduler\Bridge\EventBridge\MultisiteScheduleGroupResolver;

// 組み立ての全体はクイックスタートを参照
$scheduler = new EventBridgeScheduler(
    schedulerClient: $schedulerClient,        // async-aws SchedulerClient
    scheduleFactory: $scheduleFactory,        // EventBridgeScheduleFactory
    payloadFactory: $payloadFactory,          // SqsPayloadFactory
    groupResolver: new MultisiteScheduleGroupResolver(),  // ScheduleGroupResolverInterface
    targetArn: 'arn:aws:sqs:...:wppack',     // SQS ターゲット ARN
    roleArn: 'arn:aws:iam::...:role/...',    // IAM ロール ARN
);
```

スケジュールは UTC で評価されます（`ScheduleExpressionTimezone: UTC`）。cron 式は UTC で書いてください。操作に失敗すると `EventBridgeException` をスローします。

### schedule()

`ScheduledMessage` の Trigger を EventBridge 式に変換し、SQS ターゲットへのスケジュールを作成します。同じ ID のスケジュールがあれば更新します。一度だけ実行する `at()` のスケジュールは、実行後に EventBridge が削除します。

`IntervalTrigger` の `from` は `StartDate` として渡されます（過ぎている場合は次の予定時刻）。`from` がない場合、`rate()` のスケジュールは作成時から始まります。

```php
use WPPack\Component\Scheduler\Message\RecurringMessage;

$scheduler->schedule(
    'daily-cleanup',
    RecurringMessage::schedule('daily', new CleanupMessage()),
);
```

### unschedule()

```php
$scheduler->unschedule('daily-cleanup');
```

スケジュールが存在しない場合は何もしません。

### has()

```php
if ($scheduler->has('daily-cleanup')) {
    // スケジュールが存在する
}
```

### getNextRunDate()

EventBridge Scheduler の API は次回実行日時を返さないため、常に `null` を返します。

### createScheduleRaw()

Trigger を経由せず直接 EventBridge スケジュールを作成します。`WpCronInterceptor` と `ActionSchedulerInterceptor` が内部的に使用します。

```php
$scheduler->createScheduleRaw(
    scheduleId: 'wpcron_my_hook_abcdef12',
    expression: 'rate(1 hour)',
    payload: '{"headers":{"type":"..."},"body":"..."}',
    autoDelete: false,
    startDate: new \DateTimeImmutable('tomorrow 03:00'),  // rate() の最初の実行日時。省略するとすぐに始まる
);
```

## WP-Cron インターセプション

### WpCronInterceptor

`pre_*` フィルターで WP-Cron API をインターセプトし、EventBridge にスケジュールを作成します。

```php
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduleFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\Interceptor\WpCronInterceptor;
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;

$interceptor = new WpCronInterceptor(
    scheduler: $eventBridgeScheduler,
    scheduleFactory: new EventBridgeScheduleFactory(),
    payloadFactory: new SqsPayloadFactory(),
    logger: $logger,  // ?LoggerInterface — EventBridge 失敗時のログ出力
);

$interceptor->register();   // フィルター登録
$interceptor->unregister(); // フィルター解除
```

#### インターセプトするフィルター

| WordPress フィルター | メソッド | 動作 |
|---------------------|---------|------|
| `pre_schedule_event` | `onPreScheduleEvent()` | DB first: ローカル cron 更新 → best-effort: EventBridge スケジュール作成 → `true` |
| `pre_reschedule_event` | `onPreRescheduleEvent()` | ローカル cron のみ更新（rate() 自動繰り返し）→ `true` |
| `pre_unschedule_event` | `onPreUnscheduleEvent()` | DB first: ローカル cron 削除 → best-effort: EventBridge スケジュール削除 → `true` |
| `pre_clear_scheduled_hook` | `onPreClearScheduledHook()` | hook+args の全スケジュール削除（EventBridge は best-effort）→ 削除件数 |
| `pre_unschedule_hook` | `onPreUnscheduleHook()` | hook の全スケジュール削除（EventBridge は best-effort）→ 削除件数 |
| `pre_get_ready_cron_jobs` | `onPreGetReadyCronJobs()` | `[]` 返却（ローカル実行無効化） |

`register()` は、`DISABLE_WP_CRON` が未定義なら `true` で定義し、`spawn_cron()` を完全に無効化します。

### WpCronMessageHandler

Lambda 上で WP-Cron メッセージを処理するハンドラー。`#[AsMessageHandler]` アトリビュート付き。

```php
// HandlerLocator に登録すると MessageBus 経由で呼び出される
// 1. do_action_ref_array($hook, $args) — 既存のコールバックが動作
// 2. 繰り返し: wp_options.cron の次回実行時刻を更新
// 3. 単発: wp_options.cron から削除
```

コンシューマー側の `HandlerLocator` への登録が必要です。DI コンテナに登録して `RegisterMessageHandlersPass` を使うか（[ハンドラーの自動登録](../messenger/README.md#ハンドラーの自動登録)）、手動で登録します。

```php
use WPPack\Component\Messenger\Handler\HandlerLocator;
use WPPack\Component\Scheduler\Bridge\EventBridge\Handler\ActionSchedulerMessageHandler;
use WPPack\Component\Scheduler\Bridge\EventBridge\Handler\WpCronMessageHandler;
use WPPack\Component\Scheduler\Message\ActionSchedulerMessage;
use WPPack\Component\Scheduler\Message\WpCronMessage;

$handlerLocator = new HandlerLocator([
    WpCronMessage::class => [new WpCronMessageHandler()],
    ActionSchedulerMessage::class => [new ActionSchedulerMessageHandler(scheduler: $scheduler)],
]);
```

`$scheduler` は `EventBridgeScheduler` です。渡しておくと、終わったアクションのスケジュールをハンドラーが削除します（[詳細](#actionschedulermessagehandler)）。

繰り返しの予定のエントリーは `wp_options.cron` に常に 1 つだけです。実行のたびに、次回の予定のエントリーに置き換わります。

### WpCronMessage

WP-Cron イベントを表現する POPO メッセージ。`JsonSerializer` でシリアライズ/デシリアライズ可能。

```php
use WPPack\Component\Scheduler\Message\WpCronMessage;

$message = new WpCronMessage(
    hook: 'my_cron_hook',
    args: ['arg1', 'arg2'],
    schedule: 'hourly',  // 繰り返し: schedule 名、単発: false
    timestamp: 1700000000,
);
```

### ScheduleIdGenerator

WP-Cron の `(hook, args, schedule, timestamp)` から EventBridge スケジュール名（最大 64 文字）を決定的に生成します。

| 種類 | フォーマット | 例 |
|------|------------|-----|
| 繰り返し | `wpcron_{hook}_{md5(json(args))[0:8]}` | `wpcron_my_hook_a1b2c3d4` |
| 単発 | `wpcron_{hook}_{md5(json(args))[0:8]}_{timestamp}` | `wpcron_my_hook_a1b2c3d4_1700000000` |
| 64 文字超過、または `0-9a-zA-Z_.-` 以外の文字（フック名の `/` など）を含む | `wpcron_{md5(full_id)[0:32]}` | `wpcron_abcdef1234567890...` |
| Action Scheduler | `as_{md5(hook+json(args))[0:16]}_{actionId}` | `as_abcdef1234567890_42` |

### WpCronCollector

初期マイグレーション用。`_get_cron_array()` から全 WP-Cron イベントを収集します。

```php
use WPPack\Component\Scheduler\Bridge\EventBridge\Collector\WpCronCollector;

$collector = new WpCronCollector();
$events = $collector->collect();
// → list<array{hook, args, schedule, interval, timestamp}>
```

## EventBridgeScheduleFactory

`TriggerInterface` を EventBridge Scheduler の式に変換します。

### Trigger → EventBridge 変換表

| Trigger | EventBridge 式 | 例 |
|---------|---------------|-----|
| `IntervalTrigger` | `rate(N minutes)` / `rate(N hours)` | `rate(5 minutes)` |
| `WpCronScheduleTrigger` | `rate(N minutes)` / `rate(N hours)` | `rate(24 hours)` |
| `CronExpressionTrigger` | `cron(expr)` | `cron(0 3 * * ? *)` |
| `DateTimeTrigger` | `at(datetime)`（UTC に変換） | `at(2024-12-31T23:59:59)` |
| `JitterTrigger` | 内部 Trigger に委譲（ジッターは反映されない） | — |

すでに時刻が来ている 1 回限りの予定（期限を過ぎたイベントや async アクション）には、5 秒後の時刻を付けます。過去の時刻の `at()` がどう動くかを、AWS は文書にしていないためです。

### rate 式の単位選択

| インターバル | 式 |
|------------|-----|
| 60 秒未満 | `rate(1 minute)` — EventBridge 最小粒度 |
| 3600 秒の倍数 | `rate(N hours)` |
| それ以外 | `rate(N minutes)` — 分の端数は切り上げ |

N が 1 のときは `rate(1 minute)` / `rate(1 hour)` になります。

### cron 式の変換

WordPress の cron 式（5 フィールド）を EventBridge の cron 式（6 フィールド、`?` 対応）に変換します。

```
WordPress:    */15 * * * *
EventBridge:  cron(*/15 * * * ? *)

WordPress:    0 9 * * 1-5
EventBridge:  cron(0 9 ? * 2,3,4,5,6 *)
```

- 曜日の番号は、cron の 0〜7（0 と 7 が日曜）から EventBridge の 1〜7（1 が日曜）に変換します。範囲は 1 日ずつ並べます。`MON` のような名前はそのまま使います
- EventBridge は日と曜日のどちらかが `?` でなければならないため、`*` のほうを `?` にします。両方を指定した場合は日を使い、曜日は無視します
- 5 フィールドでない式は `InvalidArgumentException` をスローします

### WP-Cron interval からの直接変換

`fromWpCronInterval()` で WP-Cron の interval（秒数）から直接 rate 式に変換できます。

```php
$factory = new EventBridgeScheduleFactory();
$factory->fromWpCronInterval(3600);    // → ['expression' => 'rate(1 hour)', 'type' => 'rate']
$factory->fromTimestamp(4102444800);   // → ['expression' => 'at(2100-01-01T00:00:00)', 'type' => 'at']
                                       //   過ぎた時刻は 5 秒後の時刻になる

// rate() の開始日時: 初回の予定時刻。過ぎていれば次の予定時刻
$factory->startDate(1700000000, 3600); // → DateTimeImmutable
```

## マルチサイト対応

### MultisiteScheduleGroupResolver

マルチサイト環境では、ブログごとにスケジュールグループを分離します。`ScheduleGroupResolverInterface` を実装し、`EventBridgeScheduler` に注入することで、`switch_to_blog()` 時にも正しいグループに操作が向きます。

スケジュールグループは自動では作成されません。使うグループをすべて（マルチサイトではサイトごとに）先に作成してください。グループがないと、スケジュールの作成は失敗します。

```bash
aws scheduler create-schedule-group --name wppack
aws scheduler create-schedule-group --name wppack_2
```

マルチサイトでは、`SqsPayloadFactory` がメッセージに `MultisiteStamp` で現在のサイトを記録し、コンシューマーがそのサイトに切り替えて実行します。切り替えても別のサイトのプラグインは読み込まれないため、予定を実行するプラグインはネットワーク全体かメインサイトで有効にしてください。

```php
use WPPack\Component\Scheduler\Bridge\EventBridge\MultisiteScheduleGroupResolver;

// デフォルト prefix: 'wppack'
$resolver = new MultisiteScheduleGroupResolver();

// カスタム prefix
$resolver = new MultisiteScheduleGroupResolver(prefix: 'myapp');

$groupName = $resolver->resolve();     // 現在のブログ
$groupName = $resolver->resolve(3);    // 特定のブログ
```

### グループ名テーブル

| ブログ ID | グループ名（prefix: `wppack`） |
|----------|-----------|
| 1（メイン） | `wppack` |
| 2 | `wppack_2` |
| 3 | `wppack_3` |

## SqsPayloadFactory

EventBridge から SQS に渡すペイロードを構築します。`JsonSerializer` と同じフォーマットでメッセージをエンコードし、既存の `SqsEventHandler` がそのまま処理可能です。

```php
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;

$factory = new SqsPayloadFactory();

// 任意のメッセージオブジェクト + スタンプ
$payload = $factory->create($message, $stamps);

// WP-Cron イベントから直接生成
$payload = $factory->createForWpCronEvent(
    hook: 'my_hook',
    args: ['arg1'],
    schedule: 'hourly',
    timestamp: 1700000000,
);
```

### ペイロード構造

EventBridge が SQS に送信するペイロードは、`SqsEventHandler` が処理できる形式（`JsonSerializer` のエンコード結果）です。

```json
{
    "headers": {
        "type": "WPPack\\Component\\Scheduler\\Message\\WpCronMessage",
        "stamps": []
    },
    "body": "{\"hook\":\"my_hook\",\"args\":[\"arg1\"],\"schedule\":\"hourly\",\"timestamp\":1700000000}"
}
```

マルチサイトでは `stamps` に `MultisiteStamp` が入ります。

```json
{
    "WPPack\\Component\\Messenger\\Stamp\\MultisiteStamp": [{"blogId": 3}]
}
```

## 設定

このパッケージが自分で読み取る定数や環境変数はありません。グループ名・ARN は自分のコードでコンストラクタに渡します。

### 環境変数

```bash
# AWS リージョン（async-aws が読み取る）
AWS_REGION=ap-northeast-1
```

### wp-config.php 定数

定数名は例です。[クイックスタート](#クイックスタート)ではこの定数を使います。

```php
// EventBridge スケジュールグループ名（MultisiteScheduleGroupResolver の prefix）
define('WPPACK_SCHEDULER_GROUP', 'wppack');

// SQS ターゲット ARN
define('WPPACK_SCHEDULER_TARGET_ARN', 'arn:aws:sqs:ap-northeast-1:123456789012:wppack');

// IAM ロール ARN（EventBridge が SQS に送信するため）
define('WPPACK_SCHEDULER_ROLE_ARN', 'arn:aws:iam::123456789012:role/EventBridgeSchedulerRole');
```

## AWS IAM ポリシー

### WordPress アプリケーション用

EventBridge スケジュールの作成・更新・削除:

```json
{
    "Version": "2012-10-17",
    "Statement": [
        {
            "Effect": "Allow",
            "Action": [
                "scheduler:CreateSchedule",
                "scheduler:UpdateSchedule",
                "scheduler:DeleteSchedule",
                "scheduler:GetSchedule"
            ],
            "Resource": [
                "arn:aws:scheduler:ap-northeast-1:123456789012:schedule/wppack/*",
                "arn:aws:scheduler:ap-northeast-1:123456789012:schedule/wppack_*/*"
            ]
        },
        {
            "Effect": "Allow",
            "Action": "iam:PassRole",
            "Resource": "arn:aws:iam::123456789012:role/EventBridgeSchedulerRole",
            "Condition": {
                "StringEquals": {
                    "iam:PassedToService": "scheduler.amazonaws.com"
                }
            }
        }
    ]
}
```

### EventBridge 実行ロール用

EventBridge が SQS にメッセージを送信するロール（信頼ポリシーで `scheduler.amazonaws.com` に `sts:AssumeRole` を許可する）:

```json
{
    "Version": "2012-10-17",
    "Statement": [
        {
            "Effect": "Allow",
            "Action": "sqs:SendMessage",
            "Resource": "arn:aws:sqs:ap-northeast-1:123456789012:wppack"
        }
    ]
}
```

## クイックスタート

### SchedulerInterface 経由

```php
use AsyncAws\Scheduler\SchedulerClient;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduler;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduleFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\MultisiteScheduleGroupResolver;
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;
use WPPack\Component\Scheduler\Message\RecurringMessage;

$scheduler = new EventBridgeScheduler(
    schedulerClient: new SchedulerClient(['region' => 'ap-northeast-1']),
    scheduleFactory: new EventBridgeScheduleFactory(),
    payloadFactory: new SqsPayloadFactory(),
    groupResolver: new MultisiteScheduleGroupResolver(prefix: WPPACK_SCHEDULER_GROUP),
    targetArn: WPPACK_SCHEDULER_TARGET_ARN,
    roleArn: WPPACK_SCHEDULER_ROLE_ARN,
);

$scheduler->schedule(
    'daily-cleanup',
    RecurringMessage::schedule('daily', new CleanupMessage()),
);
```

### WP-Cron インターセプション

```php
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduleFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\Interceptor\WpCronInterceptor;
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;

// 自動では登録されないので、register() を自分で呼ぶ
$interceptor = new WpCronInterceptor(
    scheduler: $eventBridgeScheduler,
    scheduleFactory: new EventBridgeScheduleFactory(),
    payloadFactory: new SqsPayloadFactory(),
    logger: $logger,  // ?LoggerInterface
);
$interceptor->register();

// 以後、既存の WP-Cron API がそのまま使える
wp_schedule_event(time(), 'hourly', 'my_hook', ['arg1']);
// → EventBridge に rate(1 hour) スケジュールが作成される
```

## Action Scheduler インターセプション

### アーキテクチャ: Post-Store Hook + Queue Runner Disable

WP-Cron とは異なり、Action Scheduler（AS）には `pre_schedule_event` のような統一的な pre-filter がありません。代わりに、`action_scheduler_stored_action`（post-store）フックで AS がアクションを DB に保存した後に EventBridge スケジュールを作成します。AS のローカルストアはそのまま残し、管理画面の互換性を維持します。

```
as_schedule_recurring_action($timestamp, 3600, 'my_hook', $args)
  ↓ AS がアクションを DB に保存（ステータス: pending）
  ↓ action_scheduler_stored_action フック発火
  ↓ ActionSchedulerInterceptor が EventBridge に rate(1 hour) スケジュール作成（best-effort）
  ↓ AS queue runner は無効化済み（ローカル実行なし）

EventBridge が指定時刻に発火
  ↓ SQS に ActionSchedulerMessage ペイロード送信
  ↓ Lambda SqsEventHandler → MessageBus → ActionSchedulerMessageHandler
  ↓ do_action_ref_array($hook, $args)
  ↓ （アクションが pending でなければ実行しない）
  ↓ AS ストアのステータスを complete に更新（繰り返しのアクションは pending のまま）
```

### ActionSchedulerInterceptor

Post-store/cancel/execute フックで AS ライフサイクルをインターセプトし、EventBridge のスケジュールを作成・削除します。

```php
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduleFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\Interceptor\ActionSchedulerInterceptor;
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;

$interceptor = new ActionSchedulerInterceptor(
    scheduler: $eventBridgeScheduler,
    scheduleFactory: new EventBridgeScheduleFactory(),
    payloadFactory: new SqsPayloadFactory(),
    logger: $logger,  // ?LoggerInterface — EventBridge 失敗時のログ出力
);

$interceptor->register();   // フック登録
$interceptor->unregister(); // フック解除
```

#### インターセプトするフック

| AS フック | メソッド | 動作 |
|----------|---------|------|
| `action_scheduler_stored_action` | `onStoredAction()` | AS ストアからアクション取得 → EventBridge スケジュール作成（best-effort） |
| `action_scheduler_canceled_action` | `onCanceledAction()` | EventBridge スケジュール削除（best-effort） |
| `action_scheduler_bulk_cancel_actions` | `onBulkCanceledActions()` | 対象のアクションすべての EventBridge スケジュールを、1 件ずつ API を呼んで削除（best-effort）。`as_unschedule_all_actions('my_hook')` のように、フックやグループを指定してまとめて取り消したときに AS が発火する |
| `action_scheduler_begin_execute` | `onBeginExecute()` | AS 自身がアクションを実行するとき（管理画面の「実行」、WP-CLI）に EventBridge スケジュールを削除。繰り返しのアクションは AS が新しいアクションとして保存し直し、そのスケジュールが作られる |
| `action_scheduler_queue_runner_concurrent_batches` | `onConcurrentBatches()` | `0` 返却（queue runner 無効化） |

#### AS スケジュール型 → EventBridge 式変換

| AS スケジュール型 | EventBridge 式 | autoDelete |
|-----------------|---------------|------------|
| `ActionScheduler_NullSchedule`（async） | `at(now + 5 秒)` | `true` |
| `ActionScheduler_SimpleSchedule`（single） | `at(scheduled_date)` | `true` |
| `ActionScheduler_IntervalSchedule`（recurring） | `rate(interval)` | `false` |
| `ActionScheduler_CronSchedule`（cron） | `cron(expression)` | `false` |

`ActionScheduler_IntervalSchedule` には初回の予定時刻を `StartDate` として付けます。

### ActionSchedulerMessageHandler

Lambda 上で Action Scheduler メッセージを処理するハンドラー。`#[AsMessageHandler]` アトリビュート付き。

```php
// HandlerLocator に登録すると MessageBus 経由で呼び出される
// 1. pending でない（取り消し済み・実行済み・削除済み）: スケジュールを削除して終了
// 2. do_action_ref_array($hook, $args) — 既存のコールバックが動作
// 3. 単発: AS ストアのステータスを complete に更新
//    繰り返し: pending のまま残す（EventBridge の rate()/cron() が繰り返しを担当、AS は自動リスケジュールしない）
```

SQS は同じメッセージを 2 回届けることがあります。その場合も、単発のアクションは 1 回目の実行で complete になっているため、1 回しか実行されません。

コンストラクタの 1 番目の引数は PSR-3 ロガー、2 番目はスケジューラーです。スケジューラーを渡さなくても、終わったアクションは実行されませんが、スケジュールは残ります。AS はアクションの削除を削除後にしか知らせないため、削除された繰り返しのアクションのスケジュールは、次の実行時にここで初めて削除されます。必ず渡してください。

> [!NOTE]
> 繰り返しのアクションは実行後も pending のまま残るため、`as_has_scheduled_action()` で確認でき、`as_unschedule_action()` で EventBridge のスケジュールごと取り消せます。Action Scheduler に保存されている予定日時は初回のままなので、管理画面に期限切れ（past-due）のアクションとして表示されることがあります。

### ActionSchedulerCollector

初期マイグレーション用。AS ストアから pending アクションを収集します。

```php
use WPPack\Component\Scheduler\Bridge\EventBridge\Collector\ActionSchedulerCollector;

$collector = new ActionSchedulerCollector();
$actions = $collector->collect();
// → list<array{hook, args, group, actionId, scheduleType, interval, cronExpression, scheduledDate}>
```

### ActionSchedulerMessage

Action Scheduler アクションを表現する POPO メッセージ。

```php
use WPPack\Component\Scheduler\Message\ActionSchedulerMessage;

$message = new ActionSchedulerMessage(
    hook: 'my_as_hook',
    args: ['arg1', 'arg2'],
    group: 'my-group',
    actionId: 42,
);
```

## エラーハンドリングとリカバリ

### DB 永続化保証

両 Interceptor は **DB first** の原則に従います:

- **WpCronInterceptor**: `wp_options.cron` への書き込みを最優先で実行し、EventBridge スケジュール操作は best-effort で行います
- **ActionSchedulerInterceptor**: AS が DB にアクションを保存した後の post-store フックで動作するため、DB 永続化は AS 側で保証済みです。EventBridge スケジュール操作は best-effort です

EventBridge 操作（作成・削除）が失敗しても、DB 側の状態は正常に保たれます。これにより、管理画面でのスケジュール表示やローカル状態の整合性が常に維持されます。

### EventBridge 失敗時の動作

EventBridge API の呼び出しが失敗した場合:

1. `try/catch` で例外をキャッチ
2. `LoggerInterface` 経由でエラーログを出力（Logger が注入されている場合）
3. 処理を継続（DB 操作は成功しているため、WordPress 側の動作に影響なし）

```php
// EventBridge 失敗時のログ出力例
// [ERROR] Failed to create EventBridge schedule for WP-Cron event "my_hook": AccessDeniedException
```

### synchronize() によるリカバリ

EventBridge スケジュールの作成に失敗した場合、`synchronize()` メソッドで DB 状態をもとに一括リカバリできます:

```php
// WP-Cron イベントの一括同期
$synced = $wpCronInterceptor->synchronize();

// Action Scheduler アクションの一括同期
$synced = $asInterceptor->synchronize();
```

`synchronize()` は per-event で `try/catch` を行い、個別のイベントが失敗しても残りの同期を継続します。プラグインの有効化時や、自作の WP-CLI コマンドから呼び出してください。

### LoggerInterface の注入

両 Interceptor のコンストラクタに `?LoggerInterface $logger = null` を渡すことで、EventBridge 操作失敗時のエラーログを取得できます。Logger が `null` の場合、エラーは静かに無視されます。

```php
use Psr\Log\LoggerInterface;

// Logger あり — エラーをログに記録
$interceptor = new WpCronInterceptor(
    scheduler: $scheduler,
    scheduleFactory: $scheduleFactory,
    payloadFactory: $payloadFactory,
    logger: $logger,
);

// Logger なし — エラーは静かに無視（DB 永続化は保証）
$interceptor = new WpCronInterceptor(
    scheduler: $scheduler,
    scheduleFactory: $scheduleFactory,
    payloadFactory: $payloadFactory,
);
```

## クラス一覧

| クラス | 説明 |
|-------|------|
| `EventBridgeScheduler` | `SchedulerInterface` の EventBridge 実装 |
| `EventBridgeScheduleFactory` | Trigger → EventBridge 式変換 |
| `ScheduleIdGenerator` | WP-Cron / AS → スケジュール ID の決定的マッピング |
| `ScheduleGroupResolverInterface` | グループ名解決インターフェース |
| `MultisiteScheduleGroupResolver` | マルチサイト対応グループ名解決 |
| `SqsPayloadFactory` | SQS ペイロード構築 |
| `Interceptor\WpCronInterceptor` | WP-Cron API の EventBridge バックエンド差し替え |
| `Handler\WpCronMessageHandler` | Lambda での WP-Cron メッセージ処理 |
| `Collector\WpCronCollector` | 既存 WP-Cron イベントの収集（マイグレーション用） |
| `Interceptor\ActionSchedulerInterceptor` | Action Scheduler の EventBridge バックエンド差し替え |
| `Handler\ActionSchedulerMessageHandler` | Lambda での AS メッセージ処理 |
| `Collector\ActionSchedulerCollector` | 既存 AS アクションの収集（マイグレーション用） |
| `WPPack\Component\Scheduler\Message\WpCronMessage` | WP-Cron イベントを表現するメッセージ（`wppack/scheduler`） |
| `WPPack\Component\Scheduler\Message\ActionSchedulerMessage` | Action Scheduler アクションを表現するメッセージ（`wppack/scheduler`） |
| `Exception\EventBridgeException` | EventBridge 操作エラー |

## 依存関係

### 必須
- **wppack/scheduler** -- Scheduler 基盤（`SchedulerInterface`, Trigger, Message）
- **wppack/messenger** -- メッセージングバス（`AsMessageHandler`, `JsonSerializer`）
- **wppack/serializer** -- ペイロードのシリアライズ
- **wppack/site** -- サイトの判定
- **async-aws/scheduler ^1.0** -- EventBridge Scheduler API クライアント
- **WordPress 7.2 以上**

SQS から受け取る側には **wppack/sqs-messenger**（`SqsEventHandler`）も必要です。
