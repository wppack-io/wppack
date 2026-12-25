# 運用とトラブルシューティング

[English](../../../../components/scheduler/eventbridge/operations.md) | 日本語

## 本番環境への導入前の確認

- [ ] `WpCronInterceptor` と `ActionSchedulerInterceptor` に**ロガー**を指定している。指定しない場合、登録の失敗は記録されない
- [ ] SQS に**デッドレターキュー**を設定し、メッセージの到着を通知するようにしている
- [ ] SQS の**可視性タイムアウト**を Lambda 関数のタイムアウトの 6 倍以上に設定している
- [ ] Lambda のトリガーで **`ReportBatchItemFailures`** を有効にしている。無効の場合、失敗したメッセージは再試行されない
- [ ] Lambda のトリガーの**バッチサイズ**を 1 に設定している
- [ ] 処理が冪等である（複数回実行されても結果が変わらない）

## 予定が実行されない

次の項目を順に確認してください。

| 確認項目 | 確認方法 | 対処 |
|---|---|---|
| EventBridge にスケジュールが存在するか | `aws scheduler list-schedules --group-name wppack` | 存在しない場合は[再登録](#予定の登録に失敗する)する |
| EventBridge から SQS に送信できているか | CloudWatch の EventBridge Scheduler のメトリクス | IAM ロールの `sqs:SendMessage` 権限と `targetArn` を確認する |
| SQS にメッセージが滞留していないか | SQS のコンソール | Lambda のトリガーの設定を確認する |
| Lambda でエラーが発生していないか | CloudWatch Logs | エラーを解消する。デッドレターキューのメッセージは元のキューに戻せる |
| 処理を行うプラグインが有効か | マルチサイトの場合は、予定を登録したサイトでの状態 | プラグインを有効にする |
| 別のサイトのメッセージが失敗していないか | ログの `Set the batch size of the trigger to 1.` | Lambda のトリガーのバッチサイズを 1 にする |

実行時刻が 9 時間ずれる場合は、cron 式を日本時間で指定していないか確認してください。EventBridge では UTC として扱われます。

## 予定の登録に失敗する

IAM の権限の不足などにより、EventBridge への登録に失敗する場合があります。ログには次のように記録されます。

```
Failed to create EventBridge schedule for WP-Cron event "my_hook": ...
```

予定は WordPress のデータベースに保存されています。原因を解消してから、再登録してください。

EventBridgeSchedulerPlugin を使用している場合は、`wp wppack scheduler sync` を実行します。それ以外の場合は、次のように実行します。

```php
$synchronizer->synchronize();
```

| | 自動再登録 |
|---|---|
| WP-Cron | [EventBridgeSchedulerPlugin](../../../plugins/eventbridge-scheduler-plugin.md) を使用している場合は、1 時間ごと。それ以外の場合はなし。`synchronize()` を実行する |
| Action Scheduler | あり。予定時刻を 15 分過ぎても実行されていないアクションを、25 件ずつ再登録する |

Action Scheduler の自動再登録は、WP-Cron の `action_scheduler_run_queue` イベント（1 分ごと）で実行されます。[WP-Cron も置き換えて](wp-cron.md)おり、このイベントの登録にも失敗している場合は、`synchronize()` を実行してください。

## 同期

`ScheduleSynchronizer` は、WordPress のデータベースにある予定と EventBridge のスケジュールを比較し、差分だけを反映します。その間に変更がなければ、2 回目の実行では何も変わりません。

| 状態 | ステータス | `synchronize()` の動作 |
|---|---|---|
| スケジュールが正しい | `registered` | 何もしない |
| このキューに送信する、予定に対応するスケジュールがない | `missing` | 作成する |
| 時刻、メッセージ、ロールが異なる。またはスケジュールが無効になっている | `outdated` | 更新する |
| スケジュールに対応する予定がない | `leftover` | 削除する |
| WP-Cron の 1 回だけの予定が、例外で終了した | `failed` | 何もしない。SQS の再試行、デッドレターキューからの再送、`wp cron event run` で再実行される |
| EventBridge で表現できない式である。または、予定の引数が配列でないか、JSON に変換できない | `unsupported` | 何もしない |

- 繰り返しのスケジュールは、開始し直しません。次回の実行が WordPress の予定時刻と一致していれば、そのまま残します。
- 独自のメッセージのスケジュールは変更しません。
- 別のキューに送信するスケジュールは、別の環境のものとして扱い、上書きも削除もしません。同じ名前のスケジュールが必要な場合は、エラーがログに記録されます。スケジュールグループは環境ごとに分けてください。
- 失敗した予定は、14 日後に削除されます。
- スケジュールまたは予定を読み取れない場合は、何も変更しません。
- 予定時刻を過ぎた 1 回だけの予定は、メッセージが SQS で待機している間、スケジュールがありません。このときに同期するとメッセージがもう 1 件送信されますが、[実行されるのは 1 回](#重複実行の防止)です。

`$synchronizer->entries(compare: true)` は、何も変更せずにこの状態を返します。

## 重複実行の防止

SQS は、同じメッセージを複数回配信する場合があります。WP-Cron と Action Scheduler の予定は、フックを実行する前に WordPress のデータベースで「確保」します。確保できた 1 つのプロセスだけが実行し、ほかのプロセスは何もせずに終了します。

```mermaid
sequenceDiagram
    participant S as SQS
    participant A as Lambda A
    participant B as Lambda B
    participant W as WordPress の DB

    S->>A: メッセージ
    S->>B: 同じメッセージ
    A->>W: 予定を確保（成功）
    B->>W: 予定を確保（失敗）
    B->>B: 何もせずに終了
    A->>A: フックを実行
```

| 予定の種類 | 確保の方法 |
|---|---|
| WP-Cron（1 回） | `cron` オプションから予定を取り除く |
| WP-Cron（繰り返し） | `cron` オプションの予定を次回の時刻に移す。予定時刻がすでに先へ進んでいれば、その回は実行済みと判断する |
| Action Scheduler（1 回） | アクションの状態を `pending` から `in-progress` に変更する |
| Action Scheduler（繰り返し） | アクションの予定時刻を次回に進める |
| 独自のメッセージ | なし |

`cron` オプションは「読み取った時点から変更されていない場合に限り更新する」という条件付きの UPDATE で書き換えます。ほかのプロセスが先に変更していた場合は、読み取りからやり直します。そのため、同時に登録や取り消しが行われても、互いの変更は失われません。

### 失敗したときの動作

| 事象 | WP-Cron の予定 |
|---|---|
| 例外の発生 | 予定が元に戻り、SQS の再試行で最初から実行される |
| `exit`、タイムアウト、メモリ不足などによる異常終了 | その回は再実行されない。繰り返しの予定は、次回の時刻に実行される |

Action Scheduler については、[アクションの状態](action-scheduler.md#アクションの状態)を参照してください。

### FIFO キューが不要な理由

- 重複は、キューではなくデータベースで防止しています。
- FIFO キューが重複を取り除くのは、5 分以内に**送信**されたメッセージです。処理が可視性タイムアウトを超えた場合などの再配信は防げないため、データベースでの確保はいずれにしても必要です。

`EventBridgeScheduler` は FIFO キューに必要なメッセージグループ ID を指定しないため、標準キューを使用してください。

### 処理を冪等にする

例外の発生後は、処理が最初から再実行されます。独自のメッセージでは、重複した配信もそのまま実行されます。どちらの場合も結果が変わらないように、処理を冪等に実装してください。次の例では、処理済みであることを記録し、2 回目以降の実行を省略します。

```php
public function __invoke(SendInvoiceMessage $message): void
{
    if (get_post_meta($message->orderId, '_invoice_sent', true)) {
        return;
    }

    $this->sendInvoice($message->orderId);
    update_post_meta($message->orderId, '_invoice_sent', time());
}
```

独自のメッセージの重複実行が頻発する場合は、処理時間が SQS の可視性タイムアウトを超えていないか確認してください。
