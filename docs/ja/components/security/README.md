# Security Component

[English](../../../components/security/README.md) | 日本語

**パッケージ:** `wppack/security`
**名前空間:** `WPPack\Component\Security\`
**Category:** Identity & Security

WordPress 上でプラガブルな認証・認可フレームワークを提供するコンポーネントです。Authenticator パターンによるリクエストベース認証、Passport/Badge による認証要件の値オブジェクト化、Voter ベースの認可チェックを提供します。OAuth / SAML / パスキーの認証は Bridge パッケージで追加できます。

## インストール

```bash
composer require wppack/security
```

## 基本コンセプト

### アーキテクチャ概要

| 概念 | 説明 |
|---|---|
| Authenticator | リクエストベースの認証（`supports()` → `authenticate()` → `createToken()`） |
| Passport + Badge | 認証要件の値オブジェクト（UserBadge, CredentialsBadge 等） |
| Token | `PostAuthenticationToken`（`\WP_User` をラップ）, `ServiceToken`（WordPress ユーザーのいないサービスの認証） |
| UserProvider | `WordPressUserProvider`（`get_user_by()` ラッパー） |
| Voter | `CapabilityVoter`（`user_can()` ラッパー）, `RoleVoter` |
| EventDispatcher | `CheckPassportEvent`, `AuthenticationSuccessEvent` 等 |

### Before（従来の WordPress）

```php
// 手動の認証・認可チェック
add_filter('authenticate', function ($user, $username, $password) {
    // カスタム認証ロジック...
    return $user;
}, 10, 3);

if (!current_user_can('edit_posts')) {
    wp_die('Unauthorized');
}
```

### After（WPPack Security）

```php
use WPPack\Component\Security\Security;

// 認可チェック
$security->denyAccessUnlessGranted('edit_posts');

// ユーザー取得
$user = $security->getUser();

// ロールチェック
if ($security->isGranted('ROLE_ADMINISTRATOR')) {
    // 管理者のみの処理
}
```

## 認証（Authentication）

### 認証フロー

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

### AuthenticatorInterface

認証方式ごとに Authenticator を実装します:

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

### Passport と Badge

Passport は認証に必要な情報（Badge）を集約する値オブジェクトです:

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

`UserBadge` の第 2 引数は、識別子を受け取って `\WP_User` を返すクロージャです。渡さない場合は、`getUser()` が呼ばれる前に `setUser()` でユーザーを設定してください。クロージャが `\WP_User` 以外を返すと `LogicException` になるので、ユーザーが見つからないときは `UserNotFoundException` を投げます。`UserBadge` は空の識別子、`CredentialsBadge` は空のパスワード（および 4096 文字を超えるもの、NUL バイトを含むもの）を渡すと `InvalidArgumentException` をスローします。

外部認証（OAuth / SAML）では `SelfValidatingPassport` を使用:

```php
use WPPack\Component\Security\Authentication\Passport\Badge\UserBadge;
use WPPack\Component\Security\Authentication\Passport\SelfValidatingPassport;

