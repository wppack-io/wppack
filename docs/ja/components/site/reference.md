# Site リファレンス

[English](../../../components/site/reference.md) | 日本語

メソッドの一覧と、シングルサイトでの動作です。使い方は [Site](README.md) を参照してください。

## BlogContext

`BlogContextInterface` を実装しています。

| メソッド | WordPress 関数 | 説明 |
|---|---|---|
| `getCurrentBlogId(): int` | `get_current_blog_id()` | 現在のブログ ID |
| `getMainSiteId(): int` | `get_main_site_id()` | メインサイトのブログ ID |
| `isMultisite(): bool` | `is_multisite()` | マルチサイトかどうか |
| `isMainSite(): bool` | `is_main_site()` | 現在のサイトがメインサイトかどうか |
| `isSubdomainInstall(): bool` | `is_subdomain_install()` | サブドメイン型のマルチサイトかどうか |
| `isSwitched(): bool` | `ms_is_switched()` | 別のサイトに切り替えているかどうか |

## BlogSwitcher

`BlogSwitcherInterface` を実装しています。コンストラクタの引数は `BlogContextInterface $context = new BlogContext()` です。

| メソッド | 説明 |
|---|---|
| `switchToBlog(int $blogId): void` | サイトを切り替える |
| `restoreCurrentBlog(): void` | 切り替える前のサイトに戻す |
| `runInBlog(int $blogId, callable $callback): mixed` | 常にサイトを切り替えて、コールバックを実行する |
| `runInBlogIfNeeded(int $blogId, callable $callback): mixed` | 現在のサイトが対象のサイトと異なる場合だけ切り替えて、コールバックを実行する |

## SiteRepository

`SiteRepositoryInterface` を実装しています。

| メソッド | WordPress 関数 | 説明 |
|---|---|---|
| `findAll(array $args = []): array` | `get_sites()` | サイトの一覧を取得する（件数のデフォルトは 100 件） |
| `find(int $blogId): ?WP_Site` | `get_blog_details()` | ブログ ID でサイトを取得する |
| `findByUrl(string $domain, string $path = '/'): ?WP_Site` | `get_blog_id_from_url()`、`get_blog_details()` | ドメインとパスでサイトを取得する |
| `findBySlug(string $slug): ?WP_Site` | `get_id_from_blogname()`、`get_blog_details()` | スラッグでサイトを取得する |
| `getAllDomains(): array` | `get_sites()` | すべてのサイトのドメインを、重複を除いて取得する |
| `getMeta(int $blogId, string $key = '', bool $single = false): mixed` | `get_site_meta()` | サイトメタを取得する |
| `addMeta(int $blogId, string $key, mixed $value, bool $unique = false): ?int` | `add_site_meta()` | サイトメタを追加する（失敗した場合は `null`） |
| `updateMeta(int $blogId, string $key, mixed $value, mixed $previousValue = ''): int\|bool` | `update_site_meta()` | サイトメタを更新する |
| `deleteMeta(int $blogId, string $key, mixed $value = ''): bool` | `delete_site_meta()` | サイトメタを削除する |

## シングルサイトでの動作

シングルサイトに存在しない WordPress 関数は、`function_exists()` で確認してから呼び出します。そのため、すべてのクラスをシングルサイトでも使用できます。

| クラス | 動作 |
|---|---|
| `BlogContext` | `getCurrentBlogId()` と `getMainSiteId()` は `1`、`isMainSite()` は `true`、`isMultisite()`、`isSubdomainInstall()`、`isSwitched()` は `false` を返す |
| `BlogSwitcher` | `switchToBlog()` と `restoreCurrentBlog()` は何もしない。`runInBlog()` と `runInBlogIfNeeded()` は、コールバックをそのまま実行する |
| `SiteRepository` | `findAll()` と `getAllDomains()` は空の配列、`find()`、`findByUrl()`、`findBySlug()`、`addMeta()` は `null`、`updateMeta()` と `deleteMeta()` は `false` を返す。`getMeta()` は、`$single` が `true` の場合は空文字列、`false` の場合は空の配列を返す |

## WPPack での使用箇所

### BlogContextInterface

| パッケージ | クラス | 用途 |
|---|---|---|
| Messenger | `AddMultisiteStampMiddleware` | メッセージに現在のブログ ID を追加する |
| Security | `FormLoginAuthenticator` など | 認証トークンにブログ ID を関連付ける |
| Security（OAuth、SAML） | `CrossSiteRedirector` | サイト間のリダイレクトの要否を判定する |
| Security（Passkey） | `CeremonyManager` | メインサイトのブログ ID を取得する |
| Scheduler（EventBridge） | `MultisiteScheduleGroupResolver` | サイトごとのグループ名を決定する |
| Media | `StorageLocator` | マルチサイトのアップロード先のパスを決定する |
| Monitoring | `MonitoringController` など | マルチサイトで必要な権限を判定する |
| MultisiteUrlFixer | `UrlFixerSubscriber` | WordPress を `/wp` に配置した環境で、URL を変更する |
| RoleProvisioningPlugin | `RoleProvisioner` | メインサイトのロールを付与するかどうかを判定する |
| ScimPlugin | `ScimPlugin`、`ScimSettingsController` | エンドポイントをメインサイトに限定し、メインサイトの REST API の URL を生成する |

### BlogSwitcherInterface

| パッケージ | クラス | 用途 |
|---|---|---|
| S3StoragePlugin | `GenerateThumbnailsHandler` | アップロード先のサイトでサムネイルを生成する |
| S3StoragePlugin | `AttachmentRegistrar` | アップロード先のサイトで添付ファイルを登録する |

### SiteRepositoryInterface

| パッケージ | クラス | 用途 |
|---|---|---|
| Security（OAuth、SAML） | `CrossSiteRedirector` | URL からブログ ID を取得し、許可するドメインを判定する |
| S3StoragePlugin | `AttachmentRegistrar` | アップロード先のサイトが存在するかどうかを確認する |
| RoleProvisioningPlugin | `RoleProvisioningSettingsController` | 設定画面のサイトの一覧を取得する |
