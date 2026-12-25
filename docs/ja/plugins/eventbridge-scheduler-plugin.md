# EventBridgeSchedulerPlugin

[English](../../plugins/eventbridge-scheduler-plugin.md) | 日本語

WP-Cron と Action Scheduler の予定を、Amazon EventBridge Scheduler と AWS Lambda で実行するプラグインです。WordPress 本体やほかのプラグインのコードを変更する必要はありません。

```mermaid
flowchart LR
    wp["WordPress<br/>wp_schedule_event()<br/>as_schedule_*()"] -->|"予定を登録"| eb["EventBridge Scheduler"]
    eb -->|"指定時刻にメッセージを送信"| sqs["Amazon SQS"]
    sqs -->|"起動"| lambda["Lambda<br/>vendor/bin/consumer"]
```

| 目的 | 方法 |
|---|---|
| 予定が EventBridge に登録されているかを確認する | [**ツール > 予定の一覧**](#登録状況の確認)、または `wp wppack scheduler list` |
| 登録漏れを直す | 1 時間ごとに自動で実行。すぐに直す場合は[**同期**](#同期)ボタン、または `wp wppack scheduler sync` |
| 予定を実行する | Lambda のハンドラー [`vendor/bin/consumer`](#2-lambda-関数をデプロイする) |

## セットアップ

> [!IMPORTANT]
> 設定を保存すると、WordPress は予定を実行しなくなります。**先に Lambda 関数をデプロイしてください。**

```bash
composer require wppack/eventbridge-scheduler-plugin bref/bref
```

### 1. AWS のリソースを作成する

SQS のキュー、Lambda 関数、IAM ロール、IAM ポリシーを作成します。設定値とポリシーは [EventBridge で実行する](../components/scheduler/eventbridge/README.md#1-aws-のリソースを作成する)を参照してください。

### 2. Lambda 関数をデプロイする

ハンドラーに `vendor/bin/consumer` を指定します。このファイルは Composer が配置します。次は [Bref](https://bref.sh/) と Serverless Framework の例です。

```yaml
functions:
    worker:
        handler: vendor/bin/consumer
        runtime: php-82
        timeout: 120
        events:
            - sqs:
                  arn: arn:aws:sqs:ap-northeast-1:123456789012:wppack
                  batchSize: 1
                  functionResponseType: ReportBatchItemFailures
```

- WordPress は、Composer でインストールされた場所から読み込みます。Composer を使用していない場合は、環境変数 `WORDPRESS_PATH` に `wp-load.php` のあるディレクトリを指定します。
- 1 回の起動で読み込めるサイトは 1 つです。`batchSize` は 1 にし、`BREF_LOOP_MAX` は設定しないでください。

`vendor/bin/consumer` は手元でも実行できます。標準入力から SQS のイベントを読み取ります。

```bash
vendor/bin/consumer < event.json
```

### 3. プラグインを設定する

プラグインを有効化し、**設定 > スケジューラー**で SQS キューと IAM ロールの ARN を保存します。マルチサイトでは、ネットワーク管理画面で設定します。定数または環境変数でも設定できます。

```php
// wp-config.php
define('SCHEDULER_QUEUE_ARN', 'arn:aws:sqs:ap-northeast-1:123456789012:wppack');
define('SCHEDULER_ROLE_ARN', 'arn:aws:iam::123456789012:role/EventBridgeSchedulerRole');
```

| 定数・環境変数 | 既定値 | 内容 |
|---|---|---|
| `SCHEDULER_QUEUE_ARN` | （必須） | SQS キューの ARN。EventBridge もこのリージョンで使用する |
| `SCHEDULER_ROLE_ARN` | （必須） | EventBridge がキューへの送信に使用する IAM ロールの ARN |
| `SCHEDULER_GROUP` | `wppack` | スケジュールグループの名前。メインサイト以外では、末尾に `_{サイトの ID}` が付く |
| `SCHEDULER_WP_CRON` | `true` | WP-Cron を EventBridge で実行する |
| `SCHEDULER_ACTION_SCHEDULER` | `true` | Action Scheduler を EventBridge で実行する |

定数・環境変数は、画面で保存した値より優先されます。キューまたはロールの ARN が未設定か、形式が正しくない場合、プラグインは予定に関与せず、WordPress がこれまでどおり実行します。

グループまたはリージョンを変更すると、変更前のスケジュールは残ります。変更する前に WP-Cron と Action Scheduler をオフにして[同期](#同期)し、スケジュールを削除してください。

既存の予定は、最初の自動同期で登録されます。自動同期は、設定後の最初のアクセスから約 1 分後に実行されます。

## 登録状況の確認

**ツール > 予定の一覧**に、サイトの予定と EventBridge への登録状況が表示されます。

| 表示 | `list` の値 | 意味と対処 |
|---|---|---|
| 登録済み | `registered` | EventBridge が実行する |
| 未登録 | `missing` | 実行されない。同期する。予定時刻を過ぎた 1 回だけの予定では、メッセージが実行を待っている場合もある |
| EventBridge で無効 | `outdated` | 同期する。`list` では、時刻や送信先が異なる場合もこの値になる |
| 実行に失敗 | `failed` | 1 回だけの予定が例外で終了した。原因を解消し、デッドレターキューからメッセージを戻すか、`wp cron event run` で実行する |
| 登録できない式 | `unsupported` | EventBridge で表現できない cron 式。予定を登録するコードで式を変更する |
| 予定なし | `leftover` | 予定のないスケジュール。同期すると削除される |

WP-CLI でも確認できます。マルチサイトでは `--url` でサイトを指定します。

```bash
wp wppack scheduler list
```

独自のコードで登録したメッセージのスケジュールは、一覧に表示されません。

## 同期

同期は、WordPress の予定と EventBridge のスケジュールを比較し、差分だけを反映します。何度実行しても結果は同じです（[仕組み](../components/scheduler/eventbridge/operations.md#同期)）。

```bash
wp wppack scheduler sync
# Success: 3 created, 0 updated, 1 deleted, 12 unchanged, 0 failed.
```

反映できなかったスケジュールがある場合、コマンドは終了コード 1 で終了し、原因がエラーログに記録されます。

1 時間ごとの自動同期は、WP-Cron の `wppack_scheduler_synchronize` イベントで実行されます。このイベント自体の登録に失敗した場合は、原因を解消してから手動で同期してください。

## 独自のメッセージを予定する

設定済みのスケジューラーをコンテナから取得します。

```php
use WPPack\Component\Kernel\Kernel;
use WPPack\Component\Scheduler\Message\RecurringMessage;
use WPPack\Component\Scheduler\Scheduler\SchedulerInterface;

$scheduler = Kernel::getInstance()->getContainer()->get(SchedulerInterface::class);
$scheduler->schedule('cleanup', RecurringMessage::cron('0 18 * * *', new CleanupMessage()));
```

ハンドラーは、[`#[AsMessageHandler]`](../components/messenger/README.md) を付けてプラグインまたはテーマのコンテナに登録します。`vendor/bin/consumer` は、有効なプラグインとテーマのハンドラーをすべて使用します。

## 元に戻す手順

| 目的 | 方法 | EventBridge のスケジュール |
|---|---|---|
| 一方だけを元に戻す | 設定で WP-Cron または Action Scheduler をオフにする | 次の同期で削除される |
| すべてを元に戻す | プラグインを無効化する | 無効化と同時に削除される |
| すべてを元に戻す（ネットワークで有効化している場合） | 設定で両方をオフにし、各サイトの同期が終わってからプラグインを無効化する | 各サイトの次の同期で削除される。無効化では削除されない |

いずれの場合も、予定は WordPress に残り、WordPress が実行します。独自のメッセージのスケジュールは残るため、必要に応じて削除してください。

## 関連ドキュメント

- [WP-Cron の置き換え](../components/scheduler/eventbridge/wp-cron.md)、[Action Scheduler の置き換え](../components/scheduler/eventbridge/action-scheduler.md): 切り替え後の動作
- [運用とトラブルシューティング](../components/scheduler/eventbridge/operations.md): 重複実行の防止、失敗したときの動作
- [制限事項](../components/scheduler/eventbridge/README.md#制限事項)
