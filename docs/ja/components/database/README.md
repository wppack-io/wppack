# Database コンポーネント

[English](../../../components/database/README.md) | 日本語

**パッケージ:** `wppack/database`
**名前空間:** `WPPack\Component\Database\`
**Category:** Data

WordPress の `$wpdb` を型安全にラップし、例外ベースのエラーハンドリングと `dbDelta()` によるカスタムテーブルのスキーマ管理を提供するコンポーネントです。

## Database と Query の違い

| | Database コンポーネント | Query コンポーネント |
|---|---|---|
| 対象 | カスタムテーブル / 生 SQL | WordPress ネイティブデータ |
| 内部実装 | `$wpdb` ラッパー | `WP_Query` / `WP_User_Query` / `WP_Term_Query` ラッパー |
| 主な用途 | カスタムテーブルの CRUD、スキーマ管理 | 投稿・ユーザー・タームの検索・取得 |

## インストール

```bash
composer require wppack/database
```

## 基本コンセプト

### Before（従来の WordPress）

```php
global $wpdb;

// グローバル変数への依存、エラーがサイレント
$results = $wpdb->get_results($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}custom_table WHERE status = %s",
    'active',
));

// $results が null でもエラーに気付けない
$wpdb->insert("{$wpdb->prefix}custom_table", [
    'name' => 'test',
    'status' => 'active',
]);

// false が返ってもチェックを忘れがち
```

### After（WPPack）

```php
use WPPack\Component\Database\DatabaseManager;
use WPPack\Component\Database\Exception\QueryException;

// DI 経由で注入、例外ベースのエラーハンドリング
try {
    $results = $this->db->fetchAllAssociative(
        "SELECT * FROM {$this->db->prefix()}custom_table WHERE status = %s",
        ['active'],
    );
} catch (QueryException $e) {
    // エラーが必ず検出される
    $this->logger->error($e->getMessage());
}

// 失敗時は自動で QueryException がスローされる
$this->db->insert('custom_table', [
    'name' => 'test',
    'status' => 'active',
]);
```

## DatabaseManager

`$wpdb` を型安全にラップするサービスクラスです。グローバル変数 `$wpdb` への直接アクセスを排除し、DI コンテナ経由で注入できるようにします。すべてのクエリ実行メソッドは、データベースでの失敗時に `QueryException` をスローします（SQL を変換できないときは [`TranslationException`](#例外階層)）。

### Real Prepared Statements

パラメータ付きクエリは、すべてのデータベースエンジンでネイティブの prepared statement として実行されます。SQL 文字列にパラメータを文字列結合せず、DB エンジンにパラメータを分離して渡すため、SQL インジェクションを構造的に防止します。

#### Connection 経由

`executeQuery()` / `executeStatement()` / `fetch*()` は `Connection` 経由で実行されます。`Connection` は `$wpdb` から自動で作られます（[DatabaseManager と統合](#databasemanager-と統合)）。`?` プレースホルダと WordPress 標準の `%s/%d/%f` プレースホルダの両方に対応し、内部で自動変換します。1 つのクエリに両方を混ぜると `InvalidArgumentException` になります。

```php
use WPPack\Component\Database\DatabaseManager;

$db = new DatabaseManager();

// ? プレースホルダ（DBAL スタイル）
$rows = $db->fetchAllAssociative(
    "SELECT * FROM {$db->prefix()}orders WHERE status = ? AND total > ?",
    ['shipped', 100.0],
);

// %s/%d/%f プレースホルダ（WordPress スタイル）も自動変換されて ? で実行
$rows = $db->fetchAllAssociative(
    "SELECT * FROM {$db->prefix()}orders WHERE status = %s AND total > %f",
    ['shipped', 100.0],
);
```

値は PHP の型のままバインドされます。`%d` に渡した文字列は整数に変換されません。

#### 各エンジンの prepared statement 実装

| エンジン | ドライバ | 内部実装 | パラメータ形式 |
|---------|--------|---------|-------------|
| MySQL | MySQLDriver | `mysqli::prepare()` + `bind_param()` | `?` ネイティブ |
| MariaDB | MySQLDriver | `mysqli::prepare()` + `bind_param()` | `?` ネイティブ |
| SQLite | SqliteDriver | `PDO::prepare()` + `execute()` | `?` ネイティブ |
| PostgreSQL | PostgreSQLDriver | `pg_query_params()` / `pg_prepare()` + `pg_execute()` | `?` → `$1, $2, ...` 自動変換 |
| Aurora MySQL Data API | MySQLDataApiDriver | HTTP API `parameters` フィールド | `?` → `:param1, :param2, ...` 自動変換 |
| Aurora PostgreSQL Data API | PostgreSQLDataApiDriver | HTTP API `parameters` フィールド | `?` → `:param1, :param2, ...` 自動変換 |
| Aurora DSQL | AuroraDSQLDriver | PostgreSQLDriver 継承 | `?` → `$1, $2, ...` 自動変換 |

すべてのドライバで、パラメータは SQL 文字列とは別にデータベースエンジンに渡されます。文字列結合やエスケープによる疑似的な prepared statement ではありません。

#### `%i` 識別子プレースホルダ

WordPress 6.2+ で追加された `%i`（識別子）プレースホルダは、`$wpdb->prepare()` と `DatabaseManager::prepare()` で使えます。WordPress 本体の `prepare()` がバッククォートで囲んで展開し、MySQL 以外のエンジンでは変換器がダブルクォートに直します。

```php
$wpdb->prepare('SELECT * FROM %i WHERE id = %d', 'my_table', 1);
// prepare() の結果: SELECT * FROM `my_table` WHERE id = 1
// SQLite で実行:    SELECT * FROM "my_table" WHERE id = 1
```

`executeQuery()` や `fetch*()` のクエリでは `%i` を使えません。`quoteIdentifier()` を使ってください。

#### db.php ドロップイン経由の prepared statement（WPPackWpdb）

`WPPackWpdb` は WordPress の `wpdb` を置き換えます。`prepare()` は WordPress 本体のものをそのまま使い、同じ文字列を返します（WordPress の API では文字列しか返せないため）。その SQL を `query()` が実行するとき、値を SQL から取り出して `?` に戻し、データベースのプリペアドステートメントとして実行します。

```
$wpdb->query($wpdb->prepare("UPDATE t SET name = %s WHERE id = %d", "O'Brien", 1))

prepare() → UPDATE t SET name = 'O\'Brien' WHERE id = 1      … 本体と同じ文字列
query()   → LiteralBinder::bind()
           → UPDATE t SET name = ? WHERE id = 1  +  ["O'Brien"]
           → ネイティブ prepared statement で実行
