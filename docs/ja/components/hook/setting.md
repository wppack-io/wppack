# Setting Named Hook アトリビュート

[English](../../../components/hook/setting.md) | 日本語

> Named Hook を使用するサブスクライバーの推奨配置先: `src/Setting/Subscriber/`

## #[SettingsPageAction(page: string, priority?: int)]

**WordPress フック:** `settings_page_{$page}`

「設定」メニュー配下のページの本文が出力される時に実行されるアクション。`page` にはページのメニュースラッグを指定します（接頭辞 `settings_page_` は自動で付きます）。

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

ヘルプタブの追加やスクリーンオプションの設定など、出力前の処理には `load-settings_page_{$page}` フックを使用します。専用のアトリビュートはないため、汎用の `#[Action('load-settings_page_my-plugin')]` で登録します。

## #[SettingsErrorsAction(priority?: int)]

**WordPress フック:** `settings_errors`

`settings_errors` フックの発火時に実行されるアクション。WordPress コアはこのフックを発火しません（`settings_errors()` はコアの関数名です）。ほかのコードが発火した場合にだけ実行されます。