// OAuth で検証済みのユーザー
$passport = new SelfValidatingPassport(
    new UserBadge($oauthUserId, fn(string $id) => $this->findUserByOAuthId($id)),
);
```

### 組み込み Authenticator

| Authenticator | 説明 | フィルター |
|---|---|---|
| `FormLoginAuthenticator` | `wp-login.php` フォーム認証 | `authenticate` |
| `ApplicationPasswordAuthenticator` | REST API Application Password | `determine_current_user` |

どちらも `SecurityServiceProvider` は登録しません。使う場合は自分で登録してください（「DI 統合」参照）。

### レスポンス制御と WordPress デフォルトフロー

`onAuthenticationSuccess` / `onAuthenticationFailure` の戻り値で、認証後の動作が分岐します:

| 戻り値 | 動作 | 対象 |
|--------|------|------|
| `Response` | `AuthenticationManager` が Cookie 設定（`wp_set_auth_cookie`）とレスポンス送信を実行 | OAuth, SAML |
| `null` | WordPress のデフォルトフローに委譲（`wp_signon()` が Cookie・リダイレクトを処理） | FormLogin, ApplicationPassword |

WordPress 標準の `wp-login.php` を使う場合（`FormLoginAuthenticator`）は、認証の検証のみ Security コンポーネントが担当し、Cookie 設定やリダイレクトは WordPress 側で行われます。OAuth / SAML のように `wp_signon()` をバイパスする認証方式では、Authenticator が `RedirectResponse` を返し、`AuthenticationManager` が Cookie 設定（`wp_set_auth_cookie()`）を一元管理します。各 Authenticator は Cookie を直接操作せず、セッション確立は `AuthenticationManager` に委譲します。

`wp_signon()` を通らないログイン（SSO のコールバックから `AuthenticationManager` を直接呼ぶ場合）でも、`wp_signon()` のチェックのうち当てはまるものと通知を行います:

- トークン作成後、`AuthenticationSession::checkLogin()` でマルチサイトのスパム判定（`wp_authenticate_spam_check`）を行います。`authenticate` フィルターのほかのコールバックはパスワードやログインフォームを確かめるもので、SSO で確認済みのユーザーには当てはまらないため実行しません（CAPTCHA などのプラグインに拒否されないように）。ログインの方法を問わずユーザーを断りたいプラグインは、`wppack_security_check_login` フィルターで `WP_Error` を返します（渡される値は `\WP_User` か `WP_Error`）。拒否された場合でも、SSO のユーザーの作成、既存ユーザーとの紐付け、プロフィールの同期は済んでいます（ログインはしません）
- セッション確立は `AuthenticationSession::completeLogin()` で行い、Cookie 設定後に `wp_login` アクションを発火します（監査ログ、二要素認証プラグインなど）

Two Factor プラグインの二要素認証は、SSO のログインでは `wp_login` で求められます。パスキーのログインでは、ユーザー検証（PIN や生体認証）を経たパスキーはそれ自体が二要素なので、Two Factor の `wp_login` を外します。ユーザー検証を経ていないパスキーでは、Two Factor を使うユーザーのログインを拒否します。二要素認証を使うユーザーがパスキーでログインするには `userVerification` を `required` にしてください。

`authenticate` フィルターの中（`wp_signon()` 経由）で動く場合は、これらを `wp_signon()` 自身が行うため重複して実行しません。

認証の途中（パスポートの作成、ユーザーの読み込み、トークンの作成）で起きた `RuntimeException` は、`AuthenticationManager` が `AuthenticationException`（元の例外を `getPrevious()` で参照可能）に変えて、ログインの失敗として扱います。ユーザーを保存できない、IdP に接続できないといった実行時の失敗で、ログイン画面が致命的エラーにならないようにするためです。`LogicException` や `\Error`（型エラーなど）はバグなので、変えずにそのまま投げます。

`FormLoginAuthenticator` はユーザーをログイン名またはメールアドレスで読み込みます（`UserProviderInterface`、既定は `WordPressUserProvider`）。見つからない場合は `UserNotFoundException` で認証失敗になります。ユーザー名かパスワードが空の場合は `InvalidCredentialsException` で認証失敗になります。`CheckCredentialsListener` はパスワード検証の前に `wp_authenticate_user` フィルターを適用します（`wp_authenticate_username_password()` と同じ）。このフィルターや `wppack_security_check_login` フィルターが `WP_Error` でログインを拒否した場合（ログイン回数の制限など）は `LoginRefusedException` になり、`AuthenticationManager` はその `WP_Error` をそのまま返します。ログイン画面にはプラグインの理由が表示されます。

```php
// WordPress デフォルトフローに委譲する場合（FormLogin 等）
public function onAuthenticationSuccess(Request $request, TokenInterface $token): ?Response
{
    return null; // WordPress が Cookie 設定・リダイレクトを処理
}

