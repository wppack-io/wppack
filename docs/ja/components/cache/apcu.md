# APCu に保存する

[English](../../../components/cache/apcu.md) | 日本語

`wppack/apcu-cache` は、オブジェクトキャッシュを、PHP の共有メモリ（APCu）に保存するパッケージです。外部のサーバーが不要で、ネットワークの通信も発生しません。

> [!IMPORTANT]
> キャッシュはサーバーごとに保存されます。Web サーバーが複数ある場合は、[Redis / Valkey](redis/README.md) などを使用してください。

## 導入する

PHP 拡張 `ext-apcu` が必要です。

```bash
pecl install apcu
composer require wppack/apcu-cache
```

```ini
; php.ini
apc.enabled=1
apc.shm_size=128M ; 共有メモリのサイズ（デフォルト 32M）
```

```php
// wp-config.php
define('CACHE_DSN', 'apcu://');
define('CACHE_PREFIX', 'site1:'); // 同じサーバーのほかのサイトと区別する
```

その後、[ドロップインを配置](README.md#3-ドロップインを配置する)します。

## 動作

| 項目 | 動作 |
|---|---|
| 共有の範囲 | 同じサーバーの PHP-FPM のワーカー全体 |
| PHP の再起動 | キャッシュは失われる |
| WP-CLI | Web のキャッシュとは別のメモリを使用する。WP-CLI から Web のキャッシュは削除できない |
| `wp_cache_flush()` | `CACHE_PREFIX` に一致するキーだけを削除する |

WP-CLI で APCu を使用するには、`php.ini` に `apc.enable_cli=1` を指定します。指定しない場合、WP-CLI はリクエスト内だけのキャッシュを使用します。

## メモリの使用状況を確認する

```php
$info = apcu_cache_info(true);
$memory = apcu_sma_info(true);

echo "Hits: {$info['num_hits']}, Misses: {$info['num_misses']}, Entries: {$info['num_entries']}\n";
echo "Available: {$memory['avail_mem']} bytes\n";
```

ヒット率が低い場合や、`Unable to allocate memory` の警告が記録される場合は、`apc.shm_size` を増やしてください。
