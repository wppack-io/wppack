# Site component

English | [日本語](../../ja/components/site/README.md)

**Package:** `wppack/site`
**Namespace:** `WPPack\Component\Site\`
**Category:** Identity & Security

This component provides object-oriented access to WordPress multisite: state queries, blog switching, and site lookup. It falls back gracefully on single-site installs.

## Installation

```bash
composer require wppack/site
```

## Basic concepts

### Before (plain WordPress)

```php
// Read the state directly
$blogId = get_current_blog_id();
$isMultisite = is_multisite();

// Switch blogs by hand — risky if you forget to restore or an exception is thrown
switch_to_blog(2);
$name = get_option('blogname');
restore_current_blog();

// Look up sites
$sites = get_sites();
$site = get_blog_details(2);
$blogId = get_blog_id_from_url('example.com');
```

### After (WPPack)

```php
use WPPack\Component\Site\BlogContextInterface;
use WPPack\Component\Site\BlogSwitcherInterface;
use WPPack\Component\Site\SiteRepositoryInterface;

public function __construct(
    private readonly BlogContextInterface $blogContext,
    private readonly BlogSwitcherInterface $blogSwitcher,
    private readonly SiteRepositoryInterface $siteRepository,
) {}

// State queries — through an interface
$blogId = $this->blogContext->getCurrentBlogId();

// Safe blog switching — restored automatically with try/finally
$name = $this->blogSwitcher->runInBlog(2, fn () => get_option('blogname'));

// Site lookup — null if not found
$site = $this->siteRepository->find(2);
```

## BlogContext

Provides read-only access to the current multisite state.

### Methods

| Method | Description | WordPress function |
|---------|------|----------------|
| `getCurrentBlogId(): int` | Get the current blog ID | `get_current_blog_id()` |
| `getMainSiteId(): int` | Get the main site ID | `get_main_site_id()` |
| `isMultisite(): bool` | Whether this is a multisite install | `is_multisite()` |
| `isMainSite(): bool` | Whether the current blog is the main site | `is_main_site()` |
| `isSubdomainInstall(): bool` | Whether the multisite uses subdomains | `is_subdomain_install()` |
| `isSwitched(): bool` | Whether another blog is switched to | `ms_is_switched()` |

### Usage

```php
use WPPack\Component\Site\BlogContext;

$context = new BlogContext();

$blogId = $context->getCurrentBlogId();   // 1
$context->isMultisite();                  // true / false
$context->isMainSite();                   // true / false
$context->isSubdomainInstall();           // true (on a subdomain install)
$context->isSwitched();                   // false (unless switched)
```

> [!NOTE]
> `isSwitched()` always returns `false` where `ms_is_switched()` does not exist (single site).

## BlogSwitcher

The constructor argument is `BlogContextInterface $context = new BlogContext()`.

Switches the blog context safely with callbacks. Because it uses `try/finally`, the original blog is restored even if an exception is thrown.

### Methods

| Method | Description |
|---------|------|
| `switchToBlog(int $blogId): void` | Switch the blog context |
| `restoreCurrentBlog(): void` | Return to the previous blog context |
| `runInBlog(int $blogId, callable $callback): mixed` | Always switch the blog, then run the callback |
| `runInBlogIfNeeded(int $blogId, callable $callback): mixed` | Switch only if the target blog is not the current blog |

### `runInBlog` vs `runInBlogIfNeeded`

| | `runInBlog` | `runInBlogIfNeeded` |
|---|---|---|
| Current blog = target blog | **Switches** | **Does not switch** |
| Current blog ≠ target blog | Switches | Switches |
| Use | When you always need a clean context | When performance matters (avoids unnecessary switches) |

`runInBlogIfNeeded` calls `BlogContextInterface::getCurrentBlogId()` internally and runs the callback directly if the IDs match. It is useful when the target blog varies at run time, as in asynchronous message handling.

### Usage

Basic usage:

```php
use WPPack\Component\Site\BlogSwitcher;

$switcher = new BlogSwitcher();

// Get an option of blog 2
$name = $switcher->runInBlog(2, fn () => get_option('blogname'));

