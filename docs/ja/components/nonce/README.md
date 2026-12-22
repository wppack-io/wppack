# Nonce コンポーネント

[English](../../../components/nonce/README.md) | 日本語

**パッケージ:** `wppack/nonce`
**名前空間:** `WPPack\Component\Nonce\`
**Category:** Identity & Security

WordPress の Nonce API（`wp_create_nonce()` / `wp_verify_nonce()` 等）をオブジェクト指向でラップするコンポーネントです。型安全な Nonce 操作を提供します。

## インストール

```bash
composer require wppack/nonce
```

## 基本コンセプト

### Before（従来の WordPress）

```php
// nonce の作成と検証が文字列ベースで型安全でない
$nonce = wp_create_nonce('delete-post_' . $post_id);

if (!isset($_REQUEST['_wpnonce']) || !wp_verify_nonce($_REQUEST['_wpnonce'], 'delete-post_' . $post_id)) {
    die('Security check failed');
}

wp_nonce_field('save-settings', 'settings_nonce');

$url = wp_nonce_url(admin_url('admin-post.php?action=delete&id=' . $id), 'delete-item_' . $id);
```

### After（WPPack）

```php
use WPPack\Component\Nonce\NonceManager;

class PostController
{
    public function __construct(
        private readonly NonceManager $nonce,
    ) {}

    public function deletePost(int $postId): void
    {
        // wp_verify_nonce() のラッパー（bool を返す）
        if (!$this->nonce->verify((string) ($_REQUEST['_wpnonce'] ?? ''), 'delete-post_' . $postId)) {
            wp_die('Security check failed', 403);
        }

        wp_delete_post($postId);
    }

    public function renderDeleteButton(int $postId): string
    {
        // wp_nonce_url() のラッパー
        $url = $this->nonce->url(
            admin_url('admin-post.php?action=delete&id=' . $postId),
            'delete-post_' . $postId,
        );

        return sprintf('<a href="%s">Delete</a>', esc_url($url));
    }
}
```

## NonceManager

WordPress の Nonce 関数を型安全にラップするサービスクラスです。

```php
use WPPack\Component\Nonce\NonceManager;

class MyService
{
    public function __construct(
        private readonly NonceManager $nonce,
    ) {}

    public function example(): void
    {
        // wp_create_nonce() のラッパー
        $token = $this->nonce->create('my-action');

        // wp_verify_nonce() のラッパー
        $valid = $this->nonce->verify($token, 'my-action');

        // wp_nonce_field() のラッパー（HTML 文字列を返す）
        $field = $this->nonce->field('my-action');
        $field = $this->nonce->field('my-action', 'my_nonce_name');

        // wp_nonce_url() のラッパー
        $url = $this->nonce->url('https://example.com/action', 'my-action');

        // wp_nonce_tick() のラッパー
        $tick = $this->nonce->tick();
    }
}
```

### NonceManager メソッド一覧

| メソッド | WordPress API | 説明 |
|---------|--------------|------|
| `create(string $action): string` | `wp_create_nonce()` | nonce トークンを生成 |
| `verify(string $nonce, string $action): bool` | `wp_verify_nonce()` | nonce を検証 |
| `field(string $action, string $name = '_wpnonce'): string` | `wp_nonce_field()` | hidden input を生成 |
| `url(string $url, string $action): string` | `wp_nonce_url()` | nonce 付き URL を生成 |
| `tick(): int` | `wp_nonce_tick()` | nonce 生成用の時間依存値を取得 |

`field()` は `wp_nonce_field()` と同じく、リファラーの hidden input（`_wp_http_referer`）も含みます。`url()` のパラメータ名は `_wpnonce` 固定で、戻り値は `wp_nonce_url()` と同じく HTML エスケープ済みです。リダイレクト先など HTML 以外で使う URL には、`create()` の値を `add_query_arg()` で付けてください。

## クイックスタート

### セキュアフォーム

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

### フォーム送信ハンドラー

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

### 管理アクション URL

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

## Named Hook アトリビュート

→ [Hook コンポーネントのドキュメント](../hook/nonce.md) を参照してください。

## クイックリファレンス

### NonceManager

```php
$nonce->create('action');                     // nonce を作成
$nonce->verify($token, 'action');             // nonce を検証
$nonce->field('action');                      // hidden input の HTML を返す
$nonce->field('action', 'custom_name');       // カスタム名で hidden input
$nonce->url($url, 'action');                  // nonce 付き URL
$nonce->tick();                               // nonce tick 値を取得
```

## 利用シーン

**最適なケース:**
- フォーム送信の CSRF 保護
- 管理アクション URL の生成
- 一括操作のセキュリティ

**代替を検討すべきケース:**
- Ajax ハンドラー（[Ajax コンポーネント](../ajax/README.md)の `#[Ajax(checkReferer: 'アクション名')]` を使用）
- REST API エンドポイント（REST コンポーネントの認証機能を使用）
- 長期的な認証（セッション / Cookie を使用）

## 依存関係

### 必須
なし — WordPress の nonce 関数をそのまま利用

### 推奨
- **Hook コンポーネント** — Attribute ベースのフック登録