```

- **`?` にする値**: 比較（`=`・`LIKE` など）の右側、`IN (...)`、`VALUES (...)`、`SET` の文字列。`prepare()` を通さずに書いた SQL の値も同じです。
- **SQL に残す値**: 数値、空文字、関数の引数、`BETWEEN` の両端、SELECT の列、`GROUP BY` より後ろ、式の一部（`'2020-01-01' - INTERVAL 1 DAY` など）。変換器が値を見て書き換える場所や、列の名前になる場所だからです。本体の `prepare()` がエスケープしているか、数値にしています。
- `?` が SQL に直接書かれているクエリと、ユーザー変数（`@n`）を使うクエリは、値を取り出さずに実行します。
- 対象は `SELECT` / `INSERT` / `REPLACE` / `UPDATE` / `DELETE` です。ほかの文はそのまま実行します。取り出した値が 30,000 個を超えるときも、値を SQL に残します。
- 値はどこにも貯めません。`prepare()` の結果をほかの SQL につなぐ、別の `prepare()` に入れる、何度も実行する、キャッシュのキーにする、といった使い方が本体と同じように動きます。
- **`$wpdb->last_query`** には、本体と同じく値の入った SQL が入ります。`$wpdb->last_params` には実際にバインドした値が入ります。`SAVEQUERIES`・ロガー・イベントには `?` にした SQL を渡します（SQL に残した値はそのまま見えます）。`SAVEQUERIES` の記録には、値と、値を入れた SQL も付きます（`$wpdb->queries[n][4]` の `params` と `interpolated_sql`）。
- 結果の値は、本体と同じく文字列か `NULL` です。
- 失敗すると、本体と同じく `false` を返し、`$wpdb->last_error` にメッセージを入れます。SQL を変換できなかったときのメッセージは `[Translation]` で始まります。
- **SQL_CALC_FOUND_ROWS**: MySQL では `SELECT FOUND_ROWS()` をサーバーに聞きます。ほかのエンジンでは、末尾の LIMIT を除いた SQL を COUNT(\*) で数えます。

`insert()` / `update()` / `delete()` / `replace()` は `prepare()` + `query()` を経由せず、直接 Driver にパラメータ分離で投げます。このため `query` フィルターは発火せず、`$wpdb->last_query` には `?` の入った SQL が入ります。

#### insert/update/delete/replace のテーブル名契約

`WPPackWpdb::insert()` / `update()` / `delete()` / `replace()` は **標準 `wpdb` と同じ契約** で、完全修飾テーブル名（プレフィックス付き）を受け取ります。WPPackWpdb 側ではプレフィックスを自動付与しません。

```php
// 正しい: $wpdb->posts は "wp_posts" 等の完全修飾名
$wpdb->insert($wpdb->posts, ['post_title' => 'Hello']);

// 正しい: プレフィックスを明示
$wpdb->insert($wpdb->prefix . 'analytics', ['name' => 'test']);

// NG: "analytics" のままだと "analytics" テーブルを探してエラー
$wpdb->insert('analytics', ['name' => 'test']);
```

`DatabaseManager` レイヤはこの上で **ベアテーブル名を受けて自動でプレフィックスを前置する** API を提供します:

```php
$db = new DatabaseManager();
$db->insert('analytics', ['name' => 'test']);  // 内部で $wpdb->insert($wpdb->prefix . 'analytics', ...) を呼ぶ
```

`wpdb` 自身の MySQL 接続は作られません。すべてのクエリは WPPack Driver 経由で処理されます。

#### エンジンの判定

エンジンは `$engine` プロパティの文字列で判定できます（値は[エンジン識別子](#エンジン識別子)を参照）:

```php
if (in_array($db->engine, ['mysql', 'mariadb'], true)) {
    // MySQL / MariaDB 固有の処理
}
```

**WordPress フック互換性:** `DatabaseManager` の `executeQuery()` / `executeStatement()` / `fetch*()` は `query` フィルターを発火しません。`SAVEQUERIES` が有効なら `$wpdb->queries` に記録されます。

### クエリ実行（executeQuery / executeStatement）

SELECT 用と INSERT/UPDATE/DELETE 用を明確に分離しています。

| メソッド | 用途 | 戻り値 |
|---------|------|--------|
| `executeQuery(string $query, array $params = []): Result` | SELECT 実行 | `Result` オブジェクト（`fetchAllAssociative()` / `fetchAssociative()` / `fetchOne()` / `fetchFirstColumn()` で結果を取り出す） |
| `executeStatement(string $query, array $params = []): int` | INSERT/UPDATE/DELETE 実行 | 影響行数 |

### フェッチメソッド

すべて連想配列で結果を返します。`$params` 配列があれば自動で prepared statement を実行します。

| メソッド | 説明 |
|---------|------|
| `fetchAllAssociative(string $query, array $params = []): list<array<string, mixed>>` | 複数行を連想配列の配列で取得 |
| `fetchAssociative(string $query, array $params = []): array<string, mixed>\|null` | 1行を連想配列で取得（見つからない場合 `null`） |
| `fetchOne(string $query, array $params = []): mixed` | 単一値を取得（行がない場合 `null`） |
| `fetchFirstColumn(string $query, array $params = []): list<mixed>` | 1列を配列で取得 |

### テーブル操作ヘルパー

テーブル名に自動プレフィックス付与。失敗時は `QueryException` をスロー。これらは `Connection` ではなく `$wpdb` の同名メソッドを呼びます。

| メソッド | 説明 |
|---------|------|
| `insert(string $table, array $data, array\|string\|null $format = null): int` | 行を挿入（成功時 1） |
| `update(string $table, array $data, array $where, array\|string\|null $format = null, array\|string\|null $whereFormat = null): int` | 行を更新（影響行数） |
| `delete(string $table, array $where, array\|string\|null $whereFormat = null): int` | 行を削除（影響行数） |

### トランザクション

| メソッド | 説明 |
|---------|------|
| `beginTransaction(): void` | トランザクションを開始 |
| `commit(): void` | 確定 |
| `rollBack(): void` | 取り消し |

```php
$db->beginTransaction();
try {
    $db->insert('orders', ['product_id' => 1, 'quantity' => 3]);
    $db->executeStatement(
        "UPDATE {$db->prefix()}inventory SET stock = stock - %d WHERE product_id = %d",
        [3, 1],
    );
    $db->commit();
} catch (\Throwable $e) {
    $db->rollBack();
    throw $e;
}
```

### ユーティリティ

| メソッド | 説明 |
|---------|------|
| `prepare(string $query, mixed ...$args): string` | 値を入れた SQL を返す（`$wpdb->prepare()` ラッパー。`null` が返ると `InvalidArgumentException`） |
| `quoteIdentifier(string $identifier): string` | エンジンに応じたクォートで識別子をエスケープ |
| `prefix(): string` | テーブルプレフィックスを取得（マルチサイトではサイトごと） |
| `basePrefix(): string` | ネットワーク共通のテーブルプレフィックスを取得 |
| `charsetCollate(): string` | 文字セット・照合順序を取得 |
| `lastInsertId(): int` | `insert()` による最後の挿入 ID を取得（`$wpdb->insert_id`）。`executeStatement()` で実行した `INSERT` の ID は `getConnection()->lastInsertId()` で取得 |
| `lastError(): string` | 最後のエラーメッセージを取得（`$wpdb->last_error`） |
| `wpdb(): \wpdb` | エスケープハッチ（`$wpdb` インスタンスを直接取得） |
| `getConnection(): Connection` | 内部の `Connection` を取得（`transactional()` など） |

### コアテーブル名プロパティ

WordPress コアテーブルのフルネーム（プレフィックス付き）をプロパティで提供します。`$wpdb->posts` 等と同等です。

#### ブログ固有テーブル（マルチサイト対応）

以下のプロパティは `__get()` マジックメソッドで実装されており、アクセスのたびに `$wpdb` から最新値を読み取ります。マルチサイト環境で `switch_to_blog()` を呼んだ後も、正しいブログのテーブル名を返します。

| プロパティ | `$wpdb` プロパティ | 値の例 |
|-----------|-------------------|--------|
| `$db->posts` | `$wpdb->posts` | `wp_posts` |
| `$db->postmeta` | `$wpdb->postmeta` | `wp_postmeta` |
| `$db->comments` | `$wpdb->comments` | `wp_comments` |
| `$db->commentmeta` | `$wpdb->commentmeta` | `wp_commentmeta` |
| `$db->options` | `$wpdb->options` | `wp_options` |
| `$db->terms` | `$wpdb->terms` | `wp_terms` |
| `$db->termmeta` | `$wpdb->termmeta` | `wp_termmeta` |
| `$db->termTaxonomy` | `$wpdb->term_taxonomy` | `wp_term_taxonomy` |
| `$db->termRelationships` | `$wpdb->term_relationships` | `wp_term_relationships` |

#### グローバルテーブル

以下のプロパティは `readonly` で、`switch_to_blog()` の影響を受けません（WordPress の仕様と同じ）。

| プロパティ | `$wpdb` プロパティ | 値の例 |
|-----------|-------------------|--------|
| `$db->users` | `$wpdb->users` | `wp_users` |
| `$db->usermeta` | `$wpdb->usermeta` | `wp_usermeta` |

#### マルチサイトでの使用例

```php
// サイト 2 の投稿を取得
switch_to_blog(2);

