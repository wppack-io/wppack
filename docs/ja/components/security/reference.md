# Security リファレンス

[English](../../../components/security/reference.md) | 日本語

処理の順序、クラス、フックの一覧です。使い方は[認証](authentication.md)と[認可](authorization.md)を参照してください。

## 認証の流れ

```mermaid
%%{init: {"flowchart": {"wrappingWidth": 700}}}%%
flowchart TB
    req(["リクエスト着信"]) --> filter["authenticate フィルター（priority 10）"]
    filter --> handle["AuthenticationManager::handleAuthentication()"]
    handle -->|"各 Authenticator を順に試行"| supports{"authenticator->supports($request)?"}
    supports -->|"yes"| auth["authenticator->authenticate($request)<br/>→ Passport"]
    auth --> check["dispatch(CheckPassportEvent)<br/>Badge 検証（パスワード照合等）"]
    check --> ensure["passport->ensureAllBadgesResolved()"]
    ensure --> token["authenticator->createToken($passport)<br/>→ TokenInterface"]
    token --> success["dispatch(AuthenticationSuccessEvent)"]
    success --> on{"authenticator->onAuthenticationSuccess($request, $token)<br/>→ ?Response"}
    on -->|"Response"| send["AuthenticationManager が Cookie 設定 +<br/>レスポンス送信"]
    on -->|"null"| def["WordPress のデフォルトフローに委譲"]
    def --> ret["return WP_User<br/>（WordPress に渡す）"]
```

```php
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\HttpFoundation\Response;
use WPPack\Component\Security\Authentication\Passport\Passport;
use WPPack\Component\Security\Authentication\Token\TokenInterface;
use WPPack\Component\Security\Exception\AuthenticationException;

interface AuthenticatorInterface
{
    public function supports(Request $request): bool;
    public function authenticate(Request $request): Passport;
    public function createToken(Passport $passport): TokenInterface;
    public function onAuthenticationSuccess(Request $request, TokenInterface $token): ?Response;
    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response;
}
```

### 認証後の動作

`onAuthenticationSuccess()` と `onAuthenticationFailure()` の戻り値で決まります。

| 戻り値 | 動作 | 対象 |
|--------|------|------|
| `Response` | `AuthenticationManager` が Cookie 設定（`wp_set_auth_cookie`）とレスポンス送信を実行 | OAuth, SAML |
| `null` | WordPress のデフォルトフローに委譲（`wp_signon()` が Cookie・リダイレクトを処理） | FormLogin, ApplicationPassword |

Authenticator は Cookie を直接操作しません。ログイン状態の確立は、`AuthenticationManager` に一元化されています。

SSO のコールバックのように `wp_signon()` を通らないログインでは、`AuthenticationManager` が次の処理を行います。

1. `AuthenticationSession::checkLogin()` で、マルチサイトのスパム判定（`wp_authenticate_spam_check`）と `wppack_security_check_login` フィルターを実行します。
2. `AuthenticationSession::completeLogin()` で Cookie を設定し、`wp_login` アクションを実行します。

`authenticate` フィルターに登録されたほかのコールバックは実行されません。パスワードやログインフォームを検証するもので、SSO で確認済みのユーザーには該当しないためです。手順 1 で拒否された場合、ログインは失敗しますが、その前に行われたユーザーの作成、紐付け、プロフィールの同期は取り消されません。

### 認証の失敗

| 例外 | 扱い |
|---|---|
| `AuthenticationException` | ログインの失敗。画面には共通のメッセージだけを表示する |
| `UserNotFoundException`、`InvalidCredentialsException` | 同上。ユーザーが見つからない、またはユーザー名かパスワードが空 |
| `LoginRefusedException` | WordPress またはプラグインがログインを拒否した。拒否した側の `WP_Error` をそのまま表示する |
| `RuntimeException` | `AuthenticationException` に変換する。元の例外は `getPrevious()` で取得できる |
| `LogicException`、`\Error` | プログラムの誤りとして、変換せずにスローする |

## Passport と Badge

Passport は、認証の結果を Badge の集まりで表します。すべての Badge が検証済みにならなければ、認証は失敗します。

