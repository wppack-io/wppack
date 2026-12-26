# SAML のユーザー

[English](../../../../components/security/saml/users.md) | 日本語

IdP のアカウントを、どの WordPress ユーザーとしてログインさせるか、どの情報を保存するかを説明します。設定は `SamlUserResolver` で行います。

## ユーザーの決定方法

```mermaid
flowchart TB
    start(["Response の検証が成功"]) --> bound{"NameID が紐付いた<br/>ユーザーがいるか"}
    bound -->|"いる"| login(["そのユーザーでログイン"])
    bound -->|"いない"| found{"メールアドレスかログイン名が<br/>一致するユーザーがいるか"}
    found -->|"いる"| policy{"紐付けの条件を<br/>満たすか"}
    policy -->|"満たす"| link["紐付けを保存"] --> login
    policy -->|"満たさない"| fail(["ログイン失敗"])
    found -->|"いない"| prov{"autoProvision が有効か"}
    prov -->|"有効"| create["ユーザーを作成"] --> login
    prov -->|"無効"| fail
```

NameID は、IdP が利用者を識別する値です。ユーザーの検索は、マルチサイトではネットワーク全体が対象です。

## 設定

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
    linkProvisionedUsers: true,          // SCIM で作られたユーザーの紐付け
);
```

`firstNameAttribute`、`lastNameAttribute`、`displayNameAttribute` に `null` を指定した項目は、保存も更新もされません。

## 既存ユーザーとの紐付け

最初のログイン時に、メールアドレスが一致する既存ユーザーへ紐付けるかどうかを `existingUserLinking` で指定します。

| 値 | 動作 |
|---|---|
| `ExistingUserLinking::Never`（デフォルト） | 紐付けない。既存ユーザーは[ログイン後に紐付ける](#ログイン後に紐付ける) |
| `ExistingUserLinking::Email` | メールアドレスが一致すれば紐付ける |

> [!WARNING]
> `Email` は、メールアドレスを管理者だけが変更できる IdP で指定してください。任意のメールアドレスを登録できる IdP では、管理者と同じメールアドレスを登録した第三者が、管理者としてログインできます。

- SAML にはメールアドレスが確認済みかどうかを示す属性がないため、`ExistingUserLinking::VerifiedEmail` では紐付けられません。
- ログイン名が NameID と一致するだけのユーザーには紐付けません（SCIM で作成したユーザーを除く）。
- 別の NameID が紐付いているユーザーには、紐付けられません。

ログイン画面を IdP に置き換えると、紐付いていない既存ユーザーはログインできなくなります。先に紐付けを済ませるか、`Email` を指定してください。

### SCIM で作成したユーザー

[SCIM](../../scim/README.md) で作成したユーザーは、`userName` が NameID と一致すれば、`existingUserLinking` の値にかかわらず紐付けられます。SCIM の接続元と SAML の IdP が異なる場合は、`linkProvisionedUsers: false` で無効にしてください。

## ログイン後に紐付ける

ログイン中のユーザーが、自分のアカウントに IdP のアカウントを紐付ける方法です。リンク先で nonce を検証し、`getLinkUrl()` の URL へ移動させます。

```php
add_action('admin_post_link_saml', static function () use ($entryPoint): void {
    check_admin_referer('link_saml');

    wp_redirect($entryPoint->getLinkUrl(wp_get_current_user()));
    exit;
});

// プロフィール画面などに表示するリンク
$url = wp_nonce_url(admin_url('admin-post.php?action=link_saml'), 'link_saml');
```

紐付けが終わると、プロフィール画面（または `getLinkUrl()` の第 2 引数の URL）へ戻ります。

| 結果 | 戻り先に付くパラメータ |
|---|---|
| 成功 | `saml_linked=1` |
| 失敗 | `saml_link_error=1` |

次の場合は失敗します。

- ほかのユーザーに紐付いているアカウントを指定した場合
- すでに別のアカウントが紐付いている場合（先に解除が必要）
- 紐付けを開始したブラウザと異なるブラウザで完了した場合
- サイトが HTTPS でない場合

紐付けを解除するには、ユーザーメタを削除します。

```php
use WPPack\Component\Security\Bridge\SAML\UserResolution\SamlUserResolver;

delete_user_meta($userId, SamlUserResolver::NAMEID_META_KEY);
```

ログアウト時には、`BrowserBinding::forget()` を呼び出してください。IdP の画面で中断した紐付けが、同じブラウザで次にログインした人のアカウントで完了することを防止します。

```php
use WPPack\Component\Security\Authentication\BrowserBinding;
use WPPack\Component\Security\Bridge\SAML\SamlEntryPoint;

add_action('wp_logout', static function (): void {
    (new BrowserBinding(SamlEntryPoint::BINDING_COOKIE_NAME))->forget();
});
```

## ユーザーを自動作成する

`autoProvision: true` を指定すると、該当するユーザーがいない場合に作成します。ログイン名は NameID です。ロールは、WordPress の「新規ユーザーのデフォルト権限グループ」です。

グループなどの属性に応じてロールを割り当てる場合は、[Role Provisioning プラグイン](../../../plugins/role-provisioning-plugin.md)を使用するか、[属性の保存前のイベント](#保存前に変更する)で `$userdata['role']` を設定します。

## 属性の保存

| 保存先 | 内容 |
|---|---|
| メールアドレス、名、姓、表示名 | `SamlUserResolver` で指定した属性 |
| `customMappings` のユーザーメタ | 指定した属性の最初の値 |
| ユーザーメタ `_wppack_saml_attributes` | すべての属性（JSON） |

いずれもログインのたびに更新されます。ほかのユーザーが同じメールアドレスを使用しているなどの理由で更新できない場合、ログインは失敗します。

値は、WordPress の `sanitize_user()`、`sanitize_email()`、`sanitize_text_field()` でサニタイズしてから保存されます。

### 保存前に変更する

`SamlUserAttributesMappedEvent` のリスナーで、保存する値を追加または変更できます。`$userdata`（`wp_insert_user()` の引数）と `$userMeta` を変更できます。SAML Login プラグインで属性をユーザーメタに保存する場合も、この方法を使用します。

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

## 独自の方法でユーザーを決定する

`SamlUserResolverInterface` を実装し、`SamlAuthenticator` の `userResolver` に渡します。該当するユーザーがいない場合は、`AuthenticationException` をスローします。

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
