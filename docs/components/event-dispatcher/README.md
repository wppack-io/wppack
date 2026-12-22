# EventDispatcher component

English | [日本語](../../ja/components/event-dispatcher/README.md)

**Package:** `wppack/event-dispatcher`
**Namespace:** `WPPack\Component\EventDispatcher\`
**Category:** Substrate (Runtime)

A PSR-14 event dispatcher. It uses the WordPress hook system (`$wp_filter`) as its backend and provides type-safe event objects, attribute-based listener registration, and two-way integration with WordPress hooks.

## Installation

```bash
composer require wppack/event-dispatcher
```

## Basic concepts

### Before (plain WordPress)

```php
add_action('user_registered', 'send_welcome_email', 10, 2);
add_action('user_registered', 'add_to_newsletter', 20, 2);

function send_welcome_email($user_id, $userdata) {
    $user = get_user_by('id', $user_id);
    wp_mail($user->user_email, 'Welcome!', 'Welcome to our site!');
}

function add_to_newsletter($user_id, $userdata) {
    $api = new NewsletterAPI();
    $api->subscribe($userdata['user_email']);
}

// Fire the event with arbitrary data
do_action('user_registered', $user_id, $userdata);
```

### After (WPPack)

```php
use WPPack\Component\EventDispatcher\Event;
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;

final class UserRegisteredEvent extends Event
{
    public function __construct(
        public readonly User $user,
        public readonly string $source = 'unknown',
    ) {}
}

final class UserEventHandler
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly NewsletterService $newsletter,
    ) {}

    #[AsEventListener(priority: 10)]
    public function sendWelcomeEmail(UserRegisteredEvent $event): void
    {
        $this->mailer->send(
            $event->user->email,
            'Welcome!',
            'Welcome to our site!'
        );
    }

    #[AsEventListener(priority: 20)]
    public function addToNewsletter(UserRegisteredEvent $event): void
    {
        $this->newsletter->subscribe($event->user->email);
    }
}

// Type-safe event dispatch
$event = new UserRegisteredEvent($user, 'registration_form');
$this->dispatcher->dispatch($event);
```

## Event classes

### Custom events

Define events as strongly typed objects. The `Event` base class implements the PSR-14 `StoppableEventInterface`:

```php
use WPPack\Component\EventDispatcher\Event;

final class OrderPlacedEvent extends Event
{
    public function __construct(
        public readonly Order $order,
        public readonly Customer $customer,
        public readonly \DateTimeImmutable $placedAt = new \DateTimeImmutable(),
    ) {}
}
```

`Event` is not a `readonly` class, so you cannot declare a subclass as a `readonly class`. Mark each property `readonly` instead. You can also dispatch objects of classes that do not extend `Event`.

### WordPressEvent

This class wraps a WordPress hook as a PSR-14 event. It holds the hook name and the arguments, and subclasses can access the arguments with magic getters:

```php
use WPPack\Component\EventDispatcher\WordPressEvent;

// Listen to a WordPress hook with the generic WordPressEvent
$dispatcher->addListener('save_post', function (WordPressEvent $event): void {
    [$postId, $post, $update] = $event->args;
    // Hook name: $event->hookName
});
```

#### Custom WordPressEvent subclasses

Define getters for the arguments with the `HOOK_NAME` constant and `$argMap` (name → argument position). Calling a getter for a name that is not in `$argMap`, or for an argument that was not passed, throws a `BadMethodCallException`:

```php
class SavePostEvent extends WordPressEvent
{
    public const HOOK_NAME = 'save_post';

    protected array $argMap = [
        'postId' => 0,
        'post'   => 1,
        'update' => 2,
    ];
}

// Use the WordPressEvent subclass as the event name
$dispatcher->addListener(
    SavePostEvent::class,
    function (SavePostEvent $event): void {
        $event->getPostId();  // → int (args[0])
        $event->getPost();    // → \WP_Post (args[1])
        $event->getUpdate();  // → bool (args[2])
    },
);
```

#### Changing filter values

Change the return value of `apply_filters()` with the `$filterValue` property of `WordPressEvent`:

```php
$dispatcher->addListener('the_content', function (WordPressEvent $event): void {
    // filterValue is initialized with args[0] (the value being filtered)
    $event->filterValue = $event->filterValue . '<p>Appended content</p>';
});
```

## Event listeners

### The `#[AsEventListener]` attribute

