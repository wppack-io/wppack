# Authorization

English | [日本語](../../ja/components/security/authorization.md)

How to decide whether a user may do something. For the setup, see [Add your first permission check](README.md#add-your-first-permission-check).

## Checking a permission

```php
use WPPack\Component\Security\Security;

class PostController
{
    public function __construct(private Security $security) {}

    public function editPost(\WP_Post $post): void
    {
        // Capability check
        $this->security->denyAccessUnlessGranted('edit_post', $post->ID);

        // Role check
        if ($this->security->isGranted('ROLE_ADMINISTRATOR')) {
            // Administrators only
        }

        // Get the current user
        $user = $this->security->getUser();
    }
}
```

| Method | Behavior |
|---|---|
| `isGranted($attribute, $subject)` | Returns `true` when granted |
| `denyAccessUnlessGranted($attribute, $subject, $message)` | Throws an `AccessDeniedException` when not granted |
| `getUser()` | Returns the logged-in `\WP_User`, or `null` when nobody is logged in |

The form of `$attribute` decides how it is checked.

| Form | Check | Example |
|---|---|---|
| Name of a capability | `user_can()` | `'edit_posts'`, `'edit_post'` (with a post ID as `$subject`) |
| `ROLE_` + name of a role in uppercase | Whether the user has the role | `'ROLE_ADMINISTRATOR'`, `'ROLE_EDITOR'` |
| `ROLE_SUPER_ADMIN` | `is_super_admin()` | `'ROLE_SUPER_ADMIN'` |
| Only uppercase letters, digits and `_` | [A condition of your own](#deciding-by-a-condition-of-your-own) | `'EDIT_OWN_POST'` |

## Checking in a controller

The base controllers of Routing, Rest and Ajax offer the same checks without receiving `Security`.

| Way | Use |
|---|---|
| `$this->isGranted()`, `$this->denyAccessUnlessGranted()`, `$this->getUser()`, `$this->getUserId()` | Check in the middle of an operation |
| `#[IsGranted('edit_posts')]` | Require a permission for a whole class or method ([Role component](../role/README.md#permission-checks-isgranted)) |
| `#[CurrentUser]` | Receive the logged-in user as an argument |

```php
use WPPack\Component\Security\Attribute\CurrentUser;

#[RestRoute('/me', methods: HttpMethod::GET)]
public function me(#[CurrentUser] \WP_User $user): JsonResponse
{
    return new JsonResponse(['name' => $user->display_name]);
}
```

Handlers of Rest and Ajax support `#[CurrentUser]` as it is. For controllers of Routing, create an `ArgumentResolver` with a `CurrentUserValueResolver` and pass it to `RouteRegistry` as `argumentResolver`.

```php
use WPPack\Component\HttpFoundation\ArgumentResolver;
use WPPack\Component\HttpFoundation\RequestValueResolver;
use WPPack\Component\Security\ValueResolver\CurrentUserValueResolver;

$argumentResolver = new ArgumentResolver([
    new RequestValueResolver($request),
    new CurrentUserValueResolver($security),
]);
```

## Deciding by a condition of your own

A condition such as "only the author may edit the post" is a class, called a voter.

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

Register it in the container, and check it by the name of the attribute.

```php
$builder->register(PostOwnerVoter::class);

// ...

$security->denyAccessUnlessGranted('EDIT_OWN_POST', $post);
```

- Return `ACCESS_ABSTAIN` for attributes the voter does not decide on.
- A single `ACCESS_DENIED` denies access, even if another voter grants it.
- Use only uppercase letters, digits and `_` in the name of the attribute. Any other name is treated as a capability, and denied when the user does not have it.

## Multisite

Capabilities are checked for the current site. To check a permission on another site, use the `BlogSwitcher` of the Site component.

```php
use WPPack\Component\Site\BlogSwitcher;

$blogSwitcher = new BlogSwitcher();

// Permission check on blog 2
$canEdit = $blogSwitcher->runInBlog(2, fn(): bool => $security->isGranted('edit_posts'));
```

`ROLE_SUPER_ADMIN` checks for a network administrator (super admin). On a single site, users with the `delete_users` capability (administrators) qualify.
