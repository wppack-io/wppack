# OAuthSecurity

[English](../../../components/security/oauth-security.md) | 日本語

OAuth 2.0 / OpenID Connect 認証ブリッジ

## 概要

| 項目 | 値 |
|------|-----|
| パッケージ名 | `wppack/oauth-security` |
| 名前空間 | `WPPack\Component\Security\Bridge\OAuth\` |
| レイヤー | Abstraction（Bridge） |
| 主な依存 | `wppack/security`, `firebase/php-jwt` |

外部 IdP による OAuth 2.0 / OpenID Connect SSO 認証を WPPack Security コンポーネントに統合する Bridge パッケージです。18 種の専用プロバイダーと Generic OIDC プロバイダーをサポートし、`firebase/php-jwt` を使用した ID トークン検証と自前の OAuth/OIDC フロー実装を組み合わせています。

## インストール

```bash
composer require wppack/oauth-security
```

## 設定

### OAuthConfiguration

OAuth / OIDC の設定を定義します:

```php
use WPPack\Component\Security\Bridge\OAuth\Configuration\OAuthConfiguration;

$configuration = new OAuthConfiguration(
    clientId: 'your-client-id',
    clientSecret: 'your-client-secret',
    redirectUri: 'https://example.com/oauth/callback',
    scopes: ['openid', 'email', 'profile'],
    pkceEnabled: true,                                // PKCE（推奨）
);
```

| パラメータ | 型 | デフォルト | 説明 |
|-----------|------|-----------|------|
| `clientId` | `string` | — | OAuth クライアント ID |
| `clientSecret` | `string` | — | OAuth クライアントシークレット |
| `redirectUri` | `string` | — | コールバック URL |
| `scopes` | `list<string>` | `['openid', 'email', 'profile']` | 要求スコープ |
| `authorizationEndpoint` | `?string` | `null` | 認可エンドポイント（Generic 用） |
| `tokenEndpoint` | `?string` | `null` | トークンエンドポイント |
| `userinfoEndpoint` | `?string` | `null` | UserInfo エンドポイント |
| `jwksUri` | `?string` | `null` | JWKS URI |
| `issuer` | `?string` | `null` | 発行者 |
| `discoveryUrl` | `?string` | `null` | OIDC Discovery URL |
| `endSessionEndpoint` | `?string` | `null` | ログアウトエンドポイント |
| `pkceEnabled` | `bool` | `true` | PKCE の有効化 |

`scopes` の既定値はプロバイダーにかかわらず `['openid', 'email', 'profile']` です。GitHub、Discord、Facebook、Amazon、Apple などスコープの異なるプロバイダーでは、`scopes` を明示するか、空配列 `[]` を渡してください。空配列のときは、プロバイダーの既定のスコープを使います。

専用プロバイダーのエンドポイントと issuer は組み込みの値で決まり、`OAuthConfiguration` に指定した値があればそれを優先します。

## プロバイダー

### ProviderInterface

各 IdP の差異を吸収するインターフェースです:

```php
interface ProviderInterface
{
    public static function definition(): ProviderDefinition;
    public function getAuthorizationUrl(string $state, string $nonce, ?string $codeChallenge = null, string $codeChallengeMethod = 'S256'): string;
    public function getTokenEndpoint(): string;
    public function getUserInfoEndpoint(): ?string;
    public function getJwksUri(): ?string;
    public function getIssuer(): ?string;
    public function getEndSessionEndpoint(): ?string;

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function normalizeUserInfo(array $data): array;
    public function supportsOidc(): bool;

    /** @param array<string, mixed> $claims */
    public function validateClaims(array $claims): void;
}
```

OIDC 対応のプロバイダーでトークンレスポンスに ID トークンがあるときは、その ID トークンのクレームを使います。それ以外は UserInfo エンドポイントを呼び、`normalizeUserInfo()` で標準のクレーム名に変換します。

### GoogleProvider

Google アカウント（個人）および Google Workspace に対応:

```php
use WPPack\Component\Security\Bridge\OAuth\Provider\GoogleProvider;

$provider = new GoogleProvider(
    configuration: $configuration,
    hostedDomain: 'example.com',  // Workspace ドメイン制限（null=全アカウント許可）
);
```

| パラメータ | 型 | 説明 |
|-----------|------|------|
| `hostedDomain` | `null\|string\|list<string>` | `null`: 全アカウント許可、`string`: 単一ドメイン制限、`list<string>`: 複数ドメイン（`hd` パラメータには先頭のドメインを使う） |

- OIDC 対応: `supportsOidc() = true`
- RP-Initiated Logout: 非対応（`getEndSessionEndpoint() = null`）
- `hd` パラメータによるドメインヒント + ID トークンの `hd` クレームのサーバーサイド検証

### EntraIdProvider

Microsoft Entra ID（旧 Azure AD）に対応:

```php
use WPPack\Component\Security\Bridge\OAuth\Provider\EntraIdProvider;

$provider = new EntraIdProvider(
    configuration: $configuration,
    tenantId: 'your-tenant-id',
);
```

- OIDC 対応、RP-Initiated Logout 対応
- テナント ID からエンドポイントを自動構築。`tenantId` は GUID、`common`、`organizations`、`consumers` のいずれかで、それ以外は `InvalidArgumentException`
- `common` / `organizations` では、ID トークンの issuer はサインインしたユーザーのテナントになります。issuer を `https://login.microsoftonline.com/{tenantid}/v2.0` とし、`IdTokenValidator` がトークンの `tid` クレーム（GUID）を `{tenantid}` に入れて照合します。`consumers` の issuer は Microsoft の個人アカウント用テナント（`9188040d-6c67-4c5b-b112-36a304b66dad`）です
- Microsoft の JWKS の鍵には `alg` がないため、`IdTokenValidator` は `alg` のない鍵を RS256 として扱います
- `prompt=select_account` をデフォルトで追加

