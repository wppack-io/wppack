# Hook Component

English | [日本語](../../ja/components/hook/README.md)

**Package:** `wppack/hook`
**Namespace:** `WPPack\Component\Hook\`
**Category:** Substrate (Runtime)

A component that manages WordPress hooks (actions and filters) with attributes. PHP 8 attributes make hook registration type-safe and declarative. The component provides auto-discovery, conditional execution, and named hook attributes for common WordPress hooks.

> [!NOTE]
> For new code, use the [EventDispatcher](../event-dispatcher/README.md) component instead. The Hook component is available for existing code and for hook definitions based on named hook attributes.

## Installation

```bash
composer require wppack/hook
```

## Basic concept

### Before (traditional WordPress)

```php
add_action('init', 'my_init_function', 10);
add_filter('the_content', 'my_content_filter', 20);
add_action('wp_enqueue_scripts', 'my_enqueue_function');

function my_init_function() {
    register_post_type('custom', [...]);
}

function my_content_filter($content) {
    return $content . '<p>Additional content</p>';
}

function my_enqueue_function() {
    wp_enqueue_style('theme-style', get_stylesheet_uri());
}
```

### After (WPPack)

```php
use WPPack\Component\Hook\Attribute\Action\InitAction;
use WPPack\Component\Hook\Attribute\Templating\Filter\TheContentFilter;
use WPPack\Component\Hook\Attribute\Theme\Action\WpEnqueueScriptsAction;

final class ThemeManager
{
    #[InitAction]
    public function initialize(): void
    {
        register_post_type('custom', [...]);
    }