// $db->posts は自動的に wp_2_posts を返す
$posts = $db->fetchAllAssociative(
    "SELECT * FROM {$db->posts} WHERE post_status = %s",
    ['publish'],
);

restore_current_blog();
// $db->posts は wp_posts に戻る
```

### エンジン識別子

`$db->engine` プロパティで現在のエンジンを文字列で取得できます。各 Platform が独自のエンジン名を定義します。

| エンジン | 値 | Platform | ドライバ |
|---------|---|----------|---------|
| MySQL | `'mysql'` | MySQLPlatform | MySQLDriver, MySQLDataApiDriver |
| MariaDB | `'mariadb'` | MariadbPlatform | MySQLDriver（自動検出） |
| SQLite | `'sqlite'` | SqlitePlatform | SqliteDriver |
| PostgreSQL | `'pgsql'` | PostgreSQLPlatform | PostgreSQLDriver, PostgreSQLDataApiDriver |
| Aurora DSQL | `'dsql'` | DSQLPlatform | AuroraDSQLDriver |

### 使用例

```php
use WPPack\Component\Database\DatabaseManager;
use WPPack\Component\Database\Exception\QueryException;

class AnalyticsRepository
{
    public function __construct(
        private readonly DatabaseManager $db,
    ) {}

    public function findActive(): array
    {
        return $this->db->fetchAllAssociative(
            "SELECT * FROM {$this->db->prefix()}analytics WHERE status = %s ORDER BY created_at DESC",
            ['active'],
        );
    }

    public function findById(int $id): ?array
    {
        return $this->db->fetchAssociative(
            "SELECT * FROM {$this->db->prefix()}analytics WHERE id = %d",
            [$id],
        );
    }

    public function countByStatus(string $status): int
    {
        return (int) $this->db->fetchOne(
            "SELECT COUNT(*) FROM {$this->db->prefix()}analytics WHERE status = %s",
            [$status],
        );
    }

    public function create(string $url, string $status): void
    {
        $this->db->insert('analytics', [
            'url' => $url,
            'status' => $status,
            'created_at' => current_time('mysql'),
        ]);
    }

    public function updateStatus(int $id, string $status): void
    {
        $this->db->update(
            'analytics',
            ['status' => $status, 'updated_at' => current_time('mysql')],
            ['id' => $id],
        );
    }

    public function remove(int $id): void
    {
        $this->db->delete('analytics', ['id' => $id]);
    }
}
```

## 例外ハンドリング

すべてのクエリ実行メソッドは、データベースでの失敗時に `QueryException` をスローします。例外にはクエリ文字列と DB エラーメッセージが含まれます。

```php
use WPPack\Component\Database\Exception\QueryException;
use WPPack\Component\Database\Exception\ExceptionInterface;

try {
    $db->fetchAllAssociative('SELECT * FROM non_existent_table');
} catch (QueryException $e) {
    echo $e->query;    // 実行しようとしたクエリ
    echo $e->dbError;  // DB のエラーメッセージ
    echo $e->getMessage(); // "Database query failed: {dbError} [Query: {query}]"（クエリは先頭 200 文字まで）
}

// コンポーネント全体の例外をキャッチ
try {
    $db->insert('table', ['col' => 'value']);
} catch (ExceptionInterface $e) {
    // Database コンポーネントのすべての例外をキャッチ
}
```

### 例外階層

`ExceptionInterface` を実装する以下の例外型を提供します。用途に応じて retry / surface を判定できます。

| 例外型 | 発生元 | retry 推奨度 |
|--------|--------|--------------|
| `QueryException` | `DatabaseManager` / `Connection` のクエリ失敗 | データエラー依存 |
| `TranslationException` | Translator が MySQL→他エンジン変換できず | 不可 (固定形式) |
| `ParserFailureException` (TranslationException) | phpmyadmin/sql-parser が構文解析失敗 | 不可 |
| `UnsupportedFeatureException` (TranslationException) | 意味的に変換不能 (FULLTEXT / 空間関数等) | 不可 — 別 feature の利用を促す |
| `DriverException` | Driver 層でのクエリ / 接続失敗 (`driverErrno` を保持) | ケースによる |
| `DriverThrottledException` (DriverException) | RDS Data API の 429 / ThrottlingException | backoff で retry 可 |
| `DriverTimeoutException` (DriverException) | RDS Data API の 504 / タイムアウト | 冪等クエリなら retry 可 |
| `CredentialsExpiredException` (DriverException) | RDS Data API の IAM token 期限切れ / secret ローテーション | 認証 refresh 後 retry |
| `ConnectionException` (DriverException) | 接続確立失敗、DSN の不足 | 通常リトライ不可 (設定ミス) |
| `UnsupportedSchemeException` | `Driver::fromDsn()` が DSN のスキームに対応していない、または Bridge パッケージか PHP 拡張がない | 不可 (設定ミス) |

`Connection` は Driver の例外を `QueryException` に包みます。元の例外は `getPrevious()` で取り出します。`TranslationException` は包まずにそのままスローします。`insert()` / `update()` / `delete()` は `$wpdb` を通るため、元の例外は付きません。

```php
use WPPack\Component\Database\Exception\CredentialsExpiredException;
use WPPack\Component\Database\Exception\DriverException;
use WPPack\Component\Database\Exception\DriverThrottledException;
use WPPack\Component\Database\Exception\QueryException;

$sql = "INSERT INTO {$db->prefix()}orders (total) VALUES (%d)";

try {
    $db->executeStatement($sql, [100]);
} catch (QueryException $e) {
    $cause = $e->getPrevious();

    if ($cause instanceof DriverThrottledException) {
        // RDS Data API rate limit — exponential backoff して retry
        sleep(1);
        $db->executeStatement($sql, [100]);
    } elseif ($cause instanceof CredentialsExpiredException) {
        // 認証情報を更新してから retry
        $tokenRefresher->refresh();
        $db->executeStatement($sql, [100]);
    } else {
        // その他の driver 失敗
        $this->logger->error($e->getMessage(), [
            'errno' => $cause instanceof DriverException ? $cause->driverErrno : null,
        ]);
    }
}
```

## TableInterface と #[Table] によるスキーマ定義

`#[Table]` アトリビュートと `TableInterface` でカスタムテーブルのスキーマを宣言的に定義します。テーブルの作成・更新には WordPress の `dbDelta()` 関数が使用されます。

```php
use WPPack\Component\Database\Attribute\Table;
use WPPack\Component\Database\DatabaseManager;
use WPPack\Component\Database\TableInterface;

#[Table('analytics')]
class AnalyticsTable implements TableInterface
{
    public function schema(DatabaseManager $db): string
    {
        $tableName = $db->prefix() . 'analytics';
        $charsetCollate = $db->charsetCollate();

        return "CREATE TABLE {$tableName} (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            url varchar(255) NOT NULL,
            view_count bigint(20) DEFAULT 0,
            status varchar(20) DEFAULT 'active',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY status (status),
            KEY created_at (created_at)
        ) {$charsetCollate};";
    }
}
```

`SchemaManager` が `schema(DatabaseManager)` を呼び出すため、`global $wpdb` は不要です。`#[Table]` の名前は目印で、`SchemaManager` は読みません。作られるテーブルの名前は `schema()` が返す SQL で決まります。

## SchemaManager

`SchemaManager` は `TableInterface` を実装したテーブル定義を一括管理し、`dbDelta()` によるスキーマの作成・更新を実行します。

