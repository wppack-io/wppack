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

- サイトと同じコード（WordPress とプラグインを含む）をデプロイし、同じデータベースに接続できるようにします。
- 実行ロールに、手順 1 の IAM ポリシーを付与します。
- `SCHEDULER_*` を環境変数で設定する場合は、関数にも設定します。
- メッセージが処理されるのは、プラグインを有効化して設定（手順 3）した後です。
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
| `SCHEDULER_GROUP` | `wppack` | スケジュールグループの名前。50 文字以内の英数字と `_` `.` `-`。メインサイト以外では、末尾に `_{サイトの ID}` が付く。変更する場合は、IAM ポリシーの ARN も変更する |
| `SCHEDULER_WP_CRON` | `true` | WP-Cron を EventBridge で実行する |
| `SCHEDULER_ACTION_SCHEDULER` | `true` | Action Scheduler を EventBridge で実行する |

定数・環境変数は、画面で保存した値より優先されます。キューまたはロールの ARN が未設定の場合や、これらまたはグループの形式が正しくない場合、プラグインは予定に関与せず、WordPress がこれまでどおり実行します。

本番環境とステージング環境など、同じ AWS アカウントとリージョンを使用する環境では、キューと**スケジュールグループ**をそれぞれ専用のものにしてください。

キューまたはグループを変更する前に、WP-Cron と Action Scheduler をオフにして[同期](#同期)し、変更前のスケジュールを削除してください。削除しない場合は変更前のスケジュールが残り、別のキューに送信するスケジュールは上書きされません。

既存の予定は、最初の自動同期で登録されます。自動同期は、設定後の最初のアクセスから約 1 分後に実行されます。

## 登録状況の確認

**ツール > 予定の一覧**に、サイトの予定と EventBridge への登録状況が表示されます。

| 表示 | `list` の値 | 意味と対処 |
|---|---|---|
| 登録済み | `registered` | EventBridge が実行する |
| 未登録 | `missing` | 実行されない。同期する。予定時刻を過ぎた 1 回だけの予定では、メッセージが実行を待っている場合もある |
| EventBridge で無効 | `outdated` | 同期する。`list` では、時刻、メッセージ、ロールが異なる場合もこの値になる |
| 実行に失敗 | `failed` | WP-Cron の 1 回だけの予定が例外で終了した。14 日間表示される。失敗したアクションは、Action Scheduler の画面に表示される。原因を解消し、デッドレターキューからメッセージを戻すか、`wp cron event run` で実行する |
| 登録できない予定 | `unsupported` | EventBridge で表現できない cron 式である。または、予定の引数が配列でないか、JSON に変換できない。予定を登録するコードを変更する |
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

1 時間ごとの自動同期は、WP-Cron の `wppack_scheduler_synchronize` イベントで実行されます。予定時刻から 15 分以上遅れている場合は、次のアクセス時に登録し直されます。

## 独自のメッセージを予定する

設定済みのスケジューラーをコンテナから取得します。

```php
use WPPack\Component\Kernel\Kernel;
use WPPack\Component\Scheduler\Message\RecurringMessage;
use WPPack\Component\Scheduler\Scheduler\SchedulerInterface;

$scheduler = Kernel::getInstance()->getContainer()->get(SchedulerInterface::class);
$scheduler->schedule('cleanup', RecurringMessage::cron('0 18 * * *', new CleanupMessage()));
```

`init` アクション以降に、WP-CLI コマンドなどから実行してください。呼び出すたびに AWS の API を使用するため、リクエストごとには実行しないでください。

ハンドラーは、[`#[AsMessageHandler]`](../components/messenger/README.md) を付けてプラグインまたはテーマのコンテナに登録します。`vendor/bin/consumer` は、有効なプラグインとテーマのハンドラーをすべて使用します。

## サイトのコピーと移転

プラグインは、設定とともにサイトのアドレスを記録します。データベースをコピーしたステージング環境のようにアドレスが異なる場合は、EventBridge を使用せず、予定は WordPress が実行します。そのため、コピーしたサイトが元のサイトのスケジュールを変更することはありません。

このとき、**設定 > スケジューラー**に通知が表示されます。

| 状況 | 対処 |
|---|---|
| サイトのアドレスを変更した | **このサイトで使用**を選択する |
| コピーしたサイトでも EventBridge を使用する | 専用のキューとスケジュールグループを保存してから、**このサイトで使用**を選択する |

アドレスを変更したサイトの既存のスケジュールは、選択するまでの間も Lambda で実行されます。元のサイトと同じアドレスのコピーは判別できません。

## 元に戻す手順

| 目的 | 方法 | EventBridge のスケジュール |
|---|---|---|
| 一方だけを元に戻す | 設定で WP-Cron または Action Scheduler をオフにする | 次の同期で削除される |
| すべてを元に戻す | プラグインを無効化する | 無効化と同時に削除される |
| すべてを元に戻す（ネットワークで有効化している場合） | 設定で両方をオフにし、各サイトの同期が終わってからプラグインを無効化する | 各サイトの次の同期で削除される。無効化では削除されない |

ネットワークで有効化している場合、サイトをアーカイブ、スパム指定、または削除すると、そのサイトのスケジュールは削除されます。サイトを元に戻すと、再び登録されます。

いずれの場合も、予定は WordPress に残り、WordPress が実行します。独自のメッセージのスケジュールは残るため、必要に応じて削除してください。

## 関連ドキュメント

- [WP-Cron の置き換え](../components/scheduler/eventbridge/wp-cron.md)、[Action Scheduler の置き換え](../components/scheduler/eventbridge/action-scheduler.md): 切り替え後の動作
- [運用とトラブルシューティング](../components/scheduler/eventbridge/operations.md): 重複実行の防止、失敗したときの動作
- [制限事項](../components/scheduler/eventbridge/README.md#制限事項)
