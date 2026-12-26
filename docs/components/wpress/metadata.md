# Metadata

English | [日本語](../../ja/components/wpress/metadata.md)

How to read and write `package.json` (information about the site) and `multisite.json` (information about the multisite) of an archive. The namespace of the classes is `WPPack\Component\Wpress\Metadata`.

## Site information (package.json)

### Read package.json

```php
use WPPack\Component\Wpress\Metadata\PackageMetadata;
use WPPack\Component\Wpress\WpressArchive;

$archive = new WpressArchive('/path/to/backup.wpress');
$meta = PackageMetadata::fromJson($archive->getEntry('package.json')->getContents());

echo $meta->siteUrl;                    // https://example.com
echo $meta->wordPress?->version;        // 6.4.2
echo $meta->database?->prefix;          // wp_
echo $meta->php?->version;              // 8.1.0
echo $meta->plugin?->version;           // 7.102 (version of All-in-One WP Migration)
echo $meta->template;                   // flavor (theme)
echo $meta->stylesheet;                 // flavor-child (child theme)
```

If the JSON is invalid, a `\JsonException` is thrown.

### Write package.json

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

## Multisite information (multisite.json)

### Read multisite.json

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
    echo $site->wordPress?->uploads;     // Upload directory
}

foreach ($multisite->plugins as $plugin) {
    echo $plugin; // sitewide-plugin/sitewide-plugin.php
}

foreach ($multisite->admins as $admin) {
    echo $admin; // User name of a super admin
}
```

### Write multisite.json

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

## Fields

All classes are immutable and implement `\JsonSerializable`. `fromArray()` creates an object from an array. Except in `MultisiteMetadata`, `ReplaceInfo` and `CompressionInfo`, fields that are `null` are left out of the JSON.

### PackageMetadata

`siteUrl` and `homeUrl` are required. The other fields are `null` by default.

| Property | Type | JSON key | Description |
|---|---|---|---|
| `siteUrl` | `string` | `SiteURL` | `site_url()` |
| `homeUrl` | `string` | `HomeURL` | `home_url()` |
| `internalSiteUrl` | `?string` | `InternalSiteURL` | Value stored in the database |
| `internalHomeUrl` | `?string` | `InternalHomeURL` | Value stored in the database |
| `replace` | `?ReplaceInfo` | `Replace` | Replacements set by the user |
| `noSpamComments` | `?bool` | `NoSpamComments` | Spam comments excluded |
| `noPostRevisions` | `?bool` | `NoPostRevisions` | Revisions excluded |
| `noMedia` | `?bool` | `NoMedia` | Media excluded |
| `noThemes` | `?bool` | `NoThemes` | Themes excluded |
| `noInactiveThemes` | `?bool` | `NoInactiveThemes` | Inactive themes excluded |
| `noMustUsePlugins` | `?bool` | `NoMustUsePlugins` | Must-use plugins excluded |
| `noPlugins` | `?bool` | `NoPlugins` | Plugins excluded |
| `noInactivePlugins` | `?bool` | `NoInactivePlugins` | Inactive plugins excluded |
| `noCache` | `?bool` | `NoCache` | Cache excluded |
| `noDatabase` | `?bool` | `NoDatabase` | Database excluded |
| `noEmailReplace` | `?bool` | `NoEmailReplace` | Email domains not replaced |
| `plugin` | `?PluginInfo` | `Plugin` | All-in-One WP Migration |
| `wordPress` | `?WordPressInfo` | `WordPress` | WordPress |
| `database` | `?DatabaseInfo` | `Database` | Database |
| `php` | `?PhpInfo` | `PHP` | PHP |
| `plugins` | `?list<string>` | `Plugins` | Active plugins |
| `template` | `?string` | `Template` | `template` option |
| `stylesheet` | `?string` | `Stylesheet` | `stylesheet` option |
| `uploads` | `?string` | `Uploads` | `upload_path` option |
| `uploadsUrl` | `?string` | `UploadsURL` | `upload_url_path` option |
| `server` | `?ServerInfo` | `Server` | Configuration files of the web server |
| `encrypted` | `?bool` | `Encrypted` | Whether the archive is encrypted |
| `encryptedSignature` | `?string` | `EncryptedSignature` | Signature for verifying the password |
| `compression` | `?CompressionInfo` | `Compression` | Compression settings |

### Classes in PackageMetadata

| Class | Property | JSON key | Description |
|---|---|---|---|
| `WordPressInfo` | `version` | `Version` | WordPress version |
| | `absolute` | `Absolute` | `ABSPATH` |
| | `content` | `Content` | `WP_CONTENT_DIR` |
| | `plugins` | `Plugins` | `WP_PLUGIN_DIR` |
| | `themes` | `Themes` | Array of theme root directories |
| | `uploads` | `Uploads` | Upload directory |
| | `uploadsUrl` | `UploadsURL` | URL of the upload directory |
| `DatabaseInfo` | `version` | `Version` | MySQL / MariaDB version |
| | `charset` | `Charset` | Character set |
| | `collate` | `Collate` | Collation |
| | `prefix` | `Prefix` | Table prefix |
| | `excludedTables` | `ExcludedTables` | Excluded tables |
| | `includedTables` | `IncludedTables` | Included tables |
| `PhpInfo` | `version` | `Version` | PHP version |
| | `system` | `System` | OS name (`PHP_OS`) |
| | `integer` | `Integer` | Integer size (`PHP_INT_SIZE`) |
| `PluginInfo` | `version` | `Version` | Version of All-in-One WP Migration |
| `ServerInfo` | `htaccess` | `.htaccess` | Contents of `.htaccess` (Base64) |
| | `webConfig` | `web.config` | Contents of `web.config` (Base64) |
| `ReplaceInfo` | `oldValues` | `OldValues` | List of values to replace |
| | `newValues` | `NewValues` | List of replacement values |
| `CompressionInfo` | `enabled` | `Enabled` | Whether the archive is compressed |
| | `type` | `Type` | `gzip` or `bzip2` |

### MultisiteMetadata

| Property | Type | JSON key | Description |
|---|---|---|---|
| `network` | `bool` | `Network` | `true` for an export of the whole network, `false` for selected subsites (required) |
| `networks` | `list<array>` | `Networks` | List of networks (arrays) |
| `sites` | `list<SiteInfo>` | `Sites` | List of sites |
| `plugins` | `list<string>` | `Plugins` | Network-activated plugins |
| `admins` | `list<string>` | `Admins` | User names of the super admins |

### SiteInfo

| Property | JSON key | Description |
|---|---|---|
| `blogId` | `BlogID` | Site ID (1 for the main site) |
| `siteId` | `SiteID` | Network ID |
| `langId` | `LangID` | Language ID |
| `siteUrl` | `SiteURL` | Site URL |
| `homeUrl` | `HomeURL` | Home URL |
| `domain` | `Domain` | Domain |
| `path` | `Path` | Path |
| `plugins` | `Plugins` | Plugins active on the site |
| `template` | `Template` | `template` option |
| `stylesheet` | `Stylesheet` | `stylesheet` option |
| `uploads` | `Uploads` | `upload_path` option |
| `uploadsUrl` | `UploadsURL` | `upload_url_path` option |
| `wordPress` | `WordPress` | `SiteWordPressInfo` (`uploads`, `uploadsUrl`) |