### GitHubProvider

GitHub OAuth 2.0 に対応:

```php
$provider = new GitHubProvider(configuration: $configuration);
```

- OAuth 2.0（OIDC 非対応）
- 既定のスコープ（`scopes: []` のとき）: `read:user`, `user:email`
- `/user` API でユーザー情報を取得、OIDC 標準クレームに正規化
- PKCE の `code_challenge` は送らない

### AppleProvider

Sign in with Apple に対応:

```php
$provider = new AppleProvider(configuration: $configuration);
```

- OIDC 対応、`response_mode=form_post`
- 既定のスコープ（`scopes: []` のとき）: `openid`, `email`, `name`
- ユーザー情報は ID トークンから取得（UserInfo エンドポイントなし）

### DiscordProvider

Discord OAuth 2.0 に対応:

```php
$provider = new DiscordProvider(configuration: $configuration);
```

- OAuth 2.0（OIDC 非対応）
- 既定のスコープ（`scopes: []` のとき）: `identify`, `email`
- アバター URL を自動構築

### FacebookProvider

Facebook Login に対応:

```php
$provider = new FacebookProvider(configuration: $configuration);
```

- OAuth 2.0（OIDC 非対応）、Graph API v21.0
- 既定のスコープ（`scopes: []` のとき）: `email`, `public_profile`
- PKCE の `code_challenge` は送らない

### SlackProvider

Slack の OpenID Connect に対応:

```php
$provider = new SlackProvider(configuration: $configuration);
```

- OIDC 対応、標準クレーム

### LineProvider

LINE Login v2.1 に対応:

```php
$provider = new LineProvider(configuration: $configuration);
```

- OIDC 対応
- ID トークンがないときは `/v2/profile` を使い、`userId` → `sub`、`displayName` → `name` に正規化

### ドメインベースプロバイダー

Okta, Auth0, OneLogin, Keycloak, Cognito は `domain` パラメータからエンドポイントを自動構築します。Discovery URL のユーザー指定は不要です:

```php
use WPPack\Component\Security\Bridge\OAuth\Provider\OktaProvider;

$provider = new OktaProvider(
    configuration: $configuration,
    domain: 'dev-123456.okta.com',
);
```

| クラス | domain 例 |
|-------|-----------|
| `OktaProvider` | `dev-123456.okta.com` |
| `Auth0Provider` | `your-tenant.auth0.com` |
| `OneLoginProvider` | `your-company.onelogin.com` |
| `KeycloakProvider` | `keycloak.example.com/realms/myrealm` |
| `CognitoProvider` | `your-domain.auth.us-east-1.amazoncognito.com` |

すべて OIDC 対応です。Discovery Document のエンドポイントを使う場合は、`getDiscoveryUrl()` の URL を `OidcDiscovery` で取得して、コンストラクタの `discoveryDocument` か `setDiscoveryDocument()` に渡します。プロバイダーが自動で取得することはありません:

```php
$provider->setDiscoveryDocument($discovery->discover($provider->getDiscoveryUrl()));
```

Google、Entra ID、Microsoft、Yahoo、Yahoo! JAPAN、d アカウントのプロバイダーも同じ方法に対応しています（Google の URL は定数 `GoogleProvider::DISCOVERY_URL`）。

### GenericOidcProvider

任意の OIDC 準拠 IdP に対応:

```php
$provider = new GenericOidcProvider(
    configuration: $configuration,                       // discoveryUrl を指定
    discovery: new OidcDiscovery($httpClient, $transientManager),
);
```

OIDC Discovery（`.well-known/openid-configuration`）によるエンドポイント自動取得に対応。`OAuthConfiguration` の `discoveryUrl` でディスカバリー URL を指定し、`OidcDiscovery` を渡すと、エンドポイントが最初に必要になったとき（認可 URL の生成時など）にディスカバリードキュメントを取得します（24 時間キャッシュ）。プロバイダーの生成時にはリクエストしません。取得に失敗した場合、ログイン開始時は `wp-login.php?oauth_error=1` に、コールバック時は認証失敗になります。`OAuthConfiguration` でエンドポイントを個別に指定することもできます。

### YahooProvider

Yahoo (global) の OpenID Connect に対応:

```php
$provider = new YahooProvider(configuration: $configuration);
```

- OIDC 対応
- Discovery URL: `https://api.login.yahoo.com/.well-known/openid-configuration`

### YahooJapanProvider

Yahoo! JAPAN YConnect v2 に対応:

```php
$provider = new YahooJapanProvider(configuration: $configuration);
```

- OIDC 対応
- Discovery URL: `https://auth.login.yahoo.co.jp/yconnect/v2/.well-known/openid-configuration`

### DAccountProvider

NTT docomo d Account Connect に対応:

```php
$provider = new DAccountProvider(configuration: $configuration);
```

- OIDC 対応
- Discovery URL: `https://conf.uw.docomo.ne.jp/.well-known/openid-configuration`
- エンドポイントと JWKS URI は組み込み。`OAuthConfiguration` の `jwksUri` か Discovery Document を渡すと、組み込みの JWKS URI より優先される

### AmazonProvider

Login with Amazon (LWA) に対応:

```php
$provider = new AmazonProvider(configuration: $configuration);
```

- OAuth 2.0（OIDC 非対応）
- 既定のスコープ（`scopes: []` のとき）: `profile`
- `user_id` → `sub` に正規化

### MicrosoftProvider

Microsoft 個人アカウント（outlook.com、live.com 等）に対応:

