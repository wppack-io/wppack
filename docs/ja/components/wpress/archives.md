# アーカイブの操作

[English](../../../components/wpress/archives.md) | 日本語

`WpressArchive` で、エントリの読み取り、展開、追加、削除を行う方法を説明します。

## アーカイブを開く

```php
use WPPack\Component\Wpress\WpressArchive;

// 既存のアーカイブを開く
$archive = new WpressArchive('/path/to/backup.wpress');

// 新しいアーカイブを作成する
$archive = new WpressArchive('/path/to/new.wpress', WpressArchive::CREATE);

// 暗号化されたアーカイブを開く
$archive = new WpressArchive('/path/to/encrypted.wpress', password: 'secret');
```

- `WpressArchive::CREATE` を指定すると、同じパスにある既存のファイルの内容は削除されます。
- `CREATE` を指定せず、ファイルが存在しない場合は、`ArchiveException` がスローされます。
- 読み取りだけを行う場合も、ファイルの書き込み権限が必要です。

## エントリを読み取る

### 1 件を取得する

```php
$entry = $archive->getEntry('database.sql');
$sql = $entry->getContents();
```

エントリが存在しない場合は、`EntryNotFoundException` がスローされます。

`getStream()` は、内容を `php://temp` のストリームとして返します。`getContents()` と `getStream()` のどちらも、エントリ全体をメモリに読み込みます。

### すべてを取得する

```php
foreach ($archive->getEntries() as $entry) {
    echo $entry->getPath();     // uploads/2024/01/image.jpg
    echo $entry->getName();     // image.jpg
    echo $entry->getPrefix();   // uploads/2024/01
    echo $entry->getSize();     // 102400
    echo $entry->getMTime();    // 1706140800
}

echo count($archive); // エントリの件数
```

`getEntries()` は、エントリを 1 件ずつ返します。エントリの多いアーカイブでも、メモリの使用量は増えません。

## 展開する

```php
// すべてのエントリ
$archive->extractTo('/path/to/destination');

// パスが themes/ で始まるエントリだけ（/path/to/wp-content/themes/ に書き込まれる）
$archive->extractTo('/path/to/wp-content', filter: 'themes/');
```

- ディレクトリは自動的に作成されます。`filter` を指定した場合も、アーカイブ内のパス全体が展開先に作成されます。
- 暗号化、圧縮されたエントリは、元の内容に戻して書き込まれます。
- 更新日時は、アーカイブに記録された日時になります。
- パスに `..` を含むエントリがあると、展開先の外への書き込みを防ぐため、`ArchiveException` がスローされます。それより前のエントリは展開済みです。

## 追加する

```php
// ファイル
$archive->addFile('/path/to/image.jpg', 'uploads/2024/01/image.jpg');

// ディレクトリ内のすべてのファイル
$archive->addDirectory('/var/www/html/wp-content/uploads/', 'uploads');

// 文字列
$archive->addFromString('package.json', json_encode($meta));

$archive->close();
```

- 元のファイルは `close()` で読み込まれます。それまで削除しないでください。
- 追加したエントリは、`close()` の前は `getEntries()`、`getEntry()`、`count()` の結果に含まれません。
- 同じパスのエントリがある場合も置き換えられず、もう 1 件追加されます。置き換えるには、先に削除します。

```php
$archive->deleteEntry('package.json');
$archive->addFromString('package.json', json_encode($meta));
$archive->close();
```

## 削除する

```php
// パスを指定する
$archive->deleteEntry('debug.log');

// パターンを指定する
$archive->deleteEntries('cache/*');
$archive->deleteEntries('*.log');

$archive->close();
```

パターンは `fnmatch()` の形式です。`*` は `/` にも一致するため、`*.log` はすべてのディレクトリの `.log` ファイルに、`cache/*` はサブディレクトリ内のファイルにも一致します。

## 閉じる

`close()` は、追加と削除をファイルに反映し、ファイルを閉じます。読み取りだけの場合も呼び出してください。`close()` の後は、同じインスタンスを使用できません。操作を続ける場合は、アーカイブを開き直します。
