# Hook

English | [日本語](../../ja/components/hook/README.md)

Registers WordPress hooks (actions and filters) with PHP attributes. Instead of calling `add_action()` and `add_filter()`, you add an attribute to the method that does the work. Frequently used hooks have a dedicated attribute (a named hook attribute), so you do not write their names as strings.

> [!NOTE]
> For new code, use the [EventDispatcher](../event-dispatcher/README.md) component instead. The Hook component is available for existing code and for hook definitions based on named hook attributes.

## Where to start

| Goal | Page |
|---|---|
| Learn the basic usage | [Register your first hook](#register-your-first-hook) on this page |
| Find the attribute for a hook | [Attributes by area](#attributes-by-area) on this page |
| Register hooks in services of the DI container | [Register with the DI container](#register-with-the-di-container) on this page |
| Run a callback only under a condition | [Conditional execution](#conditional-execution) on this page |
| Create your own attributes, or check the naming rules | [Named hook conventions](named-hook-conventions.md) |
| See examples for the admin, menus, profiles and more | [Examples](examples.md) |
| Look up the registration flow and the classes | [Reference](reference.md) |

## Installation

```bash
composer require wppack/hook
```

## Register your first hook

This example adds text after the content of posts and loads the stylesheet of the theme.

### 1. Create a subscriber

A class with methods for hooks is called a subscriber. Add the attributes to public methods.

```php
use WPPack\Component\Hook\Attribute\Templating\Filter\TheContentFilter;
use WPPack\Component\Hook\Attribute\Theme\Action\WpEnqueueScriptsAction;

final class ThemeSubscriber
{
    #[TheContentFilter(priority: 20)]
    public function appendText(string $content): string
    {
        return $content . '<p>Additional content</p>';
    }

    #[WpEnqueueScriptsAction]
    public function enqueueAssets(): void
    {
        wp_enqueue_style('theme-style', get_stylesheet_uri());
    }
}
```

### 2. Register it with WordPress

```php
use WPPack\Component\Hook\HookDiscovery;
use WPPack\Component\Hook\HookRegistry;

$registry = new HookRegistry();
$discovery = new HookDiscovery($registry);

$discovery->register(new ThemeSubscriber());

// Register all discovered hooks with WordPress
$registry->register();
```

Calling `$discovery->apply()` instead of `$registry->register()` has the same result.

## Named hook attributes

All named hook attributes accept the optional `priority` argument (`int`, default `10`). The tables on the pages omit it and show only the other arguments.

### Lifecycle

The namespace is `WPPack\Component\Hook\Attribute\Action`.

| Attribute | WordPress hook |
|---|---|
| `#[PluginsLoadedAction]` | `plugins_loaded` |
| `#[AfterSetupThemeAction]` | `after_setup_theme` |
| `#[InitAction]` | `init` |
| `#[WpLoadedAction]` | `wp_loaded` |
| `#[AdminInitAction]` | `admin_init` |

### Attributes by area

| Area | Hooks |
|---|---|
| [Admin](admin.md) | The WordPress admin (menus, notices, assets, list columns and the admin bar) |
| [Ajax](ajax.md) | The requests to `admin-ajax.php` |
| [Block](block.md) | The block editor (assets, categories, registration and rendering) |
| [Comment](comment.md) | Comments (approval, submission, editing and deletion) |
| [DashboardWidget](dashboard-widget.md) | The dashboard |
| [Database](database.md) | The database (queries and schema updates) |
| [Escaper](escaper.md) | The output of the escaping functions |
| [Feed](feed.md) | The feeds (RSS 2.0, RSS 0.92 and Atom) |
| [Filesystem](filesystem.md) | The filesystem and the upload directory |
| [HttpClient](http-client.md) | The WordPress HTTP API (requests, responses and SSL verification) |
| [Mailer](mailer.md) | Sending mail (`wp_mail()`) |
| [Media](media.md) | Media (uploads, image processing, the media library and display) |
| [NavigationMenu](navigation-menu.md) | Navigation menus (display, menu items and menu management) |
| [Nonce](nonce.md) | Nonces |
| [OEmbed](oembed.md) | oEmbed (providers, requests and embed HTML) |
| [Option](option.md) | Options (reading, saving and site options) |
| [Plugin](plugin.md) | Plugins (activation, loading, updates and the plugin list) |
| [PostType](post-type.md) | Posts (saving, deletion and status changes) |
| [Privacy](privacy.md) | The personal data export |
| [Query](query.md) | Post queries (`WP_Query`) |
| [Rest](rest.md) | The REST API |
| [Role](role.md) | Capabilities and roles |
| [Routing](routing.md) | Rewrite rules, request parsing and template selection |
| [Sanitizer](sanitizer.md) | Sanitization (metadata, input values, term names and login names) |
| [Scheduler](scheduler.md) | WP-Cron (running, scheduling and unscheduling events) |
| [Security](security.md) | Authentication, passwords and capabilities |
| [Setting](setting.md) | The pages under the "Settings" menu |
| [Shortcode](shortcode.md) | Shortcodes |
| [SiteHealth](site-health.md) | Site Health |
| [Taxonomy](taxonomy.md) | Taxonomies and terms |
| [Templating](templating.md) | The content and title of posts |
| [Theme](theme.md) | Themes (assets, output, the Customizer and CSS classes) |
| [Transient](transient.md) | Transients (reading, saving and site transients) |
| [Translation](translation.md) | Translations and locales |
| [User](user.md) | Users (registration, profiles, deletion and multisite) |
| [Widget](widget.md) | Widgets and sidebars |

### Hooks without a dedicated attribute

Pass the hook name to the generic `#[Action]` and `#[Filter]`.

```php
use WPPack\Component\Hook\Attribute\Action;
use WPPack\Component\Hook\Attribute\Filter;

final class GenericSubscriber
{
    #[Action('comment_form_after', priority: 20)]
    public function afterCommentForm(): void
    {
        echo '<p>Comments are reviewed before they are published.</p>';
    }

    #[Filter('comment_text')]
    public function filterCommentText(string $text): string
    {
        return trim($text);
    }
}
```

| Argument | Type | Default | Description |
|---|---|---|---|
| `hook` | `string` | (required) | Hook name |
| `priority` | `int` | `10` | Priority of the callback |

## Callback arguments

The number of arguments registered with WordPress (`accepted_args`) comes from the number of parameters of the method. You can declare only the arguments you need, starting from the first.

The callbacks are called from code with `strict_types=1`, so scalar types are not converted implicitly. Match the parameter types to the values that WordPress passes. For example, `delete_comment` passes the comment ID as a string, so declaring `int $commentId` throws a `TypeError`.

## Priority and multiple hooks

Methods run in ascending order of `priority`. You can also add several attributes to one method.

```php
use WPPack\Component\Hook\Attribute\PostType\Action\DeletePostAction;
use WPPack\Component\Hook\Attribute\PostType\Action\SavePostAction;

final class PostCacheSubscriber
{
    #[SavePostAction(priority: 5)]
    public function recordEditor(int $postId): void
    {
        update_post_meta($postId, '_last_editor', get_current_user_id());
    }

    // On save, runs after recordEditor()
    #[SavePostAction(priority: 15)]
    #[DeletePostAction]
    public function clearCache(int $postId): void
    {
        delete_transient("post_data_{$postId}");
    }
}
```

## Register with the DI container

With `#[AsHookSubscriber]` on the class, `RegisterHookSubscribersPass` finds the service as a subscriber. This requires `wppack/dependency-injection`.

```php
use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\Hook\Attribute\PostType\Action\SavePostAction;

#[AsHookSubscriber]
final class ContentSubscriber
{
    public function __construct(
        private readonly PostRepository $postRepository,
    ) {}

    #[SavePostAction]
    public function onSavePost(int $postId, \WP_Post $post, bool $update): void
    {
        $this->postRepository->invalidateCache($postId);
    }
}
```

Register the services with `HookServiceProvider` and add the compiler pass.

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\Hook\DependencyInjection\HookServiceProvider;
use WPPack\Component\Hook\DependencyInjection\RegisterHookSubscribersPass;
use WPPack\Component\Hook\HookDiscovery;

$builder = new ContainerBuilder();
(new HookServiceProvider())->register($builder);
$builder->addCompilerPass(new RegisterHookSubscribersPass());

$builder->register(PostRepository::class);
$builder->register(ContentSubscriber::class)->autowire();

$container = $builder->compile();

// Getting HookDiscovery registers the hooks of all subscribers with WordPress
$container->get(HookDiscovery::class);
```

- Instead of `#[AsHookSubscriber]`, you can add the `hook.subscriber` tag (`RegisterHookSubscribersPass::TAG`) to the service.
- The hooks are not registered until you get `HookDiscovery`. In a plugin, get it in `boot()`.
- Getting `HookDiscovery` also instantiates all subscribers.
- The hooks are registered only once, even when several plugins add the compiler pass to the same container.

## Conditional execution

Add an attribute that implements `ConditionInterface` to a method, and the method runs only when `isSatisfied()` returns `true`. The condition is evaluated each time the hook fires, not when the hook is registered.

```php
use WPPack\Component\Hook\Attribute\Condition\ConditionInterface;
use WPPack\Component\Hook\Attribute\Templating\Filter\TheContentFilter;

#[\Attribute(\Attribute::TARGET_METHOD)]
final class IsSingularCondition implements ConditionInterface
{
    public function isSatisfied(): bool
    {
        return is_singular();
    }
}

final class ArticleSubscriber
{
    #[TheContentFilter]
    #[IsSingularCondition]
    public function appendNotice(string $content): string
    {
        return $content . '<p>Additional content</p>';
    }
}
```

- With several conditions, all of them must be satisfied. The conditions apply to every hook of the method.
- When a condition is not satisfied, a filter returns its first argument unchanged and an action does nothing.
- The component does not include any condition attributes. Create the ones you need.

## Placement of subscribers

In a plugin or theme, we recommend `src/Hook/Subscriber/`.

```
src/
└── Hook/
    └── Subscriber/
        ├── AssetSubscriber.php
        ├── SecuritySubscriber.php
        └── SeoSubscriber.php
```

To separate them by area, use a directory named after the area, such as `src/Admin/Subscriber/` or `src/Media/Subscriber/`. For details, see the [plugin development guide](../../guides/plugin-development.md) and the [theme development guide](../../guides/theme-development.md).
