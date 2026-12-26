# OAuth リファレンス

[English](../../../../components/security/oauth/reference.md) | 日本語

設定項目、処理の順序、クラス、フックの一覧です。導入の手順は [OAuth / OpenID Connect でログインする](README.md)を参照してください。

## OAuthConfiguration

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

エンドポイントと `issuer` は、組み込みの値を持つプロバイダーでは省略できます。指定した場合は、その値が優先されます。

## 認証の流れ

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

トークンエンドポイント、JWKS、UserInfo への接続の失敗や、ID トークンの検証の失敗は、致命的エラーではなくログインの失敗として扱います。

## マルチサイト

サイトごとにドメインが異なるネットワークでは、IdP にメインサイトのコールバック URL だけを登録します。`CrossSiteRedirector` が、ログインを開始したサイトへ結果を引き継ぎます。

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

`redirectUri` にはメインサイトの URL を指定し、`verifyPath` のルートには `OAuthVerifyController` を割り当てます。引き継ぎ先として許可されるのは、`allowedHosts` のホストと、ネットワークに登録されたサイトのドメインです。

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

- 引き継ぎに使用するトークンは、HMAC で署名され、1 回だけ、120 秒以内に使用できます。
- 引き継ぎ先は HTTPS です。戻り先が http で、現在のサイトも HTTPS でない場合だけ、http を使用します。
- ユーザーの検索は、ネットワーク全体が対象です。

## ブラウザとの結び付け

ログインの開始時に Cookie（`wppack_oauth_binding`）を発行し、コールバックで同じ Cookie が届いた場合だけログインを完了します。第三者が開始したログインの URL を開かせ、その第三者のアカウントでログインさせる攻撃（ログイン CSRF）を防止するためです。

HTTPS でないサイトでは、別のオリジンからの POST で戻るログイン（Apple、マルチサイトの引き継ぎ）に Cookie が付きません。この場合、ログインは結び付けなしで受け付け、アカウントの紐付けは失敗します。

## クラス

| クラス | 役割 |
|---|---|
| `OAuthEntryPoint` | ログインを開始する |
| `OAuthAuthenticator` | コールバックを検証し、ログインさせる |
| `OAuthAuthorizeController` | ログインと紐付けを開始するルート |
| `OAuthCallbackController` | コールバックのルート |
| `OAuthVerifyController` | マルチサイトの引き継ぎを受け取るルート |
| `OAuthLogoutHandler` | IdP からのログアウト |
| `OAuthUserResolver` | WordPress ユーザーの決定（[ユーザー](users.md)） |
| `OAuthStateStore` | 開始したログインの情報を保存する |
| `OAuthTokenBadge` | Passport に付与される、サブジェクト ID、クレーム、トークン |

### OAuthEntryPoint

| メソッド | 動作 |
|---|---|
| `start($returnTo)` | IdP へリダイレクトして終了する。Discovery に失敗した場合は `wp-login.php?oauth_error=1` へ移動する |
| `getLoginUrl($returnTo)` | IdP の URL を返す。Discovery に失敗した場合は `RuntimeException` をスローする |
| `getLinkUrl($user, $returnTo)` | アカウントを紐付ける URL を返す。呼び出す前に nonce を検証する |
| `onLoginInit()` | `wp-login.php` への GET を IdP へリダイレクトする |

いずれも Cookie を発行する場合があるため、ページの出力前に呼び出します。`$returnTo` が現在のサイトの URL でない場合は、管理画面の URL に置き換えられます。

### トークンを扱うクラス

通常は `OAuthAuthenticator` が使用します。API の呼び出しなどで、直接使用することもできます。

| クラス | 役割 |
|---|---|
| `TokenExchanger` | 認可コードをトークンに交換する |
| `TokenRefresher` | リフレッシュトークンで新しいトークンを取得する。`scopes` で要求するスコープを限定できる |
| `IdTokenValidator` | ID トークンの署名と、`iss`、`aud`、`exp`、`iat`、`nonce`、`azp` を検証する。失敗すると `RuntimeException` をスローする |
| `OidcDiscovery` | Discovery Document を取得する（24 時間キャッシュ） |
| `JwksProvider` | 署名の検証に使用する公開鍵を取得する（1 時間キャッシュ） |
| `PkceGenerator` | PKCE の `code_verifier` と `code_challenge` を生成する |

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

### 独自のプロバイダー

専用のクラスがなく、`GenericOidcProvider` でも対応できない IdP では、`ProviderInterface` を実装します。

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

OIDC に対応し、トークンのレスポンスに ID トークンがある場合は、そのクレームを使用します。それ以外の場合は UserInfo エンドポイントを呼び出し、`normalizeUserInfo()` で標準のクレーム名に変換します。

## イベントとフック

| イベント | タイミング | 主なメソッド |
|---------|-------------|-----------|
| `OAuthResponseReceivedEvent` | IdP のレスポンスの検証成功時、ユーザー解決の前（紐付けでは発行しない） | `getSubject()`, `getClaims()`, `getTokenSet()` |
| `OAuthUserProvisionedEvent` | JIT ユーザー作成時 | `getUser()`, `getSubject()`, `getClaims()` |
| `OAuthUserProvisionFailedEvent` | JIT ユーザー作成失敗時 | `getSubject()`, `getError()` |
| `OAuthUserUpdatedEvent` | 名前や表示名の同期更新時 | `getUser()`, `getClaims()` |

| フック名 | 発火タイミング | パラメータ |
|---------|-------------|-----------|
| `wppack_oauth_authenticated` | IdP のレスポンスの検証成功時、ユーザー解決の前（紐付けでは発火しない） | `$subject`, `$claims` |
| `wppack_oauth_authentication_failed` | 認証失敗時 | `$exception` |
| `wppack_oauth_authentication_error` | IdP がコールバックでエラーを返したとき | `$errorCode`, `$errorDescription` |
| `wppack_oauth_cross_site_redirect` | クロスサイトリダイレクト時 | `$targetUrl` |
| `wppack_oauth_logout` | `OAuthLogoutHandler::initiateLogout()` の実行時。`$userId` はログアウトしたユーザーの ID | `$userId`, `$remote` |

マルチサイトで別のサイトへ引き継いだログインでは、`OAuthResponseReceivedEvent` と `wppack_oauth_authenticated` は、どちらのサイトでも発行されません。ログインを記録する場合は、`wp_login` または `AuthenticationSuccessEvent` を使用してください。

```php
// 使用例: 認証イベントのロギング（LoggerInterface を DI またはクロージャ経由で注入）
add_action('wppack_oauth_authenticated', function (string $subject, array $claims) use ($logger): void {
    $logger->info('OAuth login', ['subject' => $subject, 'email' => $claims['email'] ?? null]);
}, 10, 2);

add_action('wppack_oauth_authentication_error', function (string $errorCode, string $desc) use ($logger): void {
    $logger->error('OAuth error', ['code' => $errorCode, 'description' => $desc]);
}, 10, 2);
```

## セキュリティ対策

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
