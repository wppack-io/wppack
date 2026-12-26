# SiteHealth named hook attributes

English | [日本語](../../ja/components/hook/site-health.md)

Attributes for the hooks of Site Health. The namespaces are `WPPack\Component\Hook\Attribute\SiteHealth\Action` and `WPPack\Component\Hook\Attribute\SiteHealth\Filter`. For usage, see [Hook](README.md).

## Actions

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[SiteHealthScheduledCheckAction]` | `wp_site_health_scheduled_check` | Run on the cron event of the scheduled Site Health check |

## Filters

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[SiteHealthNavigationTabsFilter]` | `site_health_navigation_tabs` | Change the tabs of the Site Health screen |
| `#[SiteHealthTestsFilter]` | `site_status_tests` | Change the list of tests |
| `#[SiteHealthDebugInfoFilter]` | `debug_information` | Change the debug information on the Info tab |

## Notes

The following hooks have no dedicated attribute, so use the generic `#[Action]` / `#[Filter]`.

- `site_health_tab_content`: output the content of an added tab
- `site_status_test_result`: change the result of an individual test

## Example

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