// 独自にレスポンスを制御する場合（OAuth / SAML 等）
public function onAuthenticationSuccess(Request $request, TokenInterface $token): Response
{
    // Multisite 処理等の Authenticator 固有ロジック
    return new RedirectResponse($redirectUrl);
    // AuthenticationManager が Cookie 設定後にレスポンスを送信
}
```

### SSO 専用構成（OAuth / SAML のみ）

WordPress のデフォルトフォーム認証を無効化し、OAuth / SAML のみで認証する構成も可能です。

**ポイント:**
- `FormLoginAuthenticator` を登録しない
- `login_init` のリスナーから `EntryPoint::onLoginInit()` を呼び、`wp-login.php` を IdP へリダイレクト
- 初回認証のあとのリクエストは、WordPress 自身が認証 Cookie でログインさせる（`getToken()` はそのユーザーのトークンを返す）

```php
// 1. AuthenticationManager に OAuth/SAML のみ登録
$manager->addAuthenticator($oauthAuthenticator);  // or $samlAuthenticator
// FormLoginAuthenticator は登録しない

// 2. login_init で EntryPoint に任せる
#[AsEventListener(event: 'login_init')]
public function onLoginInit(): void
{
    $this->entryPoint->onLoginInit();
}
```

`onLoginInit()` は `wp-login.php` への GET アクセスを IdP にリダイレクトします。エントリーポイント自身はフックを登録しません。`login_url` フィルターも使いません（ログイン画面のリンクを描画するたびに認可リクエストを発行しないため）。

`logout` などの `action` パラメータが付いたアクセスは、WordPress 標準のフローを残すためにリダイレクトしないことがあります。どの `action` を通すかは Bridge ごとに異なります。

EntryPoint の詳細は各 Bridge ドキュメントを参照してください:
- OAuth: [OAuthEntryPoint](./oauth-security.md)
- SAML: [SamlEntryPoint](./saml-security.md)

### カスタム Authenticator

```php
use WPPack\Component\HttpFoundation\RedirectResponse;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\HttpFoundation\Response;
use WPPack\Component\Security\Attribute\AsAuthenticator;
use WPPack\Component\Security\Authentication\AuthenticatorInterface;
use WPPack\Component\Security\Authentication\Passport\Badge\CredentialsBadge;
use WPPack\Component\Security\Authentication\Passport\Badge\UserBadge;
use WPPack\Component\Security\Authentication\Passport\Passport;
use WPPack\Component\Security\Authentication\Provider\UserProviderInterface;
use WPPack\Component\Security\Authentication\SitePath;
use WPPack\Component\Security\Authentication\Token\PostAuthenticationToken;
use WPPack\Component\Security\Authentication\Token\TokenInterface;
use WPPack\Component\Security\Exception\AuthenticationException;
use WPPack\Component\Security\Exception\InvalidCredentialsException;

#[AsAuthenticator]
final class CustomLoginAuthenticator implements AuthenticatorInterface
{
    public function __construct(
        private readonly UserProviderInterface $userProvider,
    ) {}

    public function supports(Request $request): bool
    {
        return $request->isMethod('POST')
            && SitePath::of($request) === '/my-login';
    }

    public function authenticate(Request $request): Passport
    {
        $email = $request->post->getString('email');
        $password = $request->post->getString('password');

        if ($email === '' || $password === '') {
            throw new InvalidCredentialsException();
        }

        return new Passport(
            new UserBadge($email, $this->userProvider->loadUserByIdentifier(...)),
            new CredentialsBadge($password),
        );
    }

