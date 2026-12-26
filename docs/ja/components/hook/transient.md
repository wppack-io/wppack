# Transient Named Hook アトリビュート

[English](../../../components/hook/transient.md) | 日本語

トランジェントのフック（読み取り、保存、サイトトランジェント）に対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\Transient\Action` と `WPPack\Component\Hook\Attribute\Transient\Filter` です。使い方は [Hook](README.md) を参照してください。

## アクション

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[SetTransientAction(string $name)]` | `set_transient_{name}` | トランジェントの保存後に処理を実行する |
| `#[DeletedTransientAction]` | `deleted_transient` | トランジェントの削除後に処理を実行する |
| `#[SetSiteTransientAction(string $name)]` | `set_site_transient_{name}` | サイトトランジェントの保存後に処理を実行する |

## フィルター

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[PreTransientFilter(string $name)]` | `pre_transient_{name}` | トランジェントの読み取り前に値を返す |
| `#[TransientFilter(string $name)]` | `transient_{name}` | 読み取ったトランジェントの値を変更する |
| `#[PreSetTransientFilter(string $name)]` | `pre_set_transient_{name}` | 保存前に値を検証、変更する |
| `#[TransientTimeoutFilter(string $name)]` | `expiration_of_transient_{name}` | トランジェントの有効期間を変更する |
| `#[PreSiteTransientFilter(string $name)]` | `pre_site_transient_{name}` | サイトトランジェントの読み取り前に値を返す |
| `#[SiteTransientFilter(string $name)]` | `site_transient_{name}` | 読み取ったサイトトランジェントの値を変更する |

## 使用上の補足

`name` にはトランジェント名を指定します。`#[PreTransientFilter]` と `#[PreSiteTransientFilter]` は、`false` を返すと通常どおり値を読み取り、それ以外の値を返すとその値を使用します。

## 例

```php
use Psr\Log\LoggerInterface;
use WPPack\Component\Hook\Attribute\Transient\Action\DeletedTransientAction;
use WPPack\Component\Hook\Attribute\Transient\Action\SetSiteTransientAction;
use WPPack\Component\Hook\Attribute\Transient\Action\SetTransientAction;
use WPPack\Component\Hook\Attribute\Transient\Filter\PreSetTransientFilter;
use WPPack\Component\Hook\Attribute\Transient\Filter\PreSiteTransientFilter;
use WPPack\Component\Hook\Attribute\Transient\Filter\PreTransientFilter;
use WPPack\Component\Hook\Attribute\Transient\Filter\SiteTransientFilter;
use WPPack\Component\Hook\Attribute\Transient\Filter\TransientFilter;
use WPPack\Component\Hook\Attribute\Transient\Filter\TransientTimeoutFilter;

final class TransientSubscriber
{
    /** @var array<string, mixed> */
    private array $memory = [];

    public function __construct(
        private readonly LoggerInterface $logger,
    ) {}

    #[PreTransientFilter('api_cache')]
    public function useMemory(mixed $preValue): mixed
    {
        return $this->memory['api_cache'] ?? $preValue;
    }

    #[TransientFilter('cached_products')]
    public function removeDiscontinued(mixed $value): mixed
    {
        return is_array($value)
            ? array_filter($value, static fn(array $product): bool => $product['status'] !== 'discontinued')
            : $value;
    }

    #[PreSetTransientFilter('api_cache')]
    public function addTimestamp(mixed $value, int $expiration, string $transient): mixed
    {
        return is_array($value) ? $value + ['cached_at' => time()] : $value;
    }

    #[TransientTimeoutFilter('heavy_computation')]
    public function extendExpiration(int $expiration, mixed $value, string $transient): int
    {
        return $expiration * 2;
    }

    #[SetTransientAction('api_cache')]
    public function onSaved(mixed $value, int $expiration, string $transient): void
    {
        $this->memory[$transient] = $value;
    }

    #[DeletedTransientAction]
    public function onDeleted(string $transient): void
    {
        unset($this->memory[$transient]);
    }

    #[PreSiteTransientFilter('update_plugins')]
    public function overridePluginUpdates(mixed $preValue): mixed
    {
        return $preValue;
    }

    #[SiteTransientFilter('update_themes')]
    public function filterThemeUpdates(mixed $value): mixed
    {
        return $value;
    }

    #[SetSiteTransientAction('update_core')]
    public function onCoreUpdateSaved(mixed $value, int $expiration): void
    {
        $this->logger->info('Core update transient refreshed');
    }
}
```
