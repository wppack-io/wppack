# Option Named Hook アトリビュート

[English](../../../components/hook/option.md) | 日本語

オプションのフック（読み取り、保存、サイトオプション）に対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\Option\Action` と `WPPack\Component\Hook\Attribute\Option\Filter` です。使い方は [Hook](README.md) を参照してください。

## アクション

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[UpdateOptionAction(string $name)]` | `update_option_{name}` | オプションの更新後に処理を実行する |
| `#[AddOptionAction(string $name)]` | `add_option_{name}` | オプションが初めて作成された後に処理を実行する |
| `#[DeleteOptionAction(string $name)]` | `delete_option_{name}` | オプションの削除後に処理を実行する |
| `#[UpdateSiteOptionAction(string $name)]` | `update_site_option_{name}` | サイトオプションの更新後に処理を実行する |

## フィルター

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[PreOptionFilter(string $name)]` | `pre_option_{name}` | データベースから読み取る前に値を返す |
| `#[OptionFilter(string $name)]` | `option_{name}` | データベースから読み取った値を変更する |
| `#[DefaultOptionFilter(string $name)]` | `default_option_{name}` | データベースに存在しないオプションのデフォルト値を返す |
| `#[PreUpdateOptionFilter(string $name)]` | `pre_update_option_{name}` | 保存前に値を検証、変更する |
| `#[PreSiteOptionFilter(string $name)]` | `pre_site_option_{name}` | サイトオプションの読み取り前に値を返す |
| `#[SiteOptionFilter(string $name)]` | `site_option_{name}` | 読み取ったサイトオプションの値を変更する |

## 使用上の補足

`name` にはオプション名を指定します。`#[PreOptionFilter]` と `#[PreSiteOptionFilter]` は、`false` を返すと通常どおりデータベースから読み取り、それ以外の値を返すとその値を使用します。

## 例

```php
use Psr\Log\LoggerInterface;
use WPPack\Component\Hook\Attribute\Option\Action\AddOptionAction;
use WPPack\Component\Hook\Attribute\Option\Action\DeleteOptionAction;
use WPPack\Component\Hook\Attribute\Option\Action\UpdateOptionAction;
use WPPack\Component\Hook\Attribute\Option\Action\UpdateSiteOptionAction;
use WPPack\Component\Hook\Attribute\Option\Filter\DefaultOptionFilter;
use WPPack\Component\Hook\Attribute\Option\Filter\OptionFilter;
use WPPack\Component\Hook\Attribute\Option\Filter\PreOptionFilter;
use WPPack\Component\Hook\Attribute\Option\Filter\PreSiteOptionFilter;
use WPPack\Component\Hook\Attribute\Option\Filter\PreUpdateOptionFilter;
use WPPack\Component\Hook\Attribute\Option\Filter\SiteOptionFilter;

final class OptionSubscriber
{
    public function __construct(
        private readonly LoggerInterface $logger,
    ) {}

    #[PreOptionFilter('blogname')]
    public function overrideSiteName(mixed $preValue): mixed
    {
        return defined('SITE_NAME_OVERRIDE') ? SITE_NAME_OVERRIDE : $preValue;
    }

    #[OptionFilter('blogdescription')]
    public function fillDescription(mixed $value): mixed
    {
        return $value ?: 'Default site description';
    }

    // $passedDefault は、get_option() にデフォルト値が渡された場合に true
    #[DefaultOptionFilter('my_plugin_settings')]
    public function provideDefaults(mixed $default, string $option, bool $passedDefault): mixed
    {
        return $passedDefault ? $default : ['enabled' => true, 'max_retries' => 3];
    }

    #[PreUpdateOptionFilter('my_plugin_settings')]
    public function sanitizeSettings(mixed $value, mixed $oldValue, string $option): mixed
    {
        if (is_array($value)) {
            $value['max_retries'] = max(1, min(10, (int) ($value['max_retries'] ?? 3)));
        }

        return $value;
    }

    #[UpdateOptionAction('my_plugin_settings')]
    public function onUpdated(mixed $oldValue, mixed $newValue, string $option): void
    {
        wp_cache_flush_group('my_plugin');
        $this->logger->info('Settings updated', ['option' => $option, 'changed_by' => get_current_user_id()]);
    }

    #[AddOptionAction('my_plugin_settings')]
    public function onAdded(string $option, mixed $value): void
    {
        $this->logger->info('Settings initialized', ['option' => $option]);
    }

    #[DeleteOptionAction('my_plugin_settings')]
    public function onDeleted(string $option): void
    {
        delete_transient('my_plugin_cache');
    }

    #[PreSiteOptionFilter('network_settings')]
    public function overrideNetworkSettings(mixed $preValue): mixed
    {
        return $preValue;
    }

    #[SiteOptionFilter('network_settings')]
    public function filterNetworkSettings(mixed $value): mixed
    {
        return $value;
    }

    #[UpdateSiteOptionAction('network_settings')]
    public function onNetworkSettingsUpdated(string $option, mixed $newValue, mixed $oldValue, int $networkId): void
    {
        $this->logger->info('Network settings updated', ['network_id' => $networkId]);
    }
}
```