    public function createToken(Passport $passport): TokenInterface
    {
        $user = $passport->getUser();

        return new PostAuthenticationToken($user, array_values($user->roles));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token): ?Response
    {
        // Response を返すと AuthenticationManager が Cookie を設定して送信する
        return new RedirectResponse(admin_url());
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        // null を返すと、handleAuthentication() の呼び出し元が WP_Error を受け取る
        return null;
    }
}
```

`RegisterAuthenticatorsPass` は、コンテナのサービスのうち、クラスに `#[AsAuthenticator]` があるものと `security.authenticator` タグが付いたものを `AuthenticationManager` に追加します（「DI 統合」参照）。`#[AsAuthenticator(priority: 10)]` のように `priority`（デフォルト `0`）を指定でき、値の大きいものから先に試されます。コンテナを使わない場合は `AuthenticationManager::addAuthenticator()` に渡します。

Authenticator は `authenticate` フィルターの中で試されます。`wp-login.php` 以外のパスで受け付けるときは、そのルートのハンドラーから `AuthenticationManager::handleAuthentication(null, '', '')` を呼びます。上の例のように `onAuthenticationSuccess()` で `Response` を返すと、`AuthenticationManager` が Cookie を設定します。

`SitePath::of($request)` は、リクエストのパスからサイトのディレクトリを除いて返します。`https://example.com/blog` のようにサブディレクトリにあるサイトでも、`/blog/my-login` へのリクエストは `/my-login` になります。

### ステートレス認証（API）

`StatelessAuthenticatorInterface` を実装すると `determine_current_user` フィルター経由で毎リクエスト検証されます:

```php
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Security\Authentication\Passport\Badge\UserBadge;
use WPPack\Component\Security\Authentication\Passport\Passport;
use WPPack\Component\Security\Authentication\Passport\SelfValidatingPassport;
use WPPack\Component\Security\Authentication\StatelessAuthenticatorInterface;
use WPPack\Component\Security\Exception\UserNotFoundException;

final class JwtAuthenticator implements StatelessAuthenticatorInterface
{
    public function supports(Request $request): bool
    {
        return str_starts_with($request->headers->get('Authorization', ''), 'Bearer ');
    }

    public function authenticate(Request $request): Passport
    {
        $token = substr($request->headers->get('Authorization', ''), 7);
        $payload = $this->jwtDecoder->decode($token);

        return new SelfValidatingPassport(
            new UserBadge(
                $payload->sub,
                static fn(string $id): \WP_User => get_user_by('id', (int) $id) ?: throw new UserNotFoundException(),
            ),
        );
    }
    // ...
}
```

WordPress ユーザーに結び付かないサービス（SCIM など）の認証では、`createToken()` で `ServiceToken` を返します。`getUser()` は `null` で、`CapabilityVoter` は `capabilities` に渡したケイパビリティだけを許可します:

```php
use WPPack\Component\Security\Authentication\Token\ServiceToken;

return new ServiceToken(
    serviceIdentifier: 'scim-service',
    capabilities: ['scim_provision'],
);
```

### イベント

認証プロセスの各段階でイベントが発行されます:

| イベント | タイミング |
|---|---|
| `CheckPassportEvent` | Passport 作成後、Badge 検証前 |
| `AuthenticationSuccessEvent` | 認証成功時（ログイン後のアカウントの紐付けでは発行しない） |
| `AuthenticationFailureEvent` | 認証失敗時 |

```php
use WPPack\Component\Security\Event\CheckPassportEvent;

// 2FA 検証リスナーの例
final class TwoFactorListener
{
    public function __invoke(CheckPassportEvent $event): void
    {
        $user = $event->getPassport()->getUser();

        if ($this->has2faEnabled($user)) {
            // 2 つ目の要素を検証し、通らなければ AuthenticationException を投げる
        }
    }
}
```

`AuthenticationManager` はイベントの後に `Passport::ensureAllBadgesResolved()` を呼び、未解決の Badge があれば認証を失敗させます。独自の Badge（`BadgeInterface`）を追加した場合は、`CheckPassportEvent` のリスナーで検証して、`isResolved()` が `true` を返すようにしてください。

### ブラウザの結び付け（BrowserBinding）

