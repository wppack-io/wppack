# テスト

[English](../../../components/event-dispatcher/testing.md) | 日本語

## リスナーの単体テスト

リスナーは通常のクラスなので、イベントを直接渡してテストできます。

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

## ディスパッチのテスト

`EventDispatcherTestTrait` は、イベントのディスパッチと、その記録の確認に使用するメソッドを提供します。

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

| メソッド | 説明 |
|---|---|
| `getEventDispatcher()` | テストの中で共有する `EventDispatcher` を取得する |
| `dispatch(object $event)` | イベントをディスパッチし、記録する |
| `getLastDispatchedEvent(string $eventClass)` | 指定したクラスの最後のイベントを取得する。ない場合は `null` |
| `assertEventDispatched(string $eventClass)` | イベントがディスパッチされたことを確認する |
| `assertEventNotDispatched(string $eventClass)` | イベントがディスパッチされていないことを確認する |
| `resetDispatchedEvents()` | 記録を削除する |

記録されるのは、トレイトの `dispatch()` でディスパッチしたイベントだけです。`getEventDispatcher()` を渡したサービスがディスパッチしたイベントは記録されません。その場合は、`addListener()` で受け取って確認します。
