# ドロップインの設定

[English](../../../components/cache/configuration.md) | 日本語

`wp-config.php` の定数、または同じ名前の環境変数で設定します。どちらもある場合は、定数が優先されます。

| 名前 | デフォルト | 説明 |
|---|---|---|
| `CACHE_DSN` | — | 接続先（[Redis](redis/README.md)、[DynamoDB](dynamodb/README.md)、[Memcached](memcached.md)、[APCu](apcu.md)） |
| `CACHE_PREFIX` | `wp:` | キーの接頭辞。同じサーバーを複数のサイトで使用する場合は、サイトごとに変更する |
| `CACHE_OPTIONS` | — | 接続のオプション（配列、環境変数では JSON）。DSN のオプションより優先される |
| `CACHE_MAX_TTL` | 制限なし | [有効期限の上限](#有効期限の上限)（秒） |
| `CACHE_ENABLED` | `true` | `false` にすると、接続せずにリクエスト内のキャッシュだけを使用する |
| `CACHE_REDIS_SERIALIZER` | `serialize()` | [シリアライザ](#シリアライザ)（`igbinary`、`msgpack`） |

次の設定は Redis / Valkey 専用です。

| 名前 | デフォルト | 説明 |
|---|---|---|
| `CACHE_REDIS_CLIENT` | 自動検出 | [クライアントのクラス名](redis/reference.md#クライアントの指定) |
| `CACHE_COMPRESSION` | `none` | [圧縮](#圧縮)（`zstd`、`lz4`、`lzf`） |
| `CACHE_ASYNC_FLUSH` | `false` | [非同期の削除](#非同期の削除) |
| `CACHE_HASH_ALLOPTIONS` | `false` | [alloptions の Hash 格納](#alloptions-の-hash-格納) |

`CACHE_DSN` が定数にも環境変数にもない場合は、[Redis Cache プラグイン](../../plugins/redis-cache-plugin.md)の設定画面で保存した設定を使用します。

## 有効期限の上限

期限なし、または上限より長い期限で保存されるキーの有効期限を、上限の値に変更します。使用されないキーが残り続けることを防止できます。

```php
define('CACHE_MAX_TTL', 86400); // 24 時間
```

`0` は制限なしを表します。`increment()` と `decrement()`、および [Hash 格納](#alloptions-の-hash-格納)のキーには適用されません。

## シリアライザ

`igbinary` または `msgpack` を指定すると、同じ名前の PHP 拡張を使用して値を変換します。拡張がない場合は `serialize()` を使用します。値ごとに形式を記録するため、設定を変更しても保存済みの値を読み取れます。

## 圧縮

```php
define('CACHE_COMPRESSION', 'zstd');
```

| 設定値 | 必要なもの | 備考 |
|-------|-----------|------|
| `'none'`（デフォルト） | なし | 圧縮なし |
| `'zstd'` | ext-redis / Relay の zstd サポート | 高速・高圧縮率。推奨 |
| `'lz4'` | ext-redis / Relay の lz4 サポート | 超高速。圧縮率は控えめ |
| `'lzf'` | ext-redis / Relay の lzf サポート | 軽量圧縮 |

ext-redis と Relay が対応しています。Predis を使用する場合、または拡張が指定した方式に対応していない場合は、圧縮せずに保存します。

## 非同期の削除

`true` にすると、削除に `DEL` ではなく `UNLINK` を使用します。大きな値のメモリの解放を Redis がバックグラウンドで行うため、削除中もほかの処理を妨げません。Redis 4.0 以上、または Valkey が必要です。

```php
define('CACHE_ASYNC_FLUSH', true);
```

## alloptions の Hash 格納

WordPress は、自動読み込みのオプションを `alloptions` という 1 つの値にまとめて保存します。1 件の更新でも全体を書き直すため、同時に更新すると片方の変更が失われることがあります。Hash 格納では、オプションを 1 件ずつ保存し、変更したオプションだけを書き込みます。

```php
define('CACHE_HASH_ALLOPTIONS', true);
```

`notoptions` と、マルチサイトのネットワークのオプションにも適用されます。Redis / Valkey 以外の保存先では、設定しても通常の方法で保存します。

| 変更 | 必要な作業 |
|---|---|
| 有効にする | なし |
| 無効にする | `wp cache flush` を実行する。実行しない場合、自動読み込みのオプションが更新されるまで `alloptions` がキャッシュされない |

サーバーが複数ある場合は、すべてのサーバーの設定を同時に変更してください。設定が混在すると、ほかのサーバーが保存した値を読み取れません。