`WPPack\Component\Security\Authentication\BrowserBinding` は、外部の IdP に移動して戻ってくるログインやアカウントの紐付けを、それを始めたブラウザに結び付けます。OAuth / SAML の Bridge が使っています。

| メソッド | 説明 |
|---|---|
| `bind(Request $request): string` | ブラウザにランダムな値の Cookie を発行し（既にあれば再利用）、リクエストと一緒に保存するハッシュを返す |
| `bindCrossSite(Request $request): ?string` | 別オリジンからの POST で戻ってくるリクエスト用。HTTPS でないサイトでは Cookie が戻らないので `null` |
| `matches(Request $request, ?string $hash): bool` | 保存したハッシュを作ったブラウザからのリクエストか |
| `forget(): void` | Cookie を消す。ログアウト時に呼ぶ |

Cookie 名はコンストラクタに渡します。Cookie は HttpOnly のセッション Cookie で、HTTPS のサイトでは `SameSite=None; Secure`、それ以外では `SameSite=Lax` です。

### 既存ユーザーの紐付け（ExistingUserLinking）

`ExistingUserLinking` は、SSO のログイン時に、メールアドレスが一致する既存ユーザーへ IdP のアカウントを結び付けるかを決める enum です。

| 値 | 文字列値 | 動作 |
|---|---|---|
| `Never` | `never` | 結び付けない |
| `VerifiedEmail` | `verified_email` | IdP がメールアドレスを確認済みと示したときだけ結び付ける |
| `Email` | `email` | メールアドレスが一致すれば結び付ける |

既定値と詳しい動作は、[OAuth](./oauth-security.md) と [SAML](./saml-security.md) の各ページを参照してください。

## 認可（Authorization）

### Voter パターン

認可チェックは Voter チェーンで判定されます:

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

### 組み込み Voter

| Voter | 説明 | 属性形式 |
|---|---|---|
| `CapabilityVoter` | `user_can()` ラッパー。定数の形の属性（大文字・数字・`_` だけ）は棄権し、ほかの Voter に任せる。サービストークンは持つケイパビリティだけを許可し、ログインしていない訪問者は拒否する | `'edit_posts'`, `'manage_options'` |
| `RoleVoter` | ロールベースチェック | `'ROLE_ADMINISTRATOR'`, `'ROLE_EDITOR'` |

### AccessDecisionManager

**unanimous** ストラテジー（拒否が 1 つでもあれば拒否）:

- いずれかの Voter が `ACCESS_DENIED` → 即時拒否
- いずれかの Voter が `ACCESS_GRANTED` → 許可
- 全 Voter が `ACCESS_ABSTAIN` → 拒否（`allowIfAllAbstain` で変更可能。`true` にすると、どの Voter も判断しない独自の属性は、ログインしていない訪問者にも許可されます）

独自の属性は定数の形で書いてください（`'VIEW_REPORTS'` など、大文字・数字・`_` だけ）。その形の属性は `CapabilityVoter` が棄権するので、カスタム Voter が許可できます（`user_can()` が何でも許すマルチサイトの特権管理者に対しても棄権します）。それ以外の属性は、大文字を含むものも（`'NextGEN Manage gallery'` など）ケイパビリティとして `user_can()` で決め、ユーザーが持たなければ拒否します。拒否はほかの Voter の許可より優先します。

### カスタム Voter

```php
use WPPack\Component\Security\Attribute\AsVoter;
use WPPack\Component\Security\Authentication\Token\TokenInterface;
use WPPack\Component\Security\Authorization\Voter\VoterInterface;

#[AsVoter]
final class PostOwnerVoter implements VoterInterface
{
    public function vote(TokenInterface $token, string $attribute, mixed $subject = null): int
    {
        if ($attribute !== 'EDIT_OWN_POST' || !$subject instanceof \WP_Post) {
            return self::ACCESS_ABSTAIN;
        }

        $user = $token->getUser();

        if ($user === null) {
            return self::ACCESS_DENIED;
        }

        return (int) $subject->post_author === $user->ID
            ? self::ACCESS_GRANTED
            : self::ACCESS_DENIED;
    }
}
```

