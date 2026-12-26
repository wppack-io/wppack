# EventDispatcher

English | [日本語](../../ja/components/event-dispatcher/README.md)

A PSR-14 event dispatcher. Events are defined as objects and passed to listeners. It is built on the hooks of WordPress, so the same approach also handles WordPress actions and filters.

```mermaid
flowchart LR
    dispatch["dispatch(event)"] --> hooks["WordPress hooks"]
    wp["do_action() / apply_filters()"] --> hooks
    hooks -->|"event object"| listener["Listener"]
    hooks -->|"WordPressEvent"| listener2["Hook listener"]
```

## Where to start

| Goal | Page |
|---|---|
| Learn the basics | [Dispatch the first event](#dispatch-the-first-event) on this page |
| Write listeners and subscribers, register them automatically | [Listeners](listeners.md) |
| Handle WordPress actions and filters | [WordPress hooks](wordpress-hooks.md) |
| Write tests | [Testing](testing.md) |
| Look up methods and classes | [Reference](reference.md) |

## Installation

```bash
composer require wppack/event-dispatcher
```

## Dispatch the first event

### 1. Define the event

An event is a class with the data that the listeners receive.

```php
use WPPack\Component\EventDispatcher\Event;

final class UserRegisteredEvent extends Event
{
    public function __construct(
        public readonly \WP_User $user,
        public readonly string $source = 'unknown',
    ) {}
}
```

### 2. Register a listener

```php
use WPPack\Component\EventDispatcher\EventDispatcher;

$dispatcher = new EventDispatcher();

$dispatcher->addListener(
    UserRegisteredEvent::class,
    function (UserRegisteredEvent $event): void {
        wp_mail($event->user->user_email, 'Welcome!', 'Welcome to our site!');
    },
);
```

With a DI container, [listeners can be registered automatically](listeners.md#registering-listeners-automatically).

### 3. Dispatch the event

```php
$event = $dispatcher->dispatch(new UserRegisteredEvent($user, 'registration_form'));
```

The registered listeners run in the order of their priority, and `dispatch()` returns the object that was passed in.

## Event classes

- `Event` is not a `readonly` class, so a subclass cannot be declared as a `readonly class`. Mark each property `readonly` instead.
- Objects of classes that do not extend `Event` can be dispatched too.

## Which listeners are called

`dispatch()` calls `do_action()` with the class name of the event as the hook name. Listeners registered with `add_action()` of WordPress are therefore called too.

Only listeners registered under the exact class name of the event are called. Listeners registered under the name of a parent class or an interface are not called.

## Stopping propagation

When a listener calls `stopPropagation()`, the remaining listeners registered with `EventDispatcher` are not called.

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
        private readonly FraudDetector $fraudDetector,
        private readonly PaymentGateway $paymentGateway,
    ) {}

    #[AsEventListener(priority: 5)]
    public function validatePayment(PaymentProcessingEvent $event): void
    {
        if ($this->fraudDetector->isFraudulent($event->payment)) {
            $event->stopPropagation(); // processPayment() is not called
        }
    }

    #[AsEventListener(priority: 15)]
    public function processPayment(PaymentProcessingEvent $event): void
    {
        $this->paymentGateway->charge($event->payment);
    }
}
```

- If an event whose propagation is already stopped is passed to `dispatch()`, no listener is called.
- For [WordPress hooks](wordpress-hooks.md), `stopPropagation()` has no effect on the other listeners, because WordPress calls every callback of a hook.
