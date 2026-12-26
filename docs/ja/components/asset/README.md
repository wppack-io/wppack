# Asset

[English](../../../components/asset/README.md) | 日本語

スクリプトとスタイルシートを読み込むコンポーネントです。`wp_enqueue_script()`、`wp_enqueue_style()` などの関数をクラスのメソッドとして提供するため、DI コンテナから注入できます。

## 目的別の案内

| 目的 | ページ |
|---|---|
| スクリプトとスタイルシートを読み込む | このページの[アセットを読み込む](#アセットを読み込む) |
| スクリプトにデータを渡す、インラインのコードを追加する | このページの[データとインラインのコードを追加する](#データとインラインのコードを追加する) |
| メソッドを調べる | このページの[リファレンス](#リファレンス) |
| `<script>` タグなど、テーマの出力を変更する | [Theme Named Hook アトリビュート](../hook/theme.md) |

## インストール

```bash
composer require wppack/asset
```

## アセットを読み込む

フロントエンドでは `wp_enqueue_scripts`、管理画面では `admin_enqueue_scripts` フックで読み込みます。次の例では、[Hook](../hook/README.md)（`wppack/hook`）のアトリビュートでフックを指定しています。

```php
use WPPack\Component\Asset\AssetManager;
use WPPack\Component\Hook\Attribute\Admin\Action\AdminEnqueueScriptsAction;
use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\Hook\Attribute\Theme\Action\WpEnqueueScriptsAction;

#[AsHookSubscriber]
final class AssetSubscriber
{
    public function __construct(
        private readonly AssetManager $asset,
    ) {}

    #[WpEnqueueScriptsAction]
    public function enqueueFrontendAssets(): void
    {
        $this->asset->enqueueStyle('my-theme', get_stylesheet_uri());
    }

    #[AdminEnqueueScriptsAction]
    public function enqueueAdminAssets(): void
    {
        $this->asset->enqueueScript(
            'my-admin',
            plugins_url('js/admin.js', MY_PLUGIN_FILE),
            ['jquery'],
            '1.0.0',
            true,
        );
    }
}
```

## データとインラインのコードを追加する

登録または読み込み済みのアセットの名前（ハンドル）を指定します。

```php
// スクリプトに、JavaScript の変数 myData としてデータを渡す
$asset->localizeScript('my-script', 'myData', ['ajaxUrl' => admin_url('admin-ajax.php')]);

// スクリプトの前にコードを追加する（省略時は後）
$asset->addInlineScript('my-script', 'var config = {};', 'before');

// スタイルシートの後に CSS を追加する
$asset->addInlineStyle('my-style', '.custom { color: red; }');
```

## 読み込みの状態を確認する

```php
if ($asset->scriptIs('jquery', 'enqueued')) {
    // ...
}

if ($asset->styleIs('my-style', 'registered')) {
    // ...
}
```

## リファレンス

`AssetManager` のメソッドです。引数の意味は、対応する WordPress 関数と同じです。

### スクリプト

| メソッド | WordPress 関数 | 説明 |
|---|---|---|
| `registerScript($handle, $src, $deps = [], $ver = false, $args = []): bool` | `wp_register_script()` | 登録する |
| `enqueueScript($handle, $src = '', $deps = [], $ver = false, $args = []): void` | `wp_enqueue_script()` | 読み込む |
| `dequeueScript($handle): void` | `wp_dequeue_script()` | 読み込みを取り消す |
| `deregisterScript($handle): void` | `wp_deregister_script()` | 登録を解除する |
| `scriptIs($handle, $status = 'enqueued'): bool` | `wp_script_is()` | 状態を確認する |
| `addInlineScript($handle, $data, $position = 'after'): bool` | `wp_add_inline_script()` | インラインのコードを追加する |
| `localizeScript($handle, $objectName, $l10n): bool` | `wp_localize_script()` | データを渡す |

### スタイルシート

| メソッド | WordPress 関数 | 説明 |
|---|---|---|
| `registerStyle($handle, $src, $deps = [], $ver = false, $media = 'all'): bool` | `wp_register_style()` | 登録する |
| `enqueueStyle($handle, $src = '', $deps = [], $ver = false, $media = 'all'): void` | `wp_enqueue_style()` | 読み込む |
| `dequeueStyle($handle): void` | `wp_dequeue_style()` | 読み込みを取り消す |
| `deregisterStyle($handle): void` | `wp_deregister_style()` | 登録を解除する |
| `styleIs($handle, $status = 'enqueued'): bool` | `wp_style_is()` | 状態を確認する |
| `addInlineStyle($handle, $data): bool` | `wp_add_inline_style()` | インラインの CSS を追加する |
