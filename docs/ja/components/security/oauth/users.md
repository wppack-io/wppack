# OAuth のユーザー

[English](../../../../components/security/oauth/users.md) | 日本語

IdP のアカウントを、どの WordPress ユーザーとしてログインさせるかを説明します。設定は `OAuthUserResolver` で行います。

## ユーザーの決定方法

```mermaid
flowchart TB
    start(["IdP での認証が成功"]) --> bound{"紐付け済みの<br/>ユーザーがいるか"}
    bound -->|"いる"| login(["そのユーザーでログイン"])
    bound -->|"いない"| email{"同じメールアドレスの<br/>ユーザーがいるか"}
    email -->|"いる"| policy{"existingUserLinking の<br/>条件を満たすか"}
    policy -->|"満たす"| link["紐付けを保存"] --> login
    policy -->|"満たさない"| fail(["ログイン失敗"])
    email -->|"いない"| prov{"autoProvision が有効か"}
    prov -->|"有効"| create["ユーザーを作成"] --> login
    prov -->|"無効"| fail
```

紐付けには、IdP がアカウントごとに発行する識別子（サブジェクト ID）を使用します。紐付けた後は、IdP でメールアドレスを変更しても同じユーザーでログインできます。

ログイン名がサブジェクト ID と一致するだけのユーザーには紐付けません。この場合、ログインは失敗します。

## 設定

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

`firstNameClaim`、`lastNameClaim`、`displayNameClaim` に `null` を指定した項目は、保存も更新もされません。

## 既存ユーザーとの紐付け

最初のログイン時に、メールアドレスが一致する既存ユーザーへ紐付ける条件を `existingUserLinking` で指定します。

| 値 | 動作 |
|---|---|
| `ExistingUserLinking::VerifiedEmail`（既定） | `email_verified` クレームが `true`（Cognito の文字列 `"true"` を含む）のときだけ紐付ける |
| `ExistingUserLinking::Email` | メールアドレスが一致すれば紐付ける。IdP がメールアドレスを確認している場合にだけ使用する |
| `ExistingUserLinking::Never` | 紐付けない。既存ユーザーはログイン後に紐付ける |

> [!WARNING]
> `Email` は、IdP がメールアドレスの所有者を確認している場合にだけ指定してください。任意のメールアドレスを登録できる IdP では、管理者と同じメールアドレスを登録した第三者が、管理者としてログインできます。

- GitHub など `email_verified` を返さないプロバイダーでは、既定の設定で紐付けは行われません。
- `emailClaim` に `email` 以外のクレームを指定した場合、メールアドレスは確認済みとして扱われません。
- 同じプロバイダー名で別のアカウントが紐付いているユーザーには、紐付けられません。

## ログイン後に紐付ける

ログイン中のユーザーが、自分のアカウントに IdP のアカウントを紐付ける方法です。メールアドレスが異なる場合や、`Never` を指定した場合に使用します。

```php
use WPPack\Component\Security\Bridge\OAuth\OAuthAuthorizeController;

$url = add_query_arg([
    'link' => '1',
    '_wpnonce' => wp_create_nonce(OAuthAuthorizeController::LINK_NONCE_ACTION),
], home_url('/oauth/google/authorize'));
```

紐付けが終わると、プロフィール画面（または `return_to` の URL）へ戻ります。

| 結果 | 戻り先に付くパラメータ |
|---|---|
| 成功 | `oauth_linked=1` |
| 失敗 | `oauth_link_error=1` |

次の場合は失敗します。

- ほかのユーザーに紐付いているアカウントを指定した場合
- すでに別のアカウントが紐付いている場合（先に解除が必要）
- 紐付けを開始したブラウザと異なるブラウザで完了した場合

ログインしていない場合、または nonce が正しくない場合は、開始時に 403 を返します。

紐付けを解除するには、ユーザーメタを削除します。

```php
use WPPack\Component\Security\Bridge\OAuth\UserResolution\OAuthUserResolver;

delete_user_meta($userId, OAuthUserResolver::subjectMetaKey('google'));
```

ログアウト時には、`BrowserBinding::forget()` を呼び出してください。IdP の画面で中断した紐付けが、同じブラウザで次にログインした人のアカウントで完了することを防止します。

```php
use WPPack\Component\Security\Authentication\BrowserBinding;
use WPPack\Component\Security\Bridge\OAuth\OAuthEntryPoint;

add_action('wp_logout', static function (): void {
    (new BrowserBinding(OAuthEntryPoint::BINDING_COOKIE_NAME))->forget();
});
```

## ユーザーを自動作成する

`autoProvision: true` を指定すると、該当するユーザーがいない場合に作成します。IdP にアカウントを持つ全員がユーザーになれるため、Google の `hostedDomain` や Entra ID のテナント ID などで、ログインできる範囲を限定してください。

ロールは、WordPress の「新規ユーザーのデフォルト権限グループ」です。IdP の情報に応じてロールを割り当てる場合は、[Role Provisioning プラグイン](../../../plugins/role-provisioning-plugin.md)を使用します。

## 保存される情報

| 保存先 | 内容 | 更新 |
|---|---|---|
| 名、姓、表示名 | 対応するクレーム | ログインのたび |
| メールアドレス | `emailClaim` のクレーム | ユーザーの作成時だけ |
| ユーザーメタ `_wppack_oauth_sub_{providerName}` | サブジェクト ID | 紐付け時 |
| ユーザーメタ `_wppack_oauth_claims_{providerName}` | すべてのクレーム（JSON） | ログインのたび |
| ユーザーメタ `_wppack_sso_provider` | プロバイダー名 | ログインのたび |

## 独自の方法でユーザーを決定する

`OAuthUserResolverInterface` を実装し、`OAuthAuthenticator` の `userResolver` に渡します。該当するユーザーがいない場合は、`AuthenticationException` をスローします。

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
