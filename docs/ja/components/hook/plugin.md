# Plugin Named Hook アトリビュート

[English](../../../components/hook/plugin.md) | 日本語

プラグインのフック（有効化、読み込み、更新、プラグイン一覧）に対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\Plugin\Action` と `WPPack\Component\Hook\Attribute\Plugin\Filter` です。使い方は [Hook](README.md) を参照してください。

## アクション

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[ActivatedPluginAction]` | `activated_plugin` | ほかのプラグインの有効化後に処理を実行する |
| `#[DeactivatedPluginAction]` | `deactivated_plugin` | ほかのプラグインの無効化後に処理を実行する |
| `#[AfterPluginRowAction]` | `after_plugin_row` | プラグイン一覧の各行の後に出力する |
| `#[UpgraderProcessCompleteAction]` | `upgrader_process_complete` | 更新の完了後に処理を実行する |
| `#[PluginLoadedAction]` | `plugin_loaded` | 個々のプラグインの読み込み後に処理を実行する |
| `#[MuPluginsLoadedAction]` | `muplugins_loaded` | Must-Use プラグインの読み込み後に処理を実行する |

## フィルター

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[PluginActionLinksFilter(string $plugin)]` | `plugin_action_links_{plugin}` | プラグイン一覧の操作リンクを変更する |
| `#[NetworkPluginActionLinksFilter(string $plugin)]` | `network_admin_plugin_action_links_{plugin}` | ネットワーク管理画面のプラグイン一覧の操作リンクを変更する |
| `#[PluginRowMetaFilter]` | `plugin_row_meta` | プラグイン一覧のメタ情報のリンクを変更する |
| `#[PreSetSiteTransientUpdatePluginsFilter]` | `pre_set_site_transient_update_plugins` | プラグインの更新情報を変更する（独自の更新サーバーに対応する場合など） |
| `#[PluginsApiFilter]` | `plugins_api` | プラグイン情報 API の結果（プラグインの詳細ダイアログの内容）を変更する |

## 使用上の補足

`plugin` には、プラグインディレクトリーからの相対パス（`my-plugin/my-plugin.php` など）を指定します。

> [!NOTE]
> 自身のプラグインの初期化は `PluginInterface::boot()`、有効化と無効化の処理は `onActivate()` と `onDeactivate()` で行います。`plugins_loaded` フックには、[ライフサイクルのアトリビュート](README.md#ライフサイクル)の `#[PluginsLoadedAction]` を使用します。

## 例

```php
use WPPack\Component\Hook\Attribute\Plugin\Action\ActivatedPluginAction;
use WPPack\Component\Hook\Attribute\Plugin\Action\AfterPluginRowAction;
use WPPack\Component\Hook\Attribute\Plugin\Action\DeactivatedPluginAction;
use WPPack\Component\Hook\Attribute\Plugin\Action\PluginLoadedAction;
use WPPack\Component\Hook\Attribute\Plugin\Action\UpgraderProcessCompleteAction;
use WPPack\Component\Hook\Attribute\Plugin\Filter\NetworkPluginActionLinksFilter;
use WPPack\Component\Hook\Attribute\Plugin\Filter\PluginActionLinksFilter;
use WPPack\Component\Hook\Attribute\Plugin\Filter\PluginRowMetaFilter;

final class PluginSubscriber
{
    private const PLUGIN = 'my-plugin/my-plugin.php';

    #[ActivatedPluginAction]
    #[DeactivatedPluginAction]
    public function clearCompatibilityCache(string $plugin, bool $networkWide): void
    {
        if (str_contains($plugin, 'woocommerce')) {
            delete_transient('my_plugin_compatibility');
        }
    }

    // $plugin はプラグインのメインファイルの絶対パス
    #[PluginLoadedAction]
    public function onPluginLoaded(string $plugin): void
    {
        if (str_ends_with($plugin, '/woocommerce.php')) {
            // WooCommerce との連携を準備する
        }
    }

    #[UpgraderProcessCompleteAction]
    public function onUpdated(object $upgrader, array $options): void
    {
        if ($options['type'] === 'plugin' && in_array(self::PLUGIN, $options['plugins'] ?? [], true)) {
            wp_cache_flush();
        }
    }

    #[PluginActionLinksFilter(self::PLUGIN)]
    public function addSettingsLink(array $links): array
    {
        array_unshift($links, sprintf(
            '<a href="%s">%s</a>',
            esc_url(admin_url('admin.php?page=my-plugin')),
            esc_html__('Settings', 'my-plugin'),
        ));

        return $links;
    }

    #[NetworkPluginActionLinksFilter(self::PLUGIN)]
    public function addNetworkSettingsLink(array $links): array
    {
        array_unshift($links, sprintf(
            '<a href="%s">%s</a>',
            esc_url(network_admin_url('admin.php?page=my-plugin-network')),
            esc_html__('Network Settings', 'my-plugin'),
        ));

        return $links;
    }

    #[PluginRowMetaFilter]
    public function addDocumentationLink(array $links, string $pluginFile): array
    {
        if ($pluginFile === self::PLUGIN) {
            $links[] = '<a href="https://example.com/docs">' . esc_html__('Documentation', 'my-plugin') . '</a>';
        }

        return $links;
    }

    #[AfterPluginRowAction]
    public function showNotice(string $pluginFile, array $pluginData, string $status): void
    {
        if ($pluginFile === self::PLUGIN) {
            printf(
                '<tr class="plugin-update-tr"><td colspan="4"><div class="notice inline notice-info">%s</div></td></tr>',
                esc_html__('Premium version available.', 'my-plugin'),
            );
        }
    }
}
```

ほかの例: [独自の更新サーバー](examples.md#独自の更新サーバー)
