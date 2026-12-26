# NavigationMenu

[English](../../../components/navigation-menu/README.md) | 日本語

ナビゲーションメニューの位置をまとめて登録、管理するコンポーネントです。WordPress の `register_nav_menus()` と `unregister_nav_menu()` をラップします。メニューの出力には、WordPress の `wp_nav_menu()` をそのまま使用します。

## 目的別の案内

| 目的 | ページ |
|---|---|
| メニューの位置をクラスで定義し、登録する | このページの[最初のメニューの位置を登録する](#最初のメニューの位置を登録する) |
| クラスを定義せずに登録する | このページの[直接登録する](#直接登録する) |
| メソッドを調べる | このページの[MenuRegistry のメソッド](#menuregistry-のメソッド) |
| メニューの HTML や項目を変更する | [NavigationMenu Named Hook アトリビュート](../hook/navigation-menu.md) |

## インストール

```bash
composer require wppack/navigation-menu
```

## 最初のメニューの位置を登録する

### 1. メニューの位置を定義する

`MenuLocationProviderInterface` を実装し、位置の識別子と説明を返します。

```php
use WPPack\Component\NavigationMenu\MenuLocationProviderInterface;

final class ThemeMenuProvider implements MenuLocationProviderInterface
{
    public function getMenuLocations(): array
    {
        return [
            'primary' => __('Primary Menu', 'my-theme'),
            'footer' => __('Footer Menu', 'my-theme'),
            'mobile' => __('Mobile Navigation', 'my-theme'),
        ];
    }
}
```

### 2. 登録する

`addProvider()` でプロバイダーを追加し、`after_setup_theme` フックで `register()` を呼び出します。DI コンテナによるプロバイダーの自動収集は行われません。

```php
// functions.php
use WPPack\Component\NavigationMenu\MenuRegistry;

$registry = new MenuRegistry();
$registry->addProvider(new ThemeMenuProvider());

add_action('after_setup_theme', $registry->register(...));
```

### 3. テンプレートで出力する

```php
wp_nav_menu([
    'theme_location' => 'primary',
    'container' => 'nav',
    'container_class' => 'primary-navigation',
    'menu_class' => 'menu',
    'fallback_cb' => false,
    'depth' => 2,
]);
```

## 直接登録する

プロバイダーを定義せずに、`registerLocations()` で登録することもできます。

```php
// functions.php
use WPPack\Component\NavigationMenu\MenuRegistry;

add_action('after_setup_theme', static function (): void {
    $registry = new MenuRegistry();
    $registry->registerLocations([
        'primary' => __('Primary Navigation', 'my-theme'),
        'footer' => __('Footer Menu', 'my-theme'),
        'mobile' => __('Mobile Navigation', 'my-theme'),
    ]);
});
```

## MenuRegistry のメソッド

| メソッド | 戻り値 | 説明 |
|---|---|---|
| `addProvider(MenuLocationProviderInterface $provider)` | `void` | プロバイダーを追加する |
| `register()` | `void` | プロバイダーのメニューの位置をまとめて登録する |
| `registerLocation(string $location, string $description)` | `void` | メニューの位置を 1 つ登録する |
| `registerLocations(array $locations)` | `void` | 複数のメニューの位置を登録する |
| `unregisterLocation(string $location)` | `void` | メニューの位置の登録を解除する |
| `hasLocation(string $location)` | `bool` | メニューの位置が登録されているかどうか |
| `all()` | `array<string, string>` | 識別子をキー、説明を値とする配列を返す |

`hasLocation()` と `all()` の対象は、この `MenuRegistry` で登録したメニューの位置だけです。プロバイダーのメニューの位置は、`register()` を呼び出した後に含まれます。
