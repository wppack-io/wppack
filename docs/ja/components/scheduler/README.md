# Scheduler

[English](../../../components/scheduler/README.md) | 日本語

指定した時刻または間隔で処理を実行するコンポーネントです。たとえば、毎日 3 時に古い下書きを削除する、1 時間後にメールを送信する、といった処理を予定できます。

処理の内容と実行時刻は PHP のクラスで定義します。実行を担うバックエンド（WP-Cron、Action Scheduler、Amazon EventBridge）は、後から変更できます。

## 目的別の案内

| 目的 | ページ |
|---|---|
| 基本的な使い方を知る | このページの[最初の予定を作成する](#最初の予定を作成する) |
| 「毎日」「5 分ごと」「1 時間後」などの指定方法を調べる | [予定の定義](messages.md) |
| WP-Cron、Action Scheduler、EventBridge から選択する | このページの[バックエンドの選択](#バックエンドの選択) |
| WP-Cron と Action Scheduler の注意事項、テスト方法を確認する | [バックエンド](backends.md) |
| AWS で実行する | [EventBridge](eventbridge/README.md) |

## インストール

```bash
composer require wppack/scheduler
```

## 最初の予定を作成する

30 日より古い下書きを毎日削除する例です。次の 3 つを用意します。

| | 役割 |
|---|---|
| メッセージ | 処理の内容を表すデータ |
| ハンドラー | メッセージを受け取り、処理を実行するクラス |
| 予定 | 実行する時刻または間隔 |

### 1. メッセージとハンドラーを定義する

```php
final readonly class CleanupMessage
{
    public function __construct(
        public int $days = 30,
    ) {}
}

final class CleanupHandler
{
    public function __invoke(CleanupMessage $message): void
    {
        $posts = get_posts([
            'post_status' => 'draft',
            'date_query' => [['before' => "{$message->days} days ago"]],
            'posts_per_page' => 100,
        ]);

        foreach ($posts as $post) {
            wp_delete_post($post->ID, true);
        }
    }
}
```

### 2. ハンドラーを呼び出すフックを登録する

予定の ID（この例では `cleanup`）が、WordPress のフック名として使用されます。

```php
use WPPack\Component\Messenger\Handler\HandlerLocator;
use WPPack\Component\Messenger\MessageBus;
use WPPack\Component\Messenger\Middleware\HandleMessageMiddleware;

$bus = new MessageBus([
    new HandleMessageMiddleware(new HandlerLocator([
        CleanupMessage::class => [new CleanupHandler()],
    ])),
]);

add_action('cleanup', static function (string $payload) use ($bus): void {
    $bus->dispatch(unserialize(base64_decode($payload)));
});
```

### 3. 予定を登録する

```php
use WPPack\Component\Scheduler\Message\RecurringMessage;
use WPPack\Component\Scheduler\Scheduler\WpCronScheduler;

add_action('init', static function (): void {
    $scheduler = new WpCronScheduler();

    if (!$scheduler->has('cleanup')) {
        $scheduler->schedule('cleanup', RecurringMessage::every('1 day', new CleanupMessage()));
    }
});
```

> [!IMPORTANT]
> `has()` による確認は省略しないでください。`schedule()` は呼び出すたびに次回の実行時刻を再計算します。リクエストのたびに呼び出すと、処理が実行されない場合があります。

予定を解除するには、`$scheduler->unschedule('cleanup')` を呼び出します。

## バックエンドの選択

| | WP-Cron | Action Scheduler | EventBridge |
|---|---|---|---|
| 用途 | 小規模なサイト、実行時刻の遅れを許容できる処理 | 件数の多い処理、実行履歴が必要な処理 | AWS で運用するサイト |
| 必要なもの | なし | [Action Scheduler](https://actionscheduler.org/) プラグイン | AWS（EventBridge Scheduler、SQS、Lambda など） |
| サイトへのアクセスがない場合 | 実行が遅れる | 実行が遅れる | 指定時刻に実行される |
| cron 式（`0 3 * * *` など） | 非対応 | 対応 | 対応 |
| クラス | `WpCronScheduler` | `ActionSchedulerScheduler` | `EventBridgeScheduler` |

特別な要件がない場合は、`WpCronScheduler` を推奨します。予定の登録方法は、すべてのバックエンドで共通です。ただし EventBridge では、手順 2 の `add_action()` の代わりに、[Lambda でハンドラーを登録](eventbridge/README.md#3-lambda-でメッセージを処理する)します。

## 動作条件

- PHP 8.2 以上、WordPress 7.2 以上
- `wppack/messenger`（自動的にインストールされます）