```php
$provider = new MicrosoftProvider(configuration: $configuration);
```

- OIDC 対応、テナント `consumers` 固定
- ID トークンの issuer は Microsoft の個人アカウント用テナント `https://login.microsoftonline.com/9188040d-6c67-4c5b-b112-36a304b66dad/v2.0` です（`consumers` ではありません）
- Entra ID と同じ Microsoft identity platform を使用（組織アカウントは `EntraIdProvider` を使用）

### ProviderDefinition / ProviderRegistry

各プロバイダーは `ProviderDefinition` を返す `definition()` メソッドを実装しています:

```php
use WPPack\Component\Security\Bridge\OAuth\Provider\ProviderDefinition;
use WPPack\Component\Security\Bridge\OAuth\Provider\ProviderRegistry;

// 全プロバイダー定義を取得
$definitions = ProviderRegistry::definitions();

// 特定プロバイダーの定義
$def = ProviderRegistry::definition('google');
$def->type;           // 'google'
$def->label;          // 'Google'
$def->dropdownLabel;  // 'Google'
$def->oidc;           // true
$def->requiredFields; // []
$def->defaultScopes;  // ['openid', 'email', 'profile']

// プロバイダークラスを取得
$class = ProviderRegistry::providerClass('google'); // GoogleProvider::class

// プロバイダー識別子の一覧
$types = ProviderRegistry::types(); // ['amazon', 'apple', ...]
```

存在しない識別子に対して、`definition()` と `providerClass()` は `null` を返します。

`ProviderDefinition` のプロパティ:

| プロパティ | 型 | 説明 |
|-----------|------|------|
| `type` | `string` | プロバイダー識別子（`google`, `entra-id` 等） |
| `label` | `string` | 表示名（`Google`, `Entra ID` 等） |
| `dropdownLabel` | `string` | ドロップダウン用表示名（`Google`, `Microsoft Entra ID` 等） |
| `oidc` | `bool` | OIDC 対応かどうか |
| `requiredFields` | `list<string>` | 追加必須フィールド（`['domain']`, `['tenant_id']` 等） |
| `optionalFields` | `list<string>` | 追加の任意フィールド（Google の `['hosted_domain']`） |
| `defaultScopes` | `list<string>` | デフォルトスコープ（OAuth Login プラグインが使用） |

## 認証フロー

### シングルサイト

```mermaid
sequenceDiagram
    actor B as ブラウザ
    participant E as OAuthEntryPoint
    participant I as IdP
    participant O as OAuthAuthenticator
    participant A as AuthenticationManager

    B->>E: ログインボタンをクリック<br/>start()
    E->>E: state, nonce, PKCE code_verifier を生成し<br/>サイトトランジェントに保存
    E->>B: バインディング Cookie を発行し、そのハッシュを state と一緒に保存<br/>authorization endpoint にリダイレクト
    B->>I: IdP でユーザー認証
    I->>B: ?code=xxx&state=yyy で callback URL に<br/>リダイレクト（form_post なら POST）
    B->>O: supports() → true (GET / POST + code + state)
    Note over O: authenticate()
    O->>O: state 検証（サイトトランジェントから取得、ワンタイム）
    O->>O: バインディング Cookie が state のハッシュと一致するか検証<br/>（ログイン CSRF 対策）
    O->>I: code → token 交換（TokenExchanger）
    O->>O: ID Token 検証（IdTokenValidator + JwksProvider）
    O->>O: OAuthResponseReceivedEvent をディスパッチし<br/>SelfValidatingPassport を返却
    O->>O: createToken()<br/>OAuthUserResolver でユーザー解決
    O->>A: onAuthenticationSuccess()<br/>state に保存した returnTo への RedirectResponse
    A->>A: wp_clear_auth_cookie() で既存セッションクリア
    A->>A: wp_set_auth_cookie() でセッション確立、wp_login を発火
    A->>B: リダイレクトを送信
```

token endpoint・JWKS・ID トークン・UserInfo・クロスサイトリダイレクトの実行時エラーは、致命的エラーではなく認証失敗（`AuthenticationException`）として扱います。

### マルチサイト（クロスサイト SSO）

```mermaid
sequenceDiagram
    actor B as ブラウザ
    participant S as sub.example.com
    participant I as IdP
    participant M as main.example.com

    B->>S: ログインクリック
    S->>S: OAuthEntryPoint::start(returnTo: 'https://sub.example.com/wp-admin/')<br/>state に returnTo とバインディング Cookie のハッシュを保存<br/>（ネットワーク共有のサイトトランジェント）
    S->>B: IdP にリダイレクト<br/>（callback URL = main.example.com/oauth/callback）
    B->>I: 認証
    I->>M: コールバック
    Note over M: OAuthAuthenticator::authenticate()
    M->>M: 通常の認証フロー実行
    M->>M: CrossSiteRedirector::needsRedirect(returnTo) → true
    M->>M: ワンタイムトークン生成<br/>（HMAC 署名 + サイトトランジェント保存、バインディングのハッシュ付き）
    M->>S: auto-submit フォームで<br/>sub.example.com/oauth/verify に POST
    Note over S: OAuthAuthenticator
    S->>S: supports() → true (POST + _wppack_oauth_token)
    S->>S: トークン検証 + sub.example.com の<br/>バインディング Cookie を照合 → user 取得
    S->>S: AuthenticationManager が<br/>wp_set_auth_cookie() でセッション確立
    S->>B: returnTo にリダイレクト
```

## コンポーネント

### OAuthEntryPoint

OAuth 認証フローのエントリポイントです:

