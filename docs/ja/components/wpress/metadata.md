# メタデータ

[English](../../../components/wpress/metadata.md) | 日本語

アーカイブの `package.json`（サイトの情報）と `multisite.json`（マルチサイトの情報）を読み書きする方法を説明します。クラスの名前空間は `WPPack\Component\Wpress\Metadata` です。

## サイトの情報（package.json）

### 読み取る

```php
use WPPack\Component\Wpress\Metadata\PackageMetadata;
use WPPack\Component\Wpress\WpressArchive;

$archive = new WpressArchive('/path/to/backup.wpress');
$meta = PackageMetadata::fromJson($archive->getEntry('package.json')->getContents());

echo $meta->siteUrl;                    // https://example.com
echo $meta->wordPress?->version;        // 6.4.2
echo $meta->database?->prefix;          // wp_
echo $meta->php?->version;              // 8.1.0
echo $meta->plugin?->version;           // 7.102（All-in-One WP Migration のバージョン）
echo $meta->template;                   // flavor（テーマ）
echo $meta->stylesheet;                 // flavor-child（子テーマ）
```

JSON が不正な場合は、`\JsonException` がスローされます。

### 書き込む

```php
use WPPack\Component\Wpress\Metadata\DatabaseInfo;
use WPPack\Component\Wpress\Metadata\PackageMetadata;
use WPPack\Component\Wpress\Metadata\PhpInfo;
use WPPack\Component\Wpress\Metadata\PluginInfo;
use WPPack\Component\Wpress\Metadata\ServerInfo;
use WPPack\Component\Wpress\Metadata\WordPressInfo;

$meta = new PackageMetadata(
    siteUrl: get_site_url(),
    homeUrl: get_home_url(),
    internalSiteUrl: get_option('siteurl'),
    internalHomeUrl: get_option('home'),
    plugin: new PluginInfo(version: '7.102'),
    wordPress: new WordPressInfo(
        version: get_bloginfo('version'),
        absolute: ABSPATH,
        content: WP_CONTENT_DIR,
        plugins: WP_PLUGIN_DIR,
        themes: [get_theme_root()],
        uploads: wp_upload_dir()['basedir'],
        uploadsUrl: wp_upload_dir()['baseurl'],
    ),
    database: new DatabaseInfo(
        version: $wpdb->db_version(),
        charset: $wpdb->charset,
        collate: $wpdb->collate,
        prefix: $wpdb->prefix,
    ),
    php: new PhpInfo(
        version: PHP_VERSION,
        system: PHP_OS,
        integer: PHP_INT_SIZE,
    ),
    plugins: get_option('active_plugins', []),
    template: get_option('template'),
    stylesheet: get_option('stylesheet'),
    server: new ServerInfo(
        htaccess: file_exists(ABSPATH . '.htaccess')
            ? base64_encode(file_get_contents(ABSPATH . '.htaccess'))
            : null,
    ),
);

$archive->addFromString('package.json', json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
```

## マルチサイトの情報（multisite.json）

### 読み取る

```php
use WPPack\Component\Wpress\Metadata\MultisiteMetadata;
use WPPack\Component\Wpress\WpressArchive;

$archive = new WpressArchive('/path/to/multisite-backup.wpress');
$multisite = MultisiteMetadata::fromJson($archive->getEntry('multisite.json')->getContents());

foreach ($multisite->sites as $site) {
    echo $site->blogId;                  // 2
    echo $site->siteUrl;                 // https://example.com/blog
    echo $site->domain;                  // example.com
    echo $site->path;                    // /blog/
    echo $site->wordPress?->uploads;     // アップロードディレクトリ
}

foreach ($multisite->plugins as $plugin) {
    echo $plugin; // sitewide-plugin/sitewide-plugin.php
}

foreach ($multisite->admins as $admin) {
    echo $admin; // 特権管理者のユーザー名
}
```

### 書き込む

