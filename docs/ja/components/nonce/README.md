# Nonce

[English](../../../components/nonce/README.md) | 日本語

WordPress の nonce を生成、検証するコンポーネントです。`wp_create_nonce()` や `wp_verify_nonce()` などの関数を、DI で注入できる `NonceManager` クラスとして提供します。

## 目的別の案内

| 目的 | ページ |
|---|---|
| フォームの送信を CSRF から保護する | このページの[フォームを保護する](#フォームを保護する) |
| 管理画面の操作の URL に nonce を付ける | このページの[URL に nonce を付ける](#url-に-nonce-を付ける) |
| メソッドを調べる | このページの[NonceManager のメソッド](#noncemanager-のメソッド) |
| Ajax ハンドラーで nonce を検証する | [Ajax](../ajax/README.md)（`#[Ajax]` の `checkReferer`） |
| nonce の有効期間を変更する | [Nonce Named Hook アトリビュート](../hook/nonce.md) |

## インストール

```bash
composer require wppack/nonce
```

## フォームを保護する

お問い合わせフォームに nonce を追加し、送信時に検証する例です。

### 1. フォームに nonce を追加する

```php
use WPPack\Component\Nonce\NonceManager;

final class ContactForm
{
    public function __construct(
        private readonly NonceManager $nonce,
    ) {}

    public function render(): void
    {
        ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="submit_contact">
            <?php echo $this->nonce->field('contact-form-submit'); ?>

            <input type="text" name="name" required>
            <input type="email" name="email" required>
            <textarea name="message" required></textarea>

            <button type="submit">Send Message</button>
        </form>
        <?php
    }
}
```

### 2. 送信時に検証する

`admin_post_*` フックへの登録には、[Hook](../hook/README.md)（`wppack/hook`）のアトリビュートを使用しています。

```php
use WPPack\Component\Hook\Attribute\Action;
use WPPack\Component\Nonce\NonceManager;

final class ContactFormHandler
{
    public function __construct(
        private readonly NonceManager $nonce,
    ) {}

    #[Action('admin_post_submit_contact')]
    #[Action('admin_post_nopriv_submit_contact')]
    public function handleSubmit(): void
    {
        if (!$this->nonce->verify((string) ($_POST['_wpnonce'] ?? ''), 'contact-form-submit')) {
            wp_die('Security check failed', 403);
        }

        $name = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
        $email = sanitize_email(wp_unslash($_POST['email'] ?? ''));
        $message = sanitize_textarea_field(wp_unslash($_POST['message'] ?? ''));

        wp_mail(
            get_option('admin_email'),
            'Contact Form',
            sprintf("Name: %s\nEmail: %s\nMessage: %s", $name, $email, $message),
        );

        wp_safe_redirect(add_query_arg('success', '1', wp_get_referer() ?: home_url()));
        exit;
    }
}
```

## URL に nonce を付ける

```php
use WPPack\Component\Hook\Attribute\Action;
use WPPack\Component\Nonce\NonceManager;

final class PostActions
{
    public function __construct(
        private readonly NonceManager $nonce,
    ) {}

    public function getDeleteLink(int $postId): string
    {
        $url = admin_url('admin-post.php?action=delete_post&post_id=' . $postId);

        return $this->nonce->url($url, 'delete-post_' . $postId);
    }

    #[Action('admin_post_delete_post')]
    public function handleDelete(): void
    {
        $postId = (int) ($_GET['post_id'] ?? 0);

        if (!$this->nonce->verify((string) ($_GET['_wpnonce'] ?? ''), 'delete-post_' . $postId)) {
            wp_die('Security check failed', 403);
        }

        if (!current_user_can('delete_post', $postId)) {
            wp_die('Permission denied');
        }

        wp_delete_post($postId, true);
        wp_safe_redirect(admin_url('edit.php?deleted=1'));
        exit;
    }
}
```

## NonceManager のメソッド

| メソッド | WordPress 関数 | 説明 |
|---|---|---|
| `create(string $action): string` | `wp_create_nonce()` | nonce を生成する |
| `verify(string $nonce, string $action): bool` | `wp_verify_nonce()` | nonce を検証する |
| `field(string $action, string $name = '_wpnonce'): string` | `wp_nonce_field()` | nonce の hidden フィールドの HTML を返す |
| `url(string $url, string $action): string` | `wp_nonce_url()` | nonce 付きの URL を返す |
| `tick(): int` | `wp_nonce_tick()` | nonce の生成に使用される、時間に依存する値を返す |

- `field()` の戻り値には、`wp_nonce_field()` と同じく、リファラーの hidden フィールド（`_wp_http_referer`）も含まれます。
- `url()` のパラメータ名は `_wpnonce` 固定です。戻り値は、`wp_nonce_url()` と同じく HTML エスケープ済みです。リダイレクト先など、HTML 以外で使用する URL には、`create()` の値を `add_query_arg()` で追加してください。
