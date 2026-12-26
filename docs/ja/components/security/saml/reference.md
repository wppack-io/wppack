# SAML リファレンス

[English](../../../../components/security/saml/reference.md) | 日本語

設定項目、処理の順序、クラス、フックの一覧です。導入の手順は [SAML でログインする](README.md)を参照してください。

## 設定

### IdpSettings

| パラメータ | 型 | 説明 |
|-----------|------|------|
| `entityId` | `string` | IdP のエンティティ ID |
| `ssoUrl` | `string` | SSO エンドポイント URL |
| `sloUrl` | `?string` | SLO エンドポイント URL |
| `x509Cert` | `string` | IdP の X.509 証明書。PEM でも、その Base64 本体だけでも渡せます。PEM の改行は文字どおりの `\n` でも、失われていてもかまいません。証明書チェーンでは先頭のものを使います |

### SpSettings

| パラメータ | 型 | デフォルト | 説明 |
|-----------|------|-----------|------|
| `entityId` | `string` | — | SP のエンティティ ID |
| `acsUrl` | `string` | — | Assertion Consumer Service URL |
| `sloUrl` | `?string` | `null` | Single Logout URL |
| `nameIdFormat` | `string` | `urn:oasis:names:tc:SAML:1.1:nameid-format:unspecified` | SP メタデータに出力する NameID フォーマット |

### SamlConfiguration

| パラメータ | 型 | デフォルト | 説明 |
|---|---|---|---|
| `idpSettings` | `IdpSettings` | — | IdP の設定 |
| `spSettings` | `SpSettings` | — | SP の設定 |
| `wantAssertionsSigned` | `bool` | `true` | SP メタデータで、Assertion の署名を IdP に要求するかどうか |

Response または Assertion の署名は、`wantAssertionsSigned` の値にかかわらず必須です。

## 認証の流れ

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

IdP から開始したログインの Response（`InResponseTo` なし）は、検証後に破棄し、`SamlEntryPoint` からログインを開始し直します。どのブラウザで開始されたかを確認できないためです。

## ブラウザとの結び付け

ログインの開始時に Cookie（`wppack_saml_binding`）を発行し、Response で同じ Cookie が届いた場合だけログインを完了します。第三者のアカウントの Response を送信させ、そのアカウントでログインさせる攻撃（ログイン CSRF）を防止するためです。

Cookie には `SameSite=None; Secure` を指定するため、HTTPS が必要です。HTTPS でないサイトでは、ログインは結び付けなしで受け付け、アカウントの紐付けは失敗します。

## マルチサイト

IdP には、メインサイトの URL によるエンティティ ID と ACS URL だけを登録します。サイトごとにドメインが異なる場合は、`CrossSiteRedirector` が Response を、ログインを開始したサイトへ転送します。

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

- 転送先として許可されるのは、`allowedHosts` のホストと、ネットワークに登録されたサイトのドメインです。
- 転送先は HTTPS です。戻り先が http で、現在のサイトも HTTPS でない場合だけ、http を使用します。
- ログインしたユーザーを、そのサイトのメンバーに追加することはありません。追加には [Role Provisioning プラグイン](../../../plugins/role-provisioning-plugin.md)を使用します。

## シングルログアウト

WordPress でログアウトした場合の流れです（マルチサイト）。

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

- IdP の LogoutRequest でログアウトするのは、署名を検証でき、その NameID が現在のユーザーのものである場合だけです。
- `/saml/slo` が受け付けるのは、HTTP-Redirect バインディング（GET）のメッセージです。
- ログアウト後の戻り先は、同じホスト、またはネットワークに登録されたサイトの URL に限定されます。それ以外の場合は `home_url()` へ移動します。

