# SamlSecurity

[English](../../../components/security/saml-security.md) | 日本語

SAML 2.0 SP（Service Provider）認証ブリッジ

## 概要

| 項目 | 値 |
|------|-----|
| パッケージ名 | `wppack/saml-security` |
| 名前空間 | `WPPack\Component\Security\Bridge\SAML\` |
| レイヤー | Abstraction（Bridge） |
| 主な依存 | `wppack/security`, `litesaml/lightsaml` |

外部 IdP（Okta, Azure AD, Google Workspace 等）による SAML 2.0 SSO 認証を WPPack Security コンポーネントに統合する Bridge パッケージです。`litesaml/lightsaml` をラップし、WordPress の認証フローに組み込みます。

## インストール

```bash
composer require wppack/saml-security
```

## 設定

### IdP 設定 (IdpSettings)

IdP（Identity Provider）の情報を定義します:

```php
use WPPack\Component\Security\Bridge\SAML\Configuration\IdpSettings;

$idpSettings = new IdpSettings(
    entityId: 'https://idp.example.com/metadata',
    ssoUrl: 'https://idp.example.com/sso',
    sloUrl: 'https://idp.example.com/slo',          // Single Logout URL（省略可）
    x509Cert: 'MIIC...',
);
```

| パラメータ | 型 | 説明 |
|-----------|------|------|
| `entityId` | `string` | IdP のエンティティ ID |
| `ssoUrl` | `string` | SSO エンドポイント URL |
| `sloUrl` | `?string` | SLO エンドポイント URL |
| `x509Cert` | `string` | IdP の X.509 証明書。PEM でも、その Base64 本体だけでも渡せます。PEM の改行は文字どおりの `\n` でも、失われていてもかまいません。証明書チェーンでは先頭のものを使います |

### SP 設定 (SpSettings)

SP（Service Provider = WordPress サイト）の情報を定義します:

```php
use WPPack\Component\Security\Bridge\SAML\Configuration\SpSettings;

$spSettings = new SpSettings(
    entityId: 'https://example.com',
    acsUrl: 'https://example.com/saml/acs',
    sloUrl: 'https://example.com/saml/slo',     // 省略可
    nameIdFormat: 'urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress',
);
```

| パラメータ | 型 | デフォルト | 説明 |
|-----------|------|-----------|------|
| `entityId` | `string` | — | SP のエンティティ ID |
| `acsUrl` | `string` | — | Assertion Consumer Service URL |
| `sloUrl` | `?string` | `null` | Single Logout URL |
| `nameIdFormat` | `string` | `urn:oasis:names:tc:SAML:1.1:nameid-format:unspecified` | SP メタデータに出力する NameID フォーマット |

### SAML 設定 (SamlConfiguration)

IdP と SP の設定を統合し、セキュリティオプションを制御します:

```php
use WPPack\Component\Security\Bridge\SAML\Configuration\SamlConfiguration;

$configuration = new SamlConfiguration(
    idpSettings: $idpSettings,
    spSettings: $spSettings,
    wantAssertionsSigned: true,     // SP メタデータの WantAssertionsSigned
);
```

## IdP メタデータの取り込み

### IdpMetadataParser

IdP が提供するメタデータ XML から `IdpSettings` を自動生成できます。手動で `entityId`, `ssoUrl`, `x509Cert` 等を個別指定する代わりに、メタデータ XML を一括取り込みます。

```php
use WPPack\Component\Security\Bridge\SAML\Configuration\IdpMetadataParser;

$parser = new IdpMetadataParser();

// XML 文字列から
$idpSettings = $parser->parseXml($xmlString);

// ファイルから
$idpSettings = $parser->parseFile('/path/to/idp-metadata.xml');

// リモート URL から（IdP のメタデータエンドポイント）
$idpSettings = $parser->parseRemoteUrl('https://idp.example.com/metadata');
```

パース結果は `IdpSettings` オブジェクトとして返されます:

| メタデータ要素 | マッピング先 |
|---------------|-------------|
| `entityID` | `IdpSettings::$entityId` |
| `SingleSignOnService[Redirect] Location` | `IdpSettings::$ssoUrl`（HTTP-Redirect がなければ先頭の要素） |
| `SingleLogoutService[Redirect] Location` | `IdpSettings::$sloUrl`（HTTP-Redirect がなければ先頭の要素、要素がなければ `null`） |
| `KeyDescriptor[signing] X509Certificate` | `IdpSettings::$x509Cert`（`signing` がなければ先頭の `KeyDescriptor`） |

署名用の証明書が複数ある場合は、最初のものだけを使います。

取得やパースに失敗したとき、またはメタデータに必須要素が欠けている場合は `InvalidArgumentException` がスローされます。

## SP メタデータの出力

### SpMetadataExporter

SP メタデータ XML の生成とファイル書き出しを担当します:

```php
use WPPack\Component\Security\Bridge\SAML\Configuration\SpMetadataExporter;

$exporter = new SpMetadataExporter($configuration);

// XML 文字列として取得
$xml = $exporter->toXml();

