# Rest Named Hook アトリビュート

[English](../../../components/hook/rest.md) | 日本語

REST API のフックに対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\Rest\Action` と `WPPack\Component\Hook\Attribute\Rest\Filter` です。使い方は [Hook](README.md) を参照してください。

## アクション

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[RestApiInitAction]` | `rest_api_init` | REST API の初期化時に処理を実行する |

## フィルター

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[RestAuthenticationErrorsFilter]` | `rest_authentication_errors` | 認証の結果を変更する |
| `#[RestPreDispatchFilter]` | `rest_pre_dispatch` | リクエストの処理前に結果を返す |
| `#[RestPreServeRequestFilter]` | `rest_pre_serve_request` | レスポンスの送信前に独自の出力を行う |
| `#[RestPreparePostFilter]` | `rest_prepare_post` | 投稿のレスポンスを変更する |
| `#[RestRequestAfterCallbacksFilter]` | `rest_request_after_callbacks` | コールバックの実行後にレスポンスを変更する |

## 例

```php
use WPPack\Component\Hook\Attribute\Rest\Action\RestApiInitAction;
use WPPack\Component\Hook\Attribute\Rest\Filter\RestPreDispatchFilter;

final class RestSubscriber
{
    #[RestApiInitAction]
    public function onRestApiInit(): void
    {
        // REST API の初期化時の処理
    }

    #[RestPreDispatchFilter(priority: 5)]
    public function onPreDispatch(mixed $result, \WP_REST_Server $server, \WP_REST_Request $request): mixed
    {
        return $result;
    }
}
```