    #[TheContentFilter(priority: 20)]
    public function enhanceContent(string $content): string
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

## Attributes

### Generic attributes

#### `#[Action]`

Registers a WordPress action hook.

```php
use WPPack\Component\Hook\Attribute\Action;

#[Action(hook: 'wp_loaded', priority: 20)]
public function onWpLoaded(): void
{
    // ...
}
```

| Parameter | Type | Default | Description |
|-----------|------|---------|------|
| `hook` | `string` | (required) | Hook name |
| `priority` | `int` | `10` | Execution priority |

#### `#[Filter]`

Registers a WordPress filter hook. The method must return a value.

```php
use WPPack\Component\Hook\Attribute\Filter;

#[Filter(hook: 'the_title', priority: 10)]
public function filterTitle(string $title, int $postId): string
{
    return strtoupper($title);
}
```

| Parameter | Type | Default | Description |
|-----------|------|---------|------|
| `hook` | `string` | (required) | Hook name |
| `priority` | `int` | `10` | Execution priority |

### Named hook attributes

With named hook attributes you do not write the hook name as a string. You get type safety and IDE completion.

All named hook attributes are part of the Hook component and live in one subdirectory per component. See these pages for the named hooks of each component:

| Component | Page |
|--------------|------------|
| Admin | [admin.md](./admin.md) |
| Ajax | [ajax.md](./ajax.md) |
| Block | [block.md](./block.md) |
| Comment | [comment.md](./comment.md) |
| DashboardWidget | [dashboard-widget.md](./dashboard-widget.md) |
| Database | [database.md](./database.md) |
| Escaper | [escaper.md](./escaper.md) |
| Feed | [feed.md](./feed.md) |
| Filesystem | [filesystem.md](./filesystem.md) |
| HttpClient | [http-client.md](./http-client.md) |
| Mailer | [mailer.md](./mailer.md) |
| Media | [media.md](./media.md) |
| NavigationMenu | [navigation-menu.md](./navigation-menu.md) |
| Nonce | [nonce.md](./nonce.md) |
| OEmbed | [oembed.md](./oembed.md) |
| Option | [option.md](./option.md) |
| Plugin | [plugin.md](./plugin.md) |
| PostType | [post-type.md](./post-type.md) |
| Query | [query.md](./query.md) |
| Rest | [rest.md](./rest.md) |
| Role | [role.md](./role.md) |
| Routing | [routing.md](./routing.md) |
| Sanitizer | [sanitizer.md](./sanitizer.md) |
| Scheduler | [scheduler.md](./scheduler.md) |
| Security | [security.md](./security.md) |
| Setting | [setting.md](./setting.md) |
| Shortcode | [shortcode.md](./shortcode.md) |
| SiteHealth | [site-health.md](./site-health.md) |
| Taxonomy | [taxonomy.md](./taxonomy.md) |
| Templating | [templating.md](./templating.md) |
| Theme | [theme.md](./theme.md) |
| Transient | [transient.md](./transient.md) |
| Translation | [translation.md](./translation.md) |
| User | [user.md](./user.md) |
| Widget | [widget.md](./widget.md) |

> For the conventions, see [Named hook conventions](./named-hook-conventions.md).

For a hook that has no named hook attribute, use the generic `#[Action]` / `#[Filter]`.

#### Actions owned by the Hook component (lifecycle)

```php
use WPPack\Component\Hook\Attribute\Action\InitAction;
use WPPack\Component\Hook\Attribute\Action\AdminInitAction;
use WPPack\Component\Hook\Attribute\Action\PluginsLoadedAction;
use WPPack\Component\Hook\Attribute\Action\AfterSetupThemeAction;
use WPPack\Component\Hook\Attribute\Action\WpLoadedAction;
```

All action attributes have the common parameter `priority?: int = 10`.

| Attribute | Hook name | Additional parameters |
|--------------|---------|--------------|
| `#[InitAction]` | `init` | — |
| `#[AdminInitAction]` | `admin_init` | — |
| `#[PluginsLoadedAction]` | `plugins_loaded` | — |
| `#[AfterSetupThemeAction]` | `after_setup_theme` | — |
| `#[WpLoadedAction]` | `wp_loaded` | — |

```php
#[InitAction]
public function onInit(): void { /* ... */ }

#[AdminInitAction(priority: 5)]
public function onAdminInit(): void { /* ... */ }

#[PluginsLoadedAction]
public function onPluginsLoaded(): void { /* ... */ }
```

#### Examples of domain-specific named hooks

Domain-specific hooks are in per-component subdirectories of the Hook component. They extend `Action` / `Filter`, so they are discovered through `IS_INSTANCEOF`.

```php
use WPPack\Component\Hook\Attribute\PostType\Action\SavePostAction;
use WPPack\Component\Hook\Attribute\Admin\Action\AdminMenuAction;
use WPPack\Component\Hook\Attribute\Theme\Action\WpEnqueueScriptsAction;
use WPPack\Component\Hook\Attribute\Query\Action\PreGetPostsAction;

#[AdminMenuAction]
public function addAdminMenus(): void
{
    add_menu_page('My Plugin', 'My Plugin', 'manage_options', 'my-plugin', [$this, 'render']);
}

#[SavePostAction]
public function onSavePost(int $postId, \WP_Post $post, bool $update): void
{
    if (wp_is_post_autosave($postId) || wp_is_post_revision($postId)) {
        return;
    }
    $this->clearCache($postId);
}

#[PreGetPostsAction]
public function modifyMainQuery(\WP_Query $query): void
{
    if ($query->is_main_query() && !is_admin()) {
        $query->set('posts_per_page', 20);
    }
}

#[WpEnqueueScriptsAction]
public function enqueueAssets(): void
{
    wp_enqueue_style('theme-style', get_stylesheet_uri());
}
```

#### Examples of filter attributes

```php
use WPPack\Component\Hook\Attribute\Templating\Filter\TheContentFilter;
use WPPack\Component\Hook\Attribute\Theme\Filter\BodyClassFilter;
use WPPack\Component\Hook\Attribute\Query\Filter\PostsWhereFilter;
```

All filter attributes have the common parameter `priority?: int = 10`.

```php
#[TheContentFilter]
public function filterContent(string $content): string
{
    if (!is_singular()) {
        return $content;
    }

    $readingTime = ceil(str_word_count(strip_tags($content)) / 200);
    return "<div class=\"reading-time\">{$readingTime} min read</div>" . $content;
}

#[BodyClassFilter]
public function addBodyClass(array $classes): array
{
    $classes[] = 'my-custom-class';
    return $classes;
}

#[PostsWhereFilter]
public function filterPostsWhere(string $where, \WP_Query $query): string
{
    global $wpdb;

    if ($query->get('featured_only')) {
        $where .= $wpdb->prepare(
            " AND {$wpdb->posts}.ID IN (
                SELECT post_id FROM {$wpdb->postmeta}
                WHERE meta_key = 'featured' AND meta_value = %s
            )",
            '1',
        );
    }
    return $where;
}
```

#### AJAX hook attributes

```php
use WPPack\Component\Hook\Attribute\Ajax\Action\WpAjaxAction;
use WPPack\Component\Hook\Attribute\Ajax\Action\WpAjaxNoprivAction;
```

| Attribute | Hook name | Parameter |
|--------------|---------|----------|
| `#[WpAjaxAction]` | `wp_ajax_{action}` | `action: string`, `priority?: int = 10` |
| `#[WpAjaxNoprivAction]` | `wp_ajax_nopriv_{action}` | `action: string`, `priority?: int = 10` |

```php
use WPPack\Component\Hook\Attribute\Ajax\Action\WpAjaxAction;
use WPPack\Component\Hook\Attribute\Ajax\Action\WpAjaxNoprivAction;
use WPPack\Component\HttpFoundation\Request;

class AjaxHandler
{
    #[WpAjaxAction('load_more_posts')]
    public function handleLoadMore(): void
    {
        check_ajax_referer('load_more_nonce', 'nonce');

        $request = Request::createFromGlobals();
        $page = $request->post->getInt('page', 1);
        $query = new \WP_Query([
            'post_type' => 'post',
            'posts_per_page' => 10,
            'paged' => $page,
        ]);

        $items = [];
        if ($query->have_posts()) {
            while ($query->have_posts()) {
                $query->the_post();
                $items[] = [
                    'title' => get_the_title(),
                    'excerpt' => get_the_excerpt(),
                    'permalink' => get_permalink(),
                ];
            }
        }
        wp_reset_postdata();

        wp_send_json_success([
            'items' => $items,
            'has_more' => $page < $query->max_num_pages,
        ]);
    }

    #[WpAjaxNoprivAction('submit_contact')]
    public function handleContact(): void
    {
        check_ajax_referer('contact_nonce', 'nonce');

        $request = Request::createFromGlobals();

        $name = sanitize_text_field($request->post->getString('name'));
        $email = sanitize_email($request->post->getString('email'));
        $message = sanitize_textarea_field($request->post->getString('message'));

        wp_mail(get_option('admin_email'), 'Contact Form', "{$name}\n{$email}\n\n{$message}");
        wp_send_json_success(['message' => 'Thank you!']);
    }
}
```

The `wp_ajax_*` actions do not pass a value to the callback. Get the request with `Request::createFromGlobals()` or similar, not from a method argument. `Request` in this example requires `wppack/http-foundation`.

### Callback arguments

The number of arguments registered with WordPress (`accepted_args`) is taken from the number of parameters of the method. Declare only the parameters you need, in order from the first one.

Callbacks are called from code with `strict_types=1`, so scalar types are not converted implicitly. Declare the types that WordPress really passes. For example, `delete_comment` passes the comment ID as a string, so declaring `int $commentId` causes a `TypeError`.

## Auto-discovery

`HookDiscovery` finds the hook attributes on the public methods of the object you pass and adds them to `HookRegistry`. `HookRegistry::register()` registers them with WordPress.

```php
use WPPack\Component\Hook\HookDiscovery;
use WPPack\Component\Hook\HookRegistry;

$registry = new HookRegistry();
$discovery = new HookDiscovery($registry);

// Register the hook subscribers
$discovery->register(new ContentHooks());
$discovery->register(new AdminHooks());

// Register all discovered hooks with WordPress
$registry->register();
```

You can also write the last `$registry->register()` as `$discovery->apply()`. Both do the same.

### DI container integration

```php
use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\Hook\Attribute\PostType\Action\SavePostAction;

#[AsHookSubscriber]
final class ContentHooks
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

`RegisterHookSubscribersPass` finds the services whose class has `#[AsHookSubscriber]`. Register the services with `HookServiceProvider` and add the compiler pass (requires `wppack/dependency-injection`).

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\Hook\DependencyInjection\HookServiceProvider;
use WPPack\Component\Hook\DependencyInjection\RegisterHookSubscribersPass;
use WPPack\Component\Hook\HookDiscovery;

$builder = new ContainerBuilder();
(new HookServiceProvider())->register($builder);
$builder->addCompilerPass(new RegisterHookSubscribersPass());

$builder->register(PostRepository::class);
$builder->register(ContentHooks::class)->autowire();

$container = $builder->compile();

// Getting HookDiscovery registers the hooks of all subscribers with WordPress
$container->get(HookDiscovery::class);
```

- Instead of `#[AsHookSubscriber]`, you can add the `hook.subscriber` tag (`RegisterHookSubscribersPass::TAG`) to the service.
- The hooks are not registered until you get `HookDiscovery`. In a plugin, get it in `boot()`.
- Getting `HookDiscovery` also instantiates all subscribers.
- The hooks are registered only once, even when several plugins add the compiler pass to the same container.

## Conditional execution

Add an attribute that implements `ConditionInterface` to a method, and the callback runs only when `isSatisfied()` returns `true`. The condition is evaluated each time the hook fires, not when the hook is registered.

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

final class ArticleHooks
{
    #[TheContentFilter]
    #[IsSingularCondition]
    public function appendNotice(string $content): string
    {
        return $content . '<p>Additional content</p>';
    }
}
```

- With several conditions, all of them must be satisfied. The conditions apply to every hook attribute on the method.
- When a condition is not satisfied, a filter returns its first argument unchanged and an action does nothing.
- The component does not include any condition attributes. Create the ones you need.

## Multiple hooks on one method

You can apply several hooks to the same method.

```php
use WPPack\Component\Hook\Attribute\PostType\Action\SavePostAction;
use WPPack\Component\Hook\Attribute\PostType\Action\DeletePostAction;

class CacheManager
{
    #[SavePostAction]
    #[DeletePostAction]
    public function clearPostCache(int $postId): void
    {
        wp_cache_delete($postId, 'posts');
        delete_transient("post_data_{$postId}");
    }
}
```

## Custom hook attributes

You can create dedicated hook attributes for a plugin.

```php
use WPPack\Component\Hook\Attribute\Action;

#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class WooCommerceAction extends Action
{
    public function __construct(
        public readonly string $action,
        int $priority = 10,
    ) {
        parent::__construct("woocommerce_{$action}", $priority);
    }
}

// Example
class WooCommerceIntegration
{
    #[WooCommerceAction('product_options_general_product_data')]
    public function addCustomProductFields(): void
    {
        woocommerce_wp_text_input([
            'id' => 'custom_field',
            'label' => 'Custom Field',
        ]);
    }
}
```

## Hook priority and execution order

```php
use WPPack\Component\Hook\Attribute\PostType\Action\SavePostAction;

class OrderedHooks
{
    #[SavePostAction(priority: 5)]
    public function validatePost(int $postId): void
    {
        // Runs early, for validation
    }