```php
use WPPack\Component\Security\Bridge\OAuth\OAuthEntryPoint;

$entryPoint = new OAuthEntryPoint(
    provider: $provider,
    configuration: $configuration,
    stateStore: $stateStore,         // OAuthStateStore
    authSession: $authSession,       // AuthenticationSession
    request: $request,
);

// IdP にリダイレクト（処理は戻らない）
$entryPoint->start(returnTo: admin_url());

// ログイン URL のみ取得（リダイレクトしない）。出力の前に呼ぶ
$loginUrl = $entryPoint->getLoginUrl(returnTo: admin_url());
```

`start()` と `getLoginUrl()` は、state を保存し、ブラウザに結び付けの Cookie を付けることがあるので、ページを出力する前に呼んでください。ログインのリンクを置くときは、リンク先で認可リクエストを始めるルート（`OAuthAuthorizeController`）を指します。プロバイダーの Discovery に失敗した場合、`start()` は `wp-login.php?oauth_error=1` にリダイレクトし、`getLoginUrl()` は `RuntimeException` をスローします。

### コントローラー

ルートに割り当てるコントローラーです。どれも引数なしで呼び出し、`Response` を返します。

| コントローラー | 役割 |
|---|---|
| `OAuthAuthorizeController` | IdP の認可 URL にリダイレクトする。`return_to` クエリで戻り先を、`link=1` と `_wpnonce` で紐付けを指定する |
| `OAuthCallbackController` | コールバックを `AuthenticationManager` に渡す |
| `OAuthVerifyController` | クロスサイトトークンの検証を `AuthenticationManager` に渡す |

コールバックと verify のパスは、`OAuthAuthenticator` の `callbackPath` / `verifyPath` と合わせてください。比較にはサイトのディレクトリを除いたパス（`SitePath`）を使うので、`https://example.com/blog` のようなサブディレクトリのサイトでも `/oauth/callback` と書きます。

#### SSO 専用構成（onLoginInit）

`onLoginInit()` を `login_init` のリスナーから呼ぶと、WordPress のフォームログインを無効化し、`wp-login.php` へのアクセスを IdP にリダイレクトします。エントリーポイント自身はフックを登録しません（OAuth Login プラグインでは `OAuthLoginForm` が、SSO 専用でプロバイダーが 1 つのときだけ呼びます）:

```php
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;

final class SsoOnlyLogin
{
    public function __construct(private readonly OAuthEntryPoint $entryPoint) {}

    #[AsEventListener(event: 'login_init')]
    public function onLoginInit(): void
    {
        $this->entryPoint->onLoginInit();
    }
}
```

`onLoginInit()` が行うこと:

| フック | 説明 |
|--------|------|
| `login_init` アクション | `wp-login.php` への GET アクセスを IdP にリダイレクト |

`$_GET['action']` がある場合（`logout`, `lostpassword` 等）はリダイレクトをスキップし、WordPress 標準フローを維持します。`?oauth_error` がある場合もリダイレクトせず、失敗したログインのエラーを表示します。`?loggedout`（IdP のセッションですぐに再ログインするのを防ぐため）と `?interim-login`（セッション切れのモーダル）でもリダイレクトしません。ログイン中のユーザーは、`?reauth` があるときだけリダイレクトします。

`login_url` フィルターは登録しません。ページ上のログインリンクを描画するたびに認可リクエストを発行すると、state の保存とバインディング Cookie の発行がページ描画のたびに起きるためです。ログインリンクは `wp-login.php` を指したままで、アクセス時に `login_init` で IdP にリダイレクトします。

`getLoginUrl()` の `returnTo` は、このサイトのホストの URL（またはパス）だけを受け付け、それ以外は `admin_url()` にします。マルチサイトでは、ログインを始めたサイト（バインディング Cookie があるサイト）でログインを完了させるためです。

### OAuthAuthenticator

Security コンポーネントの `AuthenticatorInterface` を実装する中核クラスです:

```php
use WPPack\Component\Security\Bridge\OAuth\OAuthAuthenticator;

$authenticator = new OAuthAuthenticator(
    provider: $provider,
    configuration: $configuration,
    stateStore: $stateStore,
    tokenExchanger: $tokenExchanger,
    userResolver: $userResolver,
    dispatcher: $eventDispatcher,
    blogContext: $blogContext,               // BlogContextInterface
    userRepository: $userRepository,         // UserRepositoryInterface
    callbackPath: '/oauth/callback',        // コールバックパス
    idTokenValidator: $idTokenValidator,     // OIDC の場合
    jwksProvider: $jwksProvider,             // OIDC の場合
    crossSiteRedirector: null,              // マルチサイト用
    httpClient: $httpClient,                // GitHub 等の UserInfo 取得用
    verifyPath: '/oauth/verify',            // クロスサイト検証パス
);
```

- `supports()`: GET（クエリ）または POST（`response_mode=form_post`、Apple）の `code` + `state`（エラー時は `error` + `state`）パラメータで `callbackPath` に一致、または POST + `_wppack_oauth_token` で `verifyPath` に一致
- `authenticate()`: state 検証 → ブラウザバインディング検証 → code→token 交換 → ID Token 検証 → ユーザー解決
- `onAuthenticationSuccess()`: state に保存した returnTo へのリダイレクトを返す（セッションは `AuthenticationManager` が確立）
- `onAuthenticationFailure()`: `wp-login.php?oauth_error=1` にリダイレクト（紐付けの失敗では戻り先に `oauth_link_error=1` を付ける）

### BrowserBinding

Security コンポーネントの `WPPack\Component\Security\Authentication\BrowserBinding` を使い、認可リクエストを開始したブラウザに結び付けます（SAML ブリッジと共通、Cookie 名は `OAuthEntryPoint::BINDING_COOKIE_NAME`）。state だけでは「このサイトが発行したリクエストである」ことしか示せず、攻撃者が自分で開始したログインのコールバック URL を被害者に開かせると、被害者が攻撃者のアカウントでログインしてしまいます（ログイン CSRF）。

