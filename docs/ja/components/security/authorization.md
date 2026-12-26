# 認可

[English](../../../components/security/authorization.md) | 日本語

ユーザーに操作を許可するかを判定する方法を説明します。準備は[最初の権限チェックを追加する](README.md#最初の権限チェックを追加する)を参照してください。

## 権限を確認する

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

| メソッド | 動作 |
|---|---|
| `isGranted($attribute, $subject)` | 許可される場合に `true` を返す |
| `denyAccessUnlessGranted($attribute, $subject, $message)` | 許可されない場合に `AccessDeniedException` をスローする |
| `getUser()` | ログイン中の `\WP_User` を返す。ログインしていない場合は `null` |

`$attribute` の書き方で、判定の方法が決まります。

| 書き方 | 判定 | 例 |
|---|---|---|
| ケイパビリティ名 | `user_can()` | `'edit_posts'`、`'edit_post'`（`$subject` に投稿 ID） |
| `ROLE_` + ロール名（大文字） | ユーザーがそのロールを持つか | `'ROLE_ADMINISTRATOR'`、`'ROLE_EDITOR'` |
| `ROLE_SUPER_ADMIN` | `is_super_admin()` | `'ROLE_SUPER_ADMIN'` |
| 大文字、数字、`_` だけの名前 | [独自の条件](#独自の条件で判定する) | `'EDIT_OWN_POST'` |

## コントローラーで確認する

Routing、Rest、Ajax の基底コントローラーでは、`Security` を受け取らずに同じ確認を行えます。

| 方法 | 用途 |
|---|---|
| `$this->isGranted()`、`$this->denyAccessUnlessGranted()`、`$this->getUser()`、`$this->getUserId()` | 処理の途中で確認する |
| `#[IsGranted('edit_posts')]` | クラスまたはメソッド全体に権限を要求する（[Role コンポーネント](../role/README.md#権限チェックisgranted)） |
| `#[CurrentUser]` | ログイン中のユーザーを引数で受け取る |

```php
use WPPack\Component\Security\Attribute\CurrentUser;

#[RestRoute('/me', methods: HttpMethod::GET)]
public function me(#[CurrentUser] \WP_User $user): JsonResponse
{
    return new JsonResponse(['name' => $user->display_name]);
}
```

Rest と Ajax のハンドラーでは、`#[CurrentUser]` をそのまま使用できます。Routing のコントローラーで使用する場合は、`CurrentUserValueResolver` を含む `ArgumentResolver` を作成し、`RouteRegistry` の `argumentResolver` に渡します。

```php
use WPPack\Component\HttpFoundation\ArgumentResolver;
use WPPack\Component\HttpFoundation\RequestValueResolver;
use WPPack\Component\Security\ValueResolver\CurrentUserValueResolver;

$argumentResolver = new ArgumentResolver([
    new RequestValueResolver($request),
    new CurrentUserValueResolver($security),
]);
```

## 独自の条件で判定する

「投稿の作成者だけが編集できる」のような条件は、Voter と呼ぶクラスで定義します。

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

コンテナに登録し、属性名で確認します。

```php
$builder->register(PostOwnerVoter::class);

// ...

$security->denyAccessUnlessGranted('EDIT_OWN_POST', $post);
```

- 判定の対象でない属性には、`ACCESS_ABSTAIN`（棄権）を返します。
- 1 つでも `ACCESS_DENIED`（拒否）があれば、ほかの Voter が許可していても拒否されます。
- 属性名には大文字、数字、`_` だけを使用してください。それ以外の名前はケイパビリティとして扱われ、ユーザーが持っていない場合は拒否されます。

## マルチサイト

ケイパビリティは、現在のサイトを基準に判定されます。ほかのサイトでの権限を確認するには、Site コンポーネントの `BlogSwitcher` を使用します。

```php
use WPPack\Component\Site\BlogSwitcher;

$blogSwitcher = new BlogSwitcher();

// ブログ 2 での権限チェック
$canEdit = $blogSwitcher->runInBlog(2, fn(): bool => $security->isGranted('edit_posts'));
```

ネットワーク管理者（特権管理者）かどうかは、`ROLE_SUPER_ADMIN` で確認します。シングルサイトでは、`delete_users` ケイパビリティを持つユーザー（管理者）が該当します。
