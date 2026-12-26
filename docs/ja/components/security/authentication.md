# 認証

[English](../../../components/security/authentication.md) | 日本語

独自のログイン方式を WordPress に追加する方法を説明します。Google などの外部サービスでログインする場合は [OAuth](oauth/README.md)、社内 IdP の場合は [SAML](saml/README.md)、パスキーの場合は[パスキー](passkey/README.md)を参照してください。

コード例は、[コンテナを作成](README.md#1-コンテナを作成する)済みであることを前提とします。

## 認証方式の種類

認証方式ごとに、Authenticator と呼ぶクラスを 1 つ作成します。

| | ログイン | API の認証 |
|---|---|---|
| 用途 | ログイン後、Cookie でログイン状態を維持する | リクエストのたびに資格情報を検証する |
| インターフェース | `AuthenticatorInterface` | `StatelessAuthenticatorInterface` |
| 呼び出される場所 | `authenticate` フィルター | `determine_current_user` フィルター |
| 例 | 独自のログインフォーム、SSO | API キー、JWT |

## ログインフォームを追加する

`/my-login` に送信されたメールアドレスとパスワードでログインする例です。

### 1. Authenticator を定義する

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

| メソッド | 役割 |
|---|---|
| `supports()` | このリクエストを処理するかを返す |
| `authenticate()` | 資格情報を取り出し、検証すべき内容を Passport として返す。拒否する場合は `AuthenticationException` をスローする |
| `createToken()` | ログインしたユーザーを表すトークンを返す |
| `onAuthenticationSuccess()` | `Response` を返すと、`AuthenticationManager` が Cookie を設定してから送信する |
| `onAuthenticationFailure()` | `Response` を返すと送信する。`null` を返すと、呼び出し元が `WP_Error` を受け取る |

パスワードは `CheckCredentialsListener` が検証します。検証の前に `wp_authenticate_user` フィルターを適用するため、ログイン回数を制限するプラグインなども有効です。

### 2. コンテナに登録する

```php
use WPPack\Component\DependencyInjection\Reference;
use WPPack\Component\Security\Authentication\Provider\UserProviderInterface;

$builder->register(CustomLoginAuthenticator::class)
    ->addArgument(new Reference(UserProviderInterface::class));
```

`compile()` より前に登録します。`#[AsAuthenticator]` を付けたクラスは、`RegisterAuthenticatorsPass` が `AuthenticationManager` に追加します。複数ある場合の順序は `#[AsAuthenticator(priority: 10)]` のように指定し、値の大きいものから試されます（既定値は `0`）。

### 3. ルートから呼び出す

`wp-login.php` への送信は WordPress が処理します。それ以外の URL で受け付ける場合は、そのルートから `handleAuthentication()` を呼び出します。次は Routing コンポーネントの例です。

```php
use WPPack\Component\HttpFoundation\RedirectResponse;
use WPPack\Component\HttpFoundation\Response;
use WPPack\Component\Routing\RouteRegistry;
use WPPack\Component\Security\Authentication\AuthenticationManager;

$manager = $container->get(AuthenticationManager::class);

(new RouteRegistry())->addRoute('/my-login', static function () use ($manager): Response {
    $result = $manager->handleAuthentication(null, '', '');

    // 成功時のレスポンスは送信済み。ここでは失敗だけを処理する
    return $result instanceof \WP_User
        ? new Response('', 302)
        : new RedirectResponse(home_url('/login?error=1'));
}, name: 'my_login', methods: ['POST']);
```

`SitePath::of($request)` は、サイトのディレクトリを除いたパスを返します。`https://example.com/blog` のサイトでも、`/blog/my-login` へのリクエストは `/my-login` です。

## API の認証を追加する

`X-Api-Key` ヘッダーで REST API を利用できるようにする例です。キーのハッシュは、ユーザーメタ `api_key_hash` に保存してあるものとします。

```php
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\HttpFoundation\Response;
use WPPack\Component\Security\Attribute\AsAuthenticator;
use WPPack\Component\Security\Authentication\Passport\Badge\UserBadge;
use WPPack\Component\Security\Authentication\Passport\Passport;
use WPPack\Component\Security\Authentication\Passport\SelfValidatingPassport;
use WPPack\Component\Security\Authentication\StatelessAuthenticatorInterface;
use WPPack\Component\Security\Authentication\Token\PostAuthenticationToken;
use WPPack\Component\Security\Authentication\Token\TokenInterface;
use WPPack\Component\Security\Exception\AuthenticationException;
use WPPack\Component\Security\Exception\UserNotFoundException;

#[AsAuthenticator]
final class ApiKeyAuthenticator implements StatelessAuthenticatorInterface
{
    public function supports(Request $request): bool
    {
        return $request->headers->has('X-Api-Key');
    }

    public function authenticate(Request $request): Passport
    {
        return new SelfValidatingPassport(new UserBadge(
            hash('sha256', $request->headers->get('X-Api-Key', '')),
            static fn(string $hash): \WP_User => get_users([
                'meta_key' => 'api_key_hash',
                'meta_value' => $hash,
                'number' => 1,
            ])[0] ?? throw new UserNotFoundException(),
        ));
    }

    public function createToken(Passport $passport): TokenInterface
    {
        $user = $passport->getUser();

        return new PostAuthenticationToken($user, array_values($user->roles));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token): ?Response
    {
        return null; // Cookie を発行せずに処理を続ける
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        return null; // 次の Authenticator を試す
    }
}
```

```php
$builder->register(ApiKeyAuthenticator::class);
```

`SelfValidatingPassport` は、資格情報の検証が済んでいるか、ユーザーの検索自体が検証になる場合に使用します。

### WordPress ユーザーのいないサービスを認証する

SCIM クライアントのように WordPress のユーザーに対応しない相手には、`createToken()` で `ServiceToken` を返します。`capabilities` に渡したケイパビリティだけが許可されます。

```php
use WPPack\Component\Security\Authentication\Token\ServiceToken;

return new ServiceToken(
    serviceIdentifier: 'scim-service',
    capabilities: ['scim_provision'],
);
```

## 組み込みの Authenticator

| Authenticator | 説明 | フィルター |
|---|---|---|
| `FormLoginAuthenticator` | `wp-login.php` フォーム認証 | `authenticate` |
| `ApplicationPasswordAuthenticator` | REST API Application Password | `determine_current_user` |

WordPress 標準の処理と同じ結果になるため、通常は登録する必要がありません。認証の過程でイベントを受け取る場合などに、コンテナへ登録します。

## 認証に検証を追加する

すべての Authenticator に共通の検証は、`CheckPassportEvent` のリスナーで追加します。`AuthenticationException` をスローすると、ログインは失敗します。

```php
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\Security\Event\CheckPassportEvent;
use WPPack\Component\Security\Exception\AuthenticationException;

final class SuspendedUserListener
{
    #[AsEventListener(event: CheckPassportEvent::class)]
    public function onCheckPassport(CheckPassportEvent $event): void
    {
        $user = $event->getPassport()->getUser();

        if (get_user_meta($user->ID, 'suspended', true)) {
            throw new AuthenticationException('The user is suspended.');
        }
    }
}
```

リスナーもコンテナに登録します。イベントは、このコンポーネントの Authenticator が処理した認証だけで発行されます。WordPress 標準のログインや、OAuth と SAML のユーザー解決後の判定では、`wppack_security_check_login` フィルターなど、[リファレンスの拡張ポイント](reference.md#イベントとフック)を使用してください。
