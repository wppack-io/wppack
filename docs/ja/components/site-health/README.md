# SiteHealth コンポーネント

[English](../../../components/site-health/README.md) | 日本語

**パッケージ:** `wppack/site-health`
**名前空間:** `WPPack\Component\SiteHealth\`
**Category:** Admin

WordPress のサイトヘルスチェック機能（`site_status_tests` フィルター、`debug_information` フィルター）をアトリビュートベースで登録・管理するコンポーネントです。

## インストール

```bash
composer require wppack/site-health
```

## 基本コンセプト

### Before（従来の WordPress）

```php
add_filter('site_status_tests', 'my_custom_site_health_tests');
function my_custom_site_health_tests($tests) {
    $tests['direct']['my_custom_test'] = [
        'label' => __('My Custom Test'),
        'test' => 'my_custom_health_check_function',
    ];
    return $tests;
}

function my_custom_health_check_function() {
    $result = [
        'label' => __('My Custom Check'),
        'status' => 'good',
        'badge' => [
            'label' => __('Performance'),
            'color' => 'green',
        ],
        'description' => '<p>' . __('The custom check passed.') . '</p>',
        'actions' => '',
        'test' => 'my_custom_test',
    ];

    if (some_condition_fails()) {
        $result['status'] = 'critical';
        $result['badge']['color'] = 'red';
        $result['description'] = '<p>' . __('The check failed!') . '</p>';
    }

    return $result;
}
```

### After（WPPack）

```php
use WPPack\Component\SiteHealth\HealthCheckInterface;
use WPPack\Component\SiteHealth\Attribute\AsHealthCheck;
use WPPack\Component\SiteHealth\Result;

#[AsHealthCheck(
    id: 'my_custom_test',
    label: 'My Custom Test',
    category: 'performance',
)]
class MyCustomCheck implements HealthCheckInterface
{
    public function run(): Result
    {
        if (some_condition_fails()) {
            return Result::critical(
                label: __('The check failed!', 'my-plugin'),
                description: __('Please fix this issue.', 'my-plugin'),
            );
        }

        return Result::good(
            label: __('My Custom Check', 'my-plugin'),
            description: __('The custom check passed.', 'my-plugin'),
        );
    }
}
```

## クイックスタート

### カスタムヘルスチェックの登録

```php
use WPPack\Component\Database\DatabaseManager;
use WPPack\Component\SiteHealth\HealthCheckInterface;
use WPPack\Component\SiteHealth\Attribute\AsHealthCheck;
use WPPack\Component\SiteHealth\Result;

#[AsHealthCheck(
    id: 'database_optimization',
    label: 'Database Optimization',
    category: 'performance',
)]
class DatabaseOptimizationCheck implements HealthCheckInterface
{
    public function __construct(
        private readonly DatabaseManager $db,
    ) {}

    public function run(): Result
    {
        $overhead = (int) $this->db->fetchOne(
            "SELECT SUM(DATA_FREE) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()"
        );

        $overheadMb = round($overhead / 1024 / 1024, 2);

        if ($overheadMb > 100) {
            return Result::critical(
                label: __('Database needs optimization', 'my-plugin'),
                description: sprintf(
                    __('Your database has %sMB of overhead.', 'my-plugin'),
                    $overheadMb
                ),
                actions: sprintf(
                    '<a href="%s">%s</a>',
                    admin_url('tools.php'),
                    __('Optimize Database', 'my-plugin')
                ),
            );
        }

        if ($overheadMb > 50) {
            return Result::recommended(
                label: __('Database could be optimized', 'my-plugin'),
                description: sprintf(
                    __('Your database has %sMB of overhead.', 'my-plugin'),
                    $overheadMb
                ),
            );
        }

        return Result::good(
            label: __('Database is optimized', 'my-plugin'),
            description: __('No significant overhead detected.', 'my-plugin'),
        );
    }
}
```

`#[AsHealthCheck]` のパラメータ:

| パラメータ | 型 | デフォルト | 説明 |
|-----------|------|-----------|------|
| `id` | `string` | （必須） | テスト ID |
| `label` | `string` | （必須） | テスト名 |
| `category` | `string` | （必須） | バッジに表示するラベル。値はそのまま出力されます |
| `async` | `bool` | `false` | 非同期テストとして登録する |

