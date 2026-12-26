# 表示のカスタマイズ

[English](../../../components/setting/customization.md) | 日本語

設定ページと入力欄の HTML を変更する方法です。設定ページの作成方法は [Setting](README.md) を参照してください。

| 変更する内容 | 方法 |
|---|---|
| 1 つの入力欄だけを追加する | [`field()` に関数を指定する](#独自のフィールドを追加する) |
| ページの一部や、組み込みの入力欄を変更する | [`SettingsRenderer` を継承する](#ページと入力欄の-html-を変更する) |
| ページ全体をテンプレートで生成する | [`__invoke()` を定義する](#テンプレートを使用する) |

## 独自のフィールドを追加する

`field()` の第 3 引数に、入力欄の HTML を出力する関数を指定します。`name` 属性は、`オプション名[フィールドの ID]` の形式にします。

```php
$settings->section('general', 'General')
    ->field('color', 'Color', function (array $args): void {
        printf(
            '<input type="color" name="%s" value="%s">',
            esc_attr($this->optionName . '[color]'),
            esc_attr($this->getOption('color', '#000000')),
        );
    });
```

## ページと入力欄の HTML を変更する

`SettingsRenderer` を継承し、変更するメソッドをオーバーライドします。独自の種類の入力欄は、メソッドとして追加します。

```php
use WPPack\Component\Setting\AbstractSettingsPage;
use WPPack\Component\Setting\SettingsRenderer;

final class MyPluginRenderer extends SettingsRenderer
{
    // ヘッダーにタブを追加する
    public function renderHeader(AbstractSettingsPage $page): void
    {
        parent::renderHeader($page);
        echo '<nav class="nav-tab-wrapper">';
        echo '<a class="nav-tab nav-tab-active">General</a>';
        echo '<a class="nav-tab">Advanced</a>';
        echo '</nav>';
    }

    // text() の入力欄を変更する
    public function text(array $context): void
    {
        printf(
            '<div class="my-field"><input type="text" id="%s" name="%s" value="%s" /></div>',
            esc_attr($context['id']),
            esc_attr($context['name']),
            esc_attr($context['value']),
        );
    }

    // 独自の種類の入力欄を追加する
    public function wysiwyg(array $context): void
    {
        wp_editor($context['value'], $context['id'], [
            'textarea_name' => $context['name'],
        ]);
    }
}
```

設定ページの `createRenderer()` で、作成したレンダラーを返します。独自の種類の入力欄は、`field()` の第 3 引数にメソッド名を指定して追加します。

```php
use WPPack\Component\Setting\AbstractSettingsPage;
use WPPack\Component\Setting\Attribute\AsSettingsPage;
use WPPack\Component\Setting\SettingsConfigurator;
use WPPack\Component\Setting\SettingsRenderer;

#[AsSettingsPage(slug: 'my-plugin', label: 'My Plugin')]
final class MyPluginSettings extends AbstractSettingsPage
{
    protected function createRenderer(): SettingsRenderer
    {
        return new MyPluginRenderer();
    }

    protected function configure(SettingsConfigurator $settings): void
    {
        $settings->section('general', 'General')
            ->text('api_key', 'API Key')               // MyPluginRenderer::text()
            ->checkbox('debug', 'Debug Mode')          // SettingsRenderer::checkbox()
            ->field('content', 'Content', 'wysiwyg', [ // MyPluginRenderer::wysiwyg()
                'id' => 'content',
                'name' => $this->optionName . '[content]',
                'default' => '',
            ]);
    }
}
```

第 4 引数の配列は、メソッドの `$context` に渡されます。`value` には、`id` に対応する保存済みの値が追加されます。保存されていない場合は、`default` の値が使用されます。`id` と `name` は自動的には設定されないため、必ず指定してください。レンダラーにメソッドがない場合は、`\LogicException` がスローされます。

## テンプレートを使用する

[Templating](../templating/README.md)（`wppack/templating`）のレンダラーを `SettingsRegistry` に渡し、設定ページに `__invoke()` を定義します。

```php
use WPPack\Component\Option\OptionManager;
use WPPack\Component\Setting\SettingsRegistry;

$registry = new SettingsRegistry(new OptionManager(), $renderer); // TemplateRendererInterface の実装
$registry->register(new MyPluginSettings());
```

```php
use WPPack\Component\Setting\AbstractSettingsPage;
use WPPack\Component\Setting\Attribute\AsSettingsPage;
use WPPack\Component\Setting\SettingsConfigurator;

#[AsSettingsPage(slug: 'my-plugin', label: 'My Plugin Settings')]
final class MyPluginSettings extends AbstractSettingsPage
{
    protected function configure(SettingsConfigurator $settings): void
    {
        $settings->section('general', 'General')
            ->text('api_key', 'API Key');
    }

    public function __invoke(): string
    {
        return $this->render('setting/my-plugin.html.twig', [
            'page' => $this,
        ]);
    }
}
```

`__invoke()` を定義すると、`SettingsRenderer::renderPage()` は呼び出されません。テンプレートで、`settings_fields()`、`do_settings_sections()`、`submit_button()` を含むフォームを出力してください。レンダラーを渡していない場合に `render()` を呼び出すと、`\LogicException` がスローされます。

## 通知を表示する

保存の完了と検証の結果は、デフォルトの表示ではどのページにも表示されます。「設定」メニューのページでは WordPress が、それ以外のページでは `SettingsRenderer::renderHeader()` が通知を出力します。

「設定」メニュー以外のページで次のいずれかに該当する場合は、`settings_errors()` を呼び出してください。

- `__invoke()` を定義している
- `renderHeader()` をオーバーライドし、`parent::renderHeader()` を呼び出していない