```php
use WPPack\Component\Database\DatabaseManager;
use WPPack\Component\Database\SchemaManager;

$db = new DatabaseManager();
$analyticsTable = new AnalyticsTable();

// テーブル定義を渡す（自動では収集されない）
$schemaManager = new SchemaManager($db, [$analyticsTable]);

// 全テーブルのスキーマを更新
$results = $schemaManager->updateSchema();

// 単一テーブルを更新
$results = $schemaManager->updateTable($analyticsTable);

// デバッグ用: 全スキーマ SQL を取得
$schemas = $schemaManager->getSchemas();
```

### メソッド

| メソッド | 説明 |
|---------|------|
| `updateSchema(): array` | 全登録テーブルに `dbDelta()` を実行 |
| `updateTable(TableInterface $table): array` | 単一テーブルに `dbDelta()` を実行 |
| `getSchemas(): list<string>` | 全テーブルの SQL を取得（デバッグ用） |

## Named Hook アトリビュート

→ [Hook コンポーネントのドキュメント](../hook/database.md) を参照してください。

## Driver / Platform / Connection 抽象化

Database コンポーネントは Cache コンポーネントと同じ抽象化パターン（Driver / Platform / Factory / Bridge）を提供します。MySQL 以外のデータベースエンジン（SQLite、PostgreSQL、RDS Data API、Aurora DSQL）に対応しています。

### アーキテクチャ

```
DatabaseManager（WordPress $wpdb ラッパー、後方互換）
    │
Connection（DBAL スタイル API）
    │
DriverInterface（SPI）
    ├── MySQLDriver（コア）
    ├── SqliteDriver（Bridge/Sqlite）
    ├── PostgreSQLDriver（Bridge/PostgreSQL）
    ├── MySQLDataApiDriver（Bridge/MySQLDataApi）
    ├── PostgreSQLDataApiDriver（Bridge/PostgreSQLDataApi）
    └── AuroraDSQLDriver（Bridge/AuroraDSQL）← PostgreSQLDriver 継承
```

### Connection

`Connection` は `DriverInterface` を介して、エンジンに依存しない統一 API を提供します。`?` プレースホルダによるネイティブ prepared statement でクエリを実行します。

#### Connection を直接使用

```php
use WPPack\Component\Database\Connection;
use WPPack\Component\Database\Driver\Driver;

$driver = Driver::fromDsn('mysql://user:pass@localhost:3306/mydb');
$connection = new Connection($driver);

// ? プレースホルダ → 各エンジンのネイティブ prepared statement で実行
$rows = $connection->fetchAllAssociative('SELECT * FROM posts WHERE status = ?', ['publish']);
$connection->transactional(function (Connection $conn) {
    $conn->executeStatement('INSERT INTO logs (message) VALUES (?)', ['Hello']);
});
```

`Connection` は `fetch*()` / `executeQuery()` / `executeStatement()` のほか、`prepare()`（繰り返し実行する `Statement` を返す。SQL は変換されず、プレースホルダは `?` だけ）、`lastInsertId()`、`beginTransaction()` / `commit()` / `rollBack()` / `inTransaction()`、`transactional()`、`quoteIdentifier()`、`getDriver()`、`getPlatform()` を持ちます。

コンストラクタは `new Connection($driver, $logger, $queryLogger, $translator)` です。2 番目以降は省略できます。`$translator` を渡さないと、SQL は変換されずにそのままエンジンに届きます。MySQL の書き方で SQLite や PostgreSQL を使うには `$driver->getQueryTranslator()` を渡します。`$logger`（PSR-3）には、バインドした値もそのまま記録されます。

Aurora DSQL では、他のトランザクションと競合すると `transactional()` がコールバックを再実行します。メール送信など、データベース以外の処理はコールバックの外で行ってください。

すでにトランザクションの中で `transactional()` を呼ぶと、コールバックはそのトランザクションの一部として実行され、`BEGIN` / `COMMIT` / `ROLLBACK` は送られません。確定・取り消しは、外側のトランザクションを始めた呼び出し側が行います（入れ子の `BEGIN` は、MySQL では外側を暗黙にコミットし、Data API では外側のトランザクションを置き去りにするため）。

`$wpdb->query('START TRANSACTION')` のように SQL で始めたトランザクションを `inTransaction()` が開いているものとして扱うかは、ドライバによります。

| ドライバ | SQL で始めたトランザクションの検出 |
|---|---|
| PostgreSQL / Aurora DSQL | サーバーの状態（`pg_transaction_status()`）を読む |
| SQLite | `BEGIN` / `COMMIT` / `ROLLBACK` の文を追う |
| MySQL | 追わない。`beginTransaction()` で始めたものだけを数える（mysqli はサーバーの状態を返さないため） |
| Data API（MySQL / PostgreSQL） | 呼び出しごとに別のセッションで動くため、単独の文として実行された SQL の `START TRANSACTION` / `BEGIN`・`COMMIT`・`ROLLBACK` をトランザクション API に置き換える |

#### DatabaseManager と統合

コンストラクタの引数を省略すると、`DatabaseManager` は `$wpdb` から Connection を作ります。

- `WPPackWpdb`（db.php ドロップイン）なら、その writer Driver を再利用します。reader は使いません。
- 素の `wpdb` なら、既存の `mysqli` 接続をラップします。接続がなければ `DB_*` 定数から MySQLDriver を作ります。

どちらの場合もドライバのクエリトランスレーターを Connection に渡すため、`$db->executeStatement('CREATE TABLE ... AUTO_INCREMENT')` のような MySQL 方言のクエリや DDL も、SQLite / PostgreSQL / Aurora DSQL で正しく変換されて実行されます。

```php
use WPPack\Component\Database\DatabaseManager;

$db = new DatabaseManager();

// WordPress スタイル — 内部で %s → ? に変換してネイティブ prepared statement で実行
$db->fetchAllAssociative(
    "SELECT * FROM {$db->posts} WHERE post_status = %s",
    ['publish'],
);

// DBAL スタイル — そのまま ? で実行
$db->fetchAllAssociative(
    "SELECT * FROM {$db->posts} WHERE post_status = ?",
    ['publish'],
);
```

別のデータベースにつなぐときは、Connection をコンストラクタに渡します。

```php
use WPPack\Component\Database\Connection;
use WPPack\Component\Database\DatabaseManager;
use WPPack\Component\Database\Driver\Driver;

$driver = Driver::fromDsn('mysql://user:pass@localhost:3306/mydb');
$db = new DatabaseManager(new Connection($driver, translator: $driver->getQueryTranslator()));
```

渡した Connection を使うのは、クエリ実行・フェッチ・トランザクション・`quoteIdentifier()` と `$engine` です。`insert()` / `update()` / `delete()`、`prepare()`、`lastInsertId()`、テーブル名とプレフィックスは、その場合も `$wpdb` を使います。

### DSN フォーマット

`Driver::fromDsn()` で DSN 文字列からドライバを自動生成します。ユーザー名とパスワードに記号が含まれるときは URL エンコードします。

| スキーム | ドライバ | 例 |
|---------|--------|-----|
| `mysql://`（`mysqli://`） | MySQLDriver | `mysql://user:pass@host:3306/dbname` |
| `mariadb://` | MySQLDriver | `mariadb://user:pass@host:3306/dbname` |
| `sqlite://`（`sqlite3://`） | SqliteDriver | `sqlite:///path/to/db.sqlite` |
| `pgsql://`（`postgresql://`、`postgres://`） | PostgreSQLDriver | `pgsql://user:pass@host:5432/dbname` |
| `mysql+dataapi://` | MySQLDataApiDriver | `mysql+dataapi://cluster-arn/dbname?secret_arn=...` |
| `pgsql+dataapi://` | PostgreSQLDataApiDriver | `pgsql+dataapi://cluster-arn/dbname?secret_arn=...` |
| `dsql://` | AuroraDSQLDriver | `dsql://admin@id.dsql.us-east-1.on.aws/postgres?occMaxRetries=3` |