ログイン開始時にランダムな値の Cookie（`wppack_oauth_binding`、HttpOnly、セッション Cookie）を発行し、そのハッシュを state と一緒に保存します。コールバック（クロスサイトの場合は verify）では、同じ Cookie が届いた場合だけログインを完了します。既に Cookie があるブラウザでは値を再利用するため、複数のタブで開始したログインも完了します。HTTPS のサイトでは `SameSite=None` です。Apple の form_post コールバックや、マルチサイトのメインサイトからサブサイトへの POST でも Cookie を送るためです。HTTPS でないサイトでは、こうした別オリジンからの POST に Cookie が付かないので、該当するログインはブラウザに結び付けずに受け付けます（ログイン CSRF は防げません。本番は HTTPS にしてください）。紐付けは常に結び付けが必要なので、この場合は失敗します。

### OAuthLogoutHandler

OIDC RP-Initiated Logout に対応:

```php
use WPPack\Component\Security\Bridge\OAuth\OAuthLogoutHandler;

$logoutHandler = new OAuthLogoutHandler(
    provider: $provider,
    authSession: $authSession,
    redirectAfterLogout: home_url(),
);

// ローカルログアウトを行い、IdP のログアウト URL を返す（非対応のプロバイダーでは null）
$url = $logoutHandler->initiateLogout(
    idToken: $savedIdToken,
    returnTo: home_url(),
);

if ($url !== null) {
    wp_redirect($url);
    exit;
}

// ローカルログアウトのみ
$logoutHandler->handleLocalLogout();

// RP-Initiated Logout 対応チェック
if ($logoutHandler->supportsRemoteLogout()) {
    // IdP からもログアウトすることを表示
}
```

`initiateLogout()` はリダイレクトを行いません。呼び出し側で、返された URL へリダイレクトしてください。

### OAuthTokenBadge

OAuth トークン情報を保持する Badge です。Passport に自動追加されます:

```php
use WPPack\Component\Security\Bridge\OAuth\Badge\OAuthTokenBadge;

$badge = $passport->getBadge(OAuthTokenBadge::class);
$subject = $badge->getSubject();
$email = $badge->getClaim('email');
$tokenSet = $badge->getTokenSet();
```

### OAuthResponseReceivedEvent

トークン検証成功後、ユーザー解決前にディスパッチされるイベントです（ログイン後の紐付けではディスパッチしません）:

```php
use WPPack\Component\Security\Bridge\OAuth\Event\OAuthResponseReceivedEvent;

final class OAuthAuditListener
{
    public function __invoke(OAuthResponseReceivedEvent $event): void
    {
        $subject = $event->getSubject();
        $claims = $event->getClaims();
        $tokenSet = $event->getTokenSet();

        // 監査ログの記録等
    }
}
```

## ユーザー解決

### OAuthUserResolverInterface

OAuth のサブジェクト ID とクレームから WordPress ユーザーを解決するインターフェースです:

```php
interface OAuthUserResolverInterface
{
    /**
     * @param array<string, mixed> $claims
     */
    public function resolveUser(string $subject, array $claims): \WP_User;

    /**
     * ログイン中のユーザーが始めた紐付け
     *
     * @param array<string, mixed> $claims
     */
    public function linkUser(\WP_User $user, string $subject, array $claims): \WP_User;
}
```

### OAuthUserResolver（デフォルト実装）

```php
use WPPack\Component\Security\Authentication\ExistingUserLinking;
use WPPack\Component\Security\Bridge\OAuth\UserResolution\OAuthUserResolver;

$userResolver = new OAuthUserResolver(
    providerName: 'google',               // プロバイダー名（meta key に使用）
    userRepository: $userRepository,       // UserRepositoryInterface
    sanitizer: $sanitizer,                 // Sanitizer
    autoProvision: true,                   // JIT プロビジョニング（デフォルト: false）
    emailClaim: 'email',                   // メールアドレスクレーム
    firstNameClaim: 'given_name',          // 名クレーム（OIDC 標準）
    lastNameClaim: 'family_name',          // 姓クレーム（OIDC 標準）
    displayNameClaim: 'name',              // 表示名クレーム
    dispatcher: $eventDispatcher,          // プロビジョニングのイベント用
    existingUserLinking: ExistingUserLinking::VerifiedEmail,
);
```

`firstNameClaim`、`lastNameClaim`、`displayNameClaim` に `null` を渡すと、その項目を保存・同期しません。

ログインのたびに、名、姓、表示名をクレームに合わせて更新します。メールアドレスは、ユーザーの作成時にだけ設定します。すべてのクレームをユーザーメタ `_wppack_oauth_claims_{providerName}` に JSON で、プロバイダー名を `_wppack_sso_provider` に保存します。

クレームから WordPress のロールは設定しません。新規ユーザーのロールは WordPress の「新規ユーザーのデフォルト権限グループ」（`default_role`）です。クレームに応じてロールを割り当てるには、保存されたクレームを使う [Role Provisioning プラグイン](../../plugins/role-provisioning-plugin.md)を使ってください。

### サブジェクト ID バインディング

初回ログイン時、OAuth サブジェクト ID がユーザーメタ（`_wppack_oauth_sub_{providerName}`）に保存されます。プロバイダー名ごとに異なるメタキーを使用するため、複数の IdP を安全に併用できます。

ログイン時に、メールアドレスで見つかった既存ユーザーへサブジェクト ID を結び付けるかは、`OAuthUserResolver` の `existingUserLinking`（`ExistingUserLinking`）で決めます。

