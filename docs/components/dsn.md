# Dsn

English | [日本語](../ja/components/dsn.md)

Parses a DSN (Data Source Name), a string that describes a connection. All components that take a DSN use it, such as [Database](database/README.md), [Cache](cache/README.md), [Mailer](mailer/README.md), [Storage](storage/README.md) and [Monitoring](monitoring/README.md).

## Installation

```bash
composer require wppack/dsn
```

## Parse a DSN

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

When you develop WPPack components, always parse DSNs with this class and not with functions such as `parse_url()` ([coding standards](../../coding-standards.md#parsing-dsn-strings)).

## Supported formats

| Format | Use |
|---|---|
| `scheme://[user:pass@]host[:port][/path][?query]` | A connection to a host |
| `scheme:///path` | A file, such as a Unix socket or an SQLite database |
| `scheme:?query` | Hosts given as options, such as those of a cluster |

The user name and password can be URL-encoded (`user%40name:p%40ss@host`). Always encode `@`, `?`, `%` and `+`, and `:` in the user name.

To give an option several values, write `key[]=v1&key[]=v2` or `key[v1]&key[v2]`.

### Examples

| Use | DSN |
|---|---|
| MySQL | `mysql://user:pass@host:3306/dbname` |
| PostgreSQL | `pgsql://user:pass@host:5432/dbname?search_path=tenant` |
| SQLite | `sqlite:///path/to/database.db` |
| Redis | `redis://127.0.0.1:6379?dbindex=2` |
| Redis Cluster | `redis:?host[]=node1:6379&host[]=node2:6379&redis_cluster=1` |
| APCu | `apcu://` |
| Amazon SES | `ses+https://default?region=us-east-1` |
| Amazon S3 | `s3://access:secret@bucket?region=ap-northeast-1` |

### Unsupported formats

- PDO DSNs (`mysql:host=...;dbname=...`)
- JDBC URLs (`jdbc:mysql://...`)
- HTTP URLs. Use `parse_url()` instead

The PDO and JDBC formats throw an `InvalidDsnException`.

### Grammar

```
DSN       = scheme ":" ( authority-form | query-form | path-form )

scheme    = 1*( ALPHA / DIGIT / "+" / "-" / "." )

authority-form = "//" [ userinfo "@" ] [ host ] [ ":" port ] [ path ] [ "?" query ]
query-form     = "?" query
path-form      = "//" path [ "?" query ]    ; three "/" in a row, as in "///path"

userinfo  = user [ ":" password ]
host      = IP-literal / reg-name           ; IPv6 as in "[::1]"
port      = 1*DIGIT
path      = "/" segment *( "/" segment )
query     = pair *( "&" pair )
pair      = key [ "=" value ] / array-pair
array-pair = key "[" [ index ] "]" [ "=" value ]
```

## Handle errors

A `WPPack\Component\Dsn\Exception\InvalidDsnException`, which extends `\InvalidArgumentException`, is thrown in these cases:

- There is no `:` (such as `foo`)
- The scheme is empty (such as `://` and `:?query`)
- What follows `scheme:` starts with neither `//` nor `?` (such as `mysql:garbage`)

A DSN without a host or a port does not throw. The component that uses the DSN checks whether the parts it needs are there.

## Protection of passwords

The arguments for the DSN and the password have `#[\SensitiveParameter]`, so stack traces do not show their values. Exception messages do not contain the DSN either.

If you write a DSN to a log or a screen, mask the password.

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

## Components that take a DSN

Each component creates the implementation for the scheme of the DSN.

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

## Reference

| Method | Returns | Description |
|---|---|---|
| `Dsn::fromString(string $dsn)` | `self` | Parses a DSN |
| `getScheme()` | `string` | The scheme. Never an empty string |
| `getHost()` | `?string` | The host name. IPv6 addresses include the brackets, as in `[::1]` |
| `getUser()` | `?string` | The URL-decoded user name |
| `getPassword()` | `?string` | The URL-decoded password |
| `getPort()` | `?int` | The port. If it is not a number, `null` is returned and the part stays in the value of `getHost()` |
| `getPath()` | `?string` | The path with its leading `/`. Not URL-decoded |
| `getOption(string $key, ?string $default = null)` | `?string` | The URL-decoded value of an option. Returns `$default` if the option is missing or is one with several values |
| `getArrayOption(string $key)` | `list<string>` | All values of an option. One element for a single value, an empty array if the option is missing |
| `getOptions()` | `array<string, string\|list<string>>` | All options |

Parts that are not in the DSN are `null`.
