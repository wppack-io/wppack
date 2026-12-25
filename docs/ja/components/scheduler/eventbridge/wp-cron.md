# WP-Cron の置き換え

[English](../../../../components/scheduler/eventbridge/wp-cron.md) | 日本語

`wp_schedule_event()` などで登録された予定を、EventBridge で実行します。WordPress 本体とプラグインのコードを変更する必要はありません。

事前に [EventBridge の環境を構築](README.md#環境の構築)してください。

## 切り替え手順

mu-plugin で `WpCronInterceptor` を登録します。

```php
<?php
// wp-content/mu-plugins/eventbridge-wp-cron.php

use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduleFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\Interceptor\WpCronInterceptor;
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;

$interceptor = new WpCronInterceptor(
    scheduler: require '/path/to/eventbridge.php',
    scheduleFactory: new EventBridgeScheduleFactory(),
    payloadFactory: new SqsPayloadFactory(),
    logger: $logger, // PSR-3 ロガー。省略すると、登録の失敗が記録されない
);
$interceptor->register();
```

既存の予定は、`ScheduleSynchronizer` で EventBridge に登録します。

```php
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduleFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\Synchronization\ScheduleSynchronizer;

$synchronizer = new ScheduleSynchronizer(
    scheduler: require '/path/to/eventbridge.php',
    scheduleFactory: new EventBridgeScheduleFactory(),
    payloadFactory: new SqsPayloadFactory(),
    logger: $logger,
    wpCron: true,           // WP-Cron を置き換えている。false の場合はスケジュールを削除する
    actionScheduler: false, // Action Scheduler を置き換えていない。false の場合はスケジュールを削除する
);
$result = $synchronizer->synchronize(); // $result->created, updated, deleted, unchanged, failed
```

> [!IMPORTANT]
> `wpCron` と `actionScheduler` は、置き換えたものだけを `true` にしてください。`false` を指定した種類の**スケジュールはすべて削除されます**。置き換えていないものを `true` にすると、WordPress と EventBridge の両方が実行します。

リクエストごとではなく、WP-CLI コマンドや定期実行で実行してください。差分だけを反映するため、何度実行しても構いません（[仕組み](operations.md#同期)）。

Lambda には `WpCronMessageHandler` を登録します（[例](README.md#3-lambda-でメッセージを処理する)）。`scheduler` は、取り消された繰り返しの予定のスケジュールを削除するために使用します。

> [!NOTE]
> 以前のバージョンから更新した場合は、WordPress と Lambda の両方を更新してから、`synchronize()` を実行してください。以前のバージョンで作成されたスケジュールのメッセージは、形式が異なるため処理できません。

## 切り替え後の動作

| | 動作 |
|---|---|
| `wp_schedule_event()` などの API | 変更なし |
| `wp_next_scheduled()` や管理ツールでの表示 | 変更なし。予定は `wp_options` にも保存される |
| WordPress による実行 | **停止する。** `DISABLE_WP_CRON` が未定義の場合は `true` に設定される |

## 処理の流れ

```mermaid
sequenceDiagram
    participant P as プラグイン
    participant W as WordPress
    participant E as EventBridge
    participant L as Lambda

    P->>W: wp_schedule_event()
    W->>W: wp_options に保存
    W->>E: スケジュールを作成
    Note over E,L: 指定時刻（SQS を経由）
    E->>L: メッセージ
    L->>W: 予定を取り除く（繰り返しは次回の時刻に移す）
    L->>L: フックを実行
```

`wp-cron.php` と同じく、フックを実行する前に予定を取り除きます。同じメッセージが複数回届いても、実行されるのは 1 回です（[仕組み](operations.md#重複実行の防止)）。

予定は先に `wp_options` に保存されるため、EventBridge への登録に失敗しても失われません。ただし、[再登録](operations.md#予定の登録に失敗する)するまで実行されません。

## 元に戻す手順

mu-plugin を削除すると、WordPress による実行に戻ります。EventBridge のスケジュールは残るため、重複して実行されないように、スケジュールグループを削除してください。マルチサイトでは、すべてのサイトのグループ（`wppack_2` など）を削除します。

```bash
aws scheduler delete-schedule-group --name wppack
```
