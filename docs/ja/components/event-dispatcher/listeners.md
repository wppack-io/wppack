# リスナー

[English](../../../components/event-dispatcher/listeners.md) | 日本語

リスナーは、アトリビュート、サブスクライバー、または `addListener()` で登録します。アトリビュートとサブスクライバーは、[DI コンテナで自動的に登録](#リスナーを自動で登録する)できます。

## アトリビュートで定義する

`#[AsEventListener]` を付けたクラスの `__invoke()` が、引数の型のイベントを受け取ります。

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

1 つのクラスで複数のイベントを処理する場合は、`public` メソッドに付けます。

```php
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\EventDispatcher\WordPressEvent;

final class OrderEventHandler
{
    #[AsEventListener(priority: 10)]
    public function sendOrderConfirmation(OrderPlacedEvent $event): void { /* ... */ }

    #[AsEventListener(priority: 20)]
    public function updateInventory(OrderPlacedEvent $event): void { /* ... */ }

    // WordPress のフックは、event にフック名を指定する
    #[AsEventListener(event: 'save_post')]
    public function onSavePost(WordPressEvent $event): void { /* ... */ }
}
```

### アトリビュートのパラメータ

| パラメータ | 型 | デフォルト | 説明 |
|---|---|---|---|
| `event` | `?string` | `null` | イベントのクラス名、または WordPress のフック名。省略した場合は、メソッドの第 1 引数の型から決まる |
| `method` | `?string` | `null` | 呼び出すメソッドの名前。省略した場合は、クラスに付けたときは `__invoke`、メソッドに付けたときはそのメソッド |
| `priority` | `int` | `10` | 優先度。WordPress と同様に、小さい値が先に実行される |
| `acceptedArgs` | `int` | `PHP_INT_MAX` | WordPress のフックから受け取る引数の数。デフォルトではすべての引数を受け取る |

1 つのクラスまたはメソッドに、繰り返し付けることができます。

## サブスクライバーで定義する

`EventSubscriberInterface` を実装したクラスでは、イベントとメソッドの対応を `getSubscribedEvents()` にまとめます。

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

### getSubscribedEvents() の値

| 形式 | 例 | 説明 |
|---|---|---|
| `string` | `'methodName'` | メソッド名（優先度は 10） |
| `[string, int]` | `['methodName', 20]` | メソッド名、優先度 |
| `[string, int, int]` | `['methodName', 10, 3]` | メソッド名、優先度、受け取る引数の数 |
| `[string, int, int, class-string]` | `['methodName', 10, PHP_INT_MAX, SavePostEvent::class]` | 上記に加えて、[`WordPressEvent` のサブクラス](wordpress-hooks.md#引数に名前でアクセスする) |
| 上記の配列のリスト | `[['method1', 10], ['method2', 20]]` | 同じイベントに複数のリスナーを登録する |

DI コンテナを使用しない場合は、`addSubscriber()` で登録します。

## リスナーを自動で登録する

`RegisterEventListenersPass` は、DI コンテナに登録したサービスから次のクラスを検出し、リスナーとして登録します（`wppack/dependency-injection` が必要です）。

- `#[AsEventListener]` を付けたクラス、またはメソッドを持つクラス
- `EventSubscriberInterface` を実装したクラス

両方に該当するクラスでは `#[AsEventListener]` が優先され、サブスクライバーとしては登録されません。

```php
use WPPack\Component\EventDispatcher\DependencyInjection\EventDispatcherServiceProvider;
use WPPack\Component\EventDispatcher\DependencyInjection\RegisterEventListenersPass;

$builder->addServiceProvider(new EventDispatcherServiceProvider());
$builder->addCompilerPass(new RegisterEventListenersPass());

// リスナーをサービスとして登録
$builder->register(SubscribeToNewsletterListener::class)->autowire();
```

`EventDispatcherServiceProvider` は、`EventDispatcher` と、`Psr\EventDispatcher\EventDispatcherInterface` のエイリアスを登録します。複数のプラグインが `RegisterEventListenersPass` を追加しても、リスナーは重複して登録されません。

リスナーは、コンテナが `EventDispatcher` を生成するときにフックへ登録されます。`EventDispatcher` を注入するサービスがない場合でも登録されるように、プラグインの `boot()` で取得してください。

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
> Kernel は `init`（優先度 0）でコンテナをコンパイルします。コンテナで登録するリスナーは、`plugins_loaded` や `after_setup_theme` など、`init` より前に実行されるフックを受け取れません。

## リスナーを手動で登録する

```php
$dispatcher->addListener(UserRegisteredEvent::class, $listener, priority: 20);
```

解除するには、同じイベント名、callable、優先度を指定します。

```php
$dispatcher->removeListener(UserRegisteredEvent::class, $listener, priority: 20);
```