Can be placed on a class or a method (`IS_REPEATABLE`). `RegisterEventListenersPass` of the DI container finds it automatically.

| Parameter | Type | Default | Description |
|-----------|------|---------|------|
| `event` | `?string` | `null` | Event class FQCN (if omitted, resolved from the type of the method's first parameter) |
| `method` | `?string` | `null` | Name of the method to call (if omitted, `__invoke` at class level, or the annotated method at method level) |
| `priority` | `int` | `10` | Priority (as in WordPress: lower = earlier) |
| `acceptedArgs` | `int` | `PHP_INT_MAX` | Number of arguments for WordPress hooks (all arguments by default) |

#### Class level (invokable listener for a single event)

```php
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final class SendWelcomeEmailListener
{
    public function __construct(
        private readonly MailerInterface $mailer,
    ) {}

    public function __invoke(UserRegisteredEvent $event): void
    {
        $this->mailer->send(/* ... */);
    }
}
```

If `event` is omitted, the event class is resolved from the type hint of the first parameter of `__invoke`.

#### Method level (handling several events)

```php
final class OrderEventHandler
{
    #[AsEventListener(priority: 10)]
    public function sendOrderConfirmation(OrderPlacedEvent $event): void
    {
        // The event class is resolved from the parameter type
    }

    #[AsEventListener(priority: 20)]
    public function updateInventory(OrderPlacedEvent $event): void
    {
        // ...
    }

    #[AsEventListener(event: 'save_post')]
    public function onSavePost(WordPressEvent $event): void
    {
        // For a WordPress hook, set the hook name with the event parameter
    }
}
```

Method-level attributes are found only on `public` methods.

### Manual registration

```php
use WPPack\Component\EventDispatcher\EventDispatcher;

$dispatcher = new EventDispatcher();

// Custom event listener
$dispatcher->addListener(
    UserRegisteredEvent::class,
    function (UserRegisteredEvent $event): void {
        // Handle the event
    },
    priority: 10,
);

// WordPress hook listener (all arguments are available in $event->args)
$dispatcher->addListener(
    'save_post',
    function (WordPressEvent $event): void {
        [$postId, $post, $update] = $event->args;
    },
    priority: 10,
);

// WordPress hook listener (with a custom event class)
$dispatcher->addListener(
    'save_post',
    function (SavePostEvent $event): void {
        $event->getPostId();
    },
    priority: 10,
    eventClass: SavePostEvent::class,
);
```

If `eventClass` is not `WordPressEvent` or a subclass of it, a `WPPack\Component\EventDispatcher\Exception\InvalidArgumentException` is thrown.

To remove a listener, pass the same event name, callable, and priority:

```php
$dispatcher->addListener('save_post', $listener, priority: 20);
$dispatcher->removeListener('save_post', $listener, priority: 20);
```

## Event subscribers

Implement `EventSubscriberInterface` to group related event handlers in one class. `RegisterEventListenersPass` of the DI container finds subscribers automatically (a class that has `#[AsEventListener]` attributes is not registered as a subscriber).

```php
use WPPack\Component\EventDispatcher\EventSubscriberInterface;

final class UserLifecycleSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly AnalyticsService $analytics,
        private readonly CacheService $cache,
    ) {}

    public static function getSubscribedEvents(): array
    {
        return [
            // Method name only (priority: 10)
            UserUpdatedEvent::class => 'syncUserData',
            // [method name, priority]
            UserDeletedEvent::class => ['cleanupUserData', 5],
            // [method name, priority]
            'save_post' => ['onSavePost', 10],
            // Several listeners for the same event
            UserRegisteredEvent::class => [
                ['trackRegistration', 20],
                ['clearUserCache', 10],
            ],
        ];
    }

    public function trackRegistration(UserRegisteredEvent $event): void
    {
        $this->analytics->track('user.registered', [
            'user_id' => $event->user->id,
            'source' => $event->source,
        ]);
    }

    public function clearUserCache(UserRegisteredEvent $event): void
    {
        $this->cache->forget("user:{$event->user->id}");
    }

    public function syncUserData(UserUpdatedEvent $event): void { /* ... */ }
    public function cleanupUserData(UserDeletedEvent $event): void { /* ... */ }
    public function onSavePost(WordPressEvent $event): void { /* ... */ }
}
```

### Value formats of `getSubscribedEvents()`

| Format | Example | Description |
|-------------|------|------|
| `string` | `'methodName'` | Method name only (priority: 10) |
| `[string, int]` | `['methodName', 20]` | Method name + priority |
| `[string, int, int]` | `['methodName', 10, 3]` | + acceptedArgs (usually unnecessary, because the default `PHP_INT_MAX` receives all arguments) |
| `[string, int, int, class-string]` | `['methodName', 10, PHP_INT_MAX, SavePostEvent::class]` | + eventClass (a WordPressEvent subclass) |
| `list<above>` | `[['method1', 10], ['method2', 20]]` | Several listeners for the same event |

## Dispatching events

```php
use WPPack\Component\EventDispatcher\EventDispatcher;

$dispatcher = new EventDispatcher();
$event = $dispatcher->dispatch(new OrderPlacedEvent($order, $customer));
```

Internally, this calls `do_action(EventClass::class, $event)`, so listeners registered with the WordPress `add_action()` work too. Only listeners registered under the exact class name of the event object are called. Listeners registered under the name of a parent class or an interface are not called.

## WordPress hook integration

EventDispatcher uses the WordPress hook system (`$wp_filter` / `add_filter()`) as its backend. It bridges PSR-14 events and WordPress hooks, so you can handle existing WordPress hooks in a type-safe way.

### Listening to action hooks

Register listeners for WordPress action hooks with `addListener()`:

```php
use WPPack\Component\EventDispatcher\EventDispatcher;
use WPPack\Component\EventDispatcher\WordPressEvent;

$dispatcher = new EventDispatcher();

// Listen to the init hook
$dispatcher->addListener('init', function (WordPressEvent $event): void {
    // Register custom post types, and so on
    register_post_type('product', [
        'public' => true,
        'label'  => 'Products',
    ]);
});

// Listen to the wp_enqueue_scripts hook
$dispatcher->addListener('wp_enqueue_scripts', function (WordPressEvent $event): void {
    wp_enqueue_style('my-theme', get_stylesheet_uri());
    wp_enqueue_script('my-app', get_template_directory_uri() . '/assets/js/app.js', [], null, true);
});
```

### Listening to filter hooks

For filters, change the return value with the `filterValue` property of `WordPressEvent`:

```php
// the_content filter
$dispatcher->addListener('the_content', function (WordPressEvent $event): void {
    $event->filterValue = $event->filterValue . '<p class="disclaimer">* Individual results may vary</p>';
});

// body_class filter
$dispatcher->addListener('body_class', function (WordPressEvent $event): void {
    $classes = $event->filterValue;
    $classes[] = 'custom-theme';

    if (is_front_page()) {
        $classes[] = 'is-front';
    }

    $event->filterValue = $classes;
});
```

### Listening to WordPress hooks with attributes

Set a WordPress hook name in the `event` parameter of `#[AsEventListener]`:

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

    #[AsEventListener(event: 'wp_head', priority: 10)]
    public function addMetaTags(WordPressEvent $event): void
    {
        echo '<meta name="generator" content="MyPlugin 1.0">';
    }
}
```

### Listening to WordPress hooks with subscribers

`EventSubscriberInterface` can handle WordPress hooks too. All arguments are received by default, so you usually do not need to set `acceptedArgs`:

```php
use WPPack\Component\EventDispatcher\EventSubscriberInterface;
use WPPack\Component\EventDispatcher\WordPressEvent;

