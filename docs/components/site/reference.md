# Site reference

English | [日本語](../../ja/components/site/reference.md)

Lists the methods and the behavior on a single site. For how to use them, see [Site](README.md).

## BlogContext

Implements `BlogContextInterface`.

| Method | WordPress function | Description |
|---|---|---|
| `getCurrentBlogId(): int` | `get_current_blog_id()` | Current blog ID |
| `getMainSiteId(): int` | `get_main_site_id()` | Blog ID of the main site |
| `isMultisite(): bool` | `is_multisite()` | Whether this is a multisite |
| `isMainSite(): bool` | `is_main_site()` | Whether the current site is the main site |
| `isSubdomainInstall(): bool` | `is_subdomain_install()` | Whether the multisite uses subdomains |
| `isSwitched(): bool` | `ms_is_switched()` | Whether another site is switched to |

## BlogSwitcher

Implements `BlogSwitcherInterface`. The constructor argument is `BlogContextInterface $context = new BlogContext()`.

| Method | Description |
|---|---|
| `switchToBlog(int $blogId): void` | Switch to a site |
| `restoreCurrentBlog(): void` | Return to the site before the switch |
| `runInBlog(int $blogId, callable $callback): mixed` | Always switch the site, then run the callback |
| `runInBlogIfNeeded(int $blogId, callable $callback): mixed` | Switch only if the current site is not the target site, then run the callback |

## SiteRepository

Implements `SiteRepositoryInterface`.

| Method | WordPress function | Description |
|---|---|---|
| `findAll(array $args = []): array` | `get_sites()` | Get a list of sites (100 by default) |
| `find(int $blogId): ?WP_Site` | `get_blog_details()` | Get a site by blog ID |
| `findByUrl(string $domain, string $path = '/'): ?WP_Site` | `get_blog_id_from_url()`, `get_blog_details()` | Get a site by domain and path |
| `findBySlug(string $slug): ?WP_Site` | `get_id_from_blogname()`, `get_blog_details()` | Get a site by slug |
| `getAllDomains(): array` | `get_sites()` | Get the domains of all sites, without duplicates |
| `getMeta(int $blogId, string $key = '', bool $single = false): mixed` | `get_site_meta()` | Get site meta |
| `addMeta(int $blogId, string $key, mixed $value, bool $unique = false): ?int` | `add_site_meta()` | Add site meta (`null` on failure) |
| `updateMeta(int $blogId, string $key, mixed $value, mixed $previousValue = ''): int\|bool` | `update_site_meta()` | Update site meta |
| `deleteMeta(int $blogId, string $key, mixed $value = ''): bool` | `delete_site_meta()` | Delete site meta |

## Behavior on a single site

WordPress functions that do not exist on a single site are checked with `function_exists()` before they are called, so all classes can be used on a single site.

| Class | Behavior |
|---|---|
| `BlogContext` | `getCurrentBlogId()` and `getMainSiteId()` return `1`, `isMainSite()` returns `true`, and `isMultisite()`, `isSubdomainInstall()` and `isSwitched()` return `false` |
| `BlogSwitcher` | `switchToBlog()` and `restoreCurrentBlog()` do nothing. `runInBlog()` and `runInBlogIfNeeded()` just run the callback |
| `SiteRepository` | `findAll()` and `getAllDomains()` return an empty array, `find()`, `findByUrl()`, `findBySlug()` and `addMeta()` return `null`, and `updateMeta()` and `deleteMeta()` return `false`. `getMeta()` returns an empty string if `$single` is `true`, and an empty array if it is `false` |

## Uses in WPPack

### BlogContextInterface

| Package | Class | Purpose |
|---|---|---|
| Messenger | `AddMultisiteStampMiddleware` | Adds the current blog ID to messages |
| Security | `FormLoginAuthenticator` and others | Associates the blog ID with the authentication token |
| Security (OAuth, SAML) | `CrossSiteRedirector` | Decides whether to redirect between sites |
| Security (Passkey) | `CeremonyManager` | Gets the blog ID of the main site |
| Scheduler (EventBridge) | `MultisiteScheduleGroupResolver` | Determines the group name of each site |
| Media | `StorageLocator` | Determines the upload path on a multisite |
| Monitoring | `MonitoringController` and others | Determines the capability required on a multisite |
| MultisiteUrlFixer | `UrlFixerSubscriber` | Changes URLs where WordPress is installed in `/wp` |
| RoleProvisioningPlugin | `RoleProvisioner` | Decides whether to assign a role on the main site |
| ScimPlugin | `ScimPlugin`, `ScimSettingsController` | Limits the endpoints to the main site and builds the REST API URLs of the main site |

### BlogSwitcherInterface

| Package | Class | Purpose |
|---|---|---|
| S3StoragePlugin | `GenerateThumbnailsHandler` | Generates thumbnails on the site of the upload |
| S3StoragePlugin | `AttachmentRegistrar` | Registers attachments on the site of the upload |

### SiteRepositoryInterface

| Package | Class | Purpose |
|---|---|---|
| Security (OAuth, SAML) | `CrossSiteRedirector` | Gets the blog ID from a URL and determines the allowed domains |
| S3StoragePlugin | `AttachmentRegistrar` | Checks that the site of the upload exists |
| RoleProvisioningPlugin | `RoleProvisioningSettingsController` | Gets the list of sites for the settings page |