### 非同期ヘルスチェック

WordPress は非同期テスト（`async` カテゴリ）もサポートしています：

```php
use WPPack\Component\HttpClient\HttpClient;
use WPPack\Component\HttpClient\Exception\ConnectionException;
use WPPack\Component\SiteHealth\Attribute\AsHealthCheck;
use WPPack\Component\SiteHealth\HealthCheckInterface;
use WPPack\Component\SiteHealth\Result;

#[AsHealthCheck(
    id: 'external_api_connectivity',
    label: 'External API Connectivity',
    category: 'security',
    async: true,
)]
class ExternalApiCheck implements HealthCheckInterface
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
                description: $e->getMessage(),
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

`SiteHealthRegistry` が登録するのは、WordPress の定期チェック（cron）が直接実行する `async_direct_test` だけです。サイトヘルス画面は非同期テストを AJAX アクション `health-check-{id}`（`id` の最初の `_` は `-` に置き換え）で呼び出しますが、このハンドラーは登録されません。画面にも結果を表示するには、ハンドラーを自分で登録します：

```php
use WPPack\Component\HttpClient\HttpClient;

add_action('wp_ajax_health-check-external-api_connectivity', function (): void {
    check_ajax_referer('health-check-site-status');

    if (!current_user_can('view_site_health_checks')) {
        wp_send_json_error();
    }

    $check = new ExternalApiCheck(new HttpClient());
    wp_send_json_success($check->run()->toArray('external_api_connectivity', 'security'));
});
```

### デバッグ情報の追加

WordPress の「サイトヘルス情報」タブにカスタムセクションを追加します（`debug_information` フィルター）：

```php
use WPPack\Component\SiteHealth\Attribute\AsDebugInfo;
use WPPack\Component\SiteHealth\DebugSectionInterface;

#[AsDebugInfo(
    section: 'my-plugin',
    label: 'My Plugin',
)]
class MyPluginDebugInfo implements DebugSectionInterface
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

`#[AsDebugInfo]` のパラメータ:

| パラメータ | 型 | デフォルト | 説明 |
|-----------|------|-----------|------|
| `section` | `string` | （必須） | セクションのキー |
| `label` | `string` | （必須） | セクションの見出し |
| `description` | `?string` | `null` | 見出しの下に表示する説明 |
| `showCount` | `bool` | `false` | 見出しにフィールド数を表示する |
| `private` | `bool` | `false` | セクション全体を、クリップボードへコピーする情報から除外する |

フィールドには `label` と `value` のほか、コピー時の値を指定する `debug`、コピーから除外する `private` を指定できます。

### 依存性注入を使用したチェック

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
class CacheStatusCheck implements HealthCheckInterface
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

## Result クラス

`Result` クラスは WordPress のヘルスチェック結果配列をオブジェクト指向でラップします：

```php
use WPPack\Component\SiteHealth\Result;

// ステータス別のファクトリメソッド
Result::good(label: '...', description: '...');
Result::recommended(label: '...', description: '...');
Result::critical(label: '...', description: '...');

// アクション（修正方法のリンク）を含む
Result::critical(
    label: '...',
    description: '...',
    actions: '<a href="...">Fix this</a>',
);
```

WordPress のステータス値に直接マッピング：

| メソッド | WordPress ステータス | バッジカラー |
|---------|-------------------|------------|
| `Result::good()` | `good` | `green` |
| `Result::recommended()` | `recommended` | `orange` |
| `Result::critical()` | `critical` | `red` |

値は `getStatus()` / `getLabel()` / `getDescription()` / `getActions()` で取得できます。`toArray(string $test, string $badgeLabel)` は WordPress 形式の配列を返します。

## Hook アトリビュート

→ 詳細は [Hook コンポーネント — SiteHealth](../hook/site-health.md) を参照してください。

## ヘルスチェック登録

### SiteHealthRegistry（スタンドアロン）

