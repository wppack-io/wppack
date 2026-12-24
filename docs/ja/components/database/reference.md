# Database リファレンス

[English](../../../components/database/reference.md) | 日本語

`DatabaseManager` の基盤となるクラスと、拡張方法を説明します。通常の使用では参照する必要はありません。

名前空間は `WPPack\Component\Database\` です。

## 構成

```mermaid
flowchart TB
    wpdb["WPPackWpdb<br/>（db.php ドロップイン）"] --> driver
    manager["DatabaseManager"] --> connection["Connection"] --> driver["Driver"]
    connection --> translator["QueryTranslator<br/>（MySQL の SQL を変換）"]
    wpdb --> translator
    driver --> db[("データベース")]
```

| エンジン | ドライバ | QueryTranslator | `$db->engine` |
|---|---|---|---|
| MySQL | `Driver\MySQLDriver` | `NullQueryTranslator`（変換しない） | `mysql` |
| MariaDB | `Driver\MySQLDriver`（自動検出） | `NullQueryTranslator` | `mariadb` |
| SQLite | `Bridge\Sqlite\SqliteDriver` | `SqliteQueryTranslator` | `sqlite` |
| PostgreSQL | `Bridge\PostgreSQL\PostgreSQLDriver` | `PostgreSQLQueryTranslator` | `pgsql` |
| Aurora DSQL | `Bridge\AuroraDSQL\AuroraDSQLDriver` | `AuroraDSQLQueryTranslator` | `dsql` |
| Aurora MySQL（Data API） | `Bridge\MySQLDataApi\MySQLDataApiDriver` | `NullQueryTranslator` | `mysql` |
| Aurora PostgreSQL（Data API） | `Bridge\PostgreSQLDataApi\PostgreSQLDataApiDriver` | `PostgreSQLQueryTranslator` | `pgsql` |

すべてのドライバが、値をプリペアドステートメントとして SQL とは別に送信します。

## 別のデータベースに接続する

```php
use WPPack\Component\Database\Connection;
use WPPack\Component\Database\DatabaseManager;
use WPPack\Component\Database\Driver\Driver;

$driver = Driver::fromDsn('pgsql://user:pass@localhost:5432/other');
$connection = new Connection($driver, translator: $driver->getQueryTranslator());

$connection->fetchAllAssociative('SELECT * FROM logs WHERE level = ?', ['error']);
```

`translator` を省略すると、SQL は変換されずに実行されます。DSN の形式は[データベースエンジン](engines/README.md#2-接続先を設定する)を参照してください。MySQL では、`?socket=` でソケットを指定できます。

`DatabaseManager` にも `Connection` を渡せます。

```php
$db = new DatabaseManager($connection);
```

> [!IMPORTANT]
> 渡した `Connection` は、`executeQuery()`、`executeStatement()`、`fetch*()`、トランザクション、`quoteIdentifier()`、`$engine` でのみ使用されます。`insert()`、`update()`、`delete()`、`prepare()`、`lastInsertId()`、テーブル名の取得では、`$wpdb` が使用されます。

## Connection

| メソッド | 内容 |
|---|---|
| `executeQuery()`、`executeStatement()`、`fetch*()` | [クエリの実行](queries.md)と同じ。プレースホルダは `?` |
| `prepare($sql)` | 繰り返し実行できる `Statement` を返す。SQL は変換されない |
| `beginTransaction()`、`commit()`、`rollBack()`、`transactional()` | トランザクション |
| `inTransaction()` | トランザクションの中かどうかを返す |
| `lastInsertId()` | 最後に追加した行の ID |
| `quoteIdentifier()` | 識別子を引用符で囲む |
| `getDriver()`、`getPlatform()` | ドライバ、プラットフォームを返す |

コンストラクタの引数は `driver`、`logger`、`queryLogger`、`translator` の順です。`logger` には、値もそのまま記録されます。

### SQL で開始したトランザクションの検出

`$wpdb->query('START TRANSACTION')` のように SQL で開始したトランザクションを `inTransaction()` が検出するかは、ドライバによって異なります。

| ドライバ | 検出 |
|---|---|
| PostgreSQL、Aurora DSQL | する（サーバーの状態を参照する） |
| SQLite | する（実行した文を追跡する） |
| Data API | する（Data API のトランザクションに変換する） |
| MySQL | しない。`beginTransaction()` で開始したもののみを検出する |

## 持続的接続

WP-CLI やキューの処理など、接続の回数を減らす場合に使用します。DSN では指定できません。

```php
use WPPack\Component\Database\Bridge\PostgreSQL\PostgreSQLDriver;
use WPPack\Component\Database\Driver\MySQLDriver;

new MySQLDriver(host: 'localhost', username: 'user', password: 'pass', database: 'mydb', persistent: true);
new PostgreSQLDriver(host: 'localhost', username: 'user', password: 'pass', database: 'mydb', persistent: true);
```

## 変換結果をキャッシュする

同じ SQL を多数実行する環境では、`CachedQueryTranslator` で SQL の解析の負荷を軽減できます。ドロップインでは自動的に使用されません。

```php
use WPPack\Component\Database\Translator\CachedQueryTranslator;

$translator = new CachedQueryTranslator($driver->getQueryTranslator(), capacity: 256);
$connection = new Connection($driver, translator: $translator);
```

- `CREATE`、`ALTER`、`DROP`、`RENAME`、`TRUNCATE` を実行すると、キャッシュは消去されます。
- 別のプロセスがスキーマを変更した場合は、`$translator->clear()` を呼び出してください。

## ドライバの設定

`Driver::fromDsn()` の第 2 引数で、Aurora DSQL の `credentialProvider`（AWS の認証情報の取得方法）、`logger`、`region` を指定できます。