```php
use WPPack\Component\Wpress\Metadata\MultisiteMetadata;
use WPPack\Component\Wpress\Metadata\SiteInfo;
use WPPack\Component\Wpress\Metadata\SiteWordPressInfo;

$multisite = new MultisiteMetadata(
    network: true,
    sites: [
        new SiteInfo(
            blogId: 1,
            siteId: 1,
            langId: 0,
            siteUrl: 'https://example.com',
            homeUrl: 'https://example.com',
            domain: 'example.com',
            path: '/',
            plugins: ['akismet/akismet.php'],
            template: 'flavor',
            stylesheet: 'flavor-child',
            wordPress: new SiteWordPressInfo(
                uploads: '/var/www/html/wp-content/uploads',
                uploadsUrl: 'https://example.com/wp-content/uploads',
            ),
        ),
        new SiteInfo(
            blogId: 2,
            siteId: 1,
            siteUrl: 'https://example.com/blog',
            homeUrl: 'https://example.com/blog',
            domain: 'example.com',
            path: '/blog/',
            wordPress: new SiteWordPressInfo(
                uploads: '/var/www/html/wp-content/uploads/sites/2',
                uploadsUrl: 'https://example.com/wp-content/uploads/sites/2',
            ),
        ),
    ],
    plugins: ['sitewide-plugin/sitewide-plugin.php'],
    admins: ['admin', 'superadmin'],
);

$archive->addFromString('multisite.json', json_encode($multisite, JSON_PRETTY_PRINT));
```

## フィールドの一覧

すべてのクラスは変更不可で、`\JsonSerializable` を実装しています。`fromArray()` で配列から作成できます。`MultisiteMetadata`、`ReplaceInfo`、`CompressionInfo` 以外のクラスでは、値が `null` のフィールドは JSON に出力されません。

### PackageMetadata

`siteUrl` と `homeUrl` は必須です。ほかのフィールドは、デフォルトで `null` です。

| プロパティ | 型 | JSON のキー | 説明 |
|---|---|---|---|
| `siteUrl` | `string` | `SiteURL` | `site_url()` |
| `homeUrl` | `string` | `HomeURL` | `home_url()` |
| `internalSiteUrl` | `?string` | `InternalSiteURL` | データベースに保存されている値 |
| `internalHomeUrl` | `?string` | `InternalHomeURL` | データベースに保存されている値 |
| `replace` | `?ReplaceInfo` | `Replace` | ユーザーが指定した置換 |
| `noSpamComments` | `?bool` | `NoSpamComments` | スパムコメントを除外 |
| `noPostRevisions` | `?bool` | `NoPostRevisions` | リビジョンを除外 |
| `noMedia` | `?bool` | `NoMedia` | メディアを除外 |
| `noThemes` | `?bool` | `NoThemes` | テーマを除外 |
| `noInactiveThemes` | `?bool` | `NoInactiveThemes` | 無効なテーマを除外 |
| `noMustUsePlugins` | `?bool` | `NoMustUsePlugins` | MU プラグインを除外 |
| `noPlugins` | `?bool` | `NoPlugins` | プラグインを除外 |
| `noInactivePlugins` | `?bool` | `NoInactivePlugins` | 無効なプラグインを除外 |
| `noCache` | `?bool` | `NoCache` | キャッシュを除外 |
| `noDatabase` | `?bool` | `NoDatabase` | データベースを除外 |
| `noEmailReplace` | `?bool` | `NoEmailReplace` | メールアドレスのドメインを置換しない |
| `plugin` | `?PluginInfo` | `Plugin` | All-in-One WP Migration の情報 |
| `wordPress` | `?WordPressInfo` | `WordPress` | WordPress の情報 |
| `database` | `?DatabaseInfo` | `Database` | データベースの情報 |
| `php` | `?PhpInfo` | `PHP` | PHP の情報 |
| `plugins` | `?list<string>` | `Plugins` | 有効なプラグイン |
| `template` | `?string` | `Template` | `template` オプション |
| `stylesheet` | `?string` | `Stylesheet` | `stylesheet` オプション |
| `uploads` | `?string` | `Uploads` | `upload_path` オプション |
| `uploadsUrl` | `?string` | `UploadsURL` | `upload_url_path` オプション |
| `server` | `?ServerInfo` | `Server` | Web サーバーの設定ファイル |
| `encrypted` | `?bool` | `Encrypted` | 暗号化されているか |
| `encryptedSignature` | `?string` | `EncryptedSignature` | パスワードを検証するための署名 |
| `compression` | `?CompressionInfo` | `Compression` | 圧縮の設定 |