DI コンテナを使わずに、`SiteHealthRegistry` でヘルスチェックとデバッグ情報を直接登録できます。

```php
use WPPack\Component\Cache\CacheManager;
use WPPack\Component\Database\DatabaseManager;
use WPPack\Component\HttpClient\HttpClient;
use WPPack\Component\SiteHealth\SiteHealthRegistry;

add_action('init', function () {
    $registry = new SiteHealthRegistry();
    $registry
        ->add(new DatabaseOptimizationCheck(new DatabaseManager()))
        ->add(new CacheStatusCheck(new CacheManager()))
        ->add(new ExternalApiCheck(new HttpClient()))
        ->add(new MyPluginDebugInfo())
        ->register();
});
```

`add()` はフルエントインターフェースを提供し、`HealthCheckInterface` と `DebugSectionInterface` の両方を受け付けます。各オブジェクトには対応するアトリビュート（`#[AsHealthCheck]` / `#[AsDebugInfo]`）が必要で、ない場合は `InvalidArgumentException` がスローされます。

`register()` は内部で `add_filter('site_status_tests', ...)` と `add_filter('debug_information', ...)` を登録します。冪等なので複数回呼んでも安全です。`register()` の後に `add()` を呼ぶと `LogicException` がスローされます。

### DI コンテナ使用時

`SiteHealthServiceProvider` は `SiteHealthRegistry` をコンテナに登録します。チェックは自動検出されないため、プラグインの `boot()` で追加します。

```php
use WPPack\Component\Cache\CacheManager;
use WPPack\Component\Database\DatabaseManager;
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\HttpClient\HttpClient;
use WPPack\Component\Kernel\AbstractPlugin;
use WPPack\Component\SiteHealth\DependencyInjection\SiteHealthServiceProvider;
use WPPack\Component\SiteHealth\SiteHealthRegistry;

class MyPlugin extends AbstractPlugin
{
    public function register(ContainerBuilder $builder): void
    {
        $builder->addServiceProvider(new SiteHealthServiceProvider());

        $builder->register(DatabaseManager::class);
        $builder->register(CacheManager::class);
        $builder->register(HttpClient::class);

        $builder->register(DatabaseOptimizationCheck::class)->autowire();
        $builder->register(CacheStatusCheck::class)->autowire();
        $builder->register(ExternalApiCheck::class)->autowire();
        $builder->register(MyPluginDebugInfo::class)->autowire();
    }

    public function boot(Container $container): void
    {
        $container->get(SiteHealthRegistry::class)
            ->add($container->get(DatabaseOptimizationCheck::class))
            ->add($container->get(CacheStatusCheck::class))
            ->add($container->get(ExternalApiCheck::class))
            ->add($container->get(MyPluginDebugInfo::class))
            ->register();
    }
}
```

## このコンポーネントの使用場面

**最適な用途：**
- プラグインの状態をサイトヘルスに統合する場合
- サーバー環境の要件チェック
- データベースや外部サービスの接続状態監視
- デバッグ情報の提供

**代替を検討すべき場合：**
- サイトヘルスに表示する必要がない内部チェック
- リアルタイムの監視が必要な場合（外部監視ツールを使用）

## 主要クラス

| クラス | 説明 |
|-------|------|
| `HealthCheckInterface` | ヘルスチェック契約 |
| `Result` | テスト結果のラッパー |
| `DebugSectionInterface` | デバッグ情報セクション契約 |
| `Status` | ステータスの enum（`Good` / `Recommended` / `Critical`） |
| `SiteHealthRegistry` | ヘルスチェックとデバッグ情報の登録 |
| `DependencyInjection\SiteHealthServiceProvider` | `SiteHealthRegistry` の DI 登録 |
| `Attribute\AsHealthCheck` | ヘルスチェック登録アトリビュート |
| `Attribute\AsDebugInfo` | デバッグ情報登録アトリビュート |
| `Exception\InvalidArgumentException` | アトリビュートがないオブジェクトを `add()` に渡した |
| `Exception\LogicException` | `register()` の後に `add()` を呼んだ |

## 依存関係

### 推奨
- **DependencyInjection コンポーネント** — サービス注入用