final class ThemeSetupSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            'init' => 'setup',
            'wp_enqueue_scripts' => 'enqueueAssets',
            'body_class' => ['filterBodyClass', 10],
            'save_post' => ['onSavePost', 10],
        ];
    }

    public function setup(WordPressEvent $event): void
    {
        add_theme_support('post-thumbnails');
        add_theme_support('title-tag');
    }

    public function enqueueAssets(WordPressEvent $event): void
    {
        wp_enqueue_style('theme-style', get_stylesheet_uri());
    }

    public function filterBodyClass(WordPressEvent $event): void
    {
        $event->filterValue[] = 'my-theme';
    }

    public function onSavePost(WordPressEvent $event): void
    {
        [$postId, $post, $update] = $event->args;

        if ($post->post_type === 'product' && $update) {
            // Handle the product update
            delete_transient("product_cache_{$postId}");
        }
    }
}
```

> [!NOTE]
> Kernel compiles the container on `init` (priority 0). Listeners registered through the container cannot receive hooks that run before `init`, such as `plugins_loaded` and `after_setup_theme`.

### Type-safe access with WordPressEvent subclasses

For hooks you use often, define a `WordPressEvent` subclass to access the arguments by name instead of by position:

```php
use WPPack\Component\EventDispatcher\WordPressEvent;
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;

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
        // Access by name with the magic getters
        $postId = $event->getPostId(); // int
        $post = $event->getPost();     // \WP_Post
        $update = $event->getUpdate(); // bool

        if ($update && $post->post_status === 'publish') {
            wp_cache_delete("post_{$postId}", 'my_plugin');
        }
    }
}
```

### Choosing between this and named hook attributes

| Approach | Use |
|------|------|
| **Named hook attributes** (such as `#[InitAction]`) | Simple cases that handle a WordPress hook directly. The method receives the arguments of the WordPress hook as they are |
| **EventDispatcher + WordPressEvent** | When you need to change filter values or want easy testing |
| **EventDispatcher + custom events** | Domain events. Application logic that does not depend on WordPress hooks |