// ファイルに書き出し
$exporter->exportToFile('/path/to/sp-metadata.xml');
```

`toXml()` は `litesaml/lightsaml` のメタデータモデルを使用して、`SamlConfiguration` に基づいた SP メタデータ XML を生成します。

`exportToFile()` はファイル書き出しに失敗した場合 `RuntimeException` をスローします。

## 認証フロー

### SP-Initiated SSO

```mermaid
sequenceDiagram
    actor B as ブラウザ
    participant E as SamlEntryPoint
    participant I as IdP
    participant S as SamlAuthenticator
    participant A as AuthenticationManager

    B->>E: ログインボタンをクリック<br/>start()
    E->>E: AuthnRequest の ID と<br/>ブラウザの Cookie のハッシュを保存
    E->>I: AuthnRequest (HTTP-Redirect)
    B->>I: IdP でユーザー認証
    I->>S: SAMLResponse を ACS URL に POST<br/>supports() → true
    Note over S: authenticate()
    S->>S: 署名、宛先、Issuer、有効期限、<br/>Audience、InResponseTo、リプレイを検証
    S->>S: SamlResponseReceivedEvent をディスパッチし<br/>SelfValidatingPassport を返却
    S->>S: createToken()<br/>SamlUserResolver でユーザー解決
    S->>S: onAuthenticationSuccess()<br/>SLO 用に NameID と SessionIndex を保存
    S->>A: RelayState（同一オリジンのみ）への RedirectResponse
    A->>A: wp_clear_auth_cookie() で既存セッションクリア
    A->>A: wp_set_auth_cookie() でセッション確立、wp_login を発火
    A->>B: リダイレクトを送信
```

### IdP-Initiated SSO

IdP 側からログインが開始される場合も、ACS URL に SAMLResponse が POST され、同じ `SamlAuthenticator` で検証します。ただし、この Response ではログインせず、SP 起点のログインを始め直します。`RelayState` がこのサイトの URL でない場合の戻り先は `admin_url()` です。詳しくは「[ブラウザ結び付けと IdP 起点ログイン](#ブラウザ結び付けと-idp-起点ログイン)」を参照してください。

## コンポーネント

### SamlAuthenticator

Security コンポーネントの `AuthenticatorInterface` を実装する中核クラスです。

```php
use WPPack\Component\Security\Bridge\SAML\SamlAuthenticator;
use WPPack\Component\Security\Bridge\SAML\Factory\SamlAuthFactory;

$factory = new SamlAuthFactory($configuration);

$authenticator = new SamlAuthenticator(
    authFactory: $factory,
    userResolver: $userResolver,
    dispatcher: $eventDispatcher,
    blogContext: $blogContext,         // BlogContextInterface
    messageStore: $messageStore,       // SamlMessageStore
    sessionManager: $sessionManager,   // SamlSessionManager（SLO 用。省略可）
    acsPath: '/saml/acs',              // ACS パス（デフォルト: /saml/acs）
    crossSiteRedirector: null,         // マルチサイト用（後述）
    entryPoint: $entryPoint,           // IdP 起点ログインの始め直し用（後述。省略可）
);
```

- `supports()`: POST リクエストかつ `SAMLResponse` パラメータが存在し、パスが `acsPath` に一致する場合に `true`。比較にはサイトのディレクトリを除いたパス（`SitePath`）を使うので、`https://example.com/blog` のようなサブディレクトリのサイトでも `/saml/acs` と書きます
- `authenticate()`: `litesaml/lightsaml` で SAMLResponse を検証し、`SelfValidatingPassport` を返却
- `createToken()`: `PostAuthenticationToken` を生成（マルチサイトで `crossSiteRedirector` があるときはブログ ID を付与）
- `onAuthenticationSuccess()`: SLO 用に NameID と SessionIndex を保存し、同一オリジンの `RelayState`（なければ `admin_url()`）へのリダイレクトを返す（セッションは `AuthenticationManager` が確立）
- `onAuthenticationFailure()`: `wp-login.php?saml_error=true` にリダイレクト（エラー詳細はフック経由でのみ通知）。紐付けの失敗では、戻り先に `saml_link_error=1` を付ける

`SamlMessageStore` は、送信した AuthnRequest（10 分間）と使用済みの Assertion を、ネットワーク共有のサイトトランジェントに保存します。`SamlSessionManager` は、SLO に使う NameID と SessionIndex をユーザーメタに保存します。

ACS のルートには `SamlAcsController` を割り当てます。リクエストを `AuthenticationManager` に渡し、`SamlAuthenticator` に処理させます。

### SamlEntryPoint

SP-Initiated SSO のエントリポイントです:

```php
use WPPack\Component\Security\Bridge\SAML\SamlEntryPoint;

$entryPoint = new SamlEntryPoint(
    authFactory: $factory,
    authSession: $authSession,       // AuthenticationSession
    request: $request,
    messageStore: $messageStore,     // SamlMessageStore（SamlAuthenticator と同じもの）
);

// IdP にリダイレクト（処理は戻らない）
$entryPoint->start(returnTo: admin_url());

// ログイン URL のみ取得（リダイレクトしない）。出力の前に呼ぶ
$loginUrl = $entryPoint->getLoginUrl(returnTo: admin_url());
```

`start()` と `getLoginUrl()` は、ブラウザにブラウザ結び付けの Cookie（`wppack_saml_binding`）を付けることがあるので、ページを出力する前に呼んでください。ログインのリンクを置くときは、リンク先で `start()` を呼ぶページを指します（プラグインのボタンは `wp-login.php?action=saml_login`）。

#### ブラウザ結び付けと IdP 起点ログイン

AuthnRequest の ID は、それを始めたブラウザの Cookie のハッシュと一緒に保存します。Response は、InResponseTo の要求を始めたブラウザから届いたときだけ受け付けます。自分の IdP アカウントでログインを始めて Response を手元に残し、別のブラウザから送らせて、その人を自分のアカウントでログインさせる攻撃（login CSRF）を防ぐためです。Cookie は `SameSite=None; Secure` です。IdP からのクロスサイトの POST で送られるのは、この Cookie だけだからです。HTTPS でないサイトではこの Cookie を使えないので、通常のログインはブラウザに結び付けずに受け付けます（login CSRF は防げません。本番は HTTPS にしてください）。

