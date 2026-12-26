# WordPress hooks

English | [日本語](../../ja/components/event-dispatcher/wordpress-hooks.md)

Give a hook name instead of an event name to handle WordPress actions and filters. The listener receives a `WordPressEvent` with the hook name and the arguments. Registration works as for the [listeners](listeners.md) of other events.

## Handling an action

Get the arguments of the hook from `$event->args`, and the hook name from `$event->hookName`.

```php
use WPPack\Component\EventDispatcher\EventDispatcher;
use WPPack\Component\EventDispatcher\WordPressEvent;

$dispatcher = new EventDispatcher();

$dispatcher->addListener('init', function (WordPressEvent $event): void {
    register_post_type('product', [
        'public' => true,
        'label'  => 'Products',
    ]);
});

$dispatcher->addListener('save_post', function (WordPressEvent $event): void {
    [$postId, $post, $update] = $event->args;

    if ($post->post_type === 'product' && $update) {
        delete_transient("product_cache_{$postId}");
    }
});
```

## Changing the value of a filter

The value assigned to `$event->filterValue` becomes the return value of the filter. Its initial value is the value being filtered (`$event->args[0]`).

```php
$dispatcher->addListener('the_content', function (WordPressEvent $event): void {
    $event->filterValue .= '<p class="disclaimer">* Individual results may vary</p>';
});

$dispatcher->addListener('body_class', function (WordPressEvent $event): void {
    $event->filterValue[] = 'custom-theme';

    if (is_front_page()) {
        $event->filterValue[] = 'is-front';
    }
});
```

## Registering with an attribute

Give the hook name in `event` of `#[AsEventListener]`.

```php
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\EventDispatcher\WordPressEvent;

final class ContentEnhancer
{
    public function __construct(
        private readonly AdManager $adManager,
    ) {}

    #[AsEventListener(event: 'the_content', priority: 20)]
    public function insertAds(WordPressEvent $event): void
    {
        if (is_single()) {
            $event->filterValue = $this->adManager->inject($event->filterValue);
        }
    }

    #[AsEventListener(event: 'wp_head')]
    public function addMetaTags(WordPressEvent $event): void
    {
        echo '<meta name="generator" content="MyPlugin 1.0">';
    }
}
```

## Accessing arguments by name

For hooks you use often, define a subclass of `WordPressEvent`. Set the hook name in `HOOK_NAME` and the names and positions of the arguments in `$argMap` to read the arguments with getters.

```php
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\EventDispatcher\WordPressEvent;

final class SavePostEvent extends WordPressEvent
{
    public const HOOK_NAME = 'save_post';

    protected array $argMap = [
        'postId' => 0,
        'post'   => 1,
        'update' => 2,
    ];
}

final class PostCacheInvalidator
{
    #[AsEventListener(event: SavePostEvent::class)]
    public function invalidateCache(SavePostEvent $event): void
    {
        $postId = $event->getPostId(); // int
        $post = $event->getPost();     // \WP_Post
        $update = $event->getUpdate(); // bool

        if ($update && $post->post_status === 'publish') {
            wp_cache_delete("post_{$postId}", 'my_plugin');
        }
    }
}
```

Calling a getter for a name that is not in `$argMap`, or for an argument that was not passed, throws a `BadMethodCallException`.

With `addListener()`, give the subclass as the event name, or give the hook name together with `eventClass`.

```php
$dispatcher->addListener(SavePostEvent::class, $listener);
$dispatcher->addListener('save_post', $listener, eventClass: SavePostEvent::class);
```

If `eventClass` is not `WordPressEvent` or a subclass of it, an `InvalidArgumentException` is thrown.

## Choosing between this and named hook attributes

| Approach | Use |
|---|---|
| Named hook attributes of the [Hook component](../hook/README.md) (such as `#[InitAction]`) | Handle a WordPress hook directly. The method receives the arguments of the hook as they are |
| EventDispatcher with `WordPressEvent` | Change filter values, make testing easy |
| EventDispatcher with custom events | Application logic that does not depend on WordPress hooks |

```php
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\EventDispatcher\WordPressEvent;
use WPPack\Component\Hook\Attribute\Action\InitAction;

final class ProductFeature
{
    // Handles the hook directly
    #[InitAction]
    public function registerPostTypes(): void
    {
        register_post_type('product', ['public' => true]);
    }

    // Changes the value of a filter
    #[AsEventListener(event: 'the_content', priority: 20)]
    public function enhanceContent(WordPressEvent $event): void
    {
        if (get_post_type() === 'product') {
            $event->filterValue = $this->renderProductDetails() . $event->filterValue;
        }
    }

    private function renderProductDetails(): string { /* ... */ }
}
```
