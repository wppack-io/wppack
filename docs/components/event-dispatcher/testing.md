# Testing

English | [日本語](../../ja/components/event-dispatcher/testing.md)

## Unit-testing a listener

A listener is an ordinary class, so you can test it by passing an event to it.

```php
use PHPUnit\Framework\TestCase;

final class SubscribeToNewsletterListenerTest extends TestCase
{
    public function testSubscribesTheUser(): void
    {
        $user = new \WP_User();
        $user->user_email = 'user@example.com';

        $newsletter = $this->createMock(NewsletterService::class);
        $newsletter->expects(self::once())
            ->method('subscribe')
            ->with('user@example.com');

        $listener = new SubscribeToNewsletterListener($newsletter);
        $listener(new UserRegisteredEvent($user));
    }
}
```

## Testing dispatched events

`EventDispatcherTestTrait` provides methods to dispatch events and to check the record of them.

```php
use PHPUnit\Framework\TestCase;
use WPPack\Component\EventDispatcher\Test\EventDispatcherTestTrait;

final class UserRegistrationTest extends TestCase
{
    use EventDispatcherTestTrait;

    public function testUserRegisteredEventIsDispatched(): void
    {
        $user = new \WP_User();
        $this->assertEventNotDispatched(UserRegisteredEvent::class);

        $this->dispatch(new UserRegisteredEvent($user));

        $this->assertEventDispatched(UserRegisteredEvent::class);
        self::assertSame($user, $this->getLastDispatchedEvent(UserRegisteredEvent::class)->user);
    }
}
```

| Method | Description |
|---|---|
| `getEventDispatcher()` | Get the `EventDispatcher` shared within the test |
| `dispatch(object $event)` | Dispatch an event and record it |
| `getLastDispatchedEvent(string $eventClass)` | Get the last event of the given class, or `null` |
| `assertEventDispatched(string $eventClass)` | Assert that an event was dispatched |
| `assertEventNotDispatched(string $eventClass)` | Assert that an event was not dispatched |
| `resetDispatchedEvents()` | Clear the record |

Only events dispatched with `dispatch()` of the trait are recorded. Events that a service dispatches through the `EventDispatcher` from `getEventDispatcher()` are not. In that case, receive the event with `addListener()` and check it.
