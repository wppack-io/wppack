# SiteHealth Named Hook アトリビュート

[English](../../../components/hook/site-health.md) | 日本語

サイトヘルスのフックに対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\SiteHealth\Action` と `WPPack\Component\Hook\Attribute\SiteHealth\Filter` です。使い方は [Hook](README.md) を参照してください。

## アクション

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[SiteHealthScheduledCheckAction]` | `wp_site_health_scheduled_check` | サイトヘルスの定期チェックの cron イベントで処理を実行する |

## フィルター

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[SiteHealthNavigationTabsFilter]` | `site_health_navigation_tabs` | サイトヘルス画面のタブを変更する |
| `#[SiteHealthTestsFilter]` | `site_status_tests` | テストの一覧を変更する |
| `#[SiteHealthDebugInfoFilter]` | `debug_information` | 「情報」タブのデバッグ情報を変更する |

## 使用上の補足

次のフックには専用のアトリビュートがないため、汎用の `#[Action]` / `#[Filter]` を使用します。

- `site_health_tab_content`: 追加したタブの内容を出力する
- `site_status_test_result`: 個々のテストの結果を変更する

## 例

```php
use WPPack\Component\Hook\Attribute\Action;
use WPPack\Component\Hook\Attribute\Filter;
use WPPack\Component\Hook\Attribute\SiteHealth\Filter\SiteHealthDebugInfoFilter;
use WPPack\Component\Hook\Attribute\SiteHealth\Filter\SiteHealthNavigationTabsFilter;
use WPPack\Component\Hook\Attribute\SiteHealth\Filter\SiteHealthTestsFilter;

final class SiteHealthSubscriber
{
    #[SiteHealthNavigationTabsFilter]
    public function addTab(array $tabs): array
    {
        $tabs['my-plugin'] = __('My Plugin', 'my-plugin');

        return $tabs;
    }

    #[Action('site_health_tab_content')]
    public function renderTab(string $tab): void
    {
        if ($tab === 'my-plugin') {
            echo '<div class="health-check-body"><p>' . esc_html__('Everything is running.', 'my-plugin') . '</p></div>';
        }
    }

    #[SiteHealthTestsFilter]
    public function removeTest(array $tests): array
    {
        unset($tests['direct']['php_extensions']);

        return $tests;
    }

    #[Filter('site_status_test_result')]
    public function addAction(array $result): array
    {
        if ($result['test'] === 'php_version' && $result['status'] === 'recommended') {
            $result['actions'] .= '<p>' . __('Contact hosting provider for PHP upgrade.', 'my-plugin') . '</p>';
        }

        return $result;
    }

    #[SiteHealthDebugInfoFilter]
    public function addDebugInfo(array $info): array
    {
        $info['my-plugin'] = [
            'label' => __('My Plugin', 'my-plugin'),
            'fields' => [
                'version' => ['label' => 'Version', 'value' => '1.0.0'],
            ],
        ];

        return $info;
    }
}
```