    #[SavePostAction(priority: 15)]
    public function processPost(int $postId): void
    {
        // Runs after validation
    }

    #[SavePostAction(priority: 25)]
    public function notifyServices(int $postId): void
    {
        // Runs last, for notifications
    }
}
```

## HookRegistry

`HookRegistry` holds the state of hook registration and makes testing easier.

```php
use WPPack\Component\Hook\HookRegistry;

$registry = new HookRegistry();

// Manual registration
$registry->addAction('init', $callable, priority: 10);
$registry->addFilter('the_content', $callable, priority: 10);

// Register all hooks with WordPress
$registry->register();

// Inspect the registered hooks
$actions = $registry->getActions();
$filters = $registry->getFilters();
$hooks = $registry->all();
```

A second call to `register()` does nothing. Adding a hook after `register()` throws `WPPack\Component\Hook\Exception\LogicException`.

## Main classes

| Class | Description |
|-------|------|
| `Attribute\Action` | Attribute that registers an action hook (base class) |
| `Attribute\Filter` | Attribute that registers a filter hook (base class) |
| `Attribute\AsHookSubscriber` | Marker for auto-discovery of hook subscribers |
| `Attribute\Action\InitAction` | Attribute for the `init` action |
| `Attribute\Action\AdminInitAction` | Attribute for the `admin_init` action |
| `Attribute\Action\PluginsLoadedAction` | Attribute for the `plugins_loaded` action |
| `Attribute\Action\AfterSetupThemeAction` | Attribute for the `after_setup_theme` action |
| `Attribute\Action\WpLoadedAction` | Attribute for the `wp_loaded` action |
| `Attribute\Ajax\Action\WpAjaxAction` | Attribute for the `wp_ajax_{action}` action |
| `Attribute\Ajax\Action\WpAjaxNoprivAction` | Attribute for the `wp_ajax_nopriv_{action}` action |
| `Attribute\{Name}\Action\*` | Domain-specific action attributes, per component |
| `Attribute\{Name}\Filter\*` | Domain-specific filter attributes, per component |
| `Attribute\Condition\ConditionInterface` | Contract for conditions on running a callback |
| `HookRegistry` | Manages hook registration |
| `HookDiscovery` | Attribute-based auto-discovery of hooks |
| `Hook` | Abstract base class of `Action` / `Filter` |
| `HookType` | Enum for the kind of hook (`Action` / `Filter`) |
| `DependencyInjection\HookServiceProvider` | Registers the `HookRegistry` and `HookDiscovery` services |
| `DependencyInjection\RegisterHookSubscribersPass` | Compiler pass that finds the subscribers |
| `Exception\LogicException` | Exception for adding a hook after `register()` |

## Placement in plugins and themes

We recommend this directory structure for hook subscribers in a plugin or theme.

```
src/
└── Hook/
    └── Subscriber/
        ├── AssetSubscriber.php
        ├── SecuritySubscriber.php
        └── SeoSubscriber.php
```

> For details, see the [plugin development guide](../../guides/plugin-development.md) and the [theme development guide](../../guides/theme-development.md).