結び付けには Security コンポーネントの `WPPack\Component\Security\Authentication\BrowserBinding` を使います（OAuth ブリッジと共通、Cookie 名は `SamlEntryPoint::BINDING_COOKIE_NAME`）。

IdP 起点の Response（InResponseTo のないもの）は、検証はしますがログインには使いません。IdP 起点の Response はどのブラウザから始まったかを確かめられず、同じ攻撃を防げないためです。`SamlAuthenticator` に `entryPoint` を渡すと、その場で SP 起点のログインを始め直します（`UnsolicitedResponseException` を受けた `onAuthenticationFailure()` が IdP へリダイレクト）。利用者は IdP にログイン済みなので、IdP はすぐに新しい Response を返し、IdP のアプリ一覧からのログインはそのまま使えます。RelayState がこのサイトの URL なら、それを戻り先にします。`entryPoint` を渡さない場合、IdP 起点の Response はログインエラーになります。

#### SSO 専用構成（onLoginInit）

`onLoginInit()` を `login_init` のリスナーから呼ぶと、WordPress のフォームログインを無効化し、`wp-login.php` へのアクセスを IdP にリダイレクトします。エントリーポイント自身はフックを登録しません（SAML Login プラグインでは `SamlLoginForm` が、SSO 専用のときだけ呼びます）:

```php
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;

final class SsoOnlyLogin
{
    public function __construct(private readonly SamlEntryPoint $entryPoint) {}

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

`login_url` フィルターは登録しません。ログイン画面のリンクを描画するたびに AuthnRequest を発行すると、ページを描画するだけで多数のリクエスト ID が保存され、どのリクエストへの応答かを追えなくなるためです。ログインリンクは `wp-login.php` を指したままで、アクセス時に `login_init` で IdP にリダイレクトします。

`logout`・`postpass`・`confirmaction`（個人データのリクエストの確認）以外の `action` パラメータ（`lostpassword`, `register` 等）は IdP にリダイレクトされます。`?interim-login`（セッション切れのモーダル）ではリダイレクトしません。ログイン中のユーザーは、`?reauth` がなければ IdP ではなく `redirect_to`（既定は `admin_url()`）に移動します。`?saml_error` では、ログインフォームの代わりにエラーページ（403）を表示します。`?loggedout=true` は SLO 未構成時の再認証ループを防ぐため `home_url()` にリダイレクトします。

### SamlMetadataController

SP メタデータ XML を IdP に提供するためのコントローラです。内部で `SpMetadataExporter` に委譲します:

```php
use WPPack\Component\Security\Bridge\SAML\Configuration\SpMetadataExporter;
use WPPack\Component\Security\Bridge\SAML\SamlMetadataController;

$exporter = new SpMetadataExporter($configuration);
$controller = new SamlMetadataController($exporter);

// HTTP レスポンスとして取得（Content-Type: application/xml）
$response = $controller();
```

IdP の管理画面で SP メタデータ URL（例: `https://example.com/saml/metadata`）を登録する際に使用します。

XML 文字列の直接取得やファイルへの書き出しが必要な場合は、`SpMetadataExporter` を直接使用してください（「SP メタデータの出力」セクション参照）。

### SamlLogoutHandler

SAML Single Logout（SLO）を処理します。ログアウト自体は `SamlSloController` が行います。`/saml/slo` に届いた LogoutRequest が検証を通り、その NameID が現在のユーザーに保存された NameID と一致したときだけ、SAML セッション情報を消してログアウトします。`SAMLResponse`（この SP が送った LogoutRequest への応答）ではログアウトせず、リダイレクトだけを行います。ログアウトはリクエストを送る前に済んでおり、任意のページから訪問者をログアウトさせる経路にもなるためです。受け付けるのは HTTP-Redirect バインディング（GET）のメッセージです。

WordPress 側のログアウトから SLO を始めるのは `SamlLogoutListener` です。`wp_logout` の最後に、保存された NameID のあるユーザーについて `initiateLogout()` を呼びます。

```php
use WPPack\Component\Security\Bridge\SAML\SamlLogoutHandler;

$logoutHandler = new SamlLogoutHandler(
    authFactory: $factory,
    redirectAfterLogout: home_url(),
);

// SP-Initiated Logout: IdP に LogoutRequest を送信（送信すると処理は戻らない）
$logoutHandler->initiateLogout(
    nameId: $nameId,
    sessionIndex: $sessionIndex,
    returnTo: home_url(),
);

// IdP-Initiated Logout: IdP からの LogoutRequest を検証し、LogoutResponse の URL を得る
$logoutRequest = $logoutHandler->receiveLogoutRequest($request);
$url = $logoutHandler->logoutResponseUrl($logoutRequest, $relayState);
```

| メソッド | 説明 |
|---------|------|
| `initiateLogout()` | IdP に LogoutRequest を送信して終了する。IdP の SLO URL がなければ何もせずに戻る |
| `receiveLogoutRequest()` | IdP からの LogoutRequest を検証して返す。Issuer が IdP の EntityID であること、署名があり IdP の証明書で検証できること、`NotOnOrAfter` を過ぎていないことを確認し、満たさなければ `AuthenticationException` |
| `logoutResponseUrl()` | LogoutRequest に答える LogoutResponse（`InResponseTo` 付き、Status Success）を IdP の SLO URL へ送る URL。IdP に SLO URL がなければ `null` |
| `isLogoutRequest($request)` | クエリの `SAMLRequest` の存在チェック |
| `isLogoutResponse($request)` | クエリの `SAMLResponse` の存在チェック |

