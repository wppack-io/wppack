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

## #[SiteHealthTestsFilter(priority?: int = 10)]

**WordPress hook:** `site_status_tests`

Changes the list of tests (adds, removes, or changes tests).

```php
use WPPack\Component\Hook\Attribute\SiteHealth\Filter\SiteHealthTestsFilter;

class HealthCheckManager
{
    #[SiteHealthTestsFilter]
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

Changes the result of an individual test. It has no dedicated attribute, so use the generic `#[Filter]`.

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

## #[SiteHealthDebugInfoFilter(priority?: int = 10)]

**WordPress hook:** `debug_information`

Changes the debug information on the Site Health Info tab.

```php
use WPPack\Component\Hook\Attribute\SiteHealth\Filter\SiteHealthDebugInfoFilter;

class DebugInfoProvider
{
    #[SiteHealthDebugInfoFilter]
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

## #[SiteHealthScheduledCheckAction(priority?: int = 10)]

**WordPress hook:** `wp_site_health_scheduled_check`

Runs on the cron event of the scheduled Site Health check.

## Quick reference

```php
// Site Health navigation
#[SiteHealthNavigationTabsFilter(priority?: int = 10)] // site_health_navigation_tabs — change the tabs

// Test management
#[SiteHealthTestsFilter(priority?: int = 10)]          // site_status_tests — change the list of tests
#[Filter('site_status_test_result')]                   // Change a test result (generic attribute)
#[SiteHealthScheduledCheckAction(priority?: int = 10)] // wp_site_health_scheduled_check — scheduled check

// Debug information
#[SiteHealthDebugInfoFilter(priority?: int = 10)]      // debug_information — add debug information
```
