# Setting named hook attributes

English | [日本語](../../ja/components/hook/setting.md)

> Recommended location for subscribers that use named hooks: `src/Setting/Subscriber/`

## #[SettingsPageAction(page: string, priority?: int)]

**WordPress hook:** `settings_page_{$page}`

An action that runs when the body of a page under the "Settings" menu is output. Specify the menu slug of the page in `page` (the prefix `settings_page_` is added automatically).

```php
use WPPack\Component\Hook\Attribute\Setting\Action\SettingsPageAction;

class SettingsPageManager
{
    #[SettingsPageAction(page: 'my-plugin')]
    public function onSettingsPageRender(): void
    {
        echo '<p>' . esc_html__('Settings are cached for one hour.', 'my-plugin') . '</p>';
    }
}
```

For work that must happen before output, such as adding help tabs or setting screen options, use the `load-settings_page_{$page}` hook. It has no dedicated attribute, so register it with the generic `#[Action('load-settings_page_my-plugin')]`.

## #[SettingsErrorsAction(priority?: int)]

**WordPress hook:** `settings_errors`

An action that runs when the `settings_errors` hook is fired. WordPress core does not fire this hook (`settings_errors()` is the name of a core function). The method runs only if other code fires the hook.