### SamlAttributesBadge

SAML レスポンスの属性情報を保持する Badge です。Passport に自動追加されます:

```php
use WPPack\Component\Security\Bridge\SAML\Badge\SamlAttributesBadge;

// Passport から取得
$badge = $passport->getBadge(SamlAttributesBadge::class);

$nameId = $badge->getNameId();
$email = $badge->getAttribute('email');
$groups = $badge->getAttributeValues('groups');
$sessionIndex = $badge->getSessionIndex();
```

### SamlResponseReceivedEvent

SAMLResponse の検証成功後、ユーザー解決前にディスパッチされるイベントです（ログイン後の紐付けではディスパッチしません）:

```php
use WPPack\Component\Security\Bridge\SAML\Event\SamlResponseReceivedEvent;

final class SamlAuditListener
{
    public function __invoke(SamlResponseReceivedEvent $event): void
    {
        $nameId = $event->getNameId();
        $attributes = $event->getAttributes();
        $sessionIndex = $event->getSessionIndex();

        // 監査ログの記録等
    }
}
```

## ユーザー解決

### SamlUserResolverInterface

SAML の NameID と属性から WordPress ユーザーを解決するインターフェースです:

```php
interface SamlUserResolverInterface
{
    /**
     * @param array<string, list<string>> $attributes
     */
    public function resolveUser(string $nameId, array $attributes): \WP_User;

    /**
     * ログイン中のユーザーが始めた紐付け
     *
     * @param array<string, list<string>> $attributes
     */
    public function linkUser(\WP_User $user, string $nameId, array $attributes): \WP_User;
}
```

### SamlUserResolver（デフォルト実装）

デフォルトのユーザー解決ロジックを提供します:

```php
use WPPack\Component\Security\Authentication\ExistingUserLinking;
use WPPack\Component\Security\Bridge\SAML\UserResolution\SamlAttributeMapping;
use WPPack\Component\Security\Bridge\SAML\UserResolution\SamlUserResolver;

$userResolver = new SamlUserResolver(
    userRepository: $userRepository,     // UserRepositoryInterface
    sanitizer: $sanitizer,               // Sanitizer
    autoProvision: true,                 // ユーザーが存在しない場合に自動作成（デフォルト: false）
    emailAttribute: 'email',             // メールアドレス属性名
    firstNameAttribute: 'firstName',     // 名属性名
    lastNameAttribute: 'lastName',       // 姓属性名
    displayNameAttribute: 'displayName', // 表示名属性名
    customMappings: [                    // カスタム属性マッピング
        new SamlAttributeMapping('department', 'department'),
        new SamlAttributeMapping('employeeNumber', 'employee_number'),
    ],
    dispatcher: $eventDispatcher,        // EventDispatcher（マッピングイベント用）
    existingUserLinking: ExistingUserLinking::Never,
    linkProvisionedUsers: true,          // SCIM で作られたユーザーの紐付け（後述）
);
```

`firstNameAttribute`、`lastNameAttribute`、`displayNameAttribute` に `null` を渡すと、その項目を保存・同期しません。

### JIT プロビジョニング

`autoProvision: true` を設定すると、SAML 認証成功時にユーザーが存在しない場合、WordPress ユーザーを自動作成します:

1. NameID メタ（`_wppack_saml_nameid`）で検索 — バインド済みユーザーの優先解決
2. `email` 属性（`sanitize_email()` 済み）でメールアドレス検索 — 初回ログインフォールバック（`existingUserLinking: ExistingUserLinking::Email` のとき、または SCIM で作られたユーザーで NameID がログイン名と同じとき）
3. NameID（`sanitize_user()` 済み）でログイン名検索 — 初回ログインフォールバック（SCIM で作られたユーザーで NameID がログイン名と同じときだけ）
4. いずれも見つからない場合、`wp_insert_user()` で新規作成

#### NameID バインディング

初回ログイン時、SAML NameID がユーザーメタ（`_wppack_saml_nameid`）に保存されます。以降のログインではメタ検索で直接ユーザーを解決するため、IdP 側でメールアドレスやユーザー名が変更されても正しいアカウントに紐づきます。

#### 既存ユーザーの紐付け

ログイン時に、メールアドレスで見つかった既存ユーザー（NameID 未保存）に NameID を結び付けるかは、`SamlUserResolver` の `existingUserLinking`（`ExistingUserLinking`）で決めます。

| 値 | 動作 |
|---|---|
| `ExistingUserLinking::Never`（既定） | 結び付けず、認証エラーにする。既存ユーザーはログイン後に紐付ける |
| `ExistingUserLinking::Email` | メールアドレスが一致すれば結び付ける |

SAML にはメールアドレスを確認済みかを示す属性がないため、`ExistingUserLinking::VerifiedEmail` は結び付けません。IdP が任意のメールアドレスを属性に載せられる構成では、管理者と同じメールアドレスを名乗るだけでそのアカウントにログインできてしまいます。`Email` は、IdP がメールアドレスとユーザー名を管理していて、既存ユーザーを SAML に移行する場合にだけ使ってください。

