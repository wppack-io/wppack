# SiteHealth named hook attributes

English | [日本語](../../ja/components/hook/site-health.md)

> Recommended location for subscribers that use named hooks: `src/SiteHealth/Subscriber/`

## #[SiteHealthNavigationTabsFilter(priority?: int = 10)]

**WordPress hook:** `site_health_navigation_tabs`

Changes the tabs of the Site Health screen. Output the content of an added tab with the `site_health_tab_content` action.

```php
use WPPack\Component\Hook\Attribute\Action;
use WPPack\Component\Hook\Attribute\SiteHealth\Filter\SiteHealthNavigationTabsFilter;

class SiteHealthTab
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
}
```

The hooks for tests and debug information (`site_status_tests`, `site_status_test_result`, `debug_information`) have no dedicated attributes. Use the generic `#[Filter]`.

## #[Filter('site_status_tests')]

**WordPress hook:** `site_status_tests`

Changes the list of tests (adds, removes, or changes tests).

```php
use WPPack\Component\Hook\Attribute\Filter;

class HealthCheckManager
{
    #[Filter('site_status_tests')]
    public function modifyTests(array $tests): array
    {
        // Exclude a core test that is not needed
        unset($tests['direct']['php_extensions']);

        return $tests;
    }
}
```

## #[Filter('site_status_test_result')]

**WordPress hook:** `site_status_test_result`

Changes the result of an individual test.

```php
use WPPack\Component\Hook\Attribute\Filter;

class HealthCheckModifier
{
    #[Filter('site_status_test_result')]
    public function modifyTestResult(array $result): array
    {
        if ($result['test'] === 'php_version' && $result['status'] === 'recommended') {
            $result['actions'] .= '<p>' . __('Contact hosting provider for PHP upgrade.', 'my-plugin') . '</p>';
        }

        return $result;
    }
}
```

## #[Filter('debug_information')]

**WordPress hook:** `debug_information`

Changes the debug information on the Site Health Info tab.

```php
use WPPack\Component\Hook\Attribute\Filter;

class DebugInfoProvider
{
    #[Filter('debug_information')]
    public function addDebugInfo(array $info): array
    {
        $info['my-plugin'] = [
            'label' => __('My Plugin', 'my-plugin'),
            'fields' => [
                'version' => [
                    'label' => 'Version',
                    'value' => MY_PLUGIN_VERSION,
                ],
            ],
        ];

        return $info;
    }
}
```

## Hooks that core does not fire

WordPress core does not fire the hooks of the following attributes. Methods with these attributes run only if other code fires the hooks.

| Attribute | WordPress hook |
|--------------|----------------|
| `SiteHealthCheckCompleteAction` | `site_health_check_complete` |
| `SiteHealthScheduledCheckAction` | `site_health_scheduled_check` |
| `PreSiteHealthCheckFilter` | `pre_site_health_check` |
| `SiteHealthCronScheduleFilter` | `site_health_cron_schedule` |
| `SiteHealthDebugInfoFilter` | `site_health_debug_info` |
| `SiteHealthHttpsStatusTestFilter` | `site_health_https_status_test` |
| `SiteHealthPhpVersionTestFilter` | `site_health_php_version_test` |
| `SiteHealthSqlServerTestFilter` | `site_health_sql_server_test` |
| `SiteHealthStatusFilter` | `site_health_status` |
| `SiteHealthTestsFilter` | `site_health_tests` |

The cron event of the scheduled core check is `wp_site_health_scheduled_check`. Subscribe to it with the generic `#[Action('wp_site_health_scheduled_check')]`.

## Quick reference

```php
// Site Health navigation
#[SiteHealthNavigationTabsFilter(priority?: int = 10)] // site_health_navigation_tabs — change the tabs

// Test management (generic attributes)
#[Filter('site_status_tests')]                         // Change the list of tests
#[Filter('site_status_test_result')]                   // Change a test result

// Debug information (generic attribute)
#[Filter('debug_information')]                         // Add debug information
```