| 値 | 動作 |
|---|---|
| `ExistingUserLinking::VerifiedEmail`（既定） | `email_verified` クレームが `true`（Cognito の文字列 `"true"` を含む）のときだけ結び付ける |
| `ExistingUserLinking::Email` | メールアドレスが一致すれば結び付ける。IdP 側でメールアドレスを確認しているときだけ使う |
| `ExistingUserLinking::Never` | 結び付けない。既存ユーザーはログイン後に紐付ける |

既定値が確認済みのメールアドレスだけを使うのは、IdP のプロフィールに任意のメールアドレスを書ける利用者が、そのアドレスを持つ WordPress ユーザー（管理者を含む）としてログインできないようにするためです。`email_verified` を返さないプロバイダー（GitHub など）は、既定値では既存ユーザーと結び付きません。`email_verified` は `email` クレームについての値なので、`emailClaim` に別のクレーム（`preferred_username` など）を指定したときは、確認済みとして扱いません。Discord はメールアドレスの `verified` を `email_verified` として渡します。別のサブジェクト ID が保存済みのユーザーには結び付けません。

### ログイン後の紐付け

ログイン中のユーザーは、自分の WordPress アカウントに OAuth アカウントを紐付けられます。認可エンドポイントを `?link=1&_wpnonce=…` で開くと、`OAuthAuthorizeController` はログイン中であることと nonce（アクション `OAuthAuthorizeController::LINK_NONCE_ACTION`）を確認し、ユーザー ID を state と一緒に保存します。どちらかが欠けると 403 を返します。戻り先の既定値は `profile.php` です。コールバックが GET でこのサイトに戻るときは、紐付けを始めたユーザーがまだログイン中であることも確かめます。ログアウトするとブラウザ結び付けの Cookie を消すので（`BrowserBinding::forget()`。OAuth Login プラグインは `wp_logout` で呼びます）、IdP の画面で止めたままの紐付けが、同じブラウザで次にサインインした人のアカウントで完了することはありません。

コールバックでは、`OAuthAuthenticator` が state のユーザーに対して `OAuthUserResolverInterface::linkUser()` を呼びます。`OAuthUserResolver::linkUser()` は、サブジェクト ID がほかのユーザーに紐付いているとき、またはそのユーザーに別のサブジェクト ID が保存済みのとき（先に解除が必要）に認証エラーにします。紐付けはログインではありません。Passport に `AccountLinkBadge` が付き、`AuthenticationManager` は認証 Cookie の発行も `wp_login` も行いません（ブラウザのログイン状態は変わりません）。マルチサイトでほかのサイトから始めた紐付けは、メインサイトでは保存せず、サブジェクト ID とクレームをクロスサイトトークンに載せます。開始したサイトの verify で、同じブラウザから届いたことを確かめてから保存します。成功すると戻り先に `oauth_linked=1` を、失敗すると `oauth_link_error=1` を付けてリダイレクトします。紐付けの解除はメタ `OAuthUserResolver::subjectMetaKey($providerName)` を削除するだけです。

サブジェクト ID がログイン名と一致する既存ユーザーも紐付けません。サブジェクト ID は、そのアカウントの持ち主を示すものではないためです。

サブジェクト ID による検索はネットワーク全体が対象です。マルチサイトではコールバックがメインサイトで動くため、ほかのサイトだけに所属するユーザーもここで見つかります。

### JIT プロビジョニング

`autoProvision: true` で、認証成功時にユーザーが存在しない場合に自動作成:

1. サブジェクト ID でメタ検索
2. `email` クレーム（`sanitize_email()` 済み）でメールアドレス検索。見つかったユーザーは `existingUserLinking` が許すときだけ紐付け、そうでなければ認証エラー
3. サブジェクト ID（`sanitize_user()` 済み）と同じログイン名のユーザーがいれば認証エラー
4. いずれも見つからない場合、`wp_insert_user()` で新規作成

## マルチサイト対応

### CrossSiteRedirector

マルチサイトで複数のサブサイトが異なるドメインを持つ場合に使用します:

```php
use WPPack\Component\Security\Bridge\OAuth\Multisite\CrossSiteRedirector;
use WPPack\Component\Site\BlogContext;
use WPPack\Component\Site\SiteRepository;
use WPPack\Component\Transient\SiteTransientManager;

$redirector = new CrossSiteRedirector(
    blogContext: new BlogContext(),
    siteRepository: new SiteRepository(),
    transientManager: new SiteTransientManager(),
    allowedHosts: ['main.example.com', 'sub.example.com'],
    verifyPath: '/oauth/verify',
);

$authenticator = new OAuthAuthenticator(
    // ...
    crossSiteRedirector: $redirector,
);
```

SAML Bridge の `CrossSiteRedirector` と同じパターンですが、SAMLResponse の代わりに HMAC 署名付きワンタイムトークンを使用します:

- `redirect()`: ワンタイムトークン生成（`wp_hash()` + サイトトランジェント保存、ログインのバインディングのハッシュ付き）→ auto-submit フォーム
- `verify($token, $request)`: サイトトランジェントからトークン取得・削除（ワンタイム、有効期限 120 秒）→ HMAC 検証 → リクエストのバインディング Cookie を照合 → `CrossSiteLogin`（ユーザー ID と、紐付けの場合はサブジェクト ID とクレーム）を返却。無効なら `null`
- `verifyToken($token, $request)`: `verify()` と同じ検証を行い、ユーザー ID だけを返却
- `needsRedirect($url)`: URL のホストが現在のサイトと違うか

リダイレクト先のホストは、`allowedHosts` にあるものと、マルチサイトに登録されたサイトのドメインだけを許可します。それ以外は認証失敗になります。