### PackageMetadata に含まれるクラス

| クラス | プロパティ | JSON のキー | 説明 |
|---|---|---|---|
| `WordPressInfo` | `version` | `Version` | WordPress のバージョン |
| | `absolute` | `Absolute` | `ABSPATH` |
| | `content` | `Content` | `WP_CONTENT_DIR` |
| | `plugins` | `Plugins` | `WP_PLUGIN_DIR` |
| | `themes` | `Themes` | テーマのルートディレクトリの配列 |
| | `uploads` | `Uploads` | アップロードディレクトリ |
| | `uploadsUrl` | `UploadsURL` | アップロードディレクトリの URL |
| `DatabaseInfo` | `version` | `Version` | MySQL / MariaDB のバージョン |
| | `charset` | `Charset` | 文字セット |
| | `collate` | `Collate` | 照合順序 |
| | `prefix` | `Prefix` | テーブルのプレフィックス |
| | `excludedTables` | `ExcludedTables` | 除外したテーブル |
| | `includedTables` | `IncludedTables` | 対象にしたテーブル |
| `PhpInfo` | `version` | `Version` | PHP のバージョン |
| | `system` | `System` | OS 名（`PHP_OS`） |
| | `integer` | `Integer` | 整数のサイズ（`PHP_INT_SIZE`） |
| `PluginInfo` | `version` | `Version` | All-in-One WP Migration のバージョン |
| `ServerInfo` | `htaccess` | `.htaccess` | `.htaccess` の内容（Base64） |
| | `webConfig` | `web.config` | `web.config` の内容（Base64） |
| `ReplaceInfo` | `oldValues` | `OldValues` | 置換前の値のリスト |
| | `newValues` | `NewValues` | 置換後の値のリスト |
| `CompressionInfo` | `enabled` | `Enabled` | 圧縮されているか |
| | `type` | `Type` | `gzip` または `bzip2` |

### MultisiteMetadata

| プロパティ | 型 | JSON のキー | 説明 |
|---|---|---|---|
| `network` | `bool` | `Network` | `true` はネットワーク全体、`false` は選択したサブサイトの出力（必須） |
| `networks` | `list<array>` | `Networks` | ネットワークのリスト（配列） |
| `sites` | `list<SiteInfo>` | `Sites` | サイトのリスト |
| `plugins` | `list<string>` | `Plugins` | ネットワークで有効化されたプラグイン |
| `admins` | `list<string>` | `Admins` | 特権管理者のユーザー名 |

### SiteInfo

| プロパティ | JSON のキー | 説明 |
|---|---|---|
| `blogId` | `BlogID` | サイトの ID（メインサイトは 1） |
| `siteId` | `SiteID` | ネットワークの ID |
| `langId` | `LangID` | 言語の ID |
| `siteUrl` | `SiteURL` | サイトの URL |
| `homeUrl` | `HomeURL` | ホームの URL |
| `domain` | `Domain` | ドメイン |
| `path` | `Path` | パス |
| `plugins` | `Plugins` | サイトで有効なプラグイン |
| `template` | `Template` | `template` オプション |
| `stylesheet` | `Stylesheet` | `stylesheet` オプション |
| `uploads` | `Uploads` | `upload_path` オプション |
| `uploadsUrl` | `UploadsURL` | `upload_url_path` オプション |
| `wordPress` | `WordPress` | `SiteWordPressInfo`（`uploads`、`uploadsUrl`） |