`mysql://` では `?charset=`（デフォルト `utf8mb4`）と `?socket=` も指定できます。

`wpdb://default` は db.php ドロップインだけが使う指定で、WordPress デフォルトの `$wpdb` をそのまま使います（[オプトアウト](#オプトアウト)）。`Driver::fromDsn()` に渡すと `UnsupportedSchemeException` になります。

### Platform

エンジン名（`getEngine()`）と識別子のクォート（`quoteIdentifier()`）を抽象化します。そのほかの SQL 方言の差異は QueryTranslator が変換します。

| Platform | エンジン | 識別子クォート |
|---------|--------|------------|
| `MySQLPlatform` | MySQL | `` ` `` |
| `MariadbPlatform` | MariaDB | `` ` `` |
| `SqlitePlatform` | SQLite | `"` |
| `PostgreSQLPlatform` | PostgreSQL | `"` |
| `DSQLPlatform` | Aurora DSQL | `"` |

### QueryTranslator

WordPress は MySQL SQL を生成するため、非 MySQL エンジンではクエリ変換が必要です。各ドライバが `getQueryTranslator()` で適切なトランスレーターを返します。

トランスレーターは `phpmyadmin/sql-parser` による AST パースを使用し、MySQL SQL を完全に解析してターゲットエンジンの SQL に変換します。変換手法の設計判断と全変換リストの詳細は [Query Translation Architecture](./query-translation.md) を参照してください。

| ドライバ | Translator | 動作 |
|---------|-----------|------|
| MySQLDriver | NullQueryTranslator | パススルー |
| SqliteDriver | SqliteQueryTranslator | MySQL → SQLite 変換（AST ベース） |
| PostgreSQLDriver | PostgreSQLQueryTranslator | MySQL → PostgreSQL 変換（AST ベース） |
| MySQLDataApiDriver | NullQueryTranslator | パススルー（Aurora MySQL 互換） |
| PostgreSQLDataApiDriver | PostgreSQLQueryTranslator | MySQL → PostgreSQL 変換（AST ベース） |
| AuroraDSQLDriver | AuroraDSQLQueryTranslator | スキーマ操作は DSQL 専用の変換、それ以外は PostgreSQL 変換 |

#### 対応する変換

**対応する変換:**

- **日付 / 時刻関数:** `NOW`, `CURDATE`, `CURTIME`, `UNIX_TIMESTAMP`, `UTC_TIMESTAMP`, `UTC_DATE`, `UTC_TIME`, `DATE_ADD`, `DATE_SUB`, `DATE_FORMAT`, `STR_TO_DATE`, `FROM_UNIXTIME`, `DATEDIFF`, `MONTH`, `YEAR`, `DAY`, `DAYOFMONTH`, `DAYOFWEEK`, `DAYOFYEAR`, `WEEK`, `WEEKDAY`, `HOUR`, `MINUTE`, `SECOND`, `QUARTER`, `DAYNAME`, `MONTHNAME`, `LAST_DAY`, `MAKEDATE`, `PERIOD_ADD`, `PERIOD_DIFF`, `TIME_TO_SEC`, `SEC_TO_TIME`
- **文字列関数:** `CONCAT`, `CONCAT_WS`, `LEFT`, `RIGHT`, `SUBSTRING` / `SUBSTR` / `MID`, `CHAR_LENGTH` / `CHARACTER_LENGTH`, `LCASE` / `UCASE`, `LOCATE`, `FIELD`, `SUBSTRING_INDEX`, `FIND_IN_SET`, `SPACE`, `LPAD`, `RPAD`, `CONVERT` (両形式 — `(x, type)` cast + `(x USING charset)` 文字セット変換)
- **制御フロー / 数値:** `IF`, `IFNULL`, `ISNULL`, `RAND`, `LOG`, `GREATEST`, `LEAST`
- **バイナリ / エンコード:** `UNHEX`, `TO_BASE64`, `FROM_BASE64`, `INET_ATON`, `INET_NTOA`
- **ロック:** `GET_LOCK`, `RELEASE_LOCK`, `IS_FREE_LOCK`, `IS_USED_LOCK` (Aurora DSQL では使えない)
- **JSON:** `JSON_EXTRACT` (PostgreSQL の `col::jsonb #> '{path}'` 形式へ変換、SQLite は json1 をそのまま経由)
- **集計:** `GROUP_CONCAT` (DISTINCT / ORDER BY / SEPARATOR の空白保全込み)
- **文:** `INSERT IGNORE`, `REPLACE INTO`, `ON DUPLICATE KEY UPDATE` + `VALUES(col)` 参照, `LIMIT`, `FOR UPDATE`, `TRUNCATE`, `UPDATE` / `DELETE ... JOIN` (LEFT/INNER/USING + ネスト AND/OR 保全)
- **DDL:** `CREATE TABLE` 型変換, `AUTO_INCREMENT`, ENGINE/CHARSET 除去, `KEY` → `CREATE INDEX` 分離, `ALTER TABLE` (CHANGE/MODIFY/ADD COLUMN/RENAME)
- **SHOW:** TABLES, COLUMNS, CREATE TABLE, INDEX, VARIABLES, DATABASES, DESCRIBE
- **互換性:** 文字列リテラルと `LIKE` のエスケープ, 数値と条件の相互変換 (PostgreSQL), `GROUP BY` にないカラム (PostgreSQL), 識別子ケース正規化 (PostgreSQL), ゼロ日付変換

**明示的に翻訳を拒絶する機能** (`UnsupportedFeatureException` を throw):

- `FULLTEXT MATCH (col) AGAINST (…)` — SQLite は FTS5 仮想テーブル、PostgreSQL は `tsvector` 列が必要で schema-level の事前準備を要する
- SQLite の `ST_*` / `GeomFromText` / `GeomFromWKB` / `AsText` / `AsBinary` 等の空間関数 — SpatiaLite 拡張が必要。PostgreSQL では PostGIS があるものとしてそのまま渡す
- Aurora DSQL の一時テーブル、`GET_LOCK()` など（[一覧](./query-translation.md#aurora-dsql-固有の変換)）

構文を解析できない文は、そのまま通しません。production で "結果 0 件" や "無音の syntax error" 系の障害を避けるため、変換不可能な入力は `TranslationException` (subtype: `UnsupportedFeatureException` / `ParserFailureException`) で明示的に失敗させます。

全変換リストと設計判断の詳細は [Query Translation Architecture](./query-translation.md) を参照。既存プラグインとの比較は [プラグイン比較](./plugin-comparison.md) を参照。

#### エンジン固有の注意点

**SQLite:**
- `CHANGE COLUMN`（リネーム）→ `ALTER TABLE RENAME COLUMN`（SQLite 3.25.0+）。同名の型変更は、記録してある MySQL の型だけを書き換える（動的型付けのため列は変えない）
- `DROP COLUMN` → パススルー（SQLite 3.35.0+ でネイティブ対応）
- `PRAGMA` 文 → パススルー
- `REGEXP`, `CONCAT_WS`, `DATE_FORMAT`, `DATEDIFF`, `WEEK`, `LOCATE` など、SQLite に相当する関数がないものは PHP ユーザー定義関数として自動登録（[一覧](./sqlite-database.md#user-defined-functions)）
- CREATE TABLE は AST `CreateDefinition[]` から直接構築。`PRIMARY KEY` + `AUTOINCREMENT` は自動マージ
- インライン `KEY name (col)` は `CREATE INDEX` 文に自動分離（SQLite は CREATE TABLE 内の KEY をサポートしない）
- `LIKE` 句に `ESCAPE` を自動付与（MySQL のデフォルトエスケープ動作と互換）
- 文字列の列（`CHAR`・`VARCHAR`・`TEXT` 系・`ENUM`・`SET`）は `COLLATE NOCASE` で作る。WordPress のテーブルの `_ci` 照合順序と同じく、`=`・ユニークキー・並び順が大文字と小文字を区別しない。`BINARY` や `_bin` 照合順序の列は区別する。クエリの `= BINARY 'x'` と `COLLATE *_bin`・`*_cs` は `COLLATE BINARY`、`COLLATE *_ci` は `COLLATE NOCASE` になる。NOCASE が同一視するのは ASCII の英字だけで、すでにあるテーブルは作り直すまで変わらない

**PostgreSQL:**
- `AUTO_INCREMENT` → `GENERATED BY DEFAULT AS IDENTITY`
- `DATE_FORMAT()` のフォーマット文字列は MySQL → PostgreSQL マップで変換（`%Y→YYYY`, `%m→MM` 等）
- 大文字を含むクォートなし識別子にはダブルクォートを付ける。PostgreSQL はクォートなし識別子を小文字に正規化するため、そのままでは WordPress の `WHERE ID = ?` が `"ID"` カラムに一致しない
- DDL の `DEFAULT '0000-00-00 00:00:00'` は `'0001-01-01 00:00:00'` に変換（PostgreSQL TIMESTAMP で無効なため）
- インライン `KEY name (col)` は `CREATE INDEX` 文に自動分離
- `LIKE` → `::text ILIKE`（大文字小文字区別なし）
- `=`、並び順、ユニークキーは大文字と小文字を区別する。ほかの違いは [変換できないもの](./query-translation.md#変換できないもの) を参照
- `TRUNCATE TABLE` はネイティブ対応
- CREATE TABLE は AST から直接構築。`VARCHAR(N)`, `DECIMAL(N,M)` のパラメータは保持
- `SHOW TABLES` は `public` ではなく `current_schema()`、つまり `search_path` の先頭のスキーマを一覧する（マルチテナント環境で tenant スキーマに切り替えた場合もそのスキーマが見える）。`SHOW COLUMNS` などテーブルを指定するものは、クエリと同じく `search_path` 全体からテーブルを探す

**PostgreSQL — スキーマ / search_path:**

`PostgreSQLDriver` は接続直後に `SET search_path TO ...` を発行するオプションを提供する。マルチテナントや blog 毎にスキーマを分離したい場合に使用する。

| 指定方法 | 例 |
|---------|-----|
| DSN `search_path`（順序付きリスト） | `pgsql://.../mydb?search_path=tenant_42,public` |
| DSN `schema`（単一スキーマのエイリアス） | `pgsql://.../mydb?schema=tenant_42` |
| コンストラクタ引数 | `new PostgreSQLDriver(..., searchPath: ['tenant_42', 'public'])` |

- 各スキーマ名はダブルクォートで囲まれる（大文字・予約語・非 ASCII 文字も扱える）
- NUL / 改行 / CR を含むスキーマ名は `ConnectionException` を即座に throw（libpq の C-string 切り詰めを防ぐ）
- `searchPath = null`（未指定）時はサーバー側のデフォルト `"$user", public` がそのまま使われる
- `gone-away` 検出後の再接続でも自動的に再適用されるため、`wait_timeout` 経由の透過再接続で search_path が失われることはない
- Aurora DSQL も `PostgreSQLDriver` を継承しているため同じ DSN オプションで有効。再接続のたびに適用し直す
- **Aurora PostgreSQL Data API は未対応**：HTTP ステートレスで接続スコープを持たないため `SET search_path` が次リクエストに残らない。回避策は、トランザクションの中で `SET LOCAL search_path TO ...` をドライバに直接発行すること（[例](./postgresql-data-api-database.md#search_path-の注意)）

**Aurora DSQL:**
- PostgreSQL 互換エンジン。スキーマ操作は DSQL 専用に変換し（[一覧](./query-translation.md#aurora-dsql-固有の変換)）、それ以外は PostgreSQLQueryTranslator を使う
- **IAM トークン認証:** `async-aws/core` の SigV4 presign で自動生成。`admin` ユーザーは `DbConnectAdmin`、それ以外は `DbConnect` アクション
- **トークン有効期間:** デフォルト 900 秒（15分）。検査は接続時のみ。DSQL が 60 分でセッションを切る前に、55 分で再接続する（WP-CLI 等の長時間プロセス対応）
- **SSL verify-full:** 必須。`AuroraDSQLDriver` が接続文字列で強制し、OS のルート証明書で検証する（libpq 16+）
- **OCC リトライ:** 楽観的同時実行制御。SQLSTATE `40001` / `OC000` / `OC001` で指数バックオフ + decorrelated jitter（初期 100ms, 2 倍, 上限 5s、jitter は `random_int(waitMs/2, waitMs)`）。`occMaxRetries` で設定（デフォルト 3）
- **search_path / schema:** `PostgreSQLDriver` から継承し、DSN の `?search_path=tenant_42,public` または `?schema=myschema` を指定すると再接続でも自動的に再適用される
- **DSN パラメータ:** `dsql://admin@cluster.dsql.us-east-1.on.aws/postgres?occMaxRetries=5&tokenDurationSecs=600&region=us-east-1&search_path=tenant_42,public`

### Bridge パッケージ

エンジン固有の実装は Bridge パッケージとして分離されています。必要なものだけインストールします。

| パッケージ | 説明 | 依存 |
|----------|------|------|
| `wppack/sqlite-database` | SQLite ドライバ | ext-pdo_sqlite |
| `wppack/postgresql-database` | PostgreSQL ドライバ | ext-pgsql |
| `wppack/mysql-data-api-database` | Aurora MySQL Data API ドライバ | async-aws/rds-data-service |
| `wppack/postgresql-data-api-database` | Aurora PostgreSQL Data API ドライバ | wppack/postgresql-database, async-aws/rds-data-service |
| `wppack/aurora-dsql-database` | Aurora DSQL ドライバ | wppack/postgresql-database, ext-pgsql（IAM トークンの自動生成には async-aws/core も必要） |

### db.php ドロップイン

パッケージの `drop-in/db.php` を `wp-content/db.php` にシンボリックリンクまたはコピーすることで、WordPress のデータベースレイヤーを `WPPackWpdb` に完全に置き換えます。すべてのエンジン（MySQL/MariaDB 含む）で真の prepared statement が有効になります。

ドロップインは `ABSPATH`、その親、さらにその親の `vendor/autoload.php` の順に Composer のオートローダーを探します。見つからないときや、DSN からドライバを作れないときは、`E_USER_WARNING` を出して WordPress 標準の `$wpdb` に任せます。

データベースに接続できないときは、WordPress のエラー画面（`wp-content/db-error.php` があればそれ）が表示されます。原因は PHP のエラーログに記録されます。

**`DATABASE_DSN` を定義するだけで、WordPress は対応する任意の DB エンジンで動作します。** `DB_HOST` / `DB_USER` / `DB_PASSWORD` / `DB_NAME` 等の `DB_*` 定数は不要です。

```php
// wp-config.php — DATABASE_DSN のみで WordPress が動作
define('DATABASE_DSN', 'mysql://user:pass@host:3306/mydb?charset=utf8mb4&collate=utf8mb4_general_ci');
```

#### 対応エンジンと DSN 例

| エンジン | DSN 例 | 必要パッケージ |
|---------|--------|---------------|
| MySQL / MariaDB | `mysql://user:pass@host:3306/mydb` | （コア） |
| SQLite | `sqlite:///path/to/database.db` | wppack/sqlite-database |
| SQLite（インメモリ） | `sqlite:///:memory:` | wppack/sqlite-database |
| PostgreSQL | `pgsql://user:pass@host:5432/mydb` | wppack/postgresql-database |
| Aurora DSQL | `dsql://admin@cluster-endpoint/postgres` | wppack/aurora-dsql-database |
| Aurora MySQL Data API | `mysql+dataapi://cluster-arn/mydb?secret_arn=...&region=...` | wppack/mysql-data-api-database |
| Aurora PostgreSQL Data API | `pgsql+dataapi://cluster-arn/mydb?secret_arn=...&region=...` | wppack/postgresql-data-api-database |

#### DB_* 定数からの自動構築（フォールバック）

`DATABASE_DSN` が未定義の場合、WordPress 標準の `DB_HOST` / `DB_USER` / `DB_PASSWORD` / `DB_NAME` 定数から MySQL DSN を自動構築します（`DB_HOST` のポート、ソケット、IPv6 アドレスにも対応）。つまり、既存の `wp-config.php` はそのまま使えます。

#### charset / collate 設定

charset と collate は以下の優先順位で解決されます:

1. **DSN パラメータ**（最優先）: `?charset=utf8mb4&collate=utf8mb4_general_ci`
2. **DB_CHARSET / DB_COLLATE 定数**（フォールバック）
3. **デフォルト値**: charset=`utf8mb4`, collate=`''`（空文字）

collate が空文字の場合、WordPress の `get_charset_collate()` は COLLATE 句を出力しません。

```php
// DSN で charset/collate を指定（推奨）
define('DATABASE_DSN', 'mysql://user:pass@host:3306/mydb?charset=utf8mb4&collate=utf8mb4_general_ci');

// または DB_* 定数で指定（フォールバック）
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', 'utf8mb4_general_ci');
```

これは `$wpdb->charset` / `$wpdb->collate`（`CREATE TABLE` に付く文字セットと照合順序）の値です。接続の文字コードは次の表のとおりで、`DATABASE_DSN` を定義した MySQL の接続では `DB_CHARSET` を見ません。

> **日本語環境の注意:** `utf8mb4_unicode_ci` / `utf8mb4_unicode_520_ci` は濁音・半濁音を同一視します（「ぱぱ」=「はは」）。日本語環境では `utf8mb4_general_ci` を推奨します。

文字コードは各ドライバの接続 API で設定されます（SQL の `SET NAMES` には依存しません）。

| エンジン | 方式 | 設定値 |
|---------|------|--------|
| MySQL | `mysqli::set_charset()` | DSN `?charset=` → `utf8mb4`。`DB_*` 定数から DSN を作ったときは `DB_CHARSET` → `utf8mb4` |
| PostgreSQL | `pg_connect()` の `client_encoding` | `UTF8`（固定） |
| SQLite | 内部 UTF-8 | 設定不要 |
| RDS Data API | Aurora インスタンス設定 | サーバー側で制御 |

WordPress の `$wpdb->set_charset()` は no-op です。ドライバが接続時に文字コードを設定済みのため、SQL レベルでの再設定は不要です。

#### 読み書き分離（Reader/Writer Split）

```php
define('DATABASE_DSN', 'mysql://user:pass@primary:3306/mydb');
define('DATABASE_READER_DSN', 'mysql://user:pass@replica:3306/mydb');
```

Reader DSN が定義されている場合、SELECT/SHOW/DESCRIBE/EXPLAIN は reader ドライバで、INSERT/UPDATE/DELETE/CREATE 等は writer ドライバで実行されます。書き込んだ後の SELECT については [Reader/Writer 分離](#readerwriter-分離)を参照してください。

#### オプトアウト

`wpdb://default` を指定すると db.php ドロップインは何もせず、WordPress 標準の `$wpdb`（mysqli 直接接続）がそのまま使用されます。WPPack のドライバ抽象化やクエリ変換は適用されません。`define('DATABASE_DRIVER_ENABLED', false)` でも同じです。

## Production 運用

### 観測性 (Observability)

#### PSR-3 Logger

`WPPackWpdb` に `LoggerInterface` を注入すると、クエリ実行の成功/失敗/遅延をログに記録します。

```php
use WPPack\Component\Database\WPPackWpdb;

$wpdb = new WPPackWpdb(
    writer: $driver,
    translator: $driver->getQueryTranslator(),
    dbname: 'mydb',
    logger: $psrLogger,
);
```

db.php ドロップインが作った `$wpdb` には、後から `$wpdb->setLogger($psrLogger)` で渡せます。

| レベル | 発火条件 | デフォルト context |
|--------|----------|--------------------|
| `debug` | 全クエリ成功時 | `sql`, `params` (型概要), `time_ms`, `driver` |
| `warning` | スロークエリ閾値超え | `debug` の内容 + `slow_threshold_ms` |
| `warning` | トランザクション中の `BEGIN` | `sql`, `previous_depth` |
| `error` | クエリ失敗 / 翻訳失敗 | `sql`, `params` (型概要), `error` |

`SqliteQueryTranslator` と `PostgreSQLQueryTranslator` も、コンストラクタに `logger` を渡すと、解析の警告や未知の文を `warning` で記録します。

**PII 保護**: `params` は `['#0' => 'string(21)', '#1' => 'int']` 形式の**型+長さの要約** を送り、バインドした値 (password hash / session token / email) は流出しません。`sql` には、`?` にしない値（数値や関数の引数の文字列）がそのまま残ります。

`WPPACK_DB_LOG_VALUES=1` 環境変数で生の値 + interpolated SQL を `raw_params` / `interpolated_sql` として追加出力できます (ローカル debug 用。production では設定しないでください)。

#### PSR-14 Event Dispatcher

APM 連携 (OpenTelemetry span, X-Ray subsegment, New Relic segment) 用に PSR-14 イベントを dispatch します。dispatcher はコンストラクタでだけ渡せるので、db.php ドロップインが作る `$wpdb` では使えません。`DatabaseQueryFailedEvent` は、クエリと変換の失敗で発火し、`elapsedMs` と `rowCount` の代わりに `errorMessage` を持ちます。

```php
use Psr\EventDispatcher\EventDispatcherInterface;
use WPPack\Component\Database\Event\DatabaseQueryCompletedEvent;
use WPPack\Component\Database\Event\DatabaseQueryFailedEvent;

$wpdb = new WPPackWpdb(
    writer: $driver,
    translator: $driver->getQueryTranslator(),
    dbname: 'mydb',
    eventDispatcher: $dispatcher,
);

// リスナー例 (OpenTelemetry span 作成)
$listener = function (DatabaseQueryCompletedEvent $e) use ($tracer): void {
    $span = $tracer->spanBuilder('db.query')
        ->setAttribute('db.statement', $e->sql)
        ->setAttribute('db.role', $e->driverName) // 'writer' か 'reader'
        ->startSpan();
    $span->setAttribute('db.rows_returned', $e->rowCount);
    $span->end(); // elapsedMs は span duration で代替
};
```

Payload も同じ扱いです（`paramsSummary`）。

#### スロークエリ検出

環境変数 `WPPACK_DB_SLOW_QUERY_MS` を正の数値に設定すると、その閾値以上 (単位: ms) のクエリが logger の **warning** レベルで記録されます。APM のデフォルトで拾える水準なので、production log pipeline に直接流せます。

```bash
WPPACK_DB_SLOW_QUERY_MS=500   # 500ms 以上のクエリを warning に昇格
```

未設定 / 0 / 非数値の場合はデフォルト動作 (全クエリ `debug`)。

#### SAVEQUERIES の上限

`define('SAVEQUERIES', true)` 下で `$wpdb->queries[]` に記録される件数の上限は環境変数 `WPPACK_DB_QUERIES_MAX` で調整 (デフォルト 10000、`0` で無制限)。WP-CLI 等の長寿命プロセスで OOM 化する典型的な地雷を防ぎます。

### 接続耐障害性

#### MySQL `server has gone away` 検出

`MySQLDriver` は mysqli errno `2006` (server has gone away) / `2013` (lost connection during query) を検出し、接続 handle を drop して `$this->connection = null` に戻します。次のクエリで `ensureConnected()` が自動再接続するため、WP-CLI worker が `wait_timeout` を超えても自己回復します。write の部分適用リスクを避けるため自動 retry はしません (`last_error` で返す) — caller 側で判定してください。

#### PostgreSQL gone-away 検出

`PostgreSQLDriver` は同等の仕組みで `server closed the connection`, `terminating connection due to administrator command`, `SSL SYSCALL error` といった fatal disconnect 系エラー、および `pg_connection_status !== CONNECTION_OK` を検出して handle を drop します。Aurora DSQL/RDS のフェイルオーバーや `pg_terminate_backend()` 後も透過的に再接続します。

#### Persistent Connection

WP-CLI / キューワーカー等で TCP ハンドシェイクコストが支配的な場合、両 driver の `persistent: true` コンストラクタ引数で persistent connection に opt-in できます。DSN では指定できません。

```php
use WPPack\Component\Database\Bridge\PostgreSQL\PostgreSQLDriver;
use WPPack\Component\Database\Driver\MySQLDriver;

// 'p:localhost' に自動変換
new MySQLDriver(host: 'localhost', username: 'user', password: 'pass', database: 'mydb', persistent: true);

// pg_pconnect を使用
new PostgreSQLDriver(host: 'localhost', username: 'user', password: 'pass', database: 'mydb', persistent: true);
```

デフォルトは `false` (wpdb 標準の per-request 接続)。`MySQLDriver` は接続のたびに `sql_mode` を設定し直すので、pool から取り出した handle でも同じ設定になります。

### Reader/Writer 分離

`DATABASE_READER_DSN` で reader replica を指定すると SELECT/SHOW/DESCRIBE/EXPLAIN/PRAGMA が reader driver に、書き込み系が writer に routing されます。

**Read-your-own-writes**: INSERT/UPDATE/DELETE/DDL/BEGIN/SAVEPOINT のいずれかが実行されたリクエストでは、以降の SELECT も writer 固定になります。replication lag 下で「書いた直後に読み出すと古いデータ」を防ぐため、request 終了までの sticky 状態を保持します。

`DatabaseManager` の書き込みと `beginTransaction()` も対象です。`getConnection()` やドライバで直接実行したクエリは writer に届きますが、sticky にはなりません。その直後に `$wpdb` で読むと reader に届くことがあるため、`$wpdb->stickToWriter()` を呼んでください。

長寿命 WP-CLI worker で unit of work を区切りたい場合は `$wpdb->resetReaderStickiness()` を明示呼び出しします。

### Transaction 深度トラッキング

`BEGIN` / `START TRANSACTION` で 1、開いている `SAVEPOINT` ごとに +1、`COMMIT` / `ROLLBACK` で 0 として、内部的に transaction 深度を追跡します。depth > 0 の状態でさらに `BEGIN` が実行されると MySQL は silently 外側の transaction を commit してしまう footgun があるため、logger に warning を記録します。`$wpdb->getTransactionDepth()` で現在の深度を問い合わせ可能です。数えるのは `$wpdb->query()` を通った文だけです。

### 定数と環境変数の一覧

`wp-config.php` で `define()` する定数（db.php ドロップインが読みます。環境変数は読みません）:

| 定数 | 既定値 | 用途 |
|------|--------|------|
| `DATABASE_DSN` | - | 書き込み driver の DSN。省略時は `DB_*` 定数から作成 |
| `DATABASE_READER_DSN` | - | reader driver の DSN。省略時は writer のみ |
| `DATABASE_DRIVER_ENABLED` | `true` | `false` でドロップインを無効にする |

環境変数:

| 変数 | 既定値 | 用途 |
|------|--------|------|
| `WPPACK_DB_LOG_VALUES` | `0` | `1`/`true` で生パラメータ + interpolated SQL を logger に出す (**dev 限定**) |
| `WPPACK_DB_SLOW_QUERY_MS` | - | 正数値で設定した ms 以上のクエリを warning に昇格 |
| `WPPACK_DB_QUERIES_MAX` | `10000` | SAVEQUERIES 下での `$wpdb->queries[]` 保持上限。`0` で無制限 |
| `WPPACK_TEST_DB_PORT` | `3307` | テスト用 MySQL port (CI では `3306`) |
| `WPPACK_TEST_DB_HOST` | `127.0.0.1:` + 上の port | テスト用 MySQL の `host:port`。`WPPACK_TEST_DB_PORT` より優先。`bin/test-services env` がコンテナの IP を出力 |

### Aurora DSQL 固有の運用

- **IAM トークン:** ドライバを作るときに `async-aws/core` の SigV4 presign で生成し、接続するときに期限まで 2 分を切っていれば作り直す。検査されるのは接続時だけ。
- **再接続:** DSQL は 60 分でセッションを切断するため、55 分を過ぎるとトランザクションの外で接続し直す。トランザクション中には切断しない。
- **トランザクションの上限:** 1 トランザクションで変更できるのは 3,000 行、合計 10 MiB、時間は 5 分まで。大量の更新や削除は分割する。
- **そのほかの制限:** テーブル数（1,000）、値や行のサイズ、インデックスなどの上限と、MySQL との動作の違いは [Aurora DSQL の制限事項](./aurora-dsql-database.md#制限事項)を参照。
- **OCC retry:** SQLSTATE `40001` / `OC000` / `OC001` を検出して指数バックオフ + decorrelated jitter (`random_int(waitMs/2, waitMs)`) で retry。`waitMs` は 100ms 初期 → 2倍 → 上限 5s。`occMaxRetries` (DSN パラメータ、デフォルト 3) で合計リトライ回数を制御。

### RDS Data API 固有の制約

- **レスポンスサイズ:** Data API は 1 API コール当たり ~1 MB に固定的に制限されています。ページング API は無く、大量 SELECT は SQL の `LIMIT` / keyset pagination で事前に抑える必要があります。
- **エラー分類:** AWS 側の例外 (Throttling / Timeout / ExpiredToken / InvalidSignature など) を `DriverThrottledException` / `DriverTimeoutException` / `CredentialsExpiredException` に分類して throw します（`Connection` 経由では `QueryException::getPrevious()`）。caller が safe-to-retry / auth refresh / fatal を区別できます。
- **`lastInsertId()`:** Data API の呼び出しはトランザクション外では毎回別のセッションになります。MySQLDataApiDriver は INSERT の応答にある `generatedFields` を返します。Aurora PostgreSQL の応答にはこれが無いため、トランスレータが `INSERT` に付ける `RETURNING` の値を返します。トランスレータを通さない `INSERT` では 0 になります。

### Translator キャッシュ

`CachedQueryTranslator` で任意の translator を LRU memoize できます。同じ SQL が多数流れる high-traffic 環境や WP-CLI worker で `phpmyadmin/sql-parser` の parse コストを削減します。

```php
use WPPack\Component\Database\Translator\CachedQueryTranslator;
use WPPack\Component\Database\Bridge\PostgreSQL\Translator\PostgreSQLQueryTranslator;
use WPPack\Component\Database\Connection;

$translator = new CachedQueryTranslator(
    new PostgreSQLQueryTranslator($driver),
    capacity: 256,
);
$connection = new Connection($driver, translator: $translator);
```

throw された例外もキャッシュされるため、同じ parse failure に対して何度も parser を回しません。DDL（`CREATE` / `ALTER` / `DROP` / `RENAME` / `TRUNCATE`）はキャッシュせず、通るたびにキャッシュを空にします。別のプロセスがスキーマを変えたときは `$translator->clear()` を呼びます。ドライバや db.php ドロップインは自動では使わないので、`Connection` か `WPPackWpdb` の `translator` に渡してください。

## 依存関係

### 必須
- `wppack/dsn` — DSN パーサー
- `psr/log` — ロガーのインターフェース
- `psr/event-dispatcher` — イベントディスパッチャーのインターフェース
- WordPress 7.2+

### 推奨
- **Hook コンポーネント** — Attribute ベースのフック登録