`RegisterVotersPass` は、コンテナに登録したサービスのうち `#[AsVoter]` のあるクラスと `security.voter` タグの付いたものを `AccessDecisionManager` に追加します。`#[AsVoter(priority: 10)]` のように `priority`（既定 `0`）を指定でき、大きいものから順に呼びます。

## Security ファサード

`Security` クラスは認証・認可の統合的なインターフェースを提供します:

```php
final class Security
{
    // 権限チェック
    public function isGranted(string $attribute, mixed $subject = null): bool;

    // 現在の認証済みユーザー取得（未認証なら null）
    public function getUser(): ?\WP_User;

    // 権限がなければ AccessDeniedException をスロー
    public function denyAccessUnlessGranted(
        string $attribute,
        mixed $subject = null,
        string $message = 'Access Denied.',
    ): void;
}
```

### 使用例

```php
use WPPack\Component\Security\Security;

class PostController
{
    public function __construct(private Security $security) {}

    public function editPost(\WP_Post $post): void
    {
        // Capability チェック
        $this->security->denyAccessUnlessGranted('edit_post', $post->ID);

        // ロールチェック
        if ($this->security->isGranted('ROLE_ADMINISTRATOR')) {
            // 管理者のみの処理
        }

        // 現在のユーザー取得
        $user = $this->security->getUser();
    }
}
```

`denyAccessUnlessGranted()` がスローする `WPPack\Component\Security\Exception\AccessDeniedException` は、Role コンポーネントの `AccessDeniedException` を継承しています。Routing、Rest、Ajax のコントローラーでは 403 のレスポンスになります。

`AbstractController`（Routing）、`AbstractRestController`（Rest）、`AbstractAjaxController`（Ajax）は `SecurityAwareTrait` を使っており、`$this->getUser()`、`$this->getUserId()`、`$this->isGranted()`、`$this->denyAccessUnlessGranted()` を直接呼べます。`Security` が渡されていない場合、`getUserId()` は `get_current_user_id()` の値を返し、ほかの 3 つは `LogicException` をスローします。

### `#[CurrentUser]`

`CurrentUserValueResolver` は、`#[CurrentUser]` を付けた引数に現在の `\WP_User`（未認証なら `null`）を渡します。HttpFoundation コンポーネントの `ArgumentResolver` と組み合わせて使います:

```php
use WPPack\Component\HttpFoundation\ArgumentResolver;
use WPPack\Component\HttpFoundation\RequestValueResolver;
use WPPack\Component\Security\ValueResolver\CurrentUserValueResolver;

$argumentResolver = new ArgumentResolver([
    new RequestValueResolver($request),
    new CurrentUserValueResolver($security),
]);
```

Rest と Ajax のハンドラーでは、リゾルバーを用意しなくても `#[CurrentUser]` を使えます。

## Named Hook アトリビュート

→ [Hook コンポーネントのドキュメント](../hook/security.md) を参照してください。

## DI 統合

```php
use WPPack\Component\DependencyInjection\Reference;
use WPPack\Component\EventDispatcher\DependencyInjection\EventDispatcherServiceProvider;
use WPPack\Component\EventDispatcher\DependencyInjection\RegisterEventListenersPass;
use WPPack\Component\Security\Authentication\Provider\UserProviderInterface;
use WPPack\Component\Security\DependencyInjection\RegisterAuthenticatorsPass;
use WPPack\Component\Security\DependencyInjection\RegisterVotersPass;
use WPPack\Component\Security\DependencyInjection\SecurityServiceProvider;

// サービスプロバイダー登録
$builder->addServiceProvider(new EventDispatcherServiceProvider());
$builder->addServiceProvider(new SecurityServiceProvider());

// Authenticator と Voter の登録
$builder->register(CustomLoginAuthenticator::class)   // #[AsAuthenticator]
    ->addArgument(new Reference(UserProviderInterface::class));
$builder->register(PostOwnerVoter::class);   // #[AsVoter]

// コンパイラパス登録
$builder->addCompilerPass(new RegisterAuthenticatorsPass());  // #[AsAuthenticator] / security.authenticator タグ
$builder->addCompilerPass(new RegisterVotersPass());          // #[AsVoter] / security.voter タグ
$builder->addCompilerPass(new RegisterEventListenersPass());  // #[AsEventListener]
```

