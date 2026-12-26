# Dsn

[English](../../components/dsn.md) | 日本語

接続先を表す DSN（Data Source Name）文字列を解析するコンポーネントです。[Database](database/README.md)、[Cache](cache/README.md)、[Mailer](mailer/README.md)、[Storage](storage/README.md)、[Monitoring](monitoring/README.md) などの、DSN を使用するすべてのコンポーネントで使用されています。

## インストール

```bash
composer require wppack/dsn
```

## DSN を解析する

```php
use WPPack\Component\Dsn\Dsn;

$dsn = Dsn::fromString('mysql://user:pass@host:3306/dbname?charset=utf8mb4');

$dsn->getScheme();          // 'mysql'
$dsn->getHost();            // 'host'
$dsn->getUser();            // 'user'
$dsn->getPassword();        // 'pass'
$dsn->getPort();            // 3306
$dsn->getPath();            // '/dbname'
$dsn->getOption('charset'); // 'utf8mb4'
```

WPPack のコンポーネントを開発する場合は、`parse_url()` などを使用せず、必ずこのクラスで DSN を解析します（[コーディング規約](../../../coding-standards.md#parsing-dsn-strings)）。

## 対応する形式

| 形式 | 用途 |
|---|---|
| `scheme://[user:pass@]host[:port][/path][?query]` | 接続先のホストを指定する |
| `scheme:///path` | Unix ソケットや SQLite などのファイルを指定する |
| `scheme:?query` | クラスターなど、ホストをオプションで指定する |

ユーザー名とパスワードは、URL エンコードした値で指定できます（`user%40name:p%40ss@host`）。`@`、`?`、`%`、`+` と、ユーザー名の `:` は、必ずエンコードしてください。

1 つのオプションに複数の値を指定する場合は、`key[]=v1&key[]=v2` または `key[v1]&key[v2]` と記述します。

### 例

| 用途 | DSN |
|---|---|
| MySQL | `mysql://user:pass@host:3306/dbname` |
| PostgreSQL | `pgsql://user:pass@host:5432/dbname?search_path=tenant` |
| SQLite | `sqlite:///path/to/database.db` |
| Redis | `redis://127.0.0.1:6379?dbindex=2` |
| Redis Cluster | `redis:?host[]=node1:6379&host[]=node2:6379&redis_cluster=1` |
| APCu | `apcu://` |
| Amazon SES | `ses+https://default?region=us-east-1` |
| Amazon S3 | `s3://access:secret@bucket?region=ap-northeast-1` |

### 対応していない形式

- PDO の DSN（`mysql:host=...;dbname=...`）
- JDBC の URL（`jdbc:mysql://...`）
- HTTP の URL。`parse_url()` を使用してください

PDO と JDBC の形式では、`InvalidDsnException` がスローされます。

### 文法

```
DSN       = scheme ":" ( authority-form | query-form | path-form )

scheme    = 1*( ALPHA / DIGIT / "+" / "-" / "." )

authority-form = "//" [ userinfo "@" ] [ host ] [ ":" port ] [ path ] [ "?" query ]
query-form     = "?" query
path-form      = "//" path [ "?" query ]    ; "///path" のように "/" が 3 つ並ぶ

userinfo  = user [ ":" password ]
host      = IP-literal / reg-name           ; IPv6 は "[::1]" の形式
port      = 1*DIGIT
path      = "/" segment *( "/" segment )
query     = pair *( "&" pair )
pair      = key [ "=" value ] / array-pair
array-pair = key "[" [ index ] "]" [ "=" value ]
```

## エラーを処理する

次の場合は、`WPPack\Component\Dsn\Exception\InvalidDsnException`（`\InvalidArgumentException` を継承）がスローされます。

- `:` が含まれていない（`foo` など）
- スキームが空である（`://`、`:?query` など）
- `scheme:` の後が `//` と `?` のどちらでも始まらない（`mysql:garbage` など）

ホストやポートがない DSN でも、例外はスローされません。必要な項目が指定されているかどうかは、DSN を使用するコンポーネントが検証します。

## パスワードの保護

DSN とパスワードの引数には `#[\SensitiveParameter]` が指定されているため、スタックトレースに値は出力されません。例外のメッセージにも、DSN は含まれません。

DSN をログや画面に出力する場合は、パスワードをマスクしてください。

```php
$masked = $dsn->getScheme() . '://';
$user = $dsn->getUser();
if ($user !== null) {
    $masked .= $user;
    if ($dsn->getPassword() !== null) {
        $masked .= ':***';
    }
    $masked .= '@';
}
$masked .= $dsn->getHost();
```

## DSN を使用するコンポーネント

各コンポーネントは、DSN のスキームに対応する実装を作成します。

```php
use WPPack\Component\Cache\Adapter\Adapter;
use WPPack\Component\Database\Driver\Driver;
use WPPack\Component\Mailer\Transport\Transport;
use WPPack\Component\Storage\Adapter\Storage;

$driver = Driver::fromDsn('pgsql://user:pass@host:5432/dbname?search_path=tenant'); // PostgreSQLDriver
$cache = Adapter::fromDsn('redis://127.0.0.1:6379');
$transport = Transport::fromDsn('ses+https://default?region=us-east-1');
$storage = Storage::fromDsn('s3://bucket?region=us-east-1');
```

## リファレンス

| メソッド | 戻り値 | 説明 |
|---|---|---|
| `Dsn::fromString(string $dsn)` | `self` | DSN を解析する |
| `getScheme()` | `string` | スキーム。空文字列にはならない |
| `getHost()` | `?string` | ホスト名。IPv6 アドレスは、`[::1]` のように角括弧を含む |
| `getUser()` | `?string` | URL デコードしたユーザー名 |
| `getPassword()` | `?string` | URL デコードしたパスワード |
| `getPort()` | `?int` | ポート番号。数値でない場合は `null` を返し、その部分は `getHost()` の値に含まれる |
| `getPath()` | `?string` | 先頭の `/` を含むパス。URL デコードは行わない |
| `getOption(string $key, ?string $default = null)` | `?string` | URL デコードしたオプションの値。オプションがない場合と、複数の値を指定するオプションの場合は、`$default` を返す |
| `getArrayOption(string $key)` | `list<string>` | オプションのすべての値。値が 1 つの場合は 1 要素、オプションがない場合は空の配列を返す |
| `getOptions()` | `array<string, string\|list<string>>` | すべてのオプション |

DSN に含まれていない項目では、`null` を返します。
