# 運用とトラブルシューティング

[English](../../../../components/scheduler/eventbridge/operations.md) | 日本語

## 本番環境への導入前の確認

- [ ] `WpCronInterceptor` と `ActionSchedulerInterceptor` に**ロガー**を指定している。指定しない場合、登録の失敗は記録されない
- [ ] SQS に**デッドレターキュー**を設定し、メッセージの到着を通知するようにしている
- [ ] SQS の**可視性タイムアウト**を Lambda 関数のタイムアウトの 6 倍以上に設定している
- [ ] Lambda のトリガーで **`ReportBatchItemFailures`** を有効にしている。無効の場合、失敗したメッセージは再試行されない
- [ ] 処理が冪等である（複数回実行されても結果が変わらない）

## 予定が実行されない

次の項目を順に確認してください。

| 確認項目 | 確認方法 | 対処 |
|---|---|---|
| EventBridge にスケジュールが存在するか | `aws scheduler list-schedules --group-name wppack` | 存在しない場合は[再登録](#予定の登録に失敗する)する |
| EventBridge から SQS に送信できているか | CloudWatch の EventBridge Scheduler のメトリクス | IAM ロールの `sqs:SendMessage` 権限と `targetArn` を確認する |
| SQS にメッセージが滞留していないか | SQS のコンソール | Lambda のトリガーの設定を確認する |
| Lambda でエラーが発生していないか | CloudWatch Logs | エラーを解消する。デッドレターキューのメッセージは元のキューに戻せる |
| 処理を行うプラグインが有効か | マルチサイトの場合は、ネットワーク全体またはメインサイトでの状態 | プラグインを有効にする |

実行時刻が 9 時間ずれる場合は、cron 式を日本時間で指定していないか確認してください。EventBridge では UTC として扱われます。

## 予定の登録に失敗する

IAM の権限の不足などにより、EventBridge への登録に失敗する場合があります。ログには次のように記録されます。

```
Failed to create EventBridge schedule for WP-Cron event "my_hook": ...
```

予定は WordPress のデータベースに保存されています。原因を解消してから、再登録してください。

```php
$interceptor->synchronize();
```

| | 自動再登録 |
|---|---|
| WP-Cron | なし。`synchronize()` を実行する |
| Action Scheduler | あり。予定時刻を 15 分過ぎても実行されていないアクションを、25 件ずつ再登録する |

Action Scheduler の自動再登録は、WP-Cron の `action_scheduler_run_queue` イベント（1 分ごと）で実行されます。[WP-Cron も置き換えて](wp-cron.md)おり、このイベントの登録にも失敗している場合は、`synchronize()` を実行してください。

## 処理が重複して実行される

SQS は、同じメッセージを複数回配信する場合があります。

| 予定の種類 | 重複実行の防止 |
|---|---|
| Action Scheduler | あり。ただし、処理の完了後、結果を記録する前に Lambda が異常終了した場合、1 回だけのアクションは再実行される |
| WP-Cron | なし |
| 独自のメッセージ | なし |

重複実行を完全に防ぐことはできないため、処理を冪等に実装してください。次の例では、処理済みであることを記録し、2 回目以降の実行を省略します。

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

重複実行が頻発する場合は、処理時間が SQS の可視性タイムアウトを超えていないか確認してください。
