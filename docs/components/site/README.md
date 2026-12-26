# Site

English | [日本語](../../ja/components/site/README.md)

Works with WordPress multisite: checks its state, switches between sites and searches for sites. The same code also works on a single site.

## Where to start

| Goal | Page |
|---|---|
| Run code on another site | [Running your first code on another site](#running-your-first-code-on-another-site) and [Switching sites](#switching-sites) on this page |
| Check the current site and the state of the multisite | [Checking the multisite state](#checking-the-multisite-state) on this page |
| Search for sites, work with site meta | [Searching for sites](#searching-for-sites) on this page |
| Use it with a DI container, or replace it with a mock in tests | [Injecting it as a dependency](#injecting-it-as-a-dependency) on this page |
| Look up the methods and the behavior on a single site | [Reference](reference.md) |

## Installation

```bash
composer require wppack/site
```

## Running your first code on another site

This example gets the name of the site with blog ID 2. After the callback has run, the original site is restored automatically.

```php
use WPPack\Component\Site\BlogSwitcher;

$switcher = new BlogSwitcher();

$name = $switcher->runInBlog(2, static fn() => get_option('blogname'));
```

The original site is also restored if the callback throws an exception.

## Switching sites

| | `runInBlog()` | `runInBlogIfNeeded()` |
|---|---|---|
| The current site is the target site | Switches | Does not switch |
| The current site is not the target site | Switches | Switches |
| Use | Always switch the site before running | Avoid unnecessary switches |

`runInBlogIfNeeded()` suits cases where the target site is only known at run time, as in asynchronous message handling.

```php
$name = $switcher->runInBlogIfNeeded(2, static fn() => get_option('blogname'));
```

If the work does not fit in a callback, use `switchToBlog()` and `restoreCurrentBlog()`.

```php
$switcher->switchToBlog(2);
try {
    $name = get_option('blogname');
    $url = get_option('siteurl');
} finally {
    $switcher->restoreCurrentBlog();
}
```

> [!WARNING]
> Always call `restoreCurrentBlog()` in `finally`. If the original site is not restored, the code that follows runs on the other site. If the work fits in a callback, `runInBlog()` or `runInBlogIfNeeded()` is recommended.

## Checking the multisite state

```php
use WPPack\Component\Site\BlogContext;

$context = new BlogContext();

$context->getCurrentBlogId();    // Current blog ID
$context->getMainSiteId();       // Blog ID of the main site
$context->isMultisite();         // Whether this is a multisite
$context->isMainSite();          // Whether the current site is the main site
$context->isSubdomainInstall();  // Whether the multisite uses subdomains
$context->isSwitched();          // Whether another site is switched to
```

## Searching for sites

```php
use WPPack\Component\Site\SiteRepository;

$repository = new SiteRepository();

// Lists (list<WP_Site>)
$sites = $repository->findAll();                                  // Up to 100
$sites = $repository->findAll(['number' => 0]);                   // No limit
$sites = $repository->findAll(['public' => 1, 'number' => 10]);

// One site (WP_Site|null)
$site = $repository->find(2);
$site = $repository->findByUrl('example.com', '/blog/');
$site = $repository->findBySlug('myblog');

// Domains of all sites, without duplicates
$domains = $repository->getAllDomains();  // ['example.com', 'sub.example.com']

// Site meta
$repository->addMeta($blogId, 'custom_key', 'value');
$value = $repository->getMeta($blogId, 'custom_key', single: true);
$repository->updateMeta($blogId, 'custom_key', 'new_value');
$repository->deleteMeta($blogId, 'custom_key');
```

`findAll()` takes the arguments of `get_sites()`. It returns only `WP_Site` objects, so `'count' => true` or `'fields' => 'ids'` gives an empty array.

## Injecting it as a dependency

In your classes, use `BlogContextInterface`, `BlogSwitcherInterface` and `SiteRepositoryInterface` in type declarations.

### Without a DI container

Give the constructor argument a default value.

```php
use WPPack\Component\Site\BlogContext;
use WPPack\Component\Site\BlogContextInterface;

final readonly class SiteStamp
{
    public function __construct(
        private BlogContextInterface $blogContext = new BlogContext(),
    ) {}

    public function blogId(): int
    {
        return $this->blogContext->getCurrentBlogId();
    }
}
```

In tests, pass a mock.

```php
$context = $this->createMock(BlogContextInterface::class);
$context->method('getCurrentBlogId')->willReturn(3);

$stamp = new SiteStamp($context);
```

### With a DI container

Where a DI container is always available, as in a plugin, make the interface a required argument. This component has no service provider, so register the interfaces you use in the container.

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
