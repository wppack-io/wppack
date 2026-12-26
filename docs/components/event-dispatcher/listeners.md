# Listeners

English | [日本語](../../ja/components/event-dispatcher/listeners.md)

Register listeners with an attribute, a subscriber, or `addListener()`. Attributes and subscribers can be [registered automatically by the DI container](#registering-listeners-automatically).

## Defining with an attribute

`__invoke()` of a class with `#[AsEventListener]` receives the event of its parameter type.

```php
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final class SubscribeToNewsletterListener
{
    public function __construct(
        private readonly NewsletterService $newsletter,
    ) {}

    public function __invoke(UserRegisteredEvent $event): void
    {
        $this->newsletter->subscribe($event->user->user_email);
    }
}
```

To handle several events in one class, put the attribute on `public` methods.

```php
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\EventDispatcher\WordPressEvent;

final class OrderEventHandler
{
    #[AsEventListener(priority: 10)]
    public function sendOrderConfirmation(OrderPlacedEvent $event): void { /* ... */ }

    #[AsEventListener(priority: 20)]
    public function updateInventory(OrderPlacedEvent $event): void { /* ... */ }

    // For a WordPress hook, give the hook name in event
    #[AsEventListener(event: 'save_post')]
    public function onSavePost(WordPressEvent $event): void { /* ... */ }
}
```

### Parameters of the attribute

| Parameter | Type | Default | Description |
|---|---|---|---|
| `event` | `?string` | `null` | Class name of the event, or a WordPress hook name. If omitted, the type of the first method parameter is used |
| `method` | `?string` | `null` | Name of the method to call. If omitted, `__invoke` on a class, or the method that has the attribute |
| `priority` | `int` | `10` | Priority. As in WordPress, lower values run first |
| `acceptedArgs` | `int` | `PHP_INT_MAX` | Number of arguments to receive from a WordPress hook. All arguments by default |

The attribute can be repeated on a class or a method.

## Defining with a subscriber

A class that implements `EventSubscriberInterface` lists its events and methods in `getSubscribedEvents()`.

```php
use WPPack\Component\EventDispatcher\EventSubscriberInterface;
use WPPack\Component\EventDispatcher\WordPressEvent;

final class UserLifecycleSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly AnalyticsService $analytics,
        private readonly CacheService $cache,
    ) {}

    public static function getSubscribedEvents(): array
    {
        return [
            UserUpdatedEvent::class => 'syncUserData',
            UserDeletedEvent::class => ['cleanupUserData', 5],
            UserRegisteredEvent::class => [
                ['trackRegistration', 20],
                ['clearUserCache', 10],
            ],
            'save_post' => ['onSavePost', 10],
        ];
    }

    public function trackRegistration(UserRegisteredEvent $event): void
    {
        $this->analytics->track('user.registered', [
            'user_id' => $event->user->ID,
            'source' => $event->source,
        ]);
    }

    public function clearUserCache(UserRegisteredEvent $event): void
    {
        $this->cache->forget("user:{$event->user->ID}");
    }

    public function syncUserData(UserUpdatedEvent $event): void { /* ... */ }
    public function cleanupUserData(UserDeletedEvent $event): void { /* ... */ }
    public function onSavePost(WordPressEvent $event): void { /* ... */ }
}
```

### Values of getSubscribedEvents()

| Format | Example | Description |
|---|---|---|
| `string` | `'methodName'` | Method name (priority 10) |
| `[string, int]` | `['methodName', 20]` | Method name, priority |
| `[string, int, int]` | `['methodName', 10, 3]` | Method name, priority, number of arguments to receive |
| `[string, int, int, class-string]` | `['methodName', 10, PHP_INT_MAX, SavePostEvent::class]` | The above and a [subclass of `WordPressEvent`](wordpress-hooks.md#accessing-arguments-by-name) |
| List of the arrays above | `[['method1', 10], ['method2', 20]]` | Several listeners for the same event |

Without a DI container, register the subscriber with `addSubscriber()`.

## Registering listeners automatically

`RegisterEventListenersPass` finds the following classes among the services in the DI container and registers them as listeners (`wppack/dependency-injection` is required).

- Classes with `#[AsEventListener]`, on the class or on a method
- Classes that implement `EventSubscriberInterface`

If both apply to a class, `#[AsEventListener]` takes precedence and the class is not registered as a subscriber.

```php
use WPPack\Component\EventDispatcher\DependencyInjection\EventDispatcherServiceProvider;
use WPPack\Component\EventDispatcher\DependencyInjection\RegisterEventListenersPass;

$builder->addServiceProvider(new EventDispatcherServiceProvider());
$builder->addCompilerPass(new RegisterEventListenersPass());

// Register the listener as a service
$builder->register(SubscribeToNewsletterListener::class)->autowire();
```

`EventDispatcherServiceProvider` registers `EventDispatcher` and an alias for `Psr\EventDispatcher\EventDispatcherInterface`. If several plugins add `RegisterEventListenersPass`, the listeners are still registered only once.

Listeners are added to their hooks when the container creates `EventDispatcher`. To register them even if no service has `EventDispatcher` injected, get it in `boot()` of the plugin.

```php
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\EventDispatcher\EventDispatcher;
use WPPack\Component\Kernel\AbstractPlugin;

final class MyPlugin extends AbstractPlugin
{
    // ...

    public function boot(Container $container): void
    {
        $container->get(EventDispatcher::class);
    }
}
```

> [!NOTE]
> The Kernel compiles the container on `init` (priority 0). Listeners registered through the container cannot receive hooks that run before `init`, such as `plugins_loaded` and `after_setup_theme`.

## Registering listeners manually

```php
$dispatcher->addListener(UserRegisteredEvent::class, $listener, priority: 20);
```

To remove a listener, give the same event name, callable and priority.

```php
$dispatcher->removeListener(UserRegisteredEvent::class, $listener, priority: 20);
```
