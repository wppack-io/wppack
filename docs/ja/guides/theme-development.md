# テーマ開発

[English](../../guides/theme-development.md) | 日本語

WPPack を使用して WordPress テーマを開発する手順です。このページでは、クラシックテーマとブロックテーマに共通する構成を説明します。

## 目的別の案内

| 目的 | ページ |
|---|---|
| クラシックテーマとブロックテーマから選択する | このページの[テーマの種類の選択](#テーマの種類の選択) |
| テーマを Kernel に登録する | このページの[テーマを登録する](#テーマを登録する) |
| テーマの切り替え時の処理を実装する | このページの[テーマの切り替え時の処理](#テーマの切り替え時の処理) |
| PHP のテンプレート、カスタマイザー、ウィジェットエリアを使用する | [クラシックテーマ](theme-development/classic-themes.md) |
| `theme.json`、HTML テンプレート、ブロックパターンを使用する | [ブロックテーマ](theme-development/block-themes.md) |

## テーマの種類の選択

| 項目 | クラシックテーマ | ブロックテーマ |
|---|---|---|
| テンプレート | PHP（`single.php` など） | HTML（`templates/single.html` など） |
| テンプレートパーツ | `get_header()` / `get_footer()` | `parts/header.html` / `parts/footer.html` |
| スタイルの設定 | カスタマイザーと CSS | `theme.json` とサイトエディター |
| カラーパレット | `add_theme_support('editor-color-palette', ...)` | `theme.json` の `settings.color.palette` |
| レイアウト | PHP と CSS | `theme.json` の `settings.layout` |
| ウィジェット | `register_sidebar()` とウィジェット画面 | ブロックとテンプレートパーツ |
| メニュー | `register_nav_menus()` とメニュー画面 | ナビゲーションブロック |
| 適した用途 | テンプレートを PHP で細かく制御する、カスタマイザーやウィジェットを使用する、既存のクラシックテーマから移行する | サイトエディターで編集する、デザインの設定を `theme.json` で一元管理する、ブロックパターンでレイアウトを提供する |

テーマのクラス、サービスの登録、フックの登録の方法は、どちらの種類でも同じです。

## テーマを登録する

```bash
composer require wppack/kernel wppack/hook
```

### 1. functions.php で登録する

```php
<?php

declare(strict_types=1);

require_once __DIR__ . '/vendor/autoload.php';

use MyTheme\MyTheme;
use WPPack\Component\Kernel\Kernel;

Kernel::registerTheme(new MyTheme(__FILE__));
```

Kernel は、`init` フック（優先度 0）でテーマをブートします。プラグインは常にテーマより先に登録、ブートされるため、テーマはプラグインが登録したサービスを上書き、拡張できます。

### 2. テーマのクラスを定義する

`src/MyTheme.php`:

```php
<?php

declare(strict_types=1);

namespace MyTheme;

use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\Hook\DependencyInjection\HookServiceProvider;
use WPPack\Component\Hook\DependencyInjection\RegisterHookSubscribersPass;
use WPPack\Component\Hook\HookDiscovery;
use WPPack\Component\Kernel\AbstractTheme;

final class MyTheme extends AbstractTheme
{
    public function register(ContainerBuilder $builder): void
    {
        $builder->addServiceProvider(new HookServiceProvider());
        $builder->loadConfig(__DIR__ . '/../config/services.php');
    }

    public function getCompilerPasses(): array
    {
        return [new RegisterHookSubscribersPass()];
    }

    public function boot(Container $container): void
    {
        // #[AsHookSubscriber] を付けたクラスのフックを登録する
        $container->get(HookDiscovery::class);

        // add_theme_support() など、テーマの設定をここに記述する
    }
}
```

`register()`、`getCompilerPasses()`、`boot()` の役割は、[プラグイン](plugin-development.md#3-プラグインのクラスを定義する)と同じです。`boot()` に記述する設定は、[クラシックテーマ](theme-development/classic-themes.md#テーマの機能を設定する)と[ブロックテーマ](theme-development/block-themes.md#テーマの機能を設定する)で異なります。

### 3. サービスを登録する

`config/services.php`:

```php
<?php

declare(strict_types=1);

use WPPack\Component\DependencyInjection\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $services): void {
    $services->defaults()
        ->autowire()
        ->public();

    // テーマのクラスは、コンストラクタの引数を解決できないため除外する
    $services->load('MyTheme\\', __DIR__ . '/../src/')
        ->exclude('MyTheme.php');
};
```

設定値の取得方法は、[設定値の取得元](plugin-development.md#設定値の取得元)を参照してください。

## フックを処理する

このガイドの例では、[Hook](../components/hook/README.md) コンポーネントの[テーマのアトリビュート](../components/hook/theme.md)を使用します。

新しいテーマでは、`#[AsEventListener(event: 'wp_enqueue_scripts')]` のように、EventDispatcher でフックを処理する方法を推奨します。その場合は、プラグインと同じように `EventDispatcherServiceProvider` と `RegisterEventListenersPass` を追加し、`boot()` で `EventDispatcher` を取得します。詳細は[イベントとフックの登録](plugin-development.md#イベントとフックの登録)を参照してください。

`boot()` は `init` で実行されます。それより前に発火する `after_setup_theme` フック（`#[AfterSetupThemeAction]`）は、サブスクライバーで登録しても実行されません。

## テーマの切り替え時の処理

テーマのクラスには、プラグインの `onActivate()` と `onDeactivate()` に相当するメソッドがありません。切り替え時の処理は、`after_switch_theme` フックと `switch_theme` フックに登録します。

```php
use WPPack\Component\Hook\Attribute\Action;
use WPPack\Component\Hook\Attribute\AsHookSubscriber;

#[AsHookSubscriber]
final class ThemeSwitch
{
    #[Action('after_switch_theme')]
    public function onActivate(): void
    {
        // このテーマに切り替えた後の処理
    }

    #[Action('switch_theme')]
    public function onDeactivate(): void
    {
        // ほかのテーマに切り替えるときの処理
    }
}
```
