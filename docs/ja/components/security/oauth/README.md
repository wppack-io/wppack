# OAuth / OpenID Connect でログインする

[English](../../../../components/security/oauth/README.md) | 日本語

Google、Microsoft Entra ID、GitHub などのアカウントで WordPress にログインできるようにするパッケージです。18 種類のプロバイダーと、OpenID Connect（OIDC）に準拠した任意の IdP に対応しています。

```mermaid
sequenceDiagram
    actor B as ブラウザ
    participant W as WordPress
    participant I as IdP（Google など）

    B->>W: ログインのリンクを開く
    W->>B: IdP の認可画面へリダイレクト
    B->>I: ログインして許可する
    I->>B: コールバック URL へリダイレクト
    B->>W: 認可コードを送信
    W->>I: 認可コードをトークンに交換
    W->>W: トークンを検証し、WordPress のユーザーを決定
    W->>B: ログインして元のページへ戻る
```

## 目的別の案内

| 目的 | ページ |
|---|---|
| コードを書かずに、設定画面で導入する | [OAuth Login プラグイン](../../../plugins/oauth-login-plugin.md) |
| 独自のプラグインに組み込む | このページの[ログインを組み込む](#ログインを組み込む) |
| 使用する IdP の設定方法を調べる | [プロバイダー](providers.md) |
| 既存ユーザーとの紐付け、ユーザーの自動作成を設定する | [ユーザー](users.md) |
| 設定項目、マルチサイト、フック、セキュリティ対策を調べる | [リファレンス](reference.md) |

## インストール

```bash
composer require wppack/oauth-security wppack/routing
```

## ログインを組み込む

Google でログインする例です。[Security のコンテナを作成](../README.md#1-コンテナを作成する)済みであることを前提とします。

### 1. IdP にアプリケーションを登録する

Google Cloud Console で OAuth 2.0 クライアント ID を作成し、承認済みのリダイレクト URI に `https://example.com/oauth/google/callback` を登録します。ほかの IdP での登録方法は[プロバイダー](providers.md#idp-の登録手順)を参照してください。

> [!IMPORTANT]
> 本番環境では HTTPS を使用してください。HTTPS でないサイトでは、ログイン CSRF の防止とアカウントの紐付けに制限があります（[リファレンス](reference.md#ブラウザとの結び付け)）。

### 2. プロバイダーを設定する

```php
use WPPack\Component\Security\Bridge\OAuth\Configuration\OAuthConfiguration;
use WPPack\Component\Security\Bridge\OAuth\Provider\GoogleProvider;

$configuration = new OAuthConfiguration(
    clientId: GOOGLE_CLIENT_ID,         // wp-config.php で定義した定数
    clientSecret: GOOGLE_CLIENT_SECRET,
    redirectUri: home_url('/oauth/google/callback'),
);

$provider = new GoogleProvider($configuration);
```

### 3. 認証処理を組み立てる

```php
use Psr\EventDispatcher\EventDispatcherInterface;
use WPPack\Component\HttpClient\HttpClient;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Sanitizer\Sanitizer;
use WPPack\Component\Security\Authentication\AuthenticationManager;
use WPPack\Component\Security\AuthenticationSession;
use WPPack\Component\Security\Bridge\OAuth\OAuthAuthenticator;
use WPPack\Component\Security\Bridge\OAuth\OAuthEntryPoint;
use WPPack\Component\Security\Bridge\OAuth\State\OAuthStateStore;
use WPPack\Component\Security\Bridge\OAuth\Token\IdTokenValidator;
use WPPack\Component\Security\Bridge\OAuth\Token\JwksProvider;
use WPPack\Component\Security\Bridge\OAuth\Token\TokenExchanger;
use WPPack\Component\Security\Bridge\OAuth\UserResolution\OAuthUserResolver;
use WPPack\Component\Site\BlogContext;
use WPPack\Component\Transient\TransientManager;
use WPPack\Component\User\UserRepository;

$httpClient = new HttpClient();
$stateStore = new OAuthStateStore();
$users = new UserRepository();
$dispatcher = $container->get(EventDispatcherInterface::class);

// ログインを開始する
$entryPoint = new OAuthEntryPoint(
    provider: $provider,
    configuration: $configuration,
    stateStore: $stateStore,
    authSession: $container->get(AuthenticationSession::class),
    request: $container->get(Request::class),
);

// コールバックを処理する
$container->get(AuthenticationManager::class)->addAuthenticator(new OAuthAuthenticator(
    provider: $provider,
    configuration: $configuration,
    stateStore: $stateStore,
    tokenExchanger: new TokenExchanger($httpClient),
    userResolver: new OAuthUserResolver(
        providerName: 'google',
        userRepository: $users,
        sanitizer: new Sanitizer(),
        autoProvision: false,
        dispatcher: $dispatcher,
    ),
    dispatcher: $dispatcher,
    blogContext: new BlogContext(),
    userRepository: $users,
    callbackPath: '/oauth/google/callback',
    idTokenValidator: new IdTokenValidator(),
    jwksProvider: new JwksProvider($httpClient, new TransientManager()),
    httpClient: $httpClient,
));
```

`providerName` は、紐付けの保存に使用する名前です。運用を開始した後に変更すると、紐付け済みのユーザーを見つけられなくなります。

この設定では、ユーザーを自動作成しません。IdP が確認済みとするメールアドレスが既存ユーザーと一致した場合にログインできます。条件は[ユーザー](users.md)で変更できます。

### 4. ルートを登録する

```php
use WPPack\Component\Routing\RouteRegistry;
use WPPack\Component\Security\Bridge\OAuth\OAuthAuthorizeController;
use WPPack\Component\Security\Bridge\OAuth\OAuthCallbackController;

$router = new RouteRegistry();
$router->addRoute(
    '/oauth/google/authorize',
    new OAuthAuthorizeController($entryPoint, $container->get(Request::class)),
    name: 'oauth_google_authorize',
    methods: ['GET'],
);
$router->addRoute(
    '/oauth/google/callback',
    new OAuthCallbackController($container->get(AuthenticationManager::class)),
    name: 'oauth_google_callback',
    methods: ['GET', 'POST'],
);
```

ルートを追加した後は、リライトルールの更新が必要です。プラグインの有効化時に `$router->flush()` を実行するか、管理画面の「設定 > パーマリンク」を開いてください。

コールバックのパスは、手順 1 で登録した URL、手順 3 の `callbackPath` と一致させます。`https://example.com/blog` のようなサブディレクトリのサイトでも、`callbackPath` には `/blog` を含めません。

### 5. ログインのリンクを表示する

```php
add_filter('login_message', static function (string $message): string {
    $url = add_query_arg('return_to', rawurlencode(admin_url()), home_url('/oauth/google/authorize'));

    return $message . sprintf('<p><a class="button" href="%s">Google でログイン</a></p>', esc_url($url));
});
```

`return_to` には、ログイン後に表示する URL を指定します。ログインに失敗した場合は、`wp-login.php?oauth_error=1` に戻ります。

## ログイン画面を IdP に置き換える

`wp-login.php` を開いたときに直接 IdP へ移動させるには、`login_init` で `onLoginInit()` を呼び出します。

```php
add_action('login_init', $entryPoint->onLoginInit(...));
```

次の場合は移動せず、WordPress の画面を表示します。

- `action` パラメータがある場合（`logout`、`lostpassword` など）
- ログインの失敗後（`?oauth_error`）、ログアウトの直後（`?loggedout`）
- セッション切れの再ログイン画面（`?interim-login`）
- ログイン済みの場合（`?reauth` を除く）

この設定だけでは、XML-RPC などのパスワード認証は無効になりません。無効にするには、WordPress の `authenticate` フィルターから `wp_authenticate_username_password` と `wp_authenticate_email_password` を外します（優先度はどちらも `20`）。

## IdP からもログアウトする

RP-Initiated Logout に対応する[プロバイダー](providers.md#対応プロバイダー)では、WordPress と IdP の両方からログアウトできます。

```php
use WPPack\Component\Security\Bridge\OAuth\OAuthLogoutHandler;

$logout = new OAuthLogoutHandler($provider, $container->get(AuthenticationSession::class));

// WordPress からログアウトし、IdP のログアウト URL を返す。非対応の場合は null
$url = $logout->initiateLogout(idToken: $savedIdToken, returnTo: home_url());

wp_redirect($url ?? home_url());
exit;
```

ログイン時のトークンは保存されません。`idToken` を渡す場合は、`OAuthResponseReceivedEvent` のリスナーで保存してください（[イベント](reference.md#イベントとフック)）。