トークンはメインサイトが発行し、サブサイトが検証するため、ネットワーク共有のサイトトランジェント（`SiteTransientManager`）に保存します。

> [!NOTE]
> リダイレクト先 URL は HTTPS にします。http を使うのは、戻り先が http で、現在のサイトも HTTPS でないときだけです。`.local` / `.localhost` ドメインは自動許可されません。

## PKCE (Proof Key for Code Exchange)

OAuth 2.0 の認可コード横取り攻撃を防止する PKCE（RFC 7636）をデフォルトで有効化しています:

```php
use WPPack\Component\Security\Bridge\OAuth\Pkce\PkceGenerator;

// 自動的に OAuthEntryPoint で使用される
$pkce = PkceGenerator::generate();
// ['code_verifier' => '...', 'code_challenge' => '...', 'code_challenge_method' => 'S256']
```

`OAuthConfiguration` で `pkceEnabled: false` を設定して無効化できますが、セキュリティ上推奨しません。

## トークン管理

### TokenExchanger

認可コードをトークンに交換します:

```php
use WPPack\Component\Security\Bridge\OAuth\Token\TokenExchanger;

$exchanger = new TokenExchanger($httpClient);
$tokenSet = $exchanger->exchange(
    tokenEndpoint: $provider->getTokenEndpoint(),
    code: $authorizationCode,
    redirectUri: $configuration->getRedirectUri(),
    clientId: $configuration->getClientId(),
    clientSecret: $configuration->getClientSecret(),
    codeVerifier: $codeVerifier,
);
```

### TokenRefresher

リフレッシュトークンで新しいアクセストークンを取得します:

```php
use WPPack\Component\Security\Bridge\OAuth\Token\TokenRefresher;

$refresher = new TokenRefresher($httpClient);
$newTokenSet = $refresher->refresh(
    tokenEndpoint: $provider->getTokenEndpoint(),
    refreshToken: $savedRefreshToken,
    clientId: $configuration->getClientId(),
    clientSecret: $configuration->getClientSecret(),
);
```

省略可能な引数 `scopes` で、要求するスコープを絞れます。レスポンスにリフレッシュトークンがなければ `getRefreshToken()` は `null` です。ログイン時のトークンは Bridge では保存しないので、必要なら `OAuthResponseReceivedEvent` で保存してください。

### IdTokenValidator

`firebase/php-jwt` を使用して ID トークンの署名とクレームを検証します:

```php
use WPPack\Component\Security\Bridge\OAuth\Token\IdTokenValidator;

$validator = new IdTokenValidator();
$claims = $validator->validate(
    idToken: $tokenSet->getIdToken(),
    nonce: $storedNonce,
    clientId: $configuration->getClientId(),
    issuer: $provider->getIssuer(),
    jwks: $jwksProvider->getKeys($provider->getJwksUri()),
);
```

検証項目: `iss`, `aud`, `exp`, `iat`（5 分を超える未来を拒否）, `nonce`, `azp`（`aud` が複数のとき）。失敗すると `RuntimeException` をスローします。

### OidcDiscovery / JwksProvider

OIDC Discovery ドキュメントと JWKS キーセットを取得・キャッシュします:

```php
use WPPack\Component\Security\Bridge\OAuth\Token\OidcDiscovery;
use WPPack\Component\Security\Bridge\OAuth\Token\JwksProvider;

$discovery = new OidcDiscovery($httpClient, $transientManager);
$document = $discovery->discover('https://accounts.google.com/.well-known/openid-configuration');

$jwksProvider = new JwksProvider($httpClient, $transientManager);
$keys = $jwksProvider->getKeys($document->getJwksUri());
```

キャッシュ TTL: Discovery = 24 時間、JWKS = 1 時間（WordPress transient 使用）

## IdP 設定ガイド

### Google

```php
$configuration = new OAuthConfiguration(
    clientId: 'xxx.apps.googleusercontent.com',
    clientSecret: 'GOCSPX-xxx',
    redirectUri: 'https://example.com/oauth/callback',
    scopes: ['openid', 'email', 'profile'],
);

$provider = new GoogleProvider(
    configuration: $configuration,
    hostedDomain: 'example.com',  // Workspace のみに制限する場合
);
```

Google Cloud Console での設定:
- **認証情報** > OAuth 2.0 クライアント ID を作成
- **承認済みのリダイレクト URI**: `https://example.com/oauth/callback`

### Azure AD (Entra ID)

```php
$configuration = new OAuthConfiguration(
    clientId: 'your-application-id',
    clientSecret: 'your-client-secret',
    redirectUri: 'https://example.com/oauth/callback',
    scopes: ['openid', 'email', 'profile'],
);

$provider = new EntraIdProvider(
    configuration: $configuration,
    tenantId: 'your-tenant-id',
);
```

Azure Portal での設定:
- **アプリの登録** > 新規登録
- **リダイレクト URI**: `https://example.com/oauth/callback`（Web プラットフォーム）
- **証明書とシークレット** > 新しいクライアントシークレット

### GitHub

```php
$configuration = new OAuthConfiguration(
    clientId: 'your-github-client-id',
    clientSecret: 'your-github-client-secret',
    redirectUri: 'https://example.com/oauth/callback',
    scopes: ['read:user', 'user:email'],
    pkceEnabled: false,  // GitHubProvider は code_challenge を送らない
);

$provider = new GitHubProvider(
    configuration: $configuration,
);
```

GitHub Settings での設定:
- **Developer settings** > OAuth Apps > New OAuth App
- **Authorization callback URL**: `https://example.com/oauth/callback`

> [!NOTE]
> GitHub は OIDC 非対応のため、ID トークンは発行されません。UserInfo は `/user` API から取得されます。`httpClient` パラメータを `OAuthAuthenticator` に渡す必要があります。

