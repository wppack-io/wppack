# 暗号化と圧縮

[English](../../../components/wpress/encryption.md) | 日本語

All-in-One WP Migration の有料版が出力する、暗号化、圧縮されたアーカイブを読み書きする方法を説明します。

## 読み取る

### 暗号化されたアーカイブ

`password` を指定して開くと、内容が自動的に復号されます。圧縮もされている場合は、伸張も行われます。

```php
use WPPack\Component\Wpress\WpressArchive;

$archive = new WpressArchive('/path/to/encrypted.wpress', password: 'secret');
$sql = $archive->getEntry('database.sql')->getContents();
```

パスワードが正しくない場合は、内容の取得時に `EncryptionException` がスローされます。パスワードを指定しない場合は、例外はスローされず、暗号化されたままのデータが返されます。

`package.json` と `multisite.json` は暗号化、圧縮されないため、パスワードがなくても読み取ることができます。

### 圧縮だけのアーカイブ

パスワードは不要です。`package.json` の設定に従って、自動的に伸張されます。

```php
$archive = new WpressArchive('/path/to/compressed.wpress');
$sql = $archive->getEntry('database.sql')->getContents();
```

## 作成する

### 暗号化する

`CREATE` と `password` を指定します。追加したエントリは、自動的に暗号化されます。`package.json` の `Encrypted` は `true` にします。

```php
$archive = new WpressArchive('/path/to/encrypted.wpress', WpressArchive::CREATE, password: 'secret');

$archive->addFromString('package.json', json_encode([
    'SiteURL' => 'https://example.com',
    'HomeURL' => 'https://example.com',
    'Encrypted' => true,
]));
$archive->addFile('/path/to/dump.sql', 'database.sql');
$archive->close();
```

### 圧縮する

圧縮するかどうかは、アーカイブを開いた時点の `package.json` で決まります。そのため、先に `package.json` だけを保存し、アーカイブを開き直してからほかのエントリを追加します。

```php
$archive = new WpressArchive('/path/to/compressed.wpress', WpressArchive::CREATE);
$archive->addFromString('package.json', json_encode([
    'SiteURL' => 'https://example.com',
    'HomeURL' => 'https://example.com',
    'Encrypted' => true,
    'Compression' => ['Enabled' => true, 'Type' => 'gzip'],
]));
$archive->close();

$archive = new WpressArchive('/path/to/compressed.wpress', password: 'secret');
$archive->addFile('/path/to/dump.sql', 'database.sql');
$archive->close();
```

`Type` には `gzip` または `bzip2` を指定します。

## データの形式

内容は 512 KB（524,288 バイト）ごとに処理されます。処理方法は、`package.json` の `Encrypted` と `Compression.Enabled` で決まります。

| `Encrypted` | `Compression.Enabled` | 処理 | チャンクの形式 |
|---|---|---|---|
| `false` | `false` | なし | 元のデータ |
| `true` | `false` | 暗号化 | `[IV][暗号化データ]` |
| `false` | `true` | 圧縮 | `[サイズ][圧縮データ]` |
| `true` | `true` | 圧縮してから暗号化 | `[サイズ][IV][暗号化された圧縮データ]` |

- 暗号化: AES-256-CBC。鍵は `substr(sha1($password, true), 0, 16)`、IV はチャンクごとに生成する乱数
- 圧縮: `gzcompress()` または `bzcompress()`、レベル 9
- 対象外: ファイル名が `package.json` または `multisite.json` のエントリ（ディレクトリは問わない）
