# 運用

[English](../../../components/database/operations.md) | 日本語

[`db.php` ドロップイン](engines/README.md#導入)を導入した環境での、ログ、読み書き分離、再接続の設定を説明します。

## 設定の一覧

`wp-config.php` で定義する定数です。環境変数では指定できません。

| 定数 | 既定値 | 内容 |
|---|---|---|
| `DATABASE_DSN` | `DB_*` 定数から作成 | 接続先 |
| `DATABASE_READER_DSN` | なし | 読み取り用の接続先 |
| `DATABASE_DRIVER_ENABLED` | `true` | `false` を指定すると、ドロップインを無効にする |

環境変数です。

| 変数 | 既定値 | 内容 |
|---|---|---|
| `WPPACK_DB_SLOW_QUERY_MS` | なし | スロークエリとして記録する時間（ミリ秒） |
| `WPPACK_DB_QUERIES_MAX` | `10000` | `SAVEQUERIES` で記録するクエリの上限。`0` を指定すると無制限 |
| `WPPACK_DB_LOG_VALUES` | `0` | `1` を指定すると、値をログに記録する。**本番環境では使用しないこと** |

## クエリをログに記録する

PSR-3 ロガーを設定します。

```php
if ($wpdb instanceof \WPPack\Component\Database\WPPackWpdb) {
    $wpdb->setLogger($logger);
}
```

| レベル | 対象 |
|---|---|
| `debug` | 成功したすべてのクエリ |
| `warning` | スロークエリ、トランザクション中の `BEGIN` |
| `error` | クエリの失敗、SQL の変換の失敗 |

値は `string(21)` のように、型と長さのみが記録されます。ただし、[SQL に残る値](wpdb.md#値の取り出し)（数値、関数の引数など）は、SQL の一部として記録されます。

### スロークエリを記録する

```bash
WPPACK_DB_SLOW_QUERY_MS=500
```

500 ミリ秒以上のクエリが、`warning` として記録されます。

### 監視ツールと連携する

`WPPackWpdb` のコンストラクタに PSR-14 のイベントディスパッチャーを渡すと、クエリごとにイベントが発行されます。`db.php` ドロップインが作成する `$wpdb` では使用できません。

```php
use WPPack\Component\Database\WPPackWpdb;

$wpdb = new WPPackWpdb(
    writer: $driver,
    translator: $driver->getQueryTranslator(),
    dbname: 'mydb',
    eventDispatcher: $dispatcher,
);
```

| イベント | 発行の契機 | 主なプロパティ |
|---|---|---|
| `Event\DatabaseQueryCompletedEvent` | クエリの成功 | `sql`、`paramsSummary`、`driverName`（`writer` または `reader`）、`elapsedMs`、`rowCount` |
| `Event\DatabaseQueryFailedEvent` | クエリまたは SQL の変換の失敗 | `sql`、`paramsSummary`、`driverName`、`errorMessage` |

## 読み取りをレプリカに分散する

```php
define('DATABASE_DSN', 'mysql://user:pass@primary:3306/mydb');
define('DATABASE_READER_DSN', 'mysql://user:pass@replica:3306/mydb');
```

| クエリ | 接続先 |
|---|---|
| `SELECT`、`SHOW`、`DESCRIBE`、`EXPLAIN` | レプリカ |
| その他 | プライマリ |
| 同じリクエストで書き込みまたはトランザクションを実行した後の `SELECT` | プライマリ |

書き込みの後にプライマリを使用するのは、レプリケーションの遅延によって古いデータを取得することを防ぐためです。

| 状況 | 必要な対応 |
|---|---|
| `getConnection()` またはドライバで直接書き込んだ後に、`$wpdb` で読み取る | `$wpdb->stickToWriter()` を呼び出す |
| WP-CLI などの長時間のプロセスで、処理の区切りごとにレプリカに戻す | `$wpdb->resetReaderStickiness()` を呼び出す |

`DatabaseManager` は、常にプライマリを使用します。

## 接続が切断された場合

MySQL と PostgreSQL では、接続の切断を検出すると、**次のクエリで**自動的に再接続します。失敗したクエリは再実行されません。書き込みが一部適用されている可能性があるため、再実行の要否は呼び出し元で判断してください。

## トランザクションの状態を確認する

`$wpdb->getTransactionDepth()` は、`$wpdb->query()` で開始したトランザクションの深さを返します。トランザクション中に `BEGIN` を実行すると、MySQL では外側のトランザクションが暗黙的に確定されます。この場合、`warning` が記録されます。
