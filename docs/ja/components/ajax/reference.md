# Ajax リファレンス

[English](../../../components/ajax/reference.md) | 日本語

処理の順序、クラス、メソッドの一覧です。使い方は [Ajax](README.md) を参照してください。

## 処理の順序

`AjaxHandlerRegistry::register()` は、public メソッドの `#[Ajax]` を読み取り、`access` に応じて次のフックに登録します。

| `access` | フック |
|---|---|
| `Access::Public` | `wp_ajax_{action}` と `wp_ajax_nopriv_{action}` |
| `Access::Authenticated` | `wp_ajax_{action}` |
| `Access::Guest` | `wp_ajax_nopriv_{action}` |

リクエストを受け取ると、次の順に実行されます。

```mermaid
flowchart TB
    request["Ajax リクエスト"] --> nonce["nonce を検証<br/>（checkReferer を指定した場合）"]
    nonce --> granted["権限を確認<br/>（#91;IsGranted#93; がある場合）"]
    granted --> handler["ハンドラーを実行"]
    handler -->|"JsonResponse（400 未満）"| success["wp_send_json_success()"]
    handler -->|"JsonResponse（400 以上）"| error["wp_send_json_error()"]
    handler -->|"HttpException<br/>AccessDeniedException"| error
    granted -->|"権限なし（403）"| error
```

## `#[Ajax]`

`WPPack\Component\Ajax\Attribute\Ajax`

メソッドに付けます。1 つのメソッドに複数付けられます。

| パラメータ | 型 | デフォルト | 説明 |
|---|---|---|---|
| `action` | `string` | （必須） | Ajax のアクション名 |
| `access` | `Access` | `Access::Public` | 対象のユーザー |
| `checkReferer` | `?string` | `null` | 検証する nonce のアクション名 |
| `priority` | `int` | `10` | フックの優先度 |

## AjaxHandlerRegistry

`WPPack\Component\Ajax\AjaxHandlerRegistry`

コンストラクターの引数は、すべて省略できます。

| パラメータ | 型 | 説明 |
|---|---|---|
| `request` | `?Request` | ハンドラーに渡すリクエスト。省略した場合は `Request::createFromGlobals()` |
| `security` | `?Security` | `AbstractAjaxController` のメソッドと `#[IsGranted]` の判定に使用する `Security` |
| `isGrantedChecker` | `?IsGrantedChecker` | `#[IsGranted]` を判定するオブジェクト |

## AbstractAjaxController

`WPPack\Component\Ajax\AbstractAjaxController`

| メソッド | 戻り値 | 説明 |
|---|---|---|
| `getUser()` | `?\WP_User` | 現在のユーザーを取得 |
| `getUserId()` | `int` | 現在のユーザーの ID を取得。未ログインの場合は `0` |
| `isGranted(string $attribute, mixed $subject = null)` | `bool` | 権限を確認 |
| `denyAccessUnlessGranted(string $attribute, mixed $subject = null, string $message = 'Access Denied.')` | `void` | 権限がない場合に `AccessDeniedException` をスロー |
| `json(mixed $data, int $statusCode = 200, array $headers = [])` | `JsonResponse` | `JsonResponse` を作成 |