SCIM で作られたユーザー（ユーザーメタ `ProvisionedUser::META_KEY` があるもの）は、NameID がそのログイン名（SCIM の `userName`）と同じなら、`existingUserLinking` にかかわらず紐付けます。NameID も `userName` も IdP の管理者が決める値で、利用者が自分で変えられるメールアドレスとは違うためです。メールアドレスが一致するだけでは紐付けません。SCIM でユーザーを作る IdP と SAML の IdP が別のときは、`linkProvisionedUsers: false` で止めてください。

それ以外では、ログイン名が NameID と一致するだけでは、設定にかかわらず紐付けません。IdP で `admin` という名前のユーザーが、WordPress の `admin` になってしまうためです。別の NameID が保存済みのユーザーも、設定にかかわらず紐付けません。

SSO だけでログインするサイトで `Never` にすると、SSO を入れる前からいたユーザー（SCIM で作られ、NameID がログイン名と違うユーザーを含む）は、最初の SSO ログインで断られます。パスワードでもログインできないので、プロフィールから紐付けることもできません。SSO だけにする前に紐付けてもらうか、IdP がメールアドレスとユーザー名を管理しているなら `Email` にしてください。

NameID による検索はネットワーク全体が対象です。マルチサイトで、ほかのサイトだけに所属するユーザーも見つかります。

#### ログイン後の紐付け

ログイン中のユーザーは、自分の WordPress アカウントに SAML アカウントを紐付けられます。`SamlEntryPoint::getLinkUrl($user, $returnTo)` が返す IdP の URL へ送ると、AuthnRequest の ID と一緒にユーザー ID と、そのブラウザに発行した Cookie（`wppack_saml_binding`）のハッシュを保存します。戻り先はこのサイトの URL に限り、既定値は `profile.php` です。

その AuthnRequest に応える Response（InResponseTo が一致するもの）が届くと、`SamlAuthenticator` は Cookie が同じブラウザのものかを確かめてから、`SamlUserResolverInterface::linkUser()` を呼びます。別のブラウザに URL を渡して、その人の IdP アカウントを自分のユーザーに紐付けることはできません。IdP 起点の（InResponseTo のない）Response では紐付けません。`SamlUserResolver::linkUser()` は、NameID がほかのユーザーに紐付いているとき、またはそのユーザーに別の NameID が保存済みのとき（先に解除が必要）に認証エラーにします。紐付けはログインではありません。Passport に `AccountLinkBadge` が付き、`AuthenticationManager` は認証 Cookie の発行も `wp_login` も行わず、SLO 用のセッションも保存しません。成功すると戻り先に `saml_linked=1` を、失敗すると `saml_link_error=1` を付けてリダイレクトします。解除はメタ `SamlUserResolver::NAMEID_META_KEY` を削除するだけです。

紐付けは、アカウントの乗っ取りにつながるので、常にブラウザ結び付けが必要です。HTTPS でないサイトでは Cookie を使えないので、ログイン後の紐付けは完了しません（`Linking a SAML account needs an HTTPS site.`）。ログアウトすると Cookie を消すので（`BrowserBinding::forget()`。SAML Login プラグインは `wp_logout` で呼びます）、IdP の画面で止めたままの紐付けが、同じブラウザで次にサインインした人のアカウントで完了することはありません。

#### 属性サニタイズ

WordPress のユーザー項目とカスタムマッピングのメタは、WordPress 関数でサニタイズしてから保存します:

- NameID: `sanitize_user($nameId, true)` — 空文字になる場合は認証エラー
- メールアドレス: `sanitize_email()`
- 名前系フィールド（first_name, last_name, display_name）とカスタムマッピング: `sanitize_text_field()`

既存ユーザーの場合は、SAML 属性に基づいてプロフィール情報（メールアドレス、名前、表示名）を同期更新します。同期するメールアドレスをほかのユーザーが使っている場合など、更新に失敗すると認証エラーになります。

すべての SAML 属性は、ログインのたびにユーザーメタ `_wppack_saml_attributes` に JSON でも保存します。

### ロールの割り当て

`SamlUserResolver` は、SAML 属性から WordPress のロールを設定しません。新規ユーザーのロールは WordPress の「新規ユーザーのデフォルト権限グループ」（`default_role`）です。

グループなどの属性に応じてロールを割り当てるには、保存された `_wppack_saml_attributes` を使う [Role Provisioning プラグイン](../../plugins/role-provisioning-plugin.md)か、`SamlUserAttributesMappedEvent` のリスナー（`$userdata['role']` を設定）を使ってください。

### 属性マッピングのカスタマイズ

#### カスタムマッピング定義 (SamlAttributeMapping)

SAML 属性を WordPress ユーザーメタにマッピングするカスタム定義です。値が複数ある属性では、最初の値を保存します。`SamlAttributeMapping` で SAML 属性名とメタキーの対応を定義します:

```php
use WPPack\Component\Security\Bridge\SAML\UserResolution\SamlAttributeMapping;

// コンストラクタ: SamlAttributeMapping(string $samlAttribute, string $metaKey)
new SamlAttributeMapping('department', 'department');
```

DI でカスタムマッピングを `SamlUserResolver` に注入します:

```php
use WPPack\Component\Security\Bridge\SAML\UserResolution\SamlAttributeMapping;
use WPPack\Component\Security\Bridge\SAML\UserResolution\SamlUserResolver;

$builder->findDefinition(SamlUserResolver::class)
    ->setArgument('$customMappings', [
        new SamlAttributeMapping('department', 'department'),
        new SamlAttributeMapping('employeeNumber', 'employee_number'),
        new SamlAttributeMapping('title', 'job_title'),
    ]);
```