| メソッド | 説明 |
|---------|------|
| `initiateLogout()` | IdP に LogoutRequest を送信して終了する。IdP の SLO URL がなければ何もせずに戻る |
| `receiveLogoutRequest()` | IdP からの LogoutRequest を検証して返す。Issuer が IdP の EntityID であること、署名があり IdP の証明書で検証できること、`NotOnOrAfter` を過ぎていないことを確認し、満たさなければ `AuthenticationException` |
| `logoutResponseUrl()` | LogoutRequest に答える LogoutResponse（`InResponseTo` 付き、Status Success）を IdP の SLO URL へ送る URL。IdP に SLO URL がなければ `null` |
| `isLogoutRequest($request)` | クエリの `SAMLRequest` の存在チェック |
| `isLogoutResponse($request)` | クエリの `SAMLResponse` の存在チェック |

## クラス

| クラス | 役割 |
|---|---|
| `SamlEntryPoint` | ログインを開始する |
| `SamlAuthenticator` | Response を検証し、ログインさせる |
| `SamlAcsController` | ACS URL のルート |
| `SamlMetadataController` | SP メタデータのルート |
| `SamlSloController` | SLO のルート |
| `SamlLogoutHandler` | SLO のメッセージを送受信する |
| `SamlLogoutListener` | WordPress のログアウト時に SLO を開始する |
| `SamlUserResolver` | WordPress ユーザーの決定（[ユーザー](users.md)） |
| `SamlMessageStore` | 送信した AuthnRequest（10 分間）と、使用済みの Assertion を保存する |
| `SamlSessionManager` | SLO に使用する NameID と SessionIndex を保存する |
| `SamlAttributesBadge` | Passport に付与される、NameID と属性 |

### SamlEntryPoint

| メソッド | 動作 |
|---|---|
| `start($returnTo)` | IdP へリダイレクトして終了する |
| `getLoginUrl($returnTo)` | IdP の URL を返す |
| `getLinkUrl($user, $returnTo)` | アカウントを紐付ける URL を返す。呼び出す前に nonce を検証する |
| `onLoginInit()` | `wp-login.php` への GET を IdP へリダイレクトする |

いずれも Cookie を発行する場合があるため、ページの出力前に呼び出します。

### SamlAttributesBadge

```php
use WPPack\Component\Security\Bridge\SAML\Badge\SamlAttributesBadge;

// Passport から取得
$badge = $passport->getBadge(SamlAttributesBadge::class);

$nameId = $badge->getNameId();
$email = $badge->getAttribute('email');
$groups = $badge->getAttributeValues('groups');
$sessionIndex = $badge->getSessionIndex();
```

## イベントとフック

| イベント | タイミング | データ |
|---------|-------------|-----------|
| `SamlResponseReceivedEvent` | Response の検証成功後、ユーザーの決定前（紐付けでは発行しない） | `$nameId`, `$attributes`, `$sessionIndex` |
| `SamlUserProvisionedEvent` | JIT プロビジョニングでユーザー作成後 | `$user`, `$nameId`, `$attributes` |
| `SamlUserUpdatedEvent` | 既存ユーザーの属性同期更新後 | `$user`, `$attributes` |
| `SamlUserProvisionFailedEvent` | JIT ユーザー作成失敗時 | `$nameId`, `$error` |
| `SamlUserAttributesMappedEvent` | 属性マッピング後（永続化前） | `$userdata`, `$userMeta`, `$attributes`, `$nameId`, `$isNewUser` |

| フック名 | 発火タイミング | パラメータ |
|---------|-------------|-----------|
| `wppack_saml_authenticated` | SAMLResponse の検証成功時、ユーザー解決の前（紐付けでは発火しない） | `$nameId`, `$attributes` |
| `wppack_saml_authentication_failed` | 認証失敗時（IdP 起点ログインの始め直しでは発火しない） | `$exception` |
| `wppack_saml_authentication_error` | SAML メッセージを読み取れないとき、IdP が失敗のステータスを返したとき | `$errors`, `$lastErrorReason` |
| `wppack_saml_cross_site_redirect` | クロスサイトリダイレクト実行時 | `$targetUrl` |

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

## セキュリティ対策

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
