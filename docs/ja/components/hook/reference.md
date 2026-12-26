# Hook リファレンス

[English](../../../components/hook/reference.md) | 日本語

登録の流れ、`HookRegistry`、クラスの一覧です。使い方は [Hook](README.md) を参照してください。

## 登録の流れ

```mermaid
%%{init: {"flowchart": {"wrappingWidth": 700}}}%%
flowchart TB
    n1["HookDiscovery::register($subscriber)"]
    n2["public メソッドのフックと条件のアトリビュートを検出"]
    n1 --> n2
    n3["HookRegistry に追加"]
    n2 --> n3
    n4["HookRegistry::register() / HookDiscovery::apply()"]
    n3 --> n4
    n5["add_action() / add_filter() で WordPress に登録"]
    n4 --> n5
```

`HookDiscovery` は、`ReflectionAttribute::IS_INSTANCEOF` を指定して、`Hook` のサブクラスのアトリビュートを検出します。`Action` または `Filter` を継承したアトリビュートは、ほかのパッケージやプラグインで定義したものも含めて、設定なしで検出されます。

## HookRegistry

`HookRegistry` は、フックの登録状態を管理します。アトリビュートを使用せずにフックを追加することもできます。

```php
use WPPack\Component\Hook\HookRegistry;

$registry = new HookRegistry();

$registry->addAction('init', static function (): void {
    register_post_type('product', ['public' => true, 'label' => 'Products']);
});
$registry->addFilter('the_content', static fn(string $content): string => trim($content), priority: 20);

$registry->register();
```

| メソッド | 説明 |
|---|---|
| `addAction(string $hook, callable $callback, int $priority = 10)` | アクションを追加する |
| `addFilter(string $hook, callable $callback, int $priority = 10)` | フィルターを追加する |
| `register()` | 追加したフックを WordPress に登録する。2 回目以降の呼び出しでは何も実行しない |
| `getActions()` | 追加したアクションを取得する |
| `getFilters()` | 追加したフィルターを取得する |
| `all()` | 追加したすべてのフックを取得する |

`register()` の後にフックを追加すると、`WPPack\Component\Hook\Exception\LogicException` がスローされます。

## クラス

| クラス | 説明 |
|---|---|
| `Attribute\Action` | アクションを登録するアトリビュート。アクションの Named Hook アトリビュートの基底クラス |
| `Attribute\Filter` | フィルターを登録するアトリビュート。フィルターの Named Hook アトリビュートの基底クラス |
| `Attribute\Action\*` | ライフサイクルの Named Hook アトリビュート |
| `Attribute\{Name}\Action\*` | 分野別のアクションの Named Hook アトリビュート |
| `Attribute\{Name}\Filter\*` | 分野別のフィルターの Named Hook アトリビュート |
| `Attribute\AsHookSubscriber` | サブスクライバーとして検出するクラスに付けるアトリビュート |
| `Attribute\Condition\ConditionInterface` | 実行条件のインターフェース |
| `HookDiscovery` | アトリビュートからフックを検出する |
| `HookRegistry` | フックの登録を管理する |
| `Hook` | `Action` と `Filter` の抽象基底クラス |
| `HookType` | フックの種別を表す enum（`Action`、`Filter`） |
| `DependencyInjection\HookServiceProvider` | `HookRegistry` と `HookDiscovery` をサービスとして登録する |
| `DependencyInjection\RegisterHookSubscribersPass` | サブスクライバーを検出するコンパイラーパス |
| `Exception\LogicException` | `register()` の後にフックを追加した場合の例外 |