SAML Login プラグインは `SamlUserResolver` をファクトリーで作るため、この方法は使えません。次の `SamlUserAttributesMappedEvent` のリスナーを使ってください。

#### マッピングイベント (SamlUserAttributesMappedEvent)

属性マッピング完了後、永続化前にディスパッチされるイベントです。`$userdata`（`wp_insert_user` / `wp_update_user` 引数）と `$userMeta`（ユーザーメタ）は変更可能、`$attributes`・`$nameId`・`$isNewUser` は読み取り専用です。

```php
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\Security\Bridge\SAML\Event\SamlUserAttributesMappedEvent;

final class CustomSamlAttributeListener
{
    #[AsEventListener(event: SamlUserAttributesMappedEvent::class)]
    public function onAttributesMapped(SamlUserAttributesMappedEvent $event): void
    {
        $attributes = $event->getAttributes();
        $userMeta = $event->getUserMeta();

        // SAML 属性からカスタムメタに書き込み
        $costCenter = $attributes['costCenter'][0] ?? null;
        if ($costCenter !== null) {
            $userMeta['cost_center'] = sanitize_text_field($costCenter);
            $event->setUserMeta($userMeta);
        }

        // 新規ユーザーのみの処理
        if ($event->isNewUser()) {
            $userMeta['onboarding_status'] = 'pending';
            $event->setUserMeta($userMeta);
        }
    }
}
```

#### フロー

属性マッピングは以下の順序で処理されます:

1. **デフォルトマッピング** — 標準属性（email, firstName, lastName, displayName）の変換
2. **カスタムマッピング** — `SamlAttributeMapping` で定義されたメタへの変換
3. **イベント** — `SamlUserAttributesMappedEvent` によるリスナーでの追加カスタマイズ
4. **永続化** — `wp_insert_user()` / `wp_update_user()` + `update_user_meta()` で保存

### カスタム UserResolver

独自のユーザー解決ロジックが必要な場合は `SamlUserResolverInterface` を実装します:

```php
use WPPack\Component\Security\Bridge\SAML\UserResolution\SamlUserResolverInterface;
use WPPack\Component\Security\Exception\AuthenticationException;

final class EmployeeNumberUserResolver implements SamlUserResolverInterface
{
    public function resolveUser(string $nameId, array $attributes): \WP_User
    {
        // 社員番号のユーザーメタでユーザーを探す
        $employeeNumber = $attributes['employeeNumber'][0] ?? '';
        $users = $employeeNumber !== ''
            ? get_users(['meta_key' => 'employee_number', 'meta_value' => $employeeNumber, 'number' => 1])
            : [];

        return $users[0] ?? throw new AuthenticationException('Unknown employee.');
    }

    public function linkUser(\WP_User $user, string $nameId, array $attributes): \WP_User
    {
        throw new AuthenticationException('Linking is not supported.');
    }
}
```

## マルチサイト対応

### 基本的なマルチサイト認証

シングルサイトまたはマルチサイトの同一サイトでの認証は、追加設定なしで動作します。`crossSiteRedirector` を渡した `SamlAuthenticator` は、`PostAuthenticationToken` にブログ ID を設定します。

ログインした既存ユーザーを、現在のブログのメンバーに追加することはありません。サイトへの追加は、[Role Provisioning プラグイン](../../plugins/role-provisioning-plugin.md)のルールで行います。

### SP 設定（マルチサイト）

マルチサイト環境では、SP の EntityID・ACS URL・SLO URL にメインサイトの URL を使います。SAML Login プラグインは自動でそうします。IdP には単一の SP 設定を登録するだけで、すべてのサブサイトの認証を処理できます。

```
シングルサイト: home_url()          → https://example.com
マルチサイト:   get_home_url(main)  → https://main.example.com
```

SAML Login プラグインでは、EntityID を `SAML_SP_ENTITY_ID` で、ACS と SLO のパスを `SAML_ACS_PATH`、`SAML_SLO_PATH` で変えられます（[SAML Login プラグイン](../../plugins/saml-login-plugin.md)）。

### クロスサイト SSO (CrossSiteRedirector)

マルチサイトで複数のサブサイトが異なるドメインを持つ場合、IdP の ACS URL はメインサイト 1 つに設定し、`CrossSiteRedirector` で適切なサブサイトにリダイレクトします。`SamlLoginPlugin` はマルチサイト環境を検出すると `CrossSiteRedirector` を自動的に注入します。

```php
use WPPack\Component\Security\Bridge\SAML\Multisite\CrossSiteRedirector;

// SamlLoginPlugin 使用時は自動注入されるため手動設定は不要
// 手動構成の場合:
$redirector = new CrossSiteRedirector(
    allowedHosts: ['main.example.com', 'sub.example.com'],
    acsPath: '/saml/acs',
);

$authenticator = new SamlAuthenticator(
    authFactory: $factory,
    userResolver: $userResolver,
    dispatcher: $eventDispatcher,
    blogContext: $blogContext,
    messageStore: $messageStore,
    acsPath: '/saml/acs',
    crossSiteRedirector: $redirector,
);
```

### 認証フロー図

