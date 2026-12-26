# Memcached に保存する

[English](../../../components/cache/memcached.md) | 日本語

`wppack/memcached-cache` は、オブジェクトキャッシュを Memcached に保存するパッケージです。

> [!WARNING]
> デフォルトの設定では、`wp_cache_flush()` と `wp_cache_flush_group()` は、Memcached サーバーの**すべてのキー**を削除します。ほかのアプリケーションとサーバーを共有しないでください。

## 導入する

PHP 拡張 `ext-memcached` が必要です。末尾の `d` がない `ext-memcache` は、別の拡張です。

```bash
pecl install memcached
composer require wppack/memcached-cache
```

```php
// wp-config.php
define('CACHE_DSN', 'memcached://127.0.0.1:11211');
```

その後、[ドロップインを配置](README.md#3-ドロップインを配置する)します。

## 接続先の設定

| 構成 | `CACHE_DSN` の値 |
|---|---|
| 1 台のサーバー | `memcached://127.0.0.1:11211` |
| 複数のサーバー | `memcached:?host[10.0.0.1:11211]&host[10.0.0.2:11211]` |
| SASL 認証 | `memcached://user:password@127.0.0.1:11211` |
| Unix ソケット | `memcached:///var/run/memcached.sock` |

複数のサーバーを指定すると、キーが分散して保存されます。

## オプション

| パラメータ | デフォルト | 説明 |
|-----------|-----------|------|
| `host` | — | サーバーホスト。DSN で指定する（DSN にない場合のみ `CACHE_OPTIONS` の値を使う）。どちらにもない場合は `InvalidArgumentException` |
| `port` | `11211` | サーバーポート（同上） |
| `weight` | `0` | サーバーウェイト。すべてのサーバーに同じ値を設定する |
| `persistent_id` | — | 永続接続 ID |
| `username` | — | SASL 認証ユーザー名（DSN の指定を優先） |
| `password` | — | SASL 認証パスワード（DSN の指定を優先） |
| `timeout` | — | 接続タイムアウト (ms) |
| `retry_timeout` | — | リトライタイムアウト (秒) |
| `tcp_nodelay` | `true` | Nagle アルゴリズム無効化 |
| `no_block` | `true` | 非同期 I/O |
| `binary_protocol` | `true` | バイナリプロトコル使用 |
| `libketama_compatible` | `true` | 一貫性ハッシュ |

`host`、`port`、`username`、`password` 以外は、DSN のクエリパラメータでも指定できます。両方にある場合は `CACHE_OPTIONS` が優先されます。DSN で無効にするには `0` を指定します（`?binary_protocol=0`）。

SASL 認証には、`binary_protocol` が必要です。

## 削除の範囲

Memcached には、接頭辞でキーを検索する機能がありません。

| `binary_protocol` | `wp_cache_flush()`、`wp_cache_flush_group()` の動作 |
|---|---|
| `true`（デフォルト） | サーバーのすべてのキーを削除する |
| `false` | キーの一覧を取得し、該当するキーを削除する。負荷が高い場合は、一部のキーが残る可能性がある。一覧を取得できない場合は、すべてのキーを削除する |

グループ単位の削除を確実に行う必要がある場合は、[Redis / Valkey](redis/README.md) を使用してください。

## トラブルシューティング

接続できない場合、エラーは表示されず、リクエスト内だけのキャッシュで動作します。

| 症状 | 確認する項目 |
|---|---|
| `The "memcached" scheme is not supported.` | `ext-memcached` がインストールされていること |
| `AUTHENTICATION_FAILURE` | ユーザー名とパスワード。`binary_protocol` が有効であること。拡張が SASL に対応していること（`php -i \| grep -i sasl`） |
| 接続がタイムアウトする | ネットワークの経路。必要に応じて `timeout`（ミリ秒）を変更する |
