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

既存の予定は、`synchronize()` で EventBridge に登録します。切り替え時に **1 度だけ**実行してください。

```php
$count = $interceptor->synchronize(); // 登録した件数
```

Lambda には `WpCronMessageHandler` を登録します（[例](README.md#3-lambda-でメッセージを処理する)）。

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
    L->>L: フックを実行
    L->>W: 次回の予定時刻を更新
```

予定は先に `wp_options` に保存されるため、EventBridge への登録に失敗しても失われません。ただし、[再登録](operations.md#予定の登録に失敗する)するまで実行されません。

## 元に戻す手順

mu-plugin を削除すると、WordPress による実行に戻ります。EventBridge のスケジュールは残るため、重複して実行されないように、スケジュールグループを削除してください。マルチサイトでは、すべてのサイトのグループ（`wppack_2` など）を削除します。

```bash
aws scheduler delete-schedule-group --name wppack
```