| Badge | 内容 | 検証 |
|---|---|---|
| `UserBadge` | ユーザーの識別子と、`\WP_User` を返すクロージャ | ユーザーの読み込み |
| `CredentialsBadge` | パスワード | `CheckCredentialsListener` |
| `RememberMeBadge` | ログイン状態の保存 | 不要 |
| `AccountLinkBadge` | ログインではなく、アカウントの紐付けであることを示す | 不要 |

```php
use WPPack\Component\Security\Authentication\Passport\Passport;
use WPPack\Component\Security\Authentication\Passport\Badge\UserBadge;
use WPPack\Component\Security\Authentication\Passport\Badge\CredentialsBadge;
use WPPack\Component\Security\Authentication\Passport\Badge\RememberMeBadge;

// $userProvider は UserProviderInterface（既定は WordPressUserProvider）
// フォームログイン認証の例
$passport = new Passport(
    new UserBadge($username, $userProvider->loadUserByIdentifier(...)),
    new CredentialsBadge($password),
    [new RememberMeBadge(true)],
);
```

- `UserBadge` のクロージャは、ユーザーが見つからない場合に `UserNotFoundException` をスローします。`\WP_User` 以外を返すと `LogicException` がスローされます。
- クロージャを省略した場合は、`getUser()` の前に `setUser()` でユーザーを設定します。
- 空の識別子、空のパスワード、4096 文字を超えるか NUL バイトを含むパスワードでは、`InvalidArgumentException` がスローされます。
- 独自の Badge（`BadgeInterface`）は、`CheckPassportEvent` のリスナーで検証し、`isResolved()` が `true` を返すようにします。

## トークン

| トークン | 対象 |
|---|---|
| `PostAuthenticationToken` | WordPress のユーザー |
| `ServiceToken` | WordPress のユーザーに対応しないサービス。`getUser()` は `null` |
| `NullToken` | ログインしていない訪問者の権限を判定するとき |

`AuthenticationManager::getToken()` は、認証 Cookie や Application Password で WordPress 自身が認証したユーザーのトークンも返します。ログインしていない場合は `null` です。

`getBlogId()` は、認証したサイトの ID を返します。`null` は現在のサイトを表します。独自の Authenticator では、`PostAuthenticationToken` の第 3 引数に `get_current_blog_id()` を渡します。

## 認可の判定

`AccessDecisionManager` は、Voter を優先度の高い順に呼び出します。

1. いずれかの Voter が `ACCESS_DENIED` を返すと、拒否します。
2. いずれかの Voter が `ACCESS_GRANTED` を返すと、許可します。
3. すべての Voter が `ACCESS_ABSTAIN` を返すと、拒否します。

手順 3 の結果は、`allowIfAllAbstain: true` で許可に変更できます。この場合、どの Voter も判定しない属性は、ログインしていない訪問者にも許可されます。

| Voter | 説明 | 属性形式 |
|---|---|---|
| `CapabilityVoter` | `user_can()` ラッパー。定数の形の属性（大文字・数字・`_` だけ）は棄権し、ほかの Voter に任せる。サービストークンは持つケイパビリティだけを許可し、ログインしていない訪問者は拒否する | `'edit_posts'`, `'manage_options'` |
| `RoleVoter` | ロールベースチェック | `'ROLE_ADMINISTRATOR'`, `'ROLE_EDITOR'` |

```php
use WPPack\Component\Security\Authentication\Token\TokenInterface;

interface VoterInterface
{
    public const ACCESS_GRANTED = 1;
    public const ACCESS_DENIED = -1;
    public const ACCESS_ABSTAIN = 0;

    public function vote(TokenInterface $token, string $attribute, mixed $subject = null): int;
}
```

## イベントとフック

| イベント | タイミング |
|---|---|
| `CheckPassportEvent` | Passport 作成後、Badge 検証前 |
| `AuthenticationSuccessEvent` | 認証成功時（ログイン後のアカウントの紐付けでは発行しない） |
| `AuthenticationFailureEvent` | 認証失敗時 |

| フィルター | 用途 |
|---|---|
| `wppack_security_check_login` | ログイン方法を問わず、ユーザーのログインを拒否する。`\WP_User` または `WP_Error` を受け取り、拒否する場合は `WP_Error` を返す。`wp_signon()` を通らないログイン（OAuth、SAML、パスキーなど）で実行される |

