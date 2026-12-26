# SiteHealth reference

English | [日本語](../../ja/components/site-health/reference.md)

Lists of the attributes, methods, classes and exceptions. See [SiteHealth](README.md) for usage.

## Arguments of AsHealthCheck

| Argument | Type | Default | Description |
|---|---|---|---|
| `id` | `string` | (required) | The ID of the test |
| `label` | `string` | (required) | The name of the test |
| `category` | `string` | (required) | The label of the badge. The value is output as it is |
| `async` | `bool` | `false` | Registers an async test |

## Arguments of AsDebugInfo

| Argument | Type | Default | Description |
|---|---|---|---|
| `section` | `string` | (required) | The key of the section |
| `label` | `string` | (required) | The heading of the section |
| `description` | `?string` | `null` | The text below the heading |
| `showCount` | `bool` | `false` | Shows the number of entries in the heading |
| `private` | `bool` | `false` | Leaves the whole section out of the information copied to the clipboard |

## SiteHealthRegistry

| Method | Behavior |
|---|---|
| `add(HealthCheckInterface\|DebugSectionInterface $object): self` | Adds a test or debug information |
| `register(): void` | Registers the hooks in the next table. Later calls do nothing |

| Hook | Action |
|---|---|
| `site_status_tests` | Adds the tests |
| `debug_information` | Adds the debug information |
| `wp_ajax_health-check-{id}` | Answers the AJAX request of an async test. `{id}` is the ID of the test with the first `_` replaced by `-` |

## Result

| Method | Description |
|---|---|
| `good()`, `recommended()`, `critical()` | Static methods that [create a result](README.md#test-results). The arguments are `label`, `description` and `actions` (optional) |
| `getStatus()` | Returns the `Status` (`Good`, `Recommended`, `Critical`) |
| `getLabel()`, `getDescription()`, `getActions()` | Return the given values |
| `toArray(string $test, string $badgeLabel)` | Returns the array that WordPress expects |

## Classes

| Class | Description |
|---|---|
| `HealthCheckInterface` | The interface of tests |
| `DebugSectionInterface` | The interface of debug information |
| `Result` | The result of a test |
| `Status` | The enum of the test status |
| `SiteHealthRegistry` | Registers tests and debug information |
| `Attribute\AsHealthCheck` | The attribute that defines a test |
| `Attribute\AsDebugInfo` | The attribute that defines debug information |
| `DependencyInjection\SiteHealthServiceProvider` | The service provider that registers `SiteHealthRegistry` |

## Exceptions

The namespace is `WPPack\Component\SiteHealth\Exception`. Both implement `ExceptionInterface`.

| Exception | Condition |
|---|---|
| `InvalidArgumentException` | The class passed to `add()` does not have the matching attribute |
| `LogicException` | `add()` was called after `register()` |