```mermaid
sequenceDiagram
    actor B as ブラウザ
    participant S as sub.example.com
    participant I as IdP
    participant M as main.example.com

    B->>S: /wp-login.php でログインクリック
    S->>I: SamlEntryPoint::start(returnTo: 'https://sub.example.com/wp-admin/')<br/>RelayState = 'https://sub.example.com/wp-admin/'
    B->>I: 認証
    I->>M: SAMLResponse を /saml/acs に POST
    M->>M: SamlAuthenticator<br/>CrossSiteRedirector::needsRedirect() → true
    M->>S: auto-submit フォームで<br/>sub.example.com/saml/acs に再 POST
    S->>S: SamlAuthenticator<br/>通常の認証フロー<br/>（ブラウザの Cookie はこのサイトで照合）
    S->>S: AuthenticationManager が<br/>wp_set_auth_cookie() でセッション確立
    S->>B: sub.example.com/wp-admin/ にリダイレクト
```

### SLO フロー図（マルチサイト）

```mermaid
sequenceDiagram
    actor B as ブラウザ
    participant S as sub.example.com
    participant I as IdP
    participant M as main.example.com

    B->>S: ログアウト
    S->>S: SamlLogoutListener::onLogout()<br/>returnTo = home_url() = 'https://sub.example.com'
    S->>I: LogoutRequest (RelayState = returnTo)
    I->>M: LogoutResponse<br/>/saml/slo?SAMLResponse=...&RelayState=https://sub.example.com
    M->>M: SamlSloController::resolvePostLogoutRedirect()<br/>RelayState のホストがマルチサイトに登録済み
    M->>B: https://sub.example.com にリダイレクト
```

`CrossSiteRedirector` は以下の方法でホストを許可します:
- `allowedHosts` に明示的に指定（開発環境のドメインもここに追加）
- マルチサイトの `get_sites()` に登録されたホスト

`SamlSloController` の RelayState リダイレクトは以下のセキュリティチェックを行います:
- スキームが `http` または `https` であること
- 同一ホストの場合は常に許可
- 異なるホストの場合、`get_blog_id_from_url()` でマルチサイトに登録されたドメインであることを検証
- いずれにも該当しない場合は `home_url()` にフォールバック

> [!NOTE]
> リダイレクト先の ACS URL は HTTPS にします。http を使うのは、RelayState が http で、現在のサイトも HTTPS でないときだけです。

## IdP 設定ガイド

### Okta

```php
$idpSettings = new IdpSettings(
    entityId: 'http://www.okta.com/exk...',
    ssoUrl: 'https://your-org.okta.com/app/your-app/exk.../sso/saml',
    sloUrl: 'https://your-org.okta.com/app/your-app/exk.../slo/saml',
    x509Cert: '...',  // Okta 管理画面 > SAML Signing Certificates
);

$spSettings = new SpSettings(
    entityId: 'https://example.com',
    acsUrl: 'https://example.com/saml/acs',
);
```

Okta 管理画面での設定:
- **Single sign-on URL**: `https://example.com/saml/acs`
- **Audience URI (SP Entity ID)**: `https://example.com`
- **Name ID format**: EmailAddress

### Azure AD (Entra ID)

```php
$idpSettings = new IdpSettings(
    entityId: 'https://sts.windows.net/{tenant-id}/',
    ssoUrl: 'https://login.microsoftonline.com/{tenant-id}/saml2',
    sloUrl: 'https://login.microsoftonline.com/{tenant-id}/saml2',
    x509Cert: '...',  // Azure Portal > Enterprise Applications > SAML Signing Certificate
);

$spSettings = new SpSettings(
    entityId: 'https://example.com',
    acsUrl: 'https://example.com/saml/acs',
);
```

Azure Portal での設定:
- **Identifier (Entity ID)**: `https://example.com`
- **Reply URL (Assertion Consumer Service URL)**: `https://example.com/saml/acs`
- **Sign on URL**: `https://example.com/saml/login`

### Google Workspace

```php
$idpSettings = new IdpSettings(
    entityId: 'https://accounts.google.com/o/saml2?idpid=...',
    ssoUrl: 'https://accounts.google.com/o/saml2/idp?idpid=...',
    sloUrl: null,  // Google Workspace は SLO 未サポート
    x509Cert: '...',  // Google Admin > Apps > SAML apps > Certificate
);

$spSettings = new SpSettings(
    entityId: 'https://example.com',
    acsUrl: 'https://example.com/saml/acs',
);
```

Google Admin での設定:
- **ACS URL**: `https://example.com/saml/acs`
- **Entity ID**: `https://example.com`
- **Name ID**: Basic Information > Primary email

## セキュリティ考慮事項