```php
use WPPack\Component\Hook\Attribute\Action\InitAction;
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\EventDispatcher\WordPressEvent;

final class PostTypeRegistrar
{
    // ✅ Simple hook → named hook attribute
    #[InitAction]
    public function registerPostTypes(): void
    {
        register_post_type('product', ['public' => true]);
    }

    // ✅ Changing a filter value or complex logic → EventDispatcher
    #[AsEventListener(event: 'the_content', priority: 20)]
    public function enhanceContent(WordPressEvent $event): void
    {
        if (get_post_type() === 'product') {
            $event->filterValue = $this->renderProductDetails() . $event->filterValue;
        }
    }
}
```

## Stopping event propagation

The `Event` base class implements `StoppableEventInterface`. After you call `stopPropagation()`, `isPropagationStopped()` returns `true`.

`dispatch()` does not dispatch an event whose propagation is already stopped when it is passed in. The listeners themselves, however, are called by the WordPress `do_action()`, so later listeners still run even if a listener calls `stopPropagation()`. Check `isPropagationStopped()` in the later listeners:

```php
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\EventDispatcher\Event;

final class PaymentProcessingEvent extends Event
{
    public function __construct(
        public readonly Payment $payment,
        public readonly Order $order,
    ) {}
}

final class PaymentHandler
{
    public function __construct(
        private readonly FraudDetector $security,
        private readonly PaymentGateway $paymentGateway,
    ) {}

    #[AsEventListener(priority: 5)]
    public function validatePayment(PaymentProcessingEvent $event): void
    {
        if ($this->security->isFraudulent($event->payment)) {
            $event->stopPropagation();
        }
    }

    #[AsEventListener(priority: 15)]
    public function processPayment(PaymentProcessingEvent $event): void
    {
        if ($event->isPropagationStopped()) {
            return;
        }

        $this->paymentGateway->charge($event->payment);
    }
}
```

## DI integration

```php
use WPPack\Component\EventDispatcher\DependencyInjection\EventDispatcherServiceProvider;
use WPPack\Component\EventDispatcher\DependencyInjection\RegisterEventListenersPass;

$builder->addServiceProvider(new EventDispatcherServiceProvider());
$builder->addCompilerPass(new RegisterEventListenersPass());
```

Listeners are added to their hooks when the container creates `EventDispatcher`. To register them even when no service has `EventDispatcher` injected, get it in the `boot()` method of your plugin:

```php
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\EventDispatcher\EventDispatcher;

public function boot(Container $container): void
{
    $container->get(EventDispatcher::class);
}
```

`EventDispatcherServiceProvider` also registers an alias for `Psr\EventDispatcher\EventDispatcherInterface`. Even if several plugins add `RegisterEventListenersPass`, the listeners are registered only once.

