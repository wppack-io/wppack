# Wpress リファレンス

[English](../../../components/wpress/reference.md) | 日本語

ファイル形式、メソッド、例外、処理方式の一覧です。使い方は [Wpress](README.md) を参照してください。

## ファイル形式

`.wpress` は、tar に似た構造のバイナリ形式です。4,377 バイトのヘッダーとファイルの内容が、エントリの数だけ繰り返されます。マジックナンバーと全体のヘッダーはありません。ZIP のように末尾の目録を必要としないため、先頭から順に読み取るだけで処理できます。

```text
archive.wpress
├── package.json    サイトの情報、暗号化と圧縮の設定
├── uploads/        メディア
├── plugins/        プラグイン
├── themes/         テーマ
├── database.sql    データベースのダンプ
└── [EOF]           4,377 バイトの NUL
```

エントリのパスは `wp-content/` からの相対パスです。たとえば `wp-content/uploads/a.jpg` は `uploads/a.jpg` になります。

### ヘッダー

| フィールド | サイズ | 内容 |
|---|---|---|
| `name` | 255 バイト | ファイル名（ディレクトリを除く） |
| `size` | 14 バイト | 内容のサイズ（10 進数の ASCII） |
| `mtime` | 12 バイト | 更新日時の Unix タイムスタンプ（10 進数の ASCII） |
| `prefix` | 4,088 バイト | ディレクトリのパス（ルートは `.`） |
| `crc32` | 8 バイト | CRC32 チェックサム（省略可） |

このコンポーネントは `crc32` を検証せず、書き込み時は空にします。

### 仕様とほかの実装

- [.wpress ファイルフォーマット仕様](../../../specifications/wpress-format.md): バイナリ形式の詳細
- [All-in-One WP Migration バックアップ仕様](../../../specifications/all-in-one-wp-migration/all-in-one-wp-migration.md): `package.json` とデータベースのダンプ
- [マルチサイトシナリオ別仕様](../../../specifications/all-in-one-wp-migration/multisite-scenarios.md): `multisite.json`

ServMask Inc. は、`.wpress` を「our open source archive format」と[説明しています](https://www.servmask.com/)。独立した実装には、Go（[yani-/wpress](https://github.com/yani-/wpress)）、Python（[kugland/wpressarc](https://github.com/kugland/wpressarc)）、Rust（wpress-oxide）などがあります。

## WpressArchive

`\Countable` を実装しています。

### コンストラクタ

| パラメータ | 型 | デフォルト | 説明 |
|---|---|---|---|
| `$path` | `string` | — | アーカイブのパス |
| `$flags` | `int` | `0` | `WpressArchive::CREATE` で新しく作成する |
| `$password` | `?string` | `null` | 暗号化のパスワード |

### メソッド

| メソッド | 戻り値 | 説明 |
|---|---|---|
| `getEntries()` | `\Generator<WpressEntry>` | すべてのエントリを 1 件ずつ返す |
| `getEntry(string $path)` | `WpressEntry` | エントリを取得する |
| `count()` | `int` | エントリの件数 |
| `addFile(string $sourcePath, string $archivePath)` | `void` | ファイルを追加する |
| `addDirectory(string $sourceDir, string $archivePrefix)` | `void` | ディレクトリ内のファイルを再帰的に追加する |
| `addFromString(string $archivePath, string $content)` | `void` | 文字列をエントリとして追加する |
| `deleteEntry(string $path)` | `void` | エントリを削除する |
| `deleteEntries(string $pattern)` | `void` | パターンに一致するエントリを削除する |
| `extractTo(string $destination, ?string $filter = null)` | `void` | 展開する |
| `close()` | `void` | 変更を保存し、ファイルを閉じる |

## WpressEntry

| メソッド | 戻り値 | 説明 |
|---|---|---|
| `getPath()` | `string` | アーカイブ内のパス（`uploads/2024/01/image.jpg`） |
| `getName()` | `string` | ファイル名（`image.jpg`） |
| `getPrefix()` | `string` | ディレクトリのパス（`uploads/2024/01`）。ルートは `.` |
| `getSize()` | `int` | アーカイブ内のサイズ（暗号化、圧縮後のバイト数） |
| `getMTime()` | `int` | 更新日時の Unix タイムスタンプ |
| `getContents()` | `string` | 復号、伸張した内容。繰り返し呼び出せる |
| `getStream()` | `resource` | 復号、伸張した内容の `php://temp` ストリーム |

## 例外

名前空間は `WPPack\Component\Wpress\Exception` です。すべての例外が `ExceptionInterface` を実装しています。

| 例外 | 発生条件 |
|---|---|
| `ArchiveException` | アーカイブまたは追加元のファイルが存在しない、または開けない。アーカイブが途中で切れている。展開するエントリのパスに `..` がある。圧縮データが不正。圧縮形式が非対応 |
| `EntryNotFoundException` | `getEntry()` で指定したエントリが存在しない |
| `EncryptionException` | 復号の失敗（パスワードの誤りなど）、または暗号化の失敗 |
| `InvalidArgumentException` | 追加するエントリのファイル名（255 バイト）またはディレクトリのパス（4,088 バイト）が長すぎる。`close()` でスローされる。暗号化、圧縮するアーカイブへの `addFile()` では検査されない |

## 処理方式

### 書き込み

| `close()` までの操作 | `close()` の動作 |
|---|---|
| 追加のみ | 末尾の EOF を新しいエントリで上書きする。既存のエントリは書き直さない |
| 削除あり | 残すエントリと追加するエントリを一時ファイル（`<アーカイブのパス>.tmp`）に書き込み、`rename()` で置き換える |
| なし | ファイルを閉じる |

### メモリの使用

アーカイブ全体をメモリに読み込む操作はありません。

| 操作 | 読み込む範囲 |
|---|---|
| `getEntries()` | 1 件ずつのヘッダー |
| `getEntry()`、`count()` | 初回にすべてのヘッダーを走査し、パスと位置の索引を作成する。以降は索引を使用する |
| `getContents()`、`getStream()`、`extractTo()` | エントリ 1 件の内容全体 |
| `addFile()`、`addDirectory()` | 8 KB ずつ。暗号化、圧縮する場合は、ファイル 1 つの内容全体 |

## 内部のクラス

| クラス | 説明 |
|---|---|
| `Header` | ヘッダーの読み書き（`@internal`） |
| `ContentProcessor\ContentProcessorInterface` | 暗号化、圧縮の処理のインターフェース |
| `ContentProcessor\PlainContentProcessor` | 変換しない |
| `ContentProcessor\EncryptedContentProcessor` | 暗号化と復号 |
| `ContentProcessor\CompressedContentProcessor` | 圧縮と伸張 |
| `ContentProcessor\ChainContentProcessor` | 圧縮と暗号化の組み合わせ |