| 脅威 | 対策 | 設定 |
|------|------|------|
| リプレイ攻撃 | Assertion ID を有効期限まで記録し、2 回目のログインを拒否。InResponseTo はこの SP が発行したリクエストの ID であることを確認し、1 回だけ受け付ける | `SamlAuthenticator` / `SamlMessageStore` |
| ログイン CSRF | Response はその要求を始めたブラウザ（Cookie `wppack_saml_binding`）でだけ受け付ける。IdP 起点の Response ではログインさせず、SP 起点のログインを始め直す | `SamlAuthenticator` / `BrowserBinding` |
| 署名偽造 | Response または Assertion の署名を常に必須とし、IdP の証明書で検証 | `SamlAuthenticator` |
| 別 SP 向けアサーションの流用 | Destination・SubjectConfirmation の Recipient が ACS URL、AudienceRestriction が SP の EntityID、Issuer が IdP の EntityID であることを検証 | `SamlAuthenticator` |
| 強制ログアウト | 署名付きで IdP が発行した LogoutRequest のうち、現在のユーザーの NameID 宛てのものだけでログアウト | `SamlSloController` |
| オープンリダイレクト | 同一オリジンチェック + `wp_validate_redirect()` で RelayState を検証 | `SamlAuthenticator` |
| アカウント乗っ取り | NameID バインディング。メールアドレスで見つかった既存ユーザーはデフォルトで紐付けず、ログイン名の一致では紐付けない。ログイン後の紐付けは開始したブラウザでだけ完了 | `SamlUserResolver`（`existingUserLinking`）、`SamlAuthenticator` |
| XSS / プロフィール改ざん | SAML 属性を `sanitize_text_field()` / `sanitize_email()` でサニタイズ | `SamlUserResolver` |
| セッション固定 | 認証成功時に既存セッションをクリアしてから再発行 | `AuthenticationManager` |
| 情報漏洩 | エラーメッセージを汎用化、詳細はフック経由で通知 | `SamlAuthenticator` |
| クロスサイト攻撃 | リダイレクト先を `allowedHosts` とマルチサイトのドメインに制限。HTTPS のサイトからは HTTPS だけに送信 | `CrossSiteRedirector` |
| プロビジョニング失敗時の情報漏洩防止 | `wp_insert_user()` のエラー詳細を例外に含めず、`SamlUserProvisionFailedEvent` で通知 | `SamlUserResolver` |
| ユーザー列挙 | 認証失敗時の一律エラーページ | `onAuthenticationFailure()` |
| 権限昇格 | SAML 属性からロールを設定しない。新規ユーザーは `default_role` | `SamlUserResolver` |

署名・宛先・Audience・有効期限・リプレイの検証は、`wantAssertionsSigned` の値にかかわらず常に行います。`wantAssertionsSigned` は SP メタデータで IdP に Assertion の署名を求めるかどうかだけを決めます。

本番環境では HTTPS を使ってください（ACS URL、SLO URL）。

### セキュリティイベントフック

監査ログやモニタリングのために、以下の WordPress アクションフックが発火されます:

| フック名 | 発火タイミング | パラメータ |
|---------|-------------|-----------|
| `wppack_saml_authenticated` | SAMLResponse の検証成功時、ユーザー解決の前（紐付けでは発火しない） | `$nameId`, `$attributes` |
| `wppack_saml_authentication_failed` | 認証失敗時（IdP 起点ログインの始め直しでは発火しない） | `$exception` |
| `wppack_saml_authentication_error` | SAML メッセージを読み取れないとき、IdP が失敗のステータスを返したとき | `$errors`, `$lastErrorReason` |
| `wppack_saml_cross_site_redirect` | クロスサイトリダイレクト実行時 | `$targetUrl` |

ユーザーの作成と同期では、EventDispatcher イベント（`WPPack\Component\Security\Bridge\SAML\Event\`）が発行されます:

| イベント | タイミング | データ |
|---------|-------------|-----------|
| `SamlUserProvisionedEvent` | JIT プロビジョニングでユーザー作成後 | `$user`, `$nameId`, `$attributes` |
| `SamlUserUpdatedEvent` | 既存ユーザーの属性同期更新後 | `$user`, `$attributes` |
| `SamlUserProvisionFailedEvent` | JIT ユーザー作成失敗時 | `$nameId`, `$error` |
| `SamlUserAttributesMappedEvent` | 属性マッピング後（永続化前） | `$userdata`, `$userMeta`, `$attributes`, `$nameId`, `$isNewUser` |

```php
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\Security\Bridge\SAML\Event\SamlUserProvisionedEvent;
use WPPack\Component\Security\Bridge\SAML\Event\SamlUserUpdatedEvent;
use WPPack\Component\Security\Bridge\SAML\Event\SamlUserProvisionFailedEvent;

final class SamlAuditListener
{
    #[AsEventListener(event: SamlUserProvisionedEvent::class)]
    public function onUserProvisioned(SamlUserProvisionedEvent $event): void
    {
        // $event->getUser(), $event->getNameId(), $event->getAttributes()
    }

    #[AsEventListener(event: SamlUserUpdatedEvent::class)]
    public function onUserUpdated(SamlUserUpdatedEvent $event): void
    {
        // $event->getUser(), $event->getAttributes()
    }

    #[AsEventListener(event: SamlUserProvisionFailedEvent::class)]
    public function onProvisionFailed(SamlUserProvisionFailedEvent $event): void
    {
        // $event->getNameId(), $event->getError()
    }
}

// WordPress フック（認証フロー全体のログ）
add_action('wppack_saml_authenticated', function (string $nameId, array $attributes) use ($logger): void {
    $logger->info('SAML login', ['nameId' => $nameId]);
}, 10, 2);

add_action('wppack_saml_authentication_error', function (array $errors, ?string $reason) use ($logger): void {
    $logger->error('SAML error', ['errors' => $errors, 'reason' => $reason]);
}, 10, 2);
```

## 依存関係

### 必須
- **wppack/security** — Security コンポーネント（`AuthenticatorInterface`, `Passport`, `Badge` 等）
- **litesaml/lightsaml** ^4.0 — SAML 2.0 プロトコル処理
- **wppack/event-dispatcher** — `SamlResponseReceivedEvent` のディスパッチ
- **wppack/http-foundation** — `Request` オブジェクト
- **wppack/sanitizer** — 属性のサニタイズ
- **wppack/site** — ブログコンテキスト、クロスサイト SSO のサイト検索
- **wppack/transient** — AuthnRequest と使用済み Assertion の記録
- **wppack/user** — ユーザーの検索・作成・更新、SLO 用のメタデータ

### 推奨
- **wppack/dependency-injection** — DI コンテナ統合
