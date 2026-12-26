# Theme

[English](../../../components/theme/README.md) | 日本語

テーマ開発のためのパッケージです。PHP のクラスは含まれていません。テーマの初期設定には [Kernel](../kernel/README.md)、テーマのフックには [Hook](../hook/README.md) のアトリビュートを使用します。

## 目的別の案内

| 目的 | ページ |
|---|---|
| テーマの機能とメニューを登録する | このページの[テーマを初期設定する](#テーマを初期設定する) |
| スタイルシートの読み込みや、CSS クラスの追加を行う | このページの[テーマのフックを使用する](#テーマのフックを使用する) |
| アトリビュートを調べる | [Theme Named Hook アトリビュート](../hook/theme.md) |
| テーマのクラスの機能を調べる | [プラグインとテーマの実装](../kernel/plugins-and-themes.md) |

## インストール

アトリビュートは `wppack/hook`、テーマの基底クラスは `wppack/kernel` に含まれています。`wppack/theme` を追加しても自動的にはインストールされないため、合わせて指定します。

```bash
composer require wppack/theme wppack/hook wppack/kernel
```

## テーマを初期設定する

`AbstractTheme` を継承したクラスの `boot()` で、`add_theme_support()` や `register_nav_menus()` を呼び出します。

```php
// MyTheme.php
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\ServiceDiscovery;
use WPPack\Component\Hook\DependencyInjection\HookServiceProvider;
use WPPack\Component\Hook\DependencyInjection\RegisterHookSubscribersPass;
use WPPack\Component\Hook\HookDiscovery;
use WPPack\Component\Kernel\AbstractTheme;

final class MyTheme extends AbstractTheme
{
    public function register(ContainerBuilder $builder): void
    {
        $builder->addServiceProvider(new HookServiceProvider());

        $discovery = new ServiceDiscovery($builder);
        $discovery->discover(__DIR__ . '/src', 'MyTheme\\');
    }

    public function getCompilerPasses(): array
    {
        return [new RegisterHookSubscribersPass()];
    }

    public function boot(Container $container): void
    {
        // HookDiscovery の生成時に、フックが WordPress に追加される
        $container->get(HookDiscovery::class);

        add_theme_support('post-thumbnails');
        add_theme_support('title-tag');
        add_theme_support('html5', [
            'search-form', 'comment-form', 'comment-list', 'gallery', 'caption',
        ]);

        register_nav_menus([
            'primary' => 'Primary Navigation',
            'footer' => 'Footer Navigation',
        ]);
    }
}
```

```php
// functions.php
use WPPack\Component\Kernel\Kernel;

Kernel::registerTheme(new MyTheme(__FILE__));
```

## テーマのフックを使用する

`src/` に配置したクラスに `#[AsHookSubscriber]` を付け、メソッドにフックのアトリビュートを付けます。

```php
namespace MyTheme;

use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\Hook\Attribute\Theme\Action\WpEnqueueScriptsAction;
use WPPack\Component\Hook\Attribute\Theme\Filter\BodyClassFilter;

#[AsHookSubscriber]
final class ThemeAssets
{
    #[WpEnqueueScriptsAction]
    public function enqueueFrontendAssets(): void
    {
        $version = wp_get_theme()->get('Version');
        wp_enqueue_style('my-theme-style', get_stylesheet_uri(), [], $version);
    }

    #[BodyClassFilter]
    public function addCustomBodyClasses(array $classes): array
    {
        $classes[] = 'scheme-' . get_theme_mod('color_scheme', 'light');

        return $classes;
    }
}
```
