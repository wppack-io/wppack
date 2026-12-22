# Rest named hook attributes

English | [日本語](../../ja/components/hook/rest.md)

> Recommended location for subscribers that use named hooks: `src/Rest/Subscriber/`

Provides the WordPress hooks of the REST API as named hooks.

## Actions

| Class | Hook name |
|--------|---------|
| `RestApiInitAction` | `rest_api_init` |

## Filters

| Class | Hook name |
|--------|---------|
| `RestAuthenticationErrorsFilter` | `rest_authentication_errors` |
| `RestPreDispatchFilter` | `rest_pre_dispatch` |
| `RestPreServeRequestFilter` | `rest_pre_serve_request` |
| `RestPreparePostFilter` | `rest_prepare_post` |
| `RestRequestAfterCallbacksFilter` | `rest_request_after_callbacks` |

```php
use WPPack\Component\Hook\Attribute\Rest\Action\RestApiInitAction;
use WPPack\Component\Hook\Attribute\Rest\Filter\RestPreDispatchFilter;

class MyRestSubscriber
{
    #[RestApiInitAction]
    public function onRestApiInit(): void
    {
        // Code to run when the REST API is initialized
    }

    #[RestPreDispatchFilter(priority: 5)]
    public function onPreDispatch(mixed $result, \WP_REST_Server $server, \WP_REST_Request $request): mixed
    {
        // Code to run before dispatch
        return $result;
    }
}
```
