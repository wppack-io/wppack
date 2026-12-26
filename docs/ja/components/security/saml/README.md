# SAML でログインする

[English](../../../../components/security/saml/README.md) | 日本語

Okta、Microsoft Entra ID、Google Workspace などの IdP（Identity Provider）のアカウントで、WordPress にログインできるようにするパッケージです。WordPress は SAML 2.0 の SP（Service Provider）として動作します。

```mermaid
sequenceDiagram
    actor B as ブラウザ
    participant W as WordPress（SP）
    participant I as IdP（Okta など）

    B->>W: ログインの URL を開く
    W->>B: IdP へリダイレクト（AuthnRequest）
    B->>I: ログイン
    I->>B: 署名付きの Response を返す
    B->>W: ACS URL へ POST
    W->>W: Response を検証し、WordPress のユーザーを決定
    W->>B: ログインして元のページへ戻る
```

## 目的別の案内

| 目的 | ページ |
|---|---|
| コードを書かずに、設定画面で導入する | [SAML Login プラグイン](../../../plugins/saml-login-plugin.md) |
| 独自のプラグインに組み込む | このページの[ログインを組み込む](#ログインを組み込む) |
| 使用する IdP の設定方法を調べる、メタデータを交換する | [IdP の設定](identity-providers.md) |
| 既存ユーザーとの紐付け、自動作成、属性の保存を設定する | [ユーザー](users.md) |
| 設定項目、マルチサイト、フック、セキュリティ対策を調べる | [リファレンス](reference.md) |

## インストール

```bash
composer require wppack/saml-security wppack/routing
```

## ログインを組み込む

[Security のコンテナを作成](../README.md#1-コンテナを作成する)済みであることを前提とします。

> [!IMPORTANT]
> 本番環境では HTTPS を使用してください。HTTPS でないサイトでは、ログイン CSRF を防止できず、[ログイン後の紐付け](users.md#ログイン後に紐付ける)もできません。

### 1. IdP と SP を設定する

IdP にアプリケーションを登録し、取得した値を指定します。登録方法は [IdP の設定](identity-providers.md)を参照してください。

```php
use WPPack\Component\Security\Bridge\SAML\Configuration\IdpSettings;
use WPPack\Component\Security\Bridge\SAML\Configuration\SamlConfiguration;
use WPPack\Component\Security\Bridge\SAML\Configuration\SpSettings;

$configuration = new SamlConfiguration(
    idpSettings: new IdpSettings(
        entityId: 'https://idp.example.com/metadata',
        ssoUrl: 'https://idp.example.com/sso',
        sloUrl: null,
        x509Cert: SAML_IDP_CERTIFICATE, // wp-config.php で定義した定数
    ),
    spSettings: new SpSettings(
        entityId: home_url(),
        acsUrl: home_url('/saml/acs'),
    ),
);
```

### 2. 認証処理を組み立てる

```php
use Psr\EventDispatcher\EventDispatcherInterface;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Sanitizer\Sanitizer;
use WPPack\Component\Security\Authentication\AuthenticationManager;
use WPPack\Component\Security\AuthenticationSession;
use WPPack\Component\Security\Bridge\SAML\Factory\SamlAuthFactory;
use WPPack\Component\Security\Bridge\SAML\SamlAuthenticator;
use WPPack\Component\Security\Bridge\SAML\SamlEntryPoint;
use WPPack\Component\Security\Bridge\SAML\Session\SamlMessageStore;
use WPPack\Component\Security\Bridge\SAML\UserResolution\SamlUserResolver;
use WPPack\Component\Site\BlogContext;
use WPPack\Component\User\UserRepository;

$factory = new SamlAuthFactory($configuration);
$messageStore = new SamlMessageStore();
$dispatcher = $container->get(EventDispatcherInterface::class);

// ログインを開始する
$entryPoint = new SamlEntryPoint(
    authFactory: $factory,
    authSession: $container->get(AuthenticationSession::class),
    request: $container->get(Request::class),
    messageStore: $messageStore,
);

// IdP からの Response を処理する
$container->get(AuthenticationManager::class)->addAuthenticator(new SamlAuthenticator(
    authFactory: $factory,
    userResolver: new SamlUserResolver(
        userRepository: new UserRepository(),
        sanitizer: new Sanitizer(),
        autoProvision: false,
        dispatcher: $dispatcher,
    ),
    dispatcher: $dispatcher,
    blogContext: new BlogContext(),
    messageStore: $messageStore,
    acsPath: '/saml/acs',
    entryPoint: $entryPoint,
));
```

この設定では、ユーザーを自動作成せず、メールアドレスが一致する既存ユーザーとの紐付けもしません。最初のログインでユーザーを決定する方法を、[ユーザー](users.md)を参照して設定してください。

### 3. ルートを登録する

```php
use WPPack\Component\Routing\RouteRegistry;
use WPPack\Component\Security\Bridge\SAML\Configuration\SpMetadataExporter;
use WPPack\Component\Security\Bridge\SAML\SamlAcsController;
use WPPack\Component\Security\Bridge\SAML\SamlMetadataController;

$router = new RouteRegistry();
$router->addRoute(
    '/saml/acs',
    new SamlAcsController($container->get(AuthenticationManager::class)),
    name: 'saml_acs',
    methods: ['POST'],
);
$router->addRoute(
    '/saml/metadata',
    new SamlMetadataController(new SpMetadataExporter($configuration)),
    name: 'saml_metadata',
    methods: ['GET'],
);
```

ルートを追加した後は、リライトルールの更新が必要です。プラグインの有効化時に `$router->flush()` を実行するか、管理画面の「設定 > パーマリンク」を開いてください。

`/saml/acs` は、手順 1 の `acsUrl`、手順 2 の `acsPath` と一致させます。`https://example.com/blog` のようなサブディレクトリのサイトでも、`acsPath` には `/blog` を含めません。

### 4. ログインのリンクを表示する

リンク先のページで `start()` を呼び出します。`wp-login.php` のアクションを使用する例です。

```php
add_action('login_form_saml_login', static function () use ($entryPoint): void {
    $entryPoint->start(admin_url()); // IdP へリダイレクトして終了する
});

add_filter('login_message', static function (string $message): string {
    $url = add_query_arg('action', 'saml_login', wp_login_url());

    return $message . sprintf('<p><a class="button" href="%s">SSO でログイン</a></p>', esc_url($url));
});
```

ログインに失敗した場合は、`wp-login.php?saml_error=true` に戻ります。

## ログイン画面を IdP に置き換える

`wp-login.php` を開いたときに直接 IdP へ移動させるには、`login_init` で `onLoginInit()` を呼び出します。

```php
add_action('login_init', $entryPoint->onLoginInit(...));
```

| アクセス | 動作 |
|---|---|
| 通常の GET、`?action=lostpassword`、`?action=register` など | IdP へリダイレクトする |
| `?action=logout`、`postpass`、`confirmaction` | WordPress の処理をそのまま行う |
| `?interim-login`（セッション切れの再ログイン画面） | WordPress の画面を表示する |
| ログイン済みの場合（`?reauth` を除く） | `redirect_to` の URL、または管理画面へ移動する |
| `?saml_error` | エラーページ（403）を表示する |
| `?loggedout` | サイトのトップページへ移動する |

この設定だけでは、XML-RPC などのパスワード認証は無効になりません。無効にするには、WordPress の `authenticate` フィルターから `wp_authenticate_username_password` と `wp_authenticate_email_password` を外します（優先度はどちらも `20`）。

## IdP のアプリ一覧からログインする

IdP 側から開始したログインでは、受け取った Response をログインに使用せず、WordPress から改めてログインを開始します。利用者は IdP にログイン済みのため、通常は操作なしで完了します。`SamlAuthenticator` に `entryPoint` を渡さない場合は、ログインに失敗します。

## シングルログアウトを有効にする

シングルログアウト（SLO）を有効にすると、WordPress でログアウトしたときに IdP からもログアウトし、IdP でログアウトしたときに WordPress からもログアウトします。

1. `IdpSettings` の `sloUrl` に IdP の URL、`SpSettings` の `sloUrl` に `home_url('/saml/slo')` を指定します。
2. `SamlAuthenticator` に `sessionManager: new SamlSessionManager(new UserRepository())` を渡します。
3. ルートとフックを登録します。

```php
use WPPack\Component\EventDispatcher\WordPressEvent;
use WPPack\Component\Security\Bridge\SAML\SamlLogoutHandler;
use WPPack\Component\Security\Bridge\SAML\SamlLogoutListener;
use WPPack\Component\Security\Bridge\SAML\SamlSloController;
use WPPack\Component\Security\Bridge\SAML\Session\SamlSessionManager;

$sessionManager = new SamlSessionManager(new UserRepository());
$logoutHandler = new SamlLogoutHandler($factory, redirectAfterLogout: home_url());

$router->addRoute(
    '/saml/slo',
    new SamlSloController(
        $logoutHandler,
        $sessionManager,
        $container->get(AuthenticationSession::class),
        $container->get(Request::class),
        new BlogContext(),
    ),
    name: 'saml_slo',
);

$logoutListener = new SamlLogoutListener($logoutHandler, $sessionManager);
add_action('wp_logout', static function (int $userId) use ($logoutListener): void {
    $logoutListener->onLogout(new WordPressEvent('wp_logout', [$userId]));
}, PHP_INT_MAX);
```
