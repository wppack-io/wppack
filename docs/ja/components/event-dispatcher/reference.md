# EventDispatcher リファレンス

[English](../../../components/event-dispatcher/reference.md) | 日本語

メソッドとクラスの一覧です。使い方は [EventDispatcher](README.md) を参照してください。

## EventDispatcher

| メソッド | 戻り値 | 説明 |
|---|---|---|
| `dispatch(object $event)` | `object` | イベントをディスパッチし、同じオブジェクトを返す |
| `addListener(string $event, callable $listener, int $priority = 10, int $acceptedArgs = PHP_INT_MAX, ?string $eventClass = null)` | `void` | リスナーを登録する |
| `removeListener(string $event, callable $listener, int $priority = 10)` | `void` | リスナーを解除する |
| `addSubscriber(EventSubscriberInterface $subscriber)` | `void` | サブスクライバーを登録する |
| `removeSubscriber(EventSubscriberInterface $subscriber)` | `void` | サブスクライバーを解除する |
| `hasListeners(string $event)` | `bool` | リスナーがあるかを返す。`WordPressEvent` のサブクラスは、クラス名ではなくフック名で指定する |

## クラス

| クラス | 説明 |
|---|---|
| `EventDispatcher` | PSR-14 に準拠したイベントディスパッチャー。WordPress のフックを使用する |
| `Event` | イベントの基底クラス。PSR-14 の `StoppableEventInterface` を実装する |
| `WordPressEvent` | WordPress のフックのイベント（`$hookName`、`$args`、`$filterValue`、getter） |
| `EventSubscriberInterface` | サブスクライバーのインターフェース |
| `Attribute\AsEventListener` | リスナーを定義するアトリビュート |
| `DependencyInjection\EventDispatcherServiceProvider` | DI サービスプロバイダー |
| `DependencyInjection\RegisterEventListenersPass` | リスナーとサブスクライバーを検出して登録するコンパイラーパス |
| `Test\EventDispatcherTestTrait` | テスト用のトレイト |
| `Exception\InvalidArgumentException` | `eventClass` が不正である |
| `Exception\ExceptionInterface` | このコンポーネントの例外の共通インターフェース |
