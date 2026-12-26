# プラグイン開発

[English](../../guides/plugin-development.md) | 日本語

WPPack を使用して WordPress プラグインを開発する手順です。投稿の公開をメールで通知するプラグインを例に、プラグイン全体の構成を説明します。各機能の詳細は、コンポーネントのページを参照してください。

## 目的別の案内

| 目的 | ページ |
|---|---|
| プラグインを最初から作成する | このページの[通知プラグインを作成する](#通知プラグインを作成する) |
| 機能ごとのクラスの配置を確認する | このページの[ディレクトリ構成](#ディレクトリ構成) |
| 設定値の取得元を選択する | このページの[設定値の取得元](#設定値の取得元) |
| WordPress のフックを処理する | このページの[イベントとフックの登録](#イベントとフックの登録) |
| テーブルの作成など、有効化時の処理を実装する | このページの[有効化と無効化の処理](#有効化と無効化の処理) |
| 脆弱性を防ぐ | [プラグインのセキュリティ](security.md) |

## 使用するコンポーネント

| コンポーネント | 役割 |
|---|---|
| [Kernel](../components/kernel/README.md) | プラグインの登録とブート |
| [DependencyInjection](../components/dependency-injection/README.md) | サービスの登録と依存関係の解決 |
| [EventDispatcher](../components/event-dispatcher/README.md) | イベントと WordPress のフックの処理 |

必要に応じて、次のコンポーネントを追加します。

| コンポーネント | 用途 |
|---|---|
| [Admin](../components/admin/README.md) | 管理画面のページ |
| [Setting](../components/setting/README.md) | 設定ページ |
| [Rest](../components/rest/README.md) | REST API のエンドポイント |
| [Console](../components/console/README.md) | WP-CLI のコマンド |
| [Plugin](../components/plugin/README.md) | プラグイン管理に関連するフック |
| [Hook](../components/hook/README.md) | アトリビュートによるフックの登録 |

## 通知プラグインを作成する

設定ページで指定したメールアドレスに、投稿の公開を通知するプラグインです。

```
my-notification-plugin/
├── my-notification-plugin.php          # メインファイル
├── composer.json
├── config/
│   └── services.php                    # サービスの設定
└── src/
    ├── MyNotificationPlugin.php        # プラグインのクラス
    ├── Config/
    │   └── NotificationConfig.php
    ├── Event/
    │   └── PostPublishedEvent.php
    ├── EventListener/
    │   ├── SendPublishNotification.php
    │   └── SettingsPageListener.php
    └── Service/
        └── NotificationSender.php
```

### 1. パッケージを定義する

`composer.json`:

```json
{
    "name": "my-vendor/my-notification-plugin",
    "type": "wordpress-plugin",
    "require": {
        "php": "^8.2",
        "wppack/kernel": "^1.0",
        "wppack/event-dispatcher": "^1.0"
    },
    "autoload": {
        "psr-4": {
            "MyNotificationPlugin\\": "src/"
        }
    }
}
```

### 2. メインファイルで登録する

メインファイルでは、オートローダーの読み込みと Kernel への登録だけを行います。

`my-notification-plugin.php`:

```php
<?php
/**
 * Plugin Name: My Notification Plugin
 * Description: Custom notification system powered by WPPack.
 * Version: 1.0.0
 * Requires PHP: 8.2
 * Requires at least: 7.2
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/vendor/autoload.php';

use MyNotificationPlugin\MyNotificationPlugin;
use WPPack\Component\Kernel\Kernel;

Kernel::registerPlugin(new MyNotificationPlugin(__FILE__));
```

Kernel は、`init` フック（優先度 0）でプラグインをブートします。

### 3. プラグインのクラスを定義する

`src/MyNotificationPlugin.php`:

```php
<?php

declare(strict_types=1);

namespace MyNotificationPlugin;

use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\EventDispatcher\DependencyInjection\EventDispatcherServiceProvider;
use WPPack\Component\EventDispatcher\DependencyInjection\RegisterEventListenersPass;
use WPPack\Component\EventDispatcher\EventDispatcher;
use WPPack\Component\Kernel\AbstractPlugin;

final class MyNotificationPlugin extends AbstractPlugin
{
    public function register(ContainerBuilder $builder): void
    {
        $builder->addServiceProvider(new EventDispatcherServiceProvider());
        $builder->loadConfig(__DIR__ . '/../config/services.php');
    }

    public function getCompilerPasses(): array
    {
        return [new RegisterEventListenersPass()];
    }

    public function boot(Container $container): void
    {
        // EventDispatcher の生成時に、リスナーが WordPress のフックに登録される
        $container->get(EventDispatcher::class);
    }

    public function onActivate(): void
    {
        add_option('my_notification_settings', [
            'email' => get_option('admin_email'),
            'enabled' => true,
        ]);
    }
}
```

| メソッド | 役割 |
|---|---|
| `register()` | サービスとパラメータをコンテナに登録する |
| `getCompilerPasses()` | コンテナのコンパイル時に実行する処理を返す。この例では、リスナーを検出して登録する |
| `boot()` | コンテナのコンパイル後に初期化する |
| `onActivate()` / `onDeactivate()` | 有効化時と無効化時の処理を実行する |

詳細は [Kernel のリファレンス](../components/kernel/reference.md#plugininterface)を参照してください。

### 4. サービスを登録する

`config/services.php`:

```php
<?php

declare(strict_types=1);

use WPPack\Component\DependencyInjection\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $services): void {
    $services->defaults()
        ->autowire()
        ->public();

    $services->load('MyNotificationPlugin\\', __DIR__ . '/../src/')
        ->exclude('MyNotificationPlugin.php', 'Event/*');
};
```

`load()` は、`src/` 以下の具象クラスをすべてサービスとして登録します。プラグインのクラスとイベントのクラスは、コンストラクタの引数をコンテナで解決できないため、`exclude()` で除外します。除外しない場合は、コンテナのコンパイル時に例外がスローされます。

### 5. 設定値を受け取るクラスを定義する

`src/Config/NotificationConfig.php`:

```php
<?php

declare(strict_types=1);

namespace MyNotificationPlugin\Config;

use WPPack\Component\DependencyInjection\Attribute\Option;

final readonly class NotificationConfig
{
    public function __construct(
        #[Option('my_notification_settings.email')]
        public string $email = '',

        #[Option('my_notification_settings.enabled')]
        public bool $enabled = true,
    ) {}
}
```

### 6. 通知を送信するサービスを定義する

設定値のクラスは、コンストラクタの引数に指定すると注入されます。

`src/Service/NotificationSender.php`:

```php
<?php

declare(strict_types=1);

namespace MyNotificationPlugin\Service;

use MyNotificationPlugin\Config\NotificationConfig;

final class NotificationSender
{
    public function __construct(
        private readonly NotificationConfig $config,
    ) {}

    public function send(string $subject, string $message): bool
    {
        if (!$this->config->enabled || $this->config->email === '') {
            return false;
        }

        return wp_mail($this->config->email, $subject, $message);
    }
}
```

### 7. イベントとリスナーを定義する

`src/Event/PostPublishedEvent.php`:

```php
<?php

declare(strict_types=1);

namespace MyNotificationPlugin\Event;

use WPPack\Component\EventDispatcher\Event;

final class PostPublishedEvent extends Event
{
    public function __construct(
        public readonly \WP_Post $post,
        public readonly string $oldStatus,
    ) {}
}
```

リスナーは、WordPress の `transition_post_status` フックで投稿の公開を検出し、`PostPublishedEvent` をディスパッチします。通知は、このイベントのリスナーで送信します。

`src/EventListener/SendPublishNotification.php`:

```php
<?php

declare(strict_types=1);

namespace MyNotificationPlugin\EventListener;

use MyNotificationPlugin\Event\PostPublishedEvent;
use MyNotificationPlugin\Service\NotificationSender;
use Psr\EventDispatcher\EventDispatcherInterface;
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\EventDispatcher\WordPressEvent;

final class SendPublishNotification
{
    public function __construct(
        private readonly NotificationSender $sender,
        private readonly EventDispatcherInterface $dispatcher,
    ) {}

    #[AsEventListener(event: 'transition_post_status')]
    public function onTransitionPostStatus(WordPressEvent $event): void
    {
        [$newStatus, $oldStatus, $post] = $event->args;

        if ($newStatus !== 'publish' || $oldStatus === 'publish') {
            return;
        }

        $this->dispatcher->dispatch(new PostPublishedEvent($post, $oldStatus));
    }

    #[AsEventListener(event: PostPublishedEvent::class)]
    public function onPostPublished(PostPublishedEvent $event): void
    {
        $this->sender->send(
            sprintf('New post published: %s', $event->post->post_title),
            sprintf('A new post "%s" has been published.', $event->post->post_title),
        );
    }
}
```

### 8. 設定ページを追加する

この例では、WordPress の Settings API を直接使用します。設定ページをクラスで定義する場合は、[Setting](../components/setting/README.md) コンポーネントを使用します。

`src/EventListener/SettingsPageListener.php`:

```php
<?php

declare(strict_types=1);

namespace MyNotificationPlugin\EventListener;

use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\EventDispatcher\WordPressEvent;

final class SettingsPageListener
{
    #[AsEventListener(event: 'admin_init')]
    public function registerSettings(WordPressEvent $event): void
    {
        register_setting('my_notification_settings_group', 'my_notification_settings');

        add_settings_section(
            'my_notification_main',
            'Notification Settings',
            static fn() => null,
            'my-notification-settings',
        );

        add_settings_field(
            'email',
            'Notification Email',
            [$this, 'renderEmailField'],
            'my-notification-settings',
            'my_notification_main',
        );

        add_settings_field(
            'enabled',
            'Enable Notifications',
            [$this, 'renderEnabledField'],
            'my-notification-settings',
            'my_notification_main',
        );
    }

    #[AsEventListener(event: 'admin_menu')]
    public function addMenuPage(WordPressEvent $event): void
    {
        add_options_page(
            'Notification Settings',
            'Notifications',
            'manage_options',
            'my-notification-settings',
            [$this, 'renderPage'],
        );
    }

    public function renderPage(): void
    {
        echo '<div class="wrap">';
        echo '<h1>Notification Settings</h1>';
        echo '<form method="post" action="options.php">';
        settings_fields('my_notification_settings_group');
        do_settings_sections('my-notification-settings');
        submit_button();
        echo '</form>';
        echo '</div>';
    }

    public function renderEmailField(): void
    {
        $options = get_option('my_notification_settings', []);
        printf(
            '<input type="email" name="my_notification_settings[email]" value="%s" class="regular-text">',
            esc_attr($options['email'] ?? ''),
        );
    }

    public function renderEnabledField(): void
    {
        $options = get_option('my_notification_settings', []);
        // チェックを外した場合も 0 を保存する
        echo '<input type="hidden" name="my_notification_settings[enabled]" value="0">';
        printf(
            '<input type="checkbox" name="my_notification_settings[enabled]" value="1" %s>',
            ($options['enabled'] ?? true) ? 'checked' : '',
        );
    }
}
```

## ディレクトリ構成

クラスは、機能ごとのディレクトリに配置します。必要なディレクトリだけを作成してください。

```
my-plugin/
├── my-plugin.php          # メインファイル
├── composer.json
├── config/
│   └── services.php       # サービスの設定
├── src/
│   ├── MyPlugin.php       # プラグインのクラス
│   ├── Config/            # 設定値のクラス
│   ├── Service/           # ビジネスロジック
│   ├── Admin/
│   │   └── Page/          # 管理画面のページ
│   ├── Ajax/
│   │   └── Handler/       # Ajax ハンドラー
│   ├── Command/           # WP-CLI のコマンド
│   ├── DashboardWidget/   # ダッシュボードウィジェット
│   ├── Event/             # イベントのクラス
│   ├── EventListener/     # イベントリスナー
│   ├── Hook/
│   │   └── Subscriber/    # フックのサブスクライバー（Hook コンポーネント）
│   ├── Rest/
│   │   └── Controller/    # REST API のコントローラー
│   ├── Routing/
│   │   └── Controller/    # フロントエンドのコントローラー
│   ├── Setting/
│   │   └── Page/          # 設定ページ
│   ├── Shortcode/         # ショートコード
│   └── Widget/            # ウィジェット
└── tests/
```

サービスの登録方法の詳細は、次のページを参照してください。

| 目的 | ページ |
|---|---|
| 自動登録からクラスを除外する | [クラスを除外する](../components/dependency-injection/services.md#クラスを除外する) |
| インターフェースに実装を対応付ける | [インターフェースに実装を対応付ける](../components/dependency-injection/services.md#インターフェースに実装を対応付ける) |
| プラグインのパスや URL をパラメータに設定する | [パラメータ](../components/dependency-injection/values.md#パラメータ) |

## 設定値の取得元

設定値は、コンストラクタの引数に付けたアトリビュートで取得します。

| アトリビュート | 取得元 | 用途 |
|---|---|---|
| `#[Env('NAME')]` | 環境変数 | API キーなどの機密情報 |
| `#[Option('key')]` | WordPress のオプション | 管理画面で変更する設定 |
| `#[Constant('NAME')]` | PHP の定数 | `wp-config.php` で定義する、サーバー固有の設定 |

```php
use WPPack\Component\DependencyInjection\Attribute\Constant;
use WPPack\Component\DependencyInjection\Attribute\Env;
use WPPack\Component\DependencyInjection\Attribute\Option;

final readonly class PluginConfig
{
    public function __construct(
        #[Env('MY_PLUGIN_API_KEY')]
        public string $apiKey = '',

        #[Option('my_plugin_settings.max_items')]
        public int $maxItems = 100,

        #[Constant('MY_PLUGIN_DEBUG')]
        public bool $debug = false,
    ) {}
}
```

値が存在しない場合の動作は、[値の解決](../components/dependency-injection/values.md#値の解決)を参照してください。

## イベントとフックの登録

新しいプラグインでは、EventDispatcher を使用します。登録の方法は、処理するフックやイベントに応じて選択します。

| 対象 | 方法 |
|---|---|
| ブートより前のフック（`plugins_loaded` など） | `add_action()` / `add_filter()` をメインファイルで呼び出す |
| `init` 以降の WordPress のフック | `#[AsEventListener]` にフック名を指定する（[WordPress のフック](../components/event-dispatcher/wordpress-hooks.md)） |
| プラグイン独自のイベント、コンポーネント間の通知 | イベントのクラスを定義し、`#[AsEventListener]` に指定する（[リスナー](../components/event-dispatcher/listeners.md)） |

リスナーは、次の流れで WordPress に登録されます。`boot()` で `EventDispatcher` を取得しない場合、リスナーは登録されません。

```mermaid
flowchart LR
    n1["load()<br/>src/ のクラスをサービスに登録"]
    n2["RegisterEventListenersPass<br/>#[AsEventListener] を検出"]
    n3["EventDispatcher<br/>boot() で取得"]
    n4["WordPress のフック"]
    n1 --> n2 --> n3 --> n4
```

### Hook コンポーネントを使用する

既存のコードとの互換性が必要な場合や、`#[InitAction]` のようなフックごとのアトリビュートを使用する場合は、[Hook](../components/hook/README.md) コンポーネント（`wppack/hook`）を使用できます。

```php
use WPPack\Component\Hook\Attribute\Action\InitAction;
use WPPack\Component\Hook\Attribute\AsHookSubscriber;

#[AsHookSubscriber]
final class PostTypeRegistrar
{
    #[InitAction]
    public function registerPostType(): void
    {
        register_post_type('my_plugin_item', [
            'labels' => [
                'name' => 'Items',
                'singular_name' => 'Item',
            ],
            'public' => true,
            'show_in_rest' => true,
        ]);
    }
}
```

プラグインのクラスには、`HookServiceProvider` と `RegisterHookSubscribersPass` を追加し、`boot()` で `HookDiscovery` を取得します。手順は [DI コンテナで登録する](../components/hook/README.md#di-コンテナで登録する)を参照してください。

## 有効化と無効化の処理

`Kernel::registerPlugin()` は、`onActivate()` と `onDeactivate()` を WordPress の有効化と無効化のフックに登録します。`register_activation_hook()` を呼び出す必要はありません。

有効化のリクエストでは、プラグインが `init` の後に読み込まれるため、`register()` と `boot()` は実行されません。`onActivate()` には、コンテナに依存しない処理を記述してください。

次の例では、`DatabaseManager`（`wppack/database`）を直接作成し、独自テーブルとデフォルトのオプションを作成します。

```php
use WPPack\Component\Database\DatabaseManager;

public function onActivate(): void
{
    $db = new DatabaseManager();

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta("CREATE TABLE {$db->prefix()}my_plugin_logs (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        message text NOT NULL,
        created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id)
    ) {$db->charsetCollate()};");

    add_option('my_plugin_settings', ['max_items' => 100]);
    update_option('my_plugin_version', '1.0.0');
}

public function onDeactivate(): void
{
    wp_clear_scheduled_hook('my_plugin_daily_event');
}
```

テーブルをクラスで定義する方法は、[テーブルの作成](../components/database/schema.md)を参照してください。
