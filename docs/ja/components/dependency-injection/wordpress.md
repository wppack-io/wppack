# WordPress での使用

[English](../../../components/dependency-injection/wordpress.md) | 日本語

[Kernel](../kernel/README.md) が、WordPress 全体で 1 つのコンテナを作成します。プラグインとテーマは Kernel に登録し、同じコンテナにサービスを追加します。

## コンテナのライフサイクル

| フェーズ | オブジェクト | 操作 | タイミング |
|---|---|---|---|
| 登録 | `ContainerBuilder` | `register()`、`loadConfig()`、`addCompilerPass()` | `init`（優先度 0） |
| コンパイル | `ContainerBuilder` → `Container` | `compile()` | `init`（優先度 0） |
| 実行 | `Container`（読み取り専用） | `get()`、`has()` | コンパイル以降 |

プラグインとテーマは、`init` より前に Kernel に登録してください。WordPress の読み込みとの関係は、[Kernel のリファレンス](../kernel/reference.md)を参照してください。

## プラグインとテーマで使用する

`AbstractPlugin` を継承したクラスの `register()` で、サービスを登録します。テーマでは `AbstractTheme` を使用します。

```php
// MyPlugin.php
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\Kernel\AbstractPlugin;

final class MyPlugin extends AbstractPlugin
{
    public function register(ContainerBuilder $builder): void
    {
        $builder->loadConfig(__DIR__ . '/config/services.php');
    }

    public function getCompilerPasses(): array
    {
        return [new RegisterNotificationChannelsPass()];
    }

    public function boot(Container $container): void
    {
        // コンパイル後の初期化処理
    }
}
```

```php
// config/services.php
use WPPack\Component\DependencyInjection\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $services): void {
    $services->defaults()->autowire()->public();
    $services->load('MyPlugin\\', dirname(__DIR__) . '/src/');

    $services->param('plugin.dir', dirname(__DIR__));
    $services->param('plugin.url', plugin_dir_url(dirname(__DIR__) . '/my-plugin.php'));
};
```

プラグインとテーマを Kernel に登録する手順は、[Kernel](../kernel/README.md) を参照してください。

## WordPress のオブジェクトを注入する

`WordPressServiceProvider` は、WordPress のグローバル変数をサービスとして登録します。`global $wpdb` を使用せずに注入でき、テストではモックに置き換えられます。

```php
use WPPack\Component\DependencyInjection\WordPress\WordPressServiceProvider;

$builder->addServiceProvider(new WordPressServiceProvider());
```

```php
final class UserRepository
{
    public function __construct(
        private readonly \wpdb $wpdb,
    ) {}

    public function find(int $id): ?object
    {
        return $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->wpdb->users} WHERE ID = %d",
            $id,
        ));
    }
}
```

| サービス ID | クラス | 型による注入 |
|---|---|---|
| `wpdb` | `wpdb` | 可 |
| `wp_filesystem` | `WP_Filesystem_Base` | 可 |
| `wp` | `WP` | 可 |
| `wp_rewrite` | `WP_Rewrite` | 可 |
| `wp_the_query` | `WP_Query` | 不可（ID で指定） |
| `wp_query` | `WP_Query` | 不可（ID で指定） |
| `wp_roles` | `WP_Roles` | 可 |
| `wp_locale` | `WP_Locale` | 可 |
| `wp_locale_switcher` | `WP_Locale_Switcher` | 可 |
| `wp_object_cache` | `WP_Object_Cache` | 可 |
| `wp_embed` | `WP_Embed` | 可 |
| `wp_widget_factory` | `WP_Widget_Factory` | 可 |
| `wp_textdomain_registry` | `WP_Textdomain_Registry` | 可 |
| `wp_scripts` | `WP_Scripts` | 可 |
| `wp_styles` | `WP_Styles` | 可 |
| `wp_admin_bar` | `WP_Admin_Bar` | 可 |
| `wp_customize` | `WP_Customize_Manager` | 可 |

ID で指定するサービスは、`new Reference('wp_query')` または `#[Autowire(service: 'wp_query')]` で注入します。

サービスの取得時に、対応するグローバル変数が初期化されていない場合は、`RuntimeException` がスローされます。`wp_filesystem` は、`WP_Filesystem()` を実行してから取得してください。

### 独自のファクトリで登録する

一覧にないオブジェクトは、[ファクトリ](service-creation.md#ファクトリで生成する)で登録します。

```php
final class WordPressFactory
{
    public static function getCurrentUser(): \WP_User
    {
        return wp_get_current_user();
    }
}

$builder->register(\WP_User::class)
    ->setFactory([WordPressFactory::class, 'getCurrentUser']);
```
