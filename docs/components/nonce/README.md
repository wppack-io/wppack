# Nonce Component

English | [日本語](../../ja/components/nonce/README.md)

**Package:** `wppack/nonce`
**Namespace:** `WPPack\Component\Nonce\`
**Category:** Identity & Security

An object-oriented wrapper around the WordPress nonce API (`wp_create_nonce()`, `wp_verify_nonce()` and so on). It provides type-safe nonce operations.

## Installation

```bash
composer require wppack/nonce
```

## Basic concepts

### Before (plain WordPress)

```php
// Creating and verifying nonces is string-based and not type-safe
$nonce = wp_create_nonce('delete-post_' . $post_id);

if (!isset($_REQUEST['_wpnonce']) || !wp_verify_nonce($_REQUEST['_wpnonce'], 'delete-post_' . $post_id)) {
    die('Security check failed');
}

wp_nonce_field('save-settings', 'settings_nonce');

$url = wp_nonce_url(admin_url('admin-post.php?action=delete&id=' . $id), 'delete-item_' . $id);
```

### After (WPPack)

```php
use WPPack\Component\Nonce\NonceManager;

class PostController
{
    public function __construct(
        private readonly NonceManager $nonce,
    ) {}

    public function deletePost(int $postId): void
    {
        // Wraps wp_verify_nonce() (returns a bool)
        if (!$this->nonce->verify((string) ($_REQUEST['_wpnonce'] ?? ''), 'delete-post_' . $postId)) {
            wp_die('Security check failed', 403);
        }

        wp_delete_post($postId);
    }

    public function renderDeleteButton(int $postId): string
    {
        // Wraps wp_nonce_url()
        $url = $this->nonce->url(
            admin_url('admin-post.php?action=delete&id=' . $postId),
            'delete-post_' . $postId,
        );

        return sprintf('<a href="%s">Delete</a>', esc_url($url));
    }
}
```

## NonceManager

A service class that wraps the WordPress nonce functions in a type-safe way.

```php
use WPPack\Component\Nonce\NonceManager;

class MyService
{
    public function __construct(
        private readonly NonceManager $nonce,
    ) {}

    public function example(): void
    {
        // Wraps wp_create_nonce()
        $token = $this->nonce->create('my-action');

        // Wraps wp_verify_nonce()
        $valid = $this->nonce->verify($token, 'my-action');

        // Wraps wp_nonce_field() (returns an HTML string)
        $field = $this->nonce->field('my-action');
        $field = $this->nonce->field('my-action', 'my_nonce_name');

        // Wraps wp_nonce_url()
        $url = $this->nonce->url('https://example.com/action', 'my-action');

        // Wraps wp_nonce_tick()
        $tick = $this->nonce->tick();
    }
}
```

### NonceManager methods

| Method | WordPress API | Description |
|---------|--------------|------|
| `create(string $action): string` | `wp_create_nonce()` | Creates a nonce token |
| `verify(string $nonce, string $action): bool` | `wp_verify_nonce()` | Verifies a nonce |
| `field(string $action, string $name = '_wpnonce'): string` | `wp_nonce_field()` | Creates a hidden input |
| `url(string $url, string $action): string` | `wp_nonce_url()` | Creates a URL with a nonce |
| `tick(): int` | `wp_nonce_tick()` | Returns the time-dependent value used to create nonces |

Like `wp_nonce_field()`, `field()` also includes the hidden input for the referer (`_wp_http_referer`). The parameter name used by `url()` is always `_wpnonce`, and, as with `wp_nonce_url()`, the return value is already escaped for HTML. For a URL used outside HTML, such as a redirect target, add the value of `create()` with `add_query_arg()`.

## Quick start

### Secure form

```php
use WPPack\Component\Nonce\NonceManager;

class ContactForm
{
    public function __construct(
        private readonly NonceManager $nonce,
    ) {}

    public function render(): void
    {
        ?>
        <form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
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

### Form submission handler

```php
use WPPack\Component\Hook\Attribute\Action;
use WPPack\Component\Nonce\NonceManager;

class ContactFormHandler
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

### Admin action URLs

```php
use WPPack\Component\Hook\Attribute\Action;
use WPPack\Component\Nonce\NonceManager;

class PostActions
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

## Named Hook attributes

→ See the [Hook component documentation](../hook/nonce.md).

## Quick reference

### NonceManager

```php
$nonce->create('action');                     // Create a nonce
$nonce->verify($token, 'action');             // Verify a nonce
$nonce->field('action');                      // Return the HTML of the hidden input
$nonce->field('action', 'custom_name');       // Hidden input with a custom name
$nonce->url($url, 'action');                  // URL with a nonce
$nonce->tick();                               // Get the nonce tick value
```

## When to use

**Good fit:**
- CSRF protection for form submissions
- Admin action URLs
- Protecting bulk actions

**Consider an alternative for:**
- Ajax handlers (use `#[Ajax(checkReferer: 'action-name')]` of the [Ajax component](../ajax/README.md))
- REST API endpoints (use the authentication features of the REST component)
- Long-term authentication (use sessions / cookies)

## Dependencies

### Required
None — it uses the WordPress nonce functions as they are

### Recommended
- **Hook component** — attribute-based hook registration
