# Dsn component

English | [日本語](../ja/components/dsn.md)

**Package:** `wppack/dsn`
**Namespace:** `WPPack\Component\Dsn\`
**Category:** Data

A shared component that parses Data Source Name (DSN) strings. Every component that handles DSNs, such as Database / Cache / Mailer / Storage / Monitoring, uses it as the canonical parser.

The rule in WPPack is that **DSN strings are always parsed with `WPPack\Component\Dsn\Dsn`**. Do not write your own parser with `parse_url` / `parse_str`.

## Scope

**Supported**:

- Connection strings in URI form (`scheme://[user:pass@]host[:port][/path][?query]`)
- Path forms, as for Unix sockets / SQLite (`scheme:///path`)
- Schemes without a host (`scheme:?query`, for cluster / sentinel setups and so on)
- Arrays in query parameters (`key[]=v1&key[]=v2` and `key[v1]&key[v2]`)
- URL-encoded credentials (such as `user%40name:p%40ss@host`)

**Not supported**:

- PDO-style DSNs (`mysql:host=...;dbname=...`) — a format of its own, out of scope
- HTTP URLs in general — use `parse_url`
- JDBC form (`jdbc:mysql://...`) — throws an `InvalidDsnException`

## Installation

```bash
composer require wppack/dsn
```

## Basic usage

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

When parsing fails, a `WPPack\Component\Dsn\Exception\InvalidDsnException` is thrown (it extends PHP's `InvalidArgumentException`). A DSN may hold a password, so the message does not contain the DSN.

## Grammar

```
DSN       = scheme ":" ( authority-form | query-form | path-form )

scheme    = 1*( ALPHA / DIGIT / "+" / "-" / "." )

authority-form = "//" [ userinfo "@" ] [ host ] [ ":" port ] [ path ] [ "?" query ]
query-form     = "?" query
path-form      = "//" path [ "?" query ]    ; three "/" in a row, as in "///path"

userinfo  = user [ ":" password ]       ; may be URL-encoded ("@", "?", "%", "+", and ":" in user must be)
host      = IP-literal / reg-name       ; IPv6 in the form `[::1]`
port      = 1*DIGIT
path      = "/" segment *( "/" segment )
query     = pair *( "&" pair )
pair      = key [ "=" value ] / array-pair
array-pair = key "[" [ index ] "]" [ "=" value ]
```

## Supported formats

| Use | Example |
|---|---|
| Database (MySQL) | `mysql://user:pass@host:3306/dbname` |
| Database (SQLite) | `sqlite:///path/to/database.db` |
| Database (PostgreSQL) | `pgsql://user:pass@host:5432/dbname?search_path=tenant` |
| Cache (Redis) | `redis://127.0.0.1:6379?dbindex=2` |
| Cache (Redis Cluster) | `redis:?host[]=node1:6379&host[]=node2:6379&redis_cluster=1` |
| Cache (APCu) | `apcu://` |
| Mailer (SES) | `ses+https://default?region=us-east-1` |
| Storage (S3) | `s3://access:secret@bucket?region=ap-northeast-1` |

## API reference

### `Dsn::fromString(string $dsn): self`

Parses a DSN string and returns a `Dsn` instance. Throws an `InvalidDsnException` for invalid input.

### `getScheme(): string`

The scheme (`mysql`, `redis`, `s3` and so on). Never null, and guaranteed not to be an empty string when parsing succeeds.

### `getHost(): ?string`

The host name. An IPv6 address is returned with its brackets, as in `[::1]`. `null` for the forms `scheme:?query` and `scheme:///path`.

### `getUser(): ?string`

The user name (URL-decoded). `null` when not given.

### `getPassword(): ?string`

The password (URL-decoded). `#[\SensitiveParameter]` applies to it, so it does not appear in exception stack traces.

### `getPort(): ?int`

The port number. `null` when omitted. If it is not a number it is `null` as well, and that part stays in the host name.

### `getPath(): ?string`

The path (with the leading `/`). It is not URL-decoded. `null` when omitted. Used to get Unix socket and SQLite database file paths.

### `getOption(string $key, ?string $default = null): ?string`

The value of a query parameter (a single value, URL-decoded). Returns `$default` for a key given as an array.

### `getArrayOption(string $key): list<string>`

All elements of a query parameter given as an array. Supports both `key[]=a&key[]=b` and `key[a]&key[b]`. A key with a single value gives a list of one element, and a missing key an empty list.

### `getOptions(): array<string, string|list<string>>`

An associative array of all query parameters.

## Use in other components

### Database

```php
use WPPack\Component\Database\Driver\Driver;

$driver = Driver::fromDsn('pgsql://user:pass@host:5432/dbname?search_path=tenant');
```

`Driver::fromDsn()` calls `Dsn::fromString` internally and dispatches to `PostgreSQLDriver` / `MySQLDriver` / `SqliteDriver` and so on by scheme.

### Cache

```php
use WPPack\Component\Cache\Adapter\Adapter;

$adapter = Adapter::fromDsn('redis://127.0.0.1:6379');
```

### Storage

```php
use WPPack\Component\Storage\Adapter\Storage;

$adapter = Storage::fromDsn('s3://bucket?region=us-east-1');
```

### Mailer

```php
use WPPack\Component\Mailer\Transport\Transport;

$transport = Transport::fromDsn('ses+https://default?region=us-east-1');
```

## Sensitive parameter

`$password` is protected with `#[\SensitiveParameter]`. Its value does not appear in exception stack traces. To log or display a whole DSN, mask the password yourself:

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

## Error cases

`InvalidDsnException` is thrown when:

- there is no colon (`:`) — a misconfiguration such as `foo`
- the scheme is an empty string — `://`, `:?query` and so on
- what follows `scheme:` starts with none of `//`, `///` and `?` — `mysql:garbage` and so on

A DSN that parses but makes no sense (no host, no port and so on) is not refused at the Dsn level. **Each component validates the meaning** (Transport / Driver / Adapter and so on).