WordPress のログイン関連のフックは、[Hook コンポーネントのアトリビュート](../hook/security.md)で登録できます。特権管理者の追加と削除は、`GrantSuperAdminAction` と `RevokeSuperAdminAction` で検知できます。

## 登録されるサービス

`SecurityServiceProvider` は、次のサービスを登録します。`Request` は含まれないため、別に登録します。

| 分類 | サービス |
|---|---|
| 認証 | `AuthenticationManager`、`AuthenticationSession`、`WordPressUserProvider`、`CheckCredentialsListener` |
| 認可 | `AuthorizationChecker`、`AccessDecisionManager`、`CapabilityVoter`、`RoleVoter`、`IsGrantedChecker` |
| 共通 | `Security` |

| コンパイラーパス | 追加するもの |
|---|---|
| `RegisterAuthenticatorsPass` | `#[AsAuthenticator]` のクラス、`security.authenticator` タグのサービス |
| `RegisterVotersPass` | `#[AsVoter]` のクラス、`security.voter` タグのサービス |
| `RegisterEventListenersPass` | `#[AsEventListener]` のメソッド。登録しない場合、パスワードが検証されず、`CredentialsBadge` を使用する認証は必ず失敗する |

コンテナを使用しない場合は、`AuthenticationManager::addAuthenticator()` で Authenticator を追加します。

## 外部 IdP との連携に使用するクラス

OAuth と SAML のパッケージが共通で使用します。独自の IdP 連携を実装する場合にも使用できます。

### BrowserBinding

IdP から戻ってきたログインや紐付けが、それを開始したブラウザのものかを確認します。第三者が開始したログインを、別の人のブラウザで完了させる攻撃（ログイン CSRF）を防止します。

| メソッド | 説明 |
|---|---|
| `bind(Request $request): string` | ブラウザにランダムな値の Cookie を発行し（既にあれば再利用）、リクエストと一緒に保存するハッシュを返す |
| `bindCrossSite(Request $request): ?string` | 別オリジンからの POST で戻ってくるリクエスト用。HTTPS でないサイトでは Cookie が戻らないので `null` |
| `matches(Request $request, ?string $hash): bool` | 保存したハッシュを作ったブラウザからのリクエストか |
| `forget(): void` | Cookie を削除する。ログアウト時に呼び出す |

Cookie 名はコンストラクターに渡します。Cookie は HttpOnly のセッション Cookie で、HTTPS のサイトでは `SameSite=None; Secure`、それ以外では `SameSite=Lax` です。

### ExistingUserLinking

SSO のログイン時に、メールアドレスが一致する既存ユーザーへ IdP のアカウントを紐付けるかを指定します。

| 値 | 文字列値 | 動作 |
|---|---|---|
| `Never` | `never` | 結び付けない |
| `VerifiedEmail` | `verified_email` | IdP がメールアドレスを確認済みと示したときだけ結び付ける |
| `Email` | `email` | メールアドレスが一致すれば結び付ける |

既定値と注意事項は、[OAuth のユーザー](oauth/users.md#既存ユーザーとの紐付け)と [SAML のユーザー](saml/users.md#既存ユーザーとの紐付け)を参照してください。

## セキュリティ対策

| 脅威 | 対策 | 実装箇所 |
|------|------|---------|
| タイミング攻撃 | `wp_check_password()` 内部の `hash_equals()` | `CheckCredentialsListener` |
| ブルートフォース | `AuthenticationFailureEvent` で試行追跡可能 | `AuthenticationManager` |
| ユーザー列挙 | 一律エラーメッセージ（`getSafeMessage()`）。WordPress やプラグインがログインを拒否したとき（`LoginRefusedException`）だけ、その `WP_Error` を表示する | `AuthenticationException` |
| 権限昇格 | DENY 優先の Voter チェーン | `AccessDecisionManager` |
| 未検証 Badge | `ensureAllBadgesResolved()` で全 Badge 検証 | `AuthenticationManager` |
| Cookie 改ざん | WordPress の `wp_validate_auth_cookie()` に任せる | WordPress コア |
| アカウント乗っ取り（SSO） | NameID / サブジェクト ID バインディング。既存ユーザーへの紐付けは `ExistingUserLinking` の設定に従う | `OAuthUserResolver`, `SamlUserResolver`（[詳細](oauth/users.md#既存ユーザーとの紐付け)） |
