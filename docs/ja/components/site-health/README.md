# SiteHealth

[English](../../../components/site-health/README.md) | 日本語

WordPress のサイトヘルスに、独自のテストとデバッグ情報を追加するコンポーネントです。

## 目的別の案内

| 目的 | ページ |
|---|---|
| テストを追加する | このページの[最初のテストを作成する](#最初のテストを作成する) |
| 時間のかかるテストを追加する | このページの[非同期テストを追加する](#非同期テストを追加する) |
| 「情報」タブに項目を追加する | このページの[デバッグ情報を追加する](#デバッグ情報を追加する) |
| プラグインの DI コンテナから登録する | このページの[DI コンテナを使用する](#di-コンテナを使用する) |
| サイトヘルスのフックを使用する | [SiteHealth Named Hook アトリビュート](../hook/site-health.md) |
| 引数、メソッド、例外を調べる | [リファレンス](reference.md) |

## インストール

```bash
composer require wppack/site-health
```

## 最初のテストを作成する

### 1. テストを定義する

`HealthCheckInterface` を実装し、`#[AsHealthCheck]` で ID、名前、バッジのラベルを指定します。`run()` は、テストの結果を返します。

次の例では、[Cache](../cache/README.md)（`wppack/cache`）を使用して、オブジェクトキャッシュの動作を確認します。

```php
use WPPack\Component\Cache\CacheManager;
use WPPack\Component\SiteHealth\Attribute\AsHealthCheck;
use WPPack\Component\SiteHealth\HealthCheckInterface;
use WPPack\Component\SiteHealth\Result;

#[AsHealthCheck(
    id: 'cache_status',
    label: 'Object Cache Status',
    category: 'performance',
)]
final class CacheStatusCheck implements HealthCheckInterface
{
    public function __construct(
        private readonly CacheManager $cache,
    ) {}

    public function run(): Result
    {
        if (!wp_using_ext_object_cache()) {
            return Result::recommended(
                label: __('No persistent object cache', 'my-plugin'),
                description: __('Consider installing a persistent object cache for better performance.', 'my-plugin'),
            );
        }

        $this->cache->set('site_health_probe', 1, 'my-plugin');

        if ($this->cache->get('site_health_probe', 'my-plugin') !== 1) {
            return Result::critical(
                label: __('Object cache is not working', 'my-plugin'),
                description: __('A value written to the object cache could not be read back.', 'my-plugin'),
            );
        }

        return Result::good(
            label: __('Persistent object cache is active', 'my-plugin'),
            description: __('Your site is using a persistent object cache.', 'my-plugin'),
        );
    }
}
```

### 2. テストを登録する

`SiteHealthRegistry` にテストを追加し、`register()` を呼び出します。

```php
use WPPack\Component\Cache\CacheManager;
use WPPack\Component\SiteHealth\SiteHealthRegistry;

add_action('init', static function (): void {
    $registry = new SiteHealthRegistry();
    $registry
        ->add(new CacheStatusCheck(new CacheManager()))
        ->register();
});
```

テストは、`register()` を呼び出す前にすべて追加してください。

## テストの結果

結果は、重要度に対応するメソッドで作成します。

| メソッド | WordPress のステータス | バッジの色 |
|---|---|---|
| `Result::good()` | `good` | `green`（緑） |
| `Result::recommended()` | `recommended` | `orange`（オレンジ） |
| `Result::critical()` | `critical` | `red`（赤） |

`actions` には、問題を解決するためのリンクなどの HTML を指定できます。

```php
return Result::critical(
    label: __('Database needs optimization', 'my-plugin'),
    description: __('Your database has more than 100 MB of overhead.', 'my-plugin'),
    actions: sprintf(
        '<a href="%s">%s</a>',
        esc_url(admin_url('tools.php')),
        esc_html__('Optimize Database', 'my-plugin'),
    ),
);
```

## 非同期テストを追加する

外部への接続など、時間のかかるテストでは、`async: true` を指定します。サイトヘルスの画面を表示した後に、AJAX リクエストで実行されます。次の例では、[HttpClient](../http-client/README.md)（`wppack/http-client`）を使用します。

```php
use WPPack\Component\HttpClient\Exception\ConnectionException;
use WPPack\Component\HttpClient\HttpClient;
use WPPack\Component\SiteHealth\Attribute\AsHealthCheck;
use WPPack\Component\SiteHealth\HealthCheckInterface;
use WPPack\Component\SiteHealth\Result;

#[AsHealthCheck(
    id: 'external_api_connectivity',
    label: 'External API Connectivity',
    category: 'security',
    async: true,
)]
final class ExternalApiCheck implements HealthCheckInterface
{
    public function __construct(
        private readonly HttpClient $httpClient,
    ) {}

    public function run(): Result
    {
        try {
            $response = $this->httpClient->get('https://api.example.com/health');
        } catch (ConnectionException $e) {
            return Result::recommended(
                label: __('Cannot reach external API', 'my-plugin'),
                description: esc_html($e->getMessage()),
            );
        }

        if ($response->failed()) {
            return Result::recommended(
                label: __('External API returned an error', 'my-plugin'),
                description: sprintf(__('Status code: %d', 'my-plugin'), $response->status()),
            );
        }

        return Result::good(
            label: __('External API is reachable', 'my-plugin'),
            description: __('Connection to external API is working.', 'my-plugin'),
        );
    }
}
```

非同期テストは、WordPress の定期的な確認（WP-Cron）でも実行されます。AJAX リクエストと WP-Cron の両方で登録されるように、`SiteHealthRegistry::register()` は `init` などのフックで呼び出してください。

## デバッグ情報を追加する

`DebugSectionInterface` を実装し、`#[AsDebugInfo]` でセクションを指定します。登録方法は、テストと同じです。

```php
use WPPack\Component\SiteHealth\Attribute\AsDebugInfo;
use WPPack\Component\SiteHealth\DebugSectionInterface;

#[AsDebugInfo(
    section: 'my-plugin',
    label: 'My Plugin',
)]
final class MyPluginDebugInfo implements DebugSectionInterface
{
    public function getFields(): array
    {
        return [
            'version' => [
                'label' => __('Version', 'my-plugin'),
                'value' => MY_PLUGIN_VERSION,
            ],
            'cache_backend' => [
                'label' => __('Cache Backend', 'my-plugin'),
                'value' => wp_using_ext_object_cache() ? 'persistent' : 'default',
            ],
            'api_status' => [
                'label' => __('API Status', 'my-plugin'),
                'value' => get_option('my_plugin_api_status', 'unknown'),
                'private' => true,
            ],
        ];
    }
}
```

| フィールドのキー | 必須 | 説明 |
|---|---|---|
| `label` | はい | 項目の名前 |
| `value` | はい | 画面に表示する値 |
| `debug` | いいえ | クリップボードにコピーする値 |
| `private` | いいえ | `true` の場合は、クリップボードにコピーする情報から除外する |

## DI コンテナを使用する

`SiteHealthServiceProvider` を追加すると、`SiteHealthRegistry` をコンテナから取得できます。テストは自動的には検出されないため、[Kernel](../kernel/README.md) を使用するプラグインでは、`boot()` で追加します。

```php
use WPPack\Component\Cache\CacheManager;
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\HttpClient\HttpClient;
use WPPack\Component\Kernel\AbstractPlugin;
use WPPack\Component\SiteHealth\DependencyInjection\SiteHealthServiceProvider;
use WPPack\Component\SiteHealth\SiteHealthRegistry;

final class MyPlugin extends AbstractPlugin
{
    public function register(ContainerBuilder $builder): void
    {
        $builder->addServiceProvider(new SiteHealthServiceProvider());

        $builder->register(CacheManager::class);
        $builder->register(HttpClient::class);

        $builder->register(CacheStatusCheck::class)->autowire();
        $builder->register(ExternalApiCheck::class)->autowire();
        $builder->register(MyPluginDebugInfo::class);
    }

    public function boot(Container $container): void
    {
        $container->get(SiteHealthRegistry::class)
            ->add($container->get(CacheStatusCheck::class))
            ->add($container->get(ExternalApiCheck::class))
            ->add($container->get(MyPluginDebugInfo::class))
            ->register();
    }
}
```