// Skip the switch if the current blog is 2, otherwise switch
$name = $switcher->runInBlogIfNeeded(2, fn () => get_option('blogname'));
```

Exception safety:

```php
// restore_current_blog() is called automatically even if an exception is thrown
try {
    $switcher->runInBlog(3, function () {
        // Some work...
        throw new \RuntimeException('error');
    });
} catch (\RuntimeException) {
    // The original blog is already restored here
}
```

Direct switch/restore:

```php
// For use cases that do not fit in a callback
// Always call restoreCurrentBlog() in try/finally
$switcher->switchToBlog(2);
try {
    $name = get_option('blogname');
    $url = get_option('siteurl');
    // Work that spans several method calls...
} finally {
    $switcher->restoreCurrentBlog();
}
```

> [!WARNING]
> When you use `switchToBlog()` / `restoreCurrentBlog()` directly, always guarantee the call to `restoreCurrentBlog()` with `try/finally`. A forgotten restore corrupts global state. If the work fits in a callback, prefer `runInBlog()` / `runInBlogIfNeeded()`.

Single site:

```php
// If switch_to_blog() does not exist, the callback runs as is
$result = $switcher->runInBlog(1, fn () => 'ok');
// => 'ok'
```

## SiteRepository

Looks up site information on a multisite install. Returns `null` if a site is not found.

### Methods

| Method | Description | WordPress function |
|---------|------|----------------|
| `findAll(array $args = []): array` | Get sites (accepts `get_sites()` arguments; like `get_sites()`, returns up to 100 by default) | `get_sites()` |
| `find(int $blogId): ?WP_Site` | Get a site by blog ID | `get_blog_details()` |
| `findByUrl(string $domain, string $path = '/'): ?WP_Site` | Get a site by domain and path | `get_blog_id_from_url()` + `get_blog_details()` |
| `findBySlug(string $slug): ?WP_Site` | Get a site by slug | `get_id_from_blogname()` + `get_blog_details()` |
| `getAllDomains(): array` | List the unique domains of all sites | `get_sites()` + deduplication |
| `getMeta(int $blogId, string $key = '', bool $single = false): mixed` | Get site meta | `get_site_meta()` |
| `addMeta(int $blogId, string $key, mixed $value, bool $unique = false): ?int` | Add site meta (`null` on failure) | `add_site_meta()` |
| `updateMeta(int $blogId, string $key, mixed $value, mixed $previousValue = ''): int\|bool` | Update site meta | `update_site_meta()` |
| `deleteMeta(int $blogId, string $key, mixed $value = ''): bool` | Delete site meta | `delete_site_meta()` |

### Usage

```php
use WPPack\Component\Site\SiteRepository;

$repository = new SiteRepository();

// Get sites (up to 100)
$sites = $repository->findAll();

// Get all sites (no limit)
$sites = $repository->findAll(['number' => 0]);

// Get sites by condition
$sites = $repository->findAll(['public' => 1, 'number' => 10]);

// Get by ID
$site = $repository->find(2);
// => WP_Site | null

// Get a site from a URL
$site = $repository->findByUrl('example.com', '/blog/');
// => WP_Site | null

// Get a site from a slug
$site = $repository->findBySlug('myblog');
// => WP_Site | null

// List all domains
$domains = $repository->getAllDomains();
// => ['example.com', 'sub.example.com']

// Meta operations
$repository->addMeta($blogId, 'custom_key', 'value');
$value = $repository->getMeta($blogId, 'custom_key', single: true);
$repository->updateMeta($blogId, 'custom_key', 'new_value');
$repository->deleteMeta($blogId, 'custom_key');
```

`findAll()` returns only a list of `WP_Site`. If you pass the `get_sites()` arguments `'count' => true` or `'fields' => 'ids'`, the result is an empty array.

## DI patterns

The classes of the Site component are used in two DI patterns.

### 1. Standalone (default value pattern)

Give the constructor arguments default values, so the class works without a DI container. Most other components use this pattern.

```php
use WPPack\Component\Site\BlogContext;
use WPPack\Component\Site\BlogContextInterface;

final readonly class AddMultisiteStampMiddleware
{
    public function __construct(
        private BlogContextInterface $blogContext = new BlogContext(),
    ) {}
}
```

In tests, you can inject a mock:

```php
$mock = $this->createMock(BlogContextInterface::class);
$mock->method('getCurrentBlogId')->willReturn(3);

$middleware = new AddMultisiteStampMiddleware($mock);
```

### 2. Managed by the DI container (required argument pattern)

Where a DI container is always available, as in plugin packages, make the interface a required argument.

```php
use WPPack\Component\Site\BlogSwitcherInterface;