## セキュリティ考慮事項

| 脅威 | 対策 | 実装箇所 |
|------|------|----------|
| 認可コード横取り | PKCE (S256) | `PkceGenerator` |
| CSRF | state パラメータ（ワンタイム、サイトトランジェント） | `OAuthStateStore` |
| ログイン CSRF | state をブラウザのバインディング Cookie に結び付ける | `BrowserBinding` |
| トークン偽造 | ID Token の署名検証（JWKS） | `IdTokenValidator` |
| リプレイ攻撃 | nonce 検証 + state ワンタイム消費 | `OAuthAuthenticator` |
| オープンリダイレクト | 同一オリジンチェック + `wp_validate_redirect()` | `OAuthAuthenticator` |
| アカウント乗っ取り | サブジェクト ID バインディング。既存ユーザーとの紐付けは、既定では検証済みメールアドレスだけ | `OAuthUserResolver` |
| XSS / プロフィール改ざん | クレームのサニタイズ（`sanitize_text_field()` / `sanitize_email()`） | `OAuthUserResolver` |
| セッション固定 | 認証成功時に既存セッションクリア→再発行 | `AuthenticationManager` |
| 情報漏洩（エラーメッセージ） | 全コンポーネントでエラーメッセージ汎用化 | `JwksProvider`, `OidcDiscovery`, `IdTokenValidator`, `TokenExchanger`, `TokenRefresher` |
| MITM / ダウングレード攻撃 | 全エンドポイントで HTTPS 強制 | `TokenExchanger`, `TokenRefresher`, `OidcDiscovery`, `JwksProvider`, `DiscoveryDocument` |
| 不正メール形式によるユーザー解決エラー | `filter_var()` によるメール形式検証 | `OAuthUserResolver` |
| クロスサイト攻撃 | ホストの許可リスト + HMAC 署名トークン + HTTPS のサイトからは HTTPS だけに送信 | `CrossSiteRedirector` |
| Workspace ドメイン詐称 | `hd` クレームのサーバーサイド検証 | `GoogleProvider` |
| プロビジョニング失敗時の情報漏洩防止 | `wp_insert_user()` のエラー詳細を例外に含めず、`OAuthUserProvisionFailedEvent` で通知 | `OAuthUserResolver` |
| ユーザー列挙 | 認証失敗時の一律エラーページ | `onAuthenticationFailure()` |

## セキュリティイベントフック

WordPress アクションフック:

| フック名 | 発火タイミング | パラメータ |
|---------|-------------|-----------|
| `wppack_oauth_authenticated` | IdP のレスポンスの検証成功時、ユーザー解決の前（紐付けでは発火しない） | `$subject`, `$claims` |
| `wppack_oauth_authentication_failed` | 認証失敗時 | `$exception` |
| `wppack_oauth_authentication_error` | IdP がコールバックでエラーを返したとき | `$errorCode`, `$errorDescription` |
| `wppack_oauth_cross_site_redirect` | クロスサイトリダイレクト時 | `$targetUrl` |
| `wppack_oauth_logout` | `OAuthLogoutHandler::initiateLogout()` の実行時。`$userId` はログアウトしたユーザーの ID | `$userId`, `$remote` |

EventDispatcher イベント（`WPPack\Component\Security\Bridge\OAuth\Event\`）:

| イベント | タイミング | 主なメソッド |
|---------|-------------|-----------|
| `OAuthResponseReceivedEvent` | IdP のレスポンスの検証成功時、ユーザー解決の前（紐付けでは発行しない） | `getSubject()`, `getClaims()`, `getTokenSet()` |
| `OAuthUserProvisionedEvent` | JIT ユーザー作成時 | `getUser()`, `getSubject()`, `getClaims()` |
| `OAuthUserProvisionFailedEvent` | JIT ユーザー作成失敗時 | `getSubject()`, `getError()` |
| `OAuthUserUpdatedEvent` | 名前や表示名の同期更新時 | `getUser()`, `getClaims()` |

クロスサイト SSO では、コールバックを受けたメインサイトで `OAuthResponseReceivedEvent` と `wppack_oauth_authenticated` は発行されません。ログインが完了するサイトの監査には `wp_login` か `AuthenticationSuccessEvent` を使ってください。

```php
// 使用例: 認証イベントのロギング（LoggerInterface を DI またはクロージャ経由で注入）
add_action('wppack_oauth_authenticated', function (string $subject, array $claims) use ($logger): void {
    $logger->info('OAuth login', ['subject' => $subject, 'email' => $claims['email'] ?? null]);
}, 10, 2);

add_action('wppack_oauth_authentication_error', function (string $errorCode, string $desc) use ($logger): void {
    $logger->error('OAuth error', ['code' => $errorCode, 'description' => $desc]);
}, 10, 2);
```

## 依存関係

### 必須
- **wppack/security** — Security コンポーネント（`AuthenticatorInterface`, `Passport`, `Badge` 等）
- **firebase/php-jwt** ^7.0 — JWT / JWK 処理（ランタイム依存ゼロ）
- **wppack/event-dispatcher** — `OAuthResponseReceivedEvent` のディスパッチ
- **wppack/http-foundation** — `Request` オブジェクト
- **wppack/http-client** — IdP との HTTP 通信
- **wppack/sanitizer** — クレームのサニタイズ
- **wppack/site** — ブログコンテキスト、クロスサイト SSO のサイト検索
- **wppack/transient** — state、クロスサイトトークン、Discovery / JWKS のキャッシュ
- **wppack/user** — ユーザーの検索・作成・更新

### 推奨
- **wppack/dependency-injection** — DI コンテナ統合
