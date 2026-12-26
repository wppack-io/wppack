# EventDispatcher reference

English | [日本語](../../ja/components/event-dispatcher/reference.md)

Lists of methods and classes. For how to use them, see [EventDispatcher](README.md).

## EventDispatcher

| Method | Returns | Description |
|---|---|---|
| `dispatch(object $event)` | `object` | Dispatch an event and return the same object |
| `addListener(string $event, callable $listener, int $priority = 10, int $acceptedArgs = PHP_INT_MAX, ?string $eventClass = null)` | `void` | Register a listener |
| `removeListener(string $event, callable $listener, int $priority = 10)` | `void` | Remove a listener |
| `addSubscriber(EventSubscriberInterface $subscriber)` | `void` | Register a subscriber |
| `removeSubscriber(EventSubscriberInterface $subscriber)` | `void` | Remove a subscriber |
| `hasListeners(string $event)` | `bool` | Whether there are listeners. For a subclass of `WordPressEvent`, give the hook name, not the class name |

## Classes

| Class | Description |
|---|---|
| `EventDispatcher` | PSR-14 event dispatcher that uses the hooks of WordPress |
| `Event` | Base class of events. Implements `StoppableEventInterface` of PSR-14 |
| `WordPressEvent` | Event of a WordPress hook (`$hookName`, `$args`, `$filterValue`, getters) |
| `EventSubscriberInterface` | Interface of subscribers |
| `Attribute\AsEventListener` | Attribute that defines a listener |
| `DependencyInjection\EventDispatcherServiceProvider` | DI service provider |
| `DependencyInjection\RegisterEventListenersPass` | Compiler pass that finds and registers listeners and subscribers |
| `Test\EventDispatcherTestTrait` | Trait for tests |
| `Exception\InvalidArgumentException` | `eventClass` is invalid |
| `Exception\ExceptionInterface` | Common interface of the exceptions of this component |
