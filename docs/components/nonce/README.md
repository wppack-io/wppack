# Nonce

English | [日本語](../../ja/components/nonce/README.md)

Creates and verifies WordPress nonces. It provides functions such as `wp_create_nonce()` and `wp_verify_nonce()` as a `NonceManager` class that can be injected.

## Where to start

| Goal | Page |
|---|---|
| Protect a form submission against CSRF | [Protecting a form](#protecting-a-form) on this page |
| Add a nonce to the URL of an admin action | [Adding a nonce to a URL](#adding-a-nonce-to-a-url) on this page |
| Look up the methods | [NonceManager methods](#noncemanager-methods) on this page |
| Verify a nonce in an Ajax handler | [Ajax](../ajax/README.md) (`checkReferer` of `#[Ajax]`) |
| Change the lifetime of nonces | [Nonce named hook attributes](../hook/nonce.md) |

## Installation

```bash
composer require wppack/nonce
```

## Protecting a form

This example adds a nonce to a contact form and verifies it on submission.

### 1. Add a nonce to the form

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

### 2. Verify it on submission

The attributes of [Hook](../hook/README.md) (`wppack/hook`) register the method on the `admin_post_*` hooks.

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

## Adding a nonce to a URL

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

## NonceManager methods

| Method | WordPress function | Description |
|---|---|---|
| `create(string $action): string` | `wp_create_nonce()` | Create a nonce |
| `verify(string $nonce, string $action): bool` | `wp_verify_nonce()` | Verify a nonce |
| `field(string $action, string $name = '_wpnonce'): string` | `wp_nonce_field()` | Get the HTML of the hidden nonce field |
| `url(string $url, string $action): string` | `wp_nonce_url()` | Get a URL with a nonce |
| `tick(): int` | `wp_nonce_tick()` | Get the time-dependent value used to create nonces |

- Like `wp_nonce_field()`, the return value of `field()` also contains the hidden referer field (`_wp_http_referer`).
- The parameter name of `url()` is always `_wpnonce`. Like `wp_nonce_url()`, the return value is HTML-escaped. For a URL used outside HTML, such as a redirect target, add the value of `create()` with `add_query_arg()`.
