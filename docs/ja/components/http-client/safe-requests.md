# 安全なリクエスト

[English](../../../components/http-client/safe-requests.md) | 日本語

Webhook の送信先など、ユーザーが入力した URL にリクエストを送信する場合に、内部ネットワークへの接続を拒否する方法を説明します。

URL を検証しない場合、攻撃者が指定した URL を通じて、サーバーから内部ネットワークやローカルのサービスに接続される可能性があります。この攻撃を SSRF（Server-Side Request Forgery）と呼びます。たとえば、Webhook の URL に `http://169.254.169.254/latest/meta-data/` を指定されると、IAM ロールの一時的な認証情報など、EC2 インスタンスのメタデータを読み取られる可能性があります。

## クライアントの選択

| 接続先 | 使用するもの |
|---|---|
| コード内で指定した URL（自社やサードパーティの API など） | `HttpClient` |
| 常にユーザーや外部が指定する URL（Webhook、OAuth のコールバック、管理画面の URL プレビューなど） | `SafeHttpClient` |
| 1 回だけ送信する、ユーザーが入力した URL | `HttpClient::safe()` |

違いは次のとおりです。

| | `HttpClient` | `HttpClient::safe()` | `SafeHttpClient` |
|---|---|---|---|
| URL とリダイレクト先の検証 | なし | あり | あり |
| `withOptions()` による無効化 | — | 可能 | 不可 |
| 設定用のメソッドの戻り値 | `HttpClient` | `HttpClient` | `SafeHttpClient` |
| 相当する WordPress の関数 | `wp_remote_request()` | `wp_safe_remote_request()` | `wp_safe_remote_request()` |

## SafeHttpClient

型を `SafeHttpClient` にすると、そのクラスのリクエストは常に検証されます。`SafeHttpClient` は `HttpClientServiceProvider` が DI コンテナに登録します。

```php
use WPPack\Component\HttpClient\SafeHttpClient;

final class WebhookSender
{
    public function __construct(
        private readonly SafeHttpClient $http,
    ) {}

    public function send(string $url, array $payload): void
    {
        $this->http->asJson()->post($url, ['json' => $payload]);
    }
}
```

`withOptions(['reject_unsafe_urls' => false])` を呼び出しても、値は `true` のままです。

## safe()

```php
use WPPack\Component\HttpClient\HttpClient;

$http = new HttpClient();

$response = $http
    ->safe()
    ->timeout(10)
    ->asJson()
    ->post($userProvidedUrl, ['json' => $data]);
```

`safe()` は `HttpClient` を返すため、その後に `withOptions(['reject_unsafe_urls' => false])` を呼び出すと無効になります。

## 検証の内容

WordPress の `wp_http_validate_url()` が、送信前に URL を検証します。ホスト名は DNS で解決し、IP アドレスを確認します。そのため、内部の IP アドレスに解決されるドメインも拒否されます。リダイレクト先も同じ方法で検証されます。

拒否される URL は次のとおりです。

| 種類 | 例 |
|---|---|
| ループバック | `http://127.0.0.1/`, `http://localhost/` |
| プライベートネットワーク | `http://10.0.1.5/`, `http://192.168.1.1/` |
| リンクローカル（クラウドのメタデータなど） | `http://169.254.169.254/` |
| 80、443、8080 以外のポート | `http://example.com:3306/` |
| 認証情報を含む URL | `http://user:pass@example.com/` |
| DNS で解決できないホスト | `http://nonexistent.internal/` |

サイト自身のホストは、IP アドレスを確認せずに許可されます。サイト URL のポートも許可されます。

内部のホストを許可するには `http_request_host_is_external` フィルター、許可するポートを変更するには `http_allowed_safe_ports` フィルターを使用します。

> [!WARNING]
> 確認するのは IPv4 アドレスだけです。また、接続時には名前解決が再度行われるため、確認してから接続するまでの間に DNS の応答を変更する攻撃（DNS リバインディング）は防止できません。対策が必要な場合は、ネットワーク側でも内部への通信を制限してください。

## 拒否された場合

`ConnectionException` がスローされます。

```php
use WPPack\Component\HttpClient\Exception\ConnectionException;

try {
    $response = $http->safe()->get('http://169.254.169.254/latest/meta-data/');
} catch (ConnectionException $e) {
    $e->getMessage(); // A valid URL was not provided.
}
```
