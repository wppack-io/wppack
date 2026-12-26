# Translation Named Hook アトリビュート

[English](../../../components/hook/translation.md) | 日本語

翻訳とロケールのフックに対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\Translation\Action` と `WPPack\Component\Hook\Attribute\Translation\Filter` です。使い方は [Hook](README.md) を参照してください。

## アクション

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[LoadTextdomainAction]` | `load_textdomain` | テキストドメインの読み込み前に処理を実行する |
| `#[UnloadTextdomainAction]` | `unload_textdomain` | テキストドメインの読み込み解除前に処理を実行する |

## フィルター

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[LocaleFilter]` | `locale` | サイトのロケールを変更する |
| `#[DetermineLocaleFilter]` | `determine_locale` | 現在のリクエストのロケールを変更する |
| `#[GettextFilter]` | `gettext` | 翻訳された文字列を変更する |

## 例

```php
use WPPack\Component\Hook\Attribute\Translation\Filter\GettextFilter;

final class TranslationSubscriber
{
    #[GettextFilter(priority: 20)]
    public function customizeTranslation(string $translation, string $text, string $domain): string
    {
        return $domain === 'my-plugin' && $text === 'Submit' ? 'Send' : $translation;
    }
}
```