final readonly class GenerateThumbnailsHandler
{
    public function __construct(
        private BlogSwitcherInterface $blogSwitcher,
        // ... other dependencies
    ) {}
}
```

The Site component does not ship a service provider. Register the interfaces you use in the container:

```php
use WPPack\Component\DependencyInjection\Reference;
use WPPack\Component\Site\BlogContext;
use WPPack\Component\Site\BlogContextInterface;
use WPPack\Component\Site\BlogSwitcher;
use WPPack\Component\Site\BlogSwitcherInterface;
use WPPack\Component\Site\SiteRepository;
use WPPack\Component\Site\SiteRepositoryInterface;

$builder->register(BlogContextInterface::class, BlogContext::class);
$builder->register(BlogSwitcherInterface::class, BlogSwitcher::class)
    ->addArgument(new Reference(BlogContextInterface::class));
$builder->register(SiteRepositoryInterface::class, SiteRepository::class);
```

### Which to use

| Pattern | When to use | Examples |
|---------|---------|---|
| Default value | Component packages (should work without a DI container) | Messenger, Security, Scheduler |
| Required argument | Plugin packages (a DI container is assumed) | S3StoragePlugin |

## Packages that use this component

Several packages use the Site component. The main uses are listed below.

### Uses of BlogContextInterface

| Component | Class | Purpose |
|---------------|-------|------|
| Messenger | `AddMultisiteStampMiddleware` | Stamps messages with the current blog ID |
| Security | `FormLoginAuthenticator` and others | Associates the blog ID with the authentication token |
| Scheduler | `MultisiteScheduleGroupResolver` | Resolves the EventBridge group name of each blog |
| Media | `StorageLocator` | Determines the multisite upload path structure |
| Monitoring | `MonitoringController` and others | Determines the capability required on multisite |
| Security/Passkey | `CeremonyManager` | Gets the ID of the main site |
| Security/OAuth | `CrossSiteRedirector` | Decides on cross-site OAuth redirects |
| Security/SAML | `CrossSiteRedirector` | Decides on cross-site SAML redirects |
| MultisiteUrlFixer | `UrlFixerSubscriber` | Rewrites URLs when WordPress is in the `/wp` subdirectory (`isMainSite` / `isSubdomainInstall`) |
| RoleProvisioningPlugin | `RoleProvisioner` | Decides whether to assign a role on the main site |
| ScimPlugin | `ScimPlugin` / `ScimSettingsController` | Limits the SCIM endpoints to the main site and builds REST URLs from the main site |

### Uses of BlogSwitcherInterface

| Component | Class | Purpose |
|---------------|-------|------|
| S3StoragePlugin | `GenerateThumbnailsHandler` | Generates thumbnails in the correct blog context |
| S3StoragePlugin | `AttachmentRegistrar` | Registers attachments in the correct blog context |
| SqsMessenger | `SqsEventHandler` | Handles messages on Lambda in the correct blog context |

### Uses of SiteRepositoryInterface

| Component | Class | Purpose |
|---------------|-------|------|
| Security/OAuth | `CrossSiteRedirector` | Resolves a URL to a blog ID and checks allowed domains |
| Security/SAML | `CrossSiteRedirector` | Resolves a URL to a blog ID and checks allowed domains |
| S3StoragePlugin | `AttachmentRegistrar` | Checks that the site of an upload exists |
| RoleProvisioningPlugin | `RoleProvisioningSettingsController` | Lists the sites on the settings screen |

## Main classes

| Interface | Implementation | Description |
|----------------|------|------|
| `BlogContextInterface` | `BlogContext` | Read-only queries of the multisite state |
| `BlogSwitcherInterface` | `BlogSwitcher` | Blog context switching (direct / callback) |
| `SiteRepositoryInterface` | `SiteRepository` | Site information lookup |

## Behavior on a single site

WordPress functions that do not exist on a single site are checked with `function_exists()` before they are called, so all classes work without errors on a single site.

| Class | Behavior on a single site |
|-------|---------------------|
| `BlogContext` | `getCurrentBlogId()` → `1`, `getMainSiteId()` → `1`, `isMultisite()` → `false`, `isMainSite()` → `true`, `isSubdomainInstall()` → `false`, `isSwitched()` → `false` |
| `BlogSwitcher` | If `switch_to_blog()` does not exist, `switchToBlog()` and `restoreCurrentBlog()` do nothing, and the callback methods just run the callback |
| `SiteRepository` | If the multisite functions do not exist, lists are empty arrays, lookups and `addMeta()` return `null`, and `updateMeta()` / `deleteMeta()` return `false`. `getMeta()` returns an empty string if `$single` is `true`, and an empty array if it is `false` |