`RegisterEventListenersPass` finds the following automatically:

1. Classes and methods with the `#[AsEventListener]` attribute
2. Classes that implement `EventSubscriberInterface`

If both apply, `#[AsEventListener]` takes precedence and the class is not registered again as a subscriber.

## Testing

### EventDispatcherTestTrait

A helper trait for tests. It provides short methods to dispatch events and make assertions:

```php
use WPPack\Component\EventDispatcher\Test\EventDispatcherTestTrait;

class OrderServiceTest extends TestCase
{
    use EventDispatcherTestTrait;

    public function testOrderPlacedEventIsDispatched(): void
    {
        $this->dispatch(new OrderPlacedEvent($order, $customer));

        $this->assertEventDispatched(OrderPlacedEvent::class);
    }

    public function testEventNotDispatched(): void
    {
        $this->assertEventNotDispatched(OrderPlacedEvent::class);
    }

    public function testLastDispatchedEvent(): void
    {
        $this->dispatch(new OrderPlacedEvent($order, $customer));

        $event = $this->getLastDispatchedEvent(OrderPlacedEvent::class);
        self::assertSame($order, $event->order);
    }
}
```

| Method | Description |
|---------|------|
| `getEventDispatcher()` | Get the `EventDispatcher` shared within the test case |
| `dispatch(object $event)` | Dispatch an event and record it in the history |
| `getLastDispatchedEvent(class-string)` | Get the last event of the given class (may be `null`) |
| `assertEventDispatched(class-string)` | Assert that an event was dispatched |
| `assertEventNotDispatched(class-string)` | Assert that an event was not dispatched |
| `resetDispatchedEvents()` | Reset the dispatch history |

`assertEventDispatched()`, `assertEventNotDispatched()`, and `getLastDispatchedEvent()` only cover events dispatched with the trait's `dispatch()`. Events that a service dispatches itself through `getEventDispatcher()` are not recorded. In that case, receive the event with `addListener()` and check it there.

### Unit-testing listeners

```php
class WelcomeEmailHandlerTest extends TestCase
{
    public function testSendsWelcomeEmail(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects($this->once())
            ->method('send')
            ->with('user@example.com', 'Welcome!', $this->anything());

        $handler = new SendWelcomeEmailListener($mailer);
        $user = new User(['id' => 1, 'email' => 'user@example.com']);
        $event = new UserRegisteredEvent($user);

        $handler($event);
    }
}
```

## EventDispatcher methods

| Method | Returns | Description |
|---------|--------|------|
| `dispatch(object $event)` | `object` | Dispatch an event and return the same object |
| `addListener(string $event, callable $listener, int $priority = 10, int $acceptedArgs = PHP_INT_MAX, ?string $eventClass = null)` | `void` | Register a listener |
| `removeListener(string $event, callable $listener, int $priority = 10)` | `void` | Remove a listener |
| `addSubscriber(EventSubscriberInterface $subscriber)` | `void` | Register a subscriber |
| `removeSubscriber(EventSubscriberInterface $subscriber)` | `void` | Remove a subscriber |
| `hasListeners(string $event)` | `bool` | Whether the hook has listeners (for a `WordPressEvent` subclass, pass the hook name, not the class name) |

## Main classes

| Class | Description |
|-------|------|
| `EventDispatcher` | PSR-14 event dispatcher (uses the WordPress hook system as its backend) |
| `Event` | Base event class (implements `StoppableEventInterface`) |
| `WordPressEvent` | Event for WordPress hooks (`$hookName`, `$args`, `$filterValue`, magic getters) |
| `EventSubscriberInterface` | Subscriber interface (defines `getSubscribedEvents()`) |
| `Attribute\AsEventListener` | Listener registration attribute (for classes and methods, `IS_REPEATABLE`) |
| `DependencyInjection\EventDispatcherServiceProvider` | DI service provider |
| `DependencyInjection\RegisterEventListenersPass` | Compiler pass that finds attributes and subscribers |
| `Test\EventDispatcherTestTrait` | Trait for tests (dispatch history and assertions) |
| `Exception\InvalidArgumentException` | Thrown when `eventClass` is invalid |
| `Exception\ExceptionInterface` | Common interface of this component's exceptions |
