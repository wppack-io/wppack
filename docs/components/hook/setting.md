# Setting named hook attributes

English | [日本語](../../ja/components/hook/setting.md)

Attributes for the hooks of the pages under the "Settings" menu. The namespace is `WPPack\Component\Hook\Attribute\Setting\Action`. For usage, see [Hook](README.md).

## Actions

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[SettingsPageAction(string $page)]` | `settings_page_{page}` | Output the body of a page under the "Settings" menu |

## Notes

`page` is the menu slug of the page.

For work that must happen before output, such as adding help tabs or setting screen options, use the `load-settings_page_{page}` hook. It has no dedicated attribute, so register it with, for example, `#[Action('load-settings_page_my-plugin')]`.

## Example

```php
use WPPack\Component\Hook\Attribute\Setting\Action\SettingsPageAction;

final class SettingsPageSubscriber
{
    #[SettingsPageAction('my-plugin')]
    public function renderNote(): void
    {
        echo '<p>' . esc_html__('Settings are cached for one hour.', 'my-plugin') . '</p>';
    }
}
```
