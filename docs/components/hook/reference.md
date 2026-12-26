# Hook reference

English | [日本語](../../ja/components/hook/reference.md)

The registration flow, `HookRegistry` and the list of classes. For usage, see [Hook](README.md).

## Registration flow

```mermaid
%%{init: {"flowchart": {"wrappingWidth": 700}}}%%
flowchart TB
    n1["HookDiscovery::register($subscriber)"]
    n2["Find the hook and condition attributes of the public methods"]
    n1 --> n2
    n3["Add them to HookRegistry"]
    n2 --> n3
    n4["HookRegistry::register() / HookDiscovery::apply()"]
    n3 --> n4
    n5["Register them with WordPress through add_action() / add_filter()"]
    n4 --> n5
```

`HookDiscovery` finds the attributes that are subclasses of `Hook`, with `ReflectionAttribute::IS_INSTANCEOF`. Attributes that extend `Action` or `Filter` are found without any configuration, including those defined in other packages and plugins.

## HookRegistry

`HookRegistry` holds the state of the hook registration. You can also add hooks to it without attributes.

```php
use WPPack\Component\Hook\HookRegistry;

$registry = new HookRegistry();

$registry->addAction('init', static function (): void {
    register_post_type('product', ['public' => true, 'label' => 'Products']);
});
$registry->addFilter('the_content', static fn(string $content): string => trim($content), priority: 20);

$registry->register();
```

| Method | Description |
|---|---|
| `addAction(string $hook, callable $callback, int $priority = 10)` | Add an action |
| `addFilter(string $hook, callable $callback, int $priority = 10)` | Add a filter |
| `register()` | Register the added hooks with WordPress. Further calls do nothing |
| `getActions()` | Get the added actions |
| `getFilters()` | Get the added filters |
| `all()` | Get all added hooks |

Adding a hook after `register()` throws `WPPack\Component\Hook\Exception\LogicException`.

## Classes

| Class | Description |
|---|---|
| `Attribute\Action` | Attribute that registers an action. Base class of the named hook attributes for actions |
| `Attribute\Filter` | Attribute that registers a filter. Base class of the named hook attributes for filters |
| `Attribute\Action\*` | Named hook attributes of the lifecycle |
| `Attribute\{Name}\Action\*` | Named hook attributes for actions, by area |
| `Attribute\{Name}\Filter\*` | Named hook attributes for filters, by area |
| `Attribute\AsHookSubscriber` | Attribute for classes to find as subscribers |
| `Attribute\Condition\ConditionInterface` | Interface for conditions on running a callback |
| `HookDiscovery` | Finds hooks from attributes |
| `HookRegistry` | Manages the hook registration |
| `Hook` | Abstract base class of `Action` and `Filter` |
| `HookType` | Enum for the kind of hook (`Action`, `Filter`) |
| `DependencyInjection\HookServiceProvider` | Registers `HookRegistry` and `HookDiscovery` as services |
| `DependencyInjection\RegisterHookSubscribersPass` | Compiler pass that finds the subscribers |
| `Exception\LogicException` | Exception for adding a hook after `register()` |
