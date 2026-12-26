# Setting Named Hook アトリビュート

[English](../../../components/hook/setting.md) | 日本語

「設定」メニューのページのフックに対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\Setting\Action` です。使い方は [Hook](README.md) を参照してください。

## アクション

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[SettingsPageAction(string $page)]` | `settings_page_{page}` | 「設定」メニューのページの本文を出力する |

## 使用上の補足

`page` にはページのメニュースラッグを指定します。

ヘルプタブの追加や表示オプションの設定など、出力前の処理には `load-settings_page_{page}` フックを使用します。専用のアトリビュートはないため、`#[Action('load-settings_page_my-plugin')]` のように登録します。

## 例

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
