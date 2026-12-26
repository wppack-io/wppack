# Rest named hook attributes

English | [日本語](../../ja/components/hook/rest.md)

Attributes for the hooks of the REST API. The namespaces are `WPPack\Component\Hook\Attribute\Rest\Action` and `WPPack\Component\Hook\Attribute\Rest\Filter`. For usage, see [Hook](README.md).

## Actions

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[RestApiInitAction]` | `rest_api_init` | Run when the REST API is initialized |

## Filters

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[RestAuthenticationErrorsFilter]` | `rest_authentication_errors` | Change the result of the authentication |
| `#[RestPreDispatchFilter]` | `rest_pre_dispatch` | Return a result before the request is dispatched |
| `#[RestPreServeRequestFilter]` | `rest_pre_serve_request` | Output your own response before the response is sent |
| `#[RestPreparePostFilter]` | `rest_prepare_post` | Change the response of a post |
| `#[RestRequestAfterCallbacksFilter]` | `rest_request_after_callbacks` | Change the response after the callbacks run |

## Example

```php
use WPPack\Component\Hook\Attribute\Rest\Action\RestApiInitAction;
use WPPack\Component\Hook\Attribute\Rest\Filter\RestPreDispatchFilter;

final class RestSubscriber
{
    #[RestApiInitAction]
    public function onRestApiInit(): void
    {
        // Work to do when the REST API is initialized
    }

    #[RestPreDispatchFilter(priority: 5)]
    public function onPreDispatch(mixed $result, \WP_REST_Server $server, \WP_REST_Request $request): mixed
    {
        return $result;
    }
}
```
