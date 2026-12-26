# Ajax reference

English | [日本語](../../ja/components/ajax/reference.md)

The processing order, classes and methods. For how to use them, see [Ajax](README.md).

## Processing order

`AjaxHandlerRegistry::register()` reads `#[Ajax]` from the public methods and registers them on these hooks, depending on `access`.

| `access` | Hooks |
|---|---|
| `Access::Public` | `wp_ajax_{action}` and `wp_ajax_nopriv_{action}` |
| `Access::Authenticated` | `wp_ajax_{action}` |
| `Access::Guest` | `wp_ajax_nopriv_{action}` |

A request is processed in this order.

```mermaid
flowchart TB
    request["Ajax request"] --> nonce["Verify the nonce<br/>(if checkReferer is set)"]
    nonce --> granted["Check permissions<br/>(if there is #91;IsGranted#93;)"]
    granted --> handler["Run the handler"]
    handler -->|"JsonResponse (below 400)"| success["wp_send_json_success()"]
    handler -->|"JsonResponse (400 or higher)"| error["wp_send_json_error()"]
    handler -->|"HttpException<br/>AccessDeniedException"| error
    granted -->|"no permission (403)"| error
```

## `#[Ajax]`

`WPPack\Component\Ajax\Attribute\Ajax`

Added to a method. A method can have more than one.

| Parameter | Type | Default | Description |
|---|---|---|---|
| `action` | `string` | (required) | Ajax action name |
| `access` | `Access` | `Access::Public` | Users the handler is for |
| `checkReferer` | `?string` | `null` | Action name of the nonce to verify |
| `priority` | `int` | `10` | Hook priority |

## AjaxHandlerRegistry

`WPPack\Component\Ajax\AjaxHandlerRegistry`

All constructor parameters are optional.

| Parameter | Type | Description |
|---|---|---|
| `request` | `?Request` | Request passed to the handlers. `Request::createFromGlobals()` if omitted |
| `security` | `?Security` | `Security` used by the methods of `AbstractAjaxController` and for `#[IsGranted]` |
| `isGrantedChecker` | `?IsGrantedChecker` | Object that decides `#[IsGranted]` |

## AbstractAjaxController

`WPPack\Component\Ajax\AbstractAjaxController`

| Method | Returns | Description |
|---|---|---|
| `getUser()` | `?\WP_User` | Get the current user |
| `getUserId()` | `int` | Get the ID of the current user, `0` if not logged in |
| `isGranted(string $attribute, mixed $subject = null)` | `bool` | Check a permission |
| `denyAccessUnlessGranted(string $attribute, mixed $subject = null, string $message = 'Access Denied.')` | `void` | Throw an `AccessDeniedException` without the permission |
| `json(mixed $data, int $statusCode = 200, array $headers = [])` | `JsonResponse` | Create a `JsonResponse` |