`SecurityServiceProvider` は `AuthenticationManager`、`AuthenticationSession`、`WordPressUserProvider`、`AccessDecisionManager`、`CapabilityVoter`、`RoleVoter`、`AuthorizationChecker`、`Security`、`IsGrantedChecker`、`CheckCredentialsListener` を登録します。`Request` のサービスは別に登録してください。

コンテナのコンパイル後、`AuthenticationManager` を WordPress のフィルター（`authenticate` と `determine_current_user`）に接続します:

```php
use WPPack\Component\Security\Authentication\AuthenticationManager;

$container->get(AuthenticationManager::class)->register();
```

パスワードで認証する Authenticator（`FormLoginAuthenticator` など、`CredentialsBadge` を使うもの）では、`CheckCredentialsListener` が `CheckPassportEvent` を受け取る必要があります。このリスナーは `RegisterEventListenersPass` が登録します。登録されていないと `CredentialsBadge` が解決されず、認証は必ず失敗します。

## マルチサイト対応

Security コンポーネントは WordPress マルチサイト環境をサポートしています。

### ブログコンテキスト

認証トークンは認証が行われたブログ ID を保持します:

```php
$token = $authenticationManager->getToken();
$blogId = $token?->getBlogId(); // int（認証時のブログ ID）or null
```

`getBlogId()` が `null` のときは、現在のブログ（またはシングルサイト）を表します。

`getToken()` は、マネージャーが処理したログインがなくても、WordPress 自身がログインさせたユーザー（auth Cookie、Application Password など、コアが `determine_current_user` で先に解決したもの）のトークンを返します。そのため `$security->getUser()` や `isGranted()` は、Cookie でログインしているユーザーにも効きます。このトークンはブログ ID を持ちません。誰もログインしていなければ `getToken()` は `null` です。

組み込み Authenticator（`FormLoginAuthenticator`、`ApplicationPasswordAuthenticator`）は `BlogContextInterface::getCurrentBlogId()` を使用してトークンにブログ ID を自動設定します。カスタム Authenticator でも同様に設定できます:

```php
public function createToken(Passport $passport): TokenInterface
{
    $user = $passport->getUser();

    return new PostAuthenticationToken($user, array_values($user->roles), get_current_blog_id());
}
```

### Super Admin チェック

`RoleVoter` は `ROLE_SUPER_ADMIN` 属性をサポートし、WordPress の `is_super_admin()` に委譲します:

```php
// Super Admin かどうかチェック
if ($security->isGranted('ROLE_SUPER_ADMIN')) {
    // ネットワーク管理者のみの処理
}
```

- **マルチサイト**: `is_super_admin()` がネットワークの Super Admin リストを参照
- **シングルサイト**: `is_super_admin()` が `delete_users` ケイパビリティを持つかで判定（管理者は true）

### CapabilityVoter のマルチサイト動作

`CapabilityVoter` は WordPress の `user_can()` に委譲しており、マルチサイト環境でもそのまま動作します。`user_can()` は現在のブログコンテキストに基づいてケイパビリティを評価します。

### クロスブログ権限チェック

別のブログでの権限をチェックするには、Site コンポーネントの `BlogSwitcher` と組み合わせます:

```php
use WPPack\Component\Site\BlogSwitcher;

$blogSwitcher = new BlogSwitcher();

// ブログ 2 での権限チェック
$canEdit = $blogSwitcher->runInBlog(2, fn(): bool => $security->isGranted('edit_posts'));
```

### Named Hook 連携

