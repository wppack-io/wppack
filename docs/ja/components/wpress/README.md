# Wpress

[English](../../../components/wpress/README.md) | 日本語

All-in-One WP Migration のバックアップファイル（`.wpress`）を読み書きするコンポーネントです。プラグインを使用せずに、アーカイブの展開、作成、内容の確認、エントリの追加と削除ができます。

> **著作権・帰属**
> `.wpress` フォーマットおよび All-in-One WP Migration は ServMask Inc. が開発・著作権を保有するソフトウェアです（Copyright (C) 2014-2025 ServMask Inc.）。オリジナルのプラグインは GPLv3 ライセンスで配布されています。本コンポーネントは `.wpress` フォーマットの独自実装であり、ServMask Inc. の公式ソフトウェアまたは関連製品ではありません。

## 目的別の案内

| 目的 | ページ |
|---|---|
| バックアップを展開する、内容を確認する | このページの[アーカイブを読み取る](#アーカイブを読み取る) |
| サイトのアーカイブを作成する | このページの[アーカイブを作成する](#アーカイブを作成する) |
| 一部だけ展開する、エントリを追加、削除する | [アーカイブの操作](archives.md) |
| 暗号化、圧縮されたアーカイブを使用する | [暗号化と圧縮](encryption.md) |
| `package.json`、`multisite.json` を読み書きする | [メタデータ](metadata.md) |
| ファイル形式、メソッド、例外、メモリの使用量を調べる | [リファレンス](reference.md) |
| データベースのダンプを作成する | [DatabaseExport](../database-export/README.md) |

## インストール

```bash
composer require wppack/wpress
```

次の PHP 拡張は、該当する機能を使用する場合にのみ必要です。

| 拡張 | 機能 |
|---|---|
| `ext-openssl` | 暗号化（AES-256-CBC） |
| `ext-zlib` | gzip 圧縮 |
| `ext-bz2` | bzip2 圧縮 |

## アーカイブを読み取る

すべてのファイルを展開する例です。

```php
use WPPack\Component\Wpress\WpressArchive;

$archive = new WpressArchive('/path/to/backup.wpress');
$archive->extractTo('/path/to/destination');
$archive->close();
```

展開せずに、内容を確認することもできます。サイトの情報と、サイズの大きい 10 件のエントリを表示する例です。

```php
use WPPack\Component\Wpress\Metadata\PackageMetadata;
use WPPack\Component\Wpress\WpressArchive;

$archive = new WpressArchive('/path/to/backup.wpress');

$meta = PackageMetadata::fromJson($archive->getEntry('package.json')->getContents());

echo "Site: {$meta->siteUrl}\n";
echo "WordPress: {$meta->wordPress?->version}\n";
echo "PHP: {$meta->php?->version}\n";
echo "Database: {$meta->database?->version} ({$meta->database?->charset})\n";
echo 'Encrypted: ' . ($meta->encrypted ? 'yes' : 'no') . "\n";
echo 'Compression: ' . ($meta->compression?->enabled ? $meta->compression->type : 'none') . "\n";
echo 'Entries: ' . count($archive) . "\n";

$sizes = [];
foreach ($archive->getEntries() as $entry) {
    $sizes[$entry->getPath()] = $entry->getSize();
}
arsort($sizes);

foreach (array_slice($sizes, 0, 10, true) as $path => $size) {
    printf("%s (%s bytes)\n", $path, number_format($size));
}

$archive->close();
```

## アーカイブを作成する

`package.json`、`wp-content` のファイル、データベースのダンプを含むアーカイブを作成する例です。`package.json` は、All-in-One WP Migration の慣例に従って先頭に追加します。

```php
use WPPack\Component\Wpress\Metadata\DatabaseInfo;
use WPPack\Component\Wpress\Metadata\PackageMetadata;
use WPPack\Component\Wpress\Metadata\PhpInfo;
use WPPack\Component\Wpress\Metadata\PluginInfo;
use WPPack\Component\Wpress\Metadata\WordPressInfo;
use WPPack\Component\Wpress\WpressArchive;

$meta = new PackageMetadata(
    siteUrl: get_site_url(),
    homeUrl: get_home_url(),
    plugin: new PluginInfo(version: '1.0.0'),
    wordPress: new WordPressInfo(
        version: get_bloginfo('version'),
        absolute: ABSPATH,
        content: WP_CONTENT_DIR,
    ),
    database: new DatabaseInfo(
        version: $wpdb->db_version(),
        charset: $wpdb->charset,
        prefix: $wpdb->prefix,
    ),
    php: new PhpInfo(version: PHP_VERSION),
);

$archive = new WpressArchive('/tmp/export.wpress', WpressArchive::CREATE);

$archive->addFromString('package.json', json_encode($meta, JSON_PRETTY_PRINT));
$archive->addDirectory(WP_CONTENT_DIR . '/uploads/', 'uploads');
$archive->addDirectory(WP_CONTENT_DIR . '/plugins/', 'plugins');
$archive->addDirectory(WP_CONTENT_DIR . '/themes/', 'themes');
$archive->addFile('/tmp/database.sql', 'database.sql');

$archive->close(); // ここでファイルに書き込まれる
```

> [!IMPORTANT]
> 追加と削除は、`close()` を呼び出すまでファイルに反映されません。

## 動作条件

PHP 8.2 以上、WordPress 7.2 以上
