# EventDispatcher

[English](../../../components/event-dispatcher/README.md) | 日本語

PSR-14 に準拠したイベントディスパッチャーです。イベントをオブジェクトとして定義し、リスナーに渡します。WordPress のフックを基盤としているため、同じ方法で WordPress のアクションとフィルターも処理できます。

```mermaid
flowchart LR
    dispatch["dispatch(イベント)"] --> hooks["WordPress のフック"]
    wp["do_action() / apply_filters()"] --> hooks
    hooks -->|"イベントオブジェクト"| listener["リスナー"]
    hooks -->|"WordPressEvent"| listener2["フックのリスナー"]
```

## 目的別の案内

| 目的 | ページ |
|---|---|
| 基本的な使い方を知る | このページの[最初のイベントをディスパッチする](#最初のイベントをディスパッチする) |
| リスナーとサブスクライバーを作成する、自動で登録する | [リスナー](listeners.md) |
| WordPress のアクションとフィルターを処理する | [WordPress のフック](wordpress-hooks.md) |
| テストを作成する | [テスト](testing.md) |
| メソッドとクラスを調べる | [リファレンス](reference.md) |

## インストール

```bash
composer require wppack/event-dispatcher
```

## 最初のイベントをディスパッチする

### 1. イベントを定義する

イベントは、リスナーに渡すデータを持つクラスです。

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

### 2. リスナーを登録する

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

DI コンテナを使用する場合は、[リスナーを自動で登録](listeners.md#リスナーを自動で登録する)できます。

### 3. イベントをディスパッチする

```php
$event = $dispatcher->dispatch(new UserRegisteredEvent($user, 'registration_form'));
```

登録したリスナーが優先度の順に実行され、`dispatch()` は渡したオブジェクトを返します。

## イベントクラス

- `Event` は `readonly` クラスではないため、サブクラスを `readonly class` として宣言できません。プロパティごとに `readonly` を付けてください。
- `Event` を継承しないクラスのオブジェクトもディスパッチできます。

## 呼び出されるリスナー

`dispatch()` は、イベントのクラス名をフック名として `do_action()` を呼び出します。そのため、WordPress の `add_action()` で登録したリスナーも呼び出されます。

呼び出されるのは、イベントのクラス名そのもので登録したリスナーです。親クラスやインターフェースの名前で登録したリスナーは呼び出されません。

## 伝播を停止する

リスナーが `stopPropagation()` を呼び出すと、`EventDispatcher` に登録した残りのリスナーは呼び出されません。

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
            $event->stopPropagation(); // processPayment() は呼び出されない
        }
    }

    #[AsEventListener(priority: 15)]
    public function processPayment(PaymentProcessingEvent $event): void
    {
        $this->paymentGateway->charge($event->payment);
    }
}
```

- 伝播が停止しているイベントを `dispatch()` に渡した場合、リスナーは呼び出されません。
- [WordPress のフック](wordpress-hooks.md)では、WordPress がすべてのコールバックを呼び出すため、`stopPropagation()` はほかのリスナーに影響しません。
