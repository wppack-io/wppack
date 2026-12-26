# Setting

[English](../../../components/setting/README.md) | 日本語

設定ページをクラスとして定義し、WordPress の Settings API に登録するコンポーネントです。入力欄の表示、値のサニタイズと検証、保存を行います。

## 目的別の案内

| 目的 | ページ |
|---|---|
| 設定ページを定義し、登録する | このページの[最初の設定ページを作成する](#最初の設定ページを作成する) |
| 入力欄の種類を調べる | このページの[フィールドを定義する](#フィールドを定義する) |
| 入力された値を検証する | このページの[値をサニタイズ、検証する](#値をサニタイズ検証する) |
| メニューの位置と権限を指定する | このページの[メニューと権限を指定する](#メニューと権限を指定する) |
| ページや入力欄の HTML を変更する | [表示のカスタマイズ](customization.md) |
| React で設定画面を作成する | [React の画面](../admin/react.md#設定画面を作成する) |
| 設定ページのフックを使用する | [Setting Named Hook アトリビュート](../hook/setting.md) |
| 引数、メソッド、クラスを調べる | [リファレンス](reference.md) |

## インストール

```bash
composer require wppack/setting
```

## 最初の設定ページを作成する

### 1. クラスを定義する

`AbstractSettingsPage` を継承し、`configure()` でセクションとフィールドを定義します。

```php
use WPPack\Component\Setting\AbstractSettingsPage;
use WPPack\Component\Setting\Attribute\AsSettingsPage;
use WPPack\Component\Setting\SettingsConfigurator;

#[AsSettingsPage(
    slug: 'my-plugin',
    label: 'My Plugin Settings',
    menuLabel: 'My Plugin',
    optionName: 'my_plugin_options',
)]
final class MyPluginSettings extends AbstractSettingsPage
{
    protected function configure(SettingsConfigurator $settings): void
    {
        $settings->section('general', __('General', 'my-plugin'))
            ->text('api_key', __('API Key', 'my-plugin'), placeholder: 'Enter your key')
            ->checkbox('debug', __('Debug Mode', 'my-plugin'), label: 'Enable debug mode')
            ->number('cache_ttl', __('Cache TTL', 'my-plugin'), min: 0, step: 60, description: 'Seconds');
    }
}
```

フィールドの値は、`optionName` で指定した 1 つのオプションに、配列として保存されます。

プラグインでは、設定ページのクラスを `src/Setting/Page/` に配置することを推奨します（[プラグイン開発ガイド](../../guides/plugin-development.md)）。

### 2. ページを登録する

`admin_menu` フックより前に、`SettingsRegistry` に登録します。オプションの読み取りには、[Option](../option/README.md) の `OptionManager` を使用します。

```php
use WPPack\Component\Option\OptionManager;
use WPPack\Component\Setting\SettingsRegistry;

$registry = new SettingsRegistry(new OptionManager());
$registry->register(new MyPluginSettings());
```

`OptionManager` を渡していない場合は、組み込みのフィールドの表示、`getOption()`、`validate()` で `\LogicException` がスローされます。

## フィールドを定義する

`section()` でセクションを追加し、続けてフィールドのメソッドを呼び出します。`section()` の第 3 引数には、見出しの下に HTML を出力する関数を指定できます。

```php
protected function configure(SettingsConfigurator $settings): void
{
    $settings->section('general', 'General Settings')
        ->text('api_key', 'API Key', placeholder: 'Enter your key')
        ->select('log_level', 'Log Level', choices: ['debug' => 'Debug', 'info' => 'Info']);

    $settings->section('advanced', 'Advanced', fn() => print('<p>Description</p>'))
        ->textarea('bio', 'Bio', rows: 5);
}
```

| メソッド | 入力欄 | 固有の引数 |
|---|---|---|
| `text()` | 1 行のテキスト | `default`、`class`、`placeholder` |
| `password()` | パスワード | `class` |
| `url()` | URL | `default`、`class`、`placeholder` |
| `email()` | メールアドレス | `default`、`class`、`placeholder` |
| `number()` | 数値 | `default`、`min`、`max`、`step`、`class` |
| `textarea()` | 複数行のテキスト | `default`、`rows`、`cols`、`class` |
| `checkbox()` | チェックボックス | `label` |
| `select()` | 選択リスト | `choices`（必須）、`default` |
| `radio()` | ラジオボタン | `choices`（必須）、`default` |

すべてのメソッドで、第 1 引数にフィールドの ID、第 2 引数に見出しを指定します。入力欄の説明は、`description` で指定できます。それ以外の入力欄を追加する場合は、[独自のフィールド](customization.md#独自のフィールドを追加する)を定義します。

## 値をサニタイズ、検証する

`sanitize()` で値の型や形式を整え、`validate()` で値を検証します。どちらも省略できます。

```mermaid
flowchart LR
    form["フォームの送信"] --> sanitize["sanitize()<br/>型の変換"] --> validate["validate()<br/>検証と通知"] --> save["オプションに保存"]
```

```php
use WPPack\Component\Setting\ValidationContext;

protected function sanitize(array $input): array
{
    $input['api_key'] = trim((string) ($input['api_key'] ?? ''));
    $input['debug'] = !empty($input['debug']);
    $input['cache_ttl'] = absint($input['cache_ttl'] ?? 0);

    return $input;
}

protected function validate(array $input, ValidationContext $context): array
{
    if ($input['api_key'] === '') {
        $context->error('api_key_required', __('API Key is required.', 'my-plugin'));
        $input['api_key'] = $context->oldValue('api_key', '');
    }

    if ($input['cache_ttl'] < 60) {
        $context->warning('cache_ttl_min', __('Cache TTL must be at least 60 seconds.', 'my-plugin'));
        $input['cache_ttl'] = 60;
    }

    return $input;
}
```

`validate()` が返した値が保存されます。`ValidationContext` では、次の操作を行えます。

| メソッド | 動作 |
|---|---|
| `error($code, $message)` | エラーの通知を表示する |
| `warning($code, $message)` | 警告の通知を表示する |
| `info($code, $message)` | 情報の通知を表示する |
| `oldValue($key, $default = null)` | 保存済みの値を返す |

## メニューと権限を指定する

ページは、デフォルトで「設定」メニューに追加されます。トップレベルのメニューに登録する場合は、`parent` に `null` を指定します。

```php
use WPPack\Component\Role\Attribute\IsGranted;
use WPPack\Component\Setting\AbstractSettingsPage;
use WPPack\Component\Setting\Attribute\AsSettingsPage;

#[AsSettingsPage(
    slug: 'my-plugin',
    label: 'My Plugin',
    parent: null,
    icon: 'dashicons-admin-generic',
    position: 80,
)]
#[IsGranted('manage_options')]
final class MyPluginSettings extends AbstractSettingsPage
{
    // ...
}
```

ページの表示と保存に必要な権限は、[Role](../role/README.md) の `#[IsGranted]` で指定します。指定しない場合は `manage_options` です。

## ネットワーク管理画面に登録する

`scope` と、`SettingsRegistry::register()` の第 2 引数で、マルチサイトのネットワーク管理画面に登録できます。指定方法は、[Admin](../admin/network-admin.md) と同じです。

> [!NOTE]
> ネットワーク管理画面では、標準のフォームで値を保存できません。フォームの送信先の `options.php` が、ネットワーク管理画面には存在しないためです。[`SettingsRenderer::renderForm()`](customization.md#ページと入力欄の-html-を変更する) をオーバーライドし、送信先と保存処理を用意してください。`getOption()` と `ValidationContext::oldValue()` は、ネットワークのオプションではなく、現在のサイトのオプションを読み取ります。