Hook コンポーネントの `GrantSuperAdminAction` / `RevokeSuperAdminAction` と連携して Super Admin の変更を監視できます:

```php
use WPPack\Component\Hook\Attribute\Role\Action\GrantSuperAdminAction;
use WPPack\Component\Hook\Attribute\Role\Action\RevokeSuperAdminAction;

class SuperAdminMonitor
{
    #[GrantSuperAdminAction]
    public function onGrantSuperAdmin(int $userId): void
    {
        // Super Admin 付与時の処理（監査ログ等）
    }

    #[RevokeSuperAdminAction]
    public function onRevokeSuperAdmin(int $userId): void
    {
        // Super Admin 剥奪時の処理
    }
}
```

## Bridge パッケージ拡張ポイント

OAuth / SAML / パスキーの認証は Bridge パッケージで追加します。OAuth と SAML は `AuthenticatorInterface` を実装し、パスキーは REST API のコントローラーとして動きます:

| Bridge | パッケージ名 | ドキュメント |
|--------|-------------|-------------|
| OAuth 2.0 / OpenID Connect | `wppack/oauth-security` | [oauth-security.md](./oauth-security.md) |
| SAML 2.0 SP | `wppack/saml-security` | [saml-security.md](./saml-security.md) |
| WebAuthn / パスキー | `wppack/passkey-security` | [passkey-security.md](./passkey-security.md) |

独自の Bridge も同じ方法で追加できます。認証方式を足すなら `AuthenticatorInterface`（または `StatelessAuthenticatorInterface`）を実装し、既存の認証に検証を足すなら `CheckPassportEvent` のリスナーを登録します。

## セキュリティ対策

| 脅威 | 対策 | 実装箇所 |
|------|------|---------|
| タイミング攻撃 | `wp_check_password()` 内部の `hash_equals()` | `CheckCredentialsListener` |
| ブルートフォース | `AuthenticationFailureEvent` で試行追跡可能 | `AuthenticationManager` |
| ユーザー列挙 | 一律エラーメッセージ（`getSafeMessage()`）。WordPress やプラグインがログインを拒否したとき（`LoginRefusedException`）だけ、その `WP_Error` を表示する | `AuthenticationException` |
| 権限昇格 | DENY 優先の Voter チェーン | `AccessDecisionManager` |
| 未検証 Badge | `ensureAllBadgesResolved()` で全 Badge 検証 | `AuthenticationManager` |
| Cookie 改ざん | WordPress の `wp_validate_auth_cookie()` に任せる | WordPress コア |
| アカウント乗っ取り（SSO） | NameID / サブジェクト ID バインディング。既存ユーザーへの紐付けは `ExistingUserLinking` の設定に従う | `OAuthUserResolver`, `SamlUserResolver`（[詳細](./oauth-security.md#サブジェクト-id-バインディング)） |

## 依存関係

### 必須
- **wppack/role** — `#[IsGranted]` アトリビュート、`IsGrantedChecker`、`AccessDeniedException`
- **wppack/http-foundation** — Request オブジェクト
- **wppack/event-dispatcher** — イベントディスパッチ
- **wppack/site** — ブログコンテキスト
- **wppack/user** — ユーザーの読み込み（`UserRepositoryInterface`）

### 推奨
- **wppack/hook** — Named Hook アトリビュート（WpLoginAction, AuthenticateFilter 等）
- **wppack/dependency-injection** — DI コンテナ統合
- **Nonce Component** — CSRF 保護

> [!NOTE]
> `#[IsGranted]` アトリビュートと `IsGrantedChecker` は Role コンポーネント（`WPPack\Component\Role\Attribute\IsGranted`、`WPPack\Component\Role\Authorization\IsGrantedChecker`）で提供されています。Security コンポーネントの `AuthorizationChecker` は Role の `AuthorizationCheckerInterface` を実装しており、Voter ベースの認可チェックを `IsGrantedChecker` に注入できます。
