# Twig

[English](../../../components/templating/twig-templating.md) | 日本語

Twig のテンプレートを `TemplateRendererInterface` で使用するパッケージです。[PHP テンプレート](php-templates.md)と併用できます。

## インストール

```bash
composer require wppack/twig-templating
```

## テンプレートを表示する

`TwigEnvironmentFactory` で `Twig\Environment` を作成し、`TwigRenderer` に渡します。

```php
use WPPack\Component\Templating\Bridge\Twig\Extension\WordPressExtension;
use WPPack\Component\Templating\Bridge\Twig\TwigEnvironmentFactory;
use WPPack\Component\Templating\Bridge\Twig\TwigRenderer;

$factory = new TwigEnvironmentFactory(
    paths: [get_template_directory() . '/templates'],
    extensions: [new WordPressExtension()],
);

$renderer = new TwigRenderer($factory->create());

$html = $renderer->render('pages/about', ['title' => 'About Us']); // pages/about.html.twig
```

テンプレート名が `.twig` で終わらない場合は、`.html.twig` が追加されます。

| テンプレート名 | ファイル |
|---|---|
| `pages/about` | `pages/about.html.twig` |
| `pages/about.twig` | `pages/about.twig` |
| `pages/about.html.twig` | `pages/about.html.twig` |

## WordPress の関数を使用する

`WordPressExtension` を追加すると、テンプレートで次の関数とフィルターを使用できます。

```twig
<!DOCTYPE html>
<html {{ language_attributes() }}>
<head>
    {{ wp_head() }}
</head>
<body {{ body_class() }}>
    {% block content %}{% endblock %}
    {{ wp_footer() }}
</body>
</html>
```

### 関数

`wp_head()`、`wp_footer()`、`body_class()`、`language_attributes()` は、同名の WordPress 関数の出力を返します。引数は指定できません。

### フィルター

| フィルター | 呼び出すメソッド | 例 |
|---|---|---|
| `esc_html` | `Escaper::html()` | `{{ title\|esc_html }}` |
| `esc_attr` | `Escaper::attr()` | `{{ value\|esc_attr }}` |
| `esc_url` | `Escaper::url()` | `{{ url\|esc_url }}` |
| `esc_js` | `Escaper::js()` | `{{ name\|esc_js }}` |
| `esc_textarea` | `Escaper::textarea()` | `{{ text\|esc_textarea }}` |
| `wp_kses_post` | `Sanitizer::ksesPost()` | `{{ content\|wp_kses_post }}` |

[`Escaper`](../escaper/README.md) と [`Sanitizer`](../sanitizer/README.md) は、`WordPressExtension` のコンストラクタで差し替えられます。

## Twig のオプションを指定する

`options` には、`Twig\Environment` のオプションを指定します。

```php
use WPPack\Component\Templating\Bridge\Twig\Extension\WordPressExtension;
use WPPack\Component\Templating\Bridge\Twig\TwigEnvironmentFactory;

$factory = new TwigEnvironmentFactory(
    paths: ['/custom/templates'],
    options: [
        'debug' => true,
        'cache' => '/tmp/twig-cache',
    ],
    extensions: [new WordPressExtension()],
);
```

次のオプションは、Twig とは別にデフォルト値を設定しています。`options` で変更できます。

| オプション | デフォルト | 説明 |
|---|---|---|
| `autoescape` | `'html'` | 出力を自動的にエスケープする |
| `strict_variables` | `true` | 未定義の変数を参照すると、例外をスローする |

## DI コンテナに登録する

`TwigTemplatingServiceProvider` を追加します。PHP テンプレートと併用する場合は、`TemplatingServiceProvider` の後に追加してください。`PhpRenderer` の有無を、登録時に確認するためです。

```php
use WPPack\Component\Templating\Bridge\Twig\DependencyInjection\TwigTemplatingServiceProvider;
use WPPack\Component\Templating\DependencyInjection\TemplatingServiceProvider;

$builder->addServiceProvider(new TemplatingServiceProvider(
    paths: [get_template_directory() . '/templates'],
));
$builder->addServiceProvider(new TwigTemplatingServiceProvider(
    paths: [get_template_directory() . '/templates'],
));
```

`TemplateRendererInterface` で取得できるレンダラーは、登録の内容によって異なります。

| `TemplatingServiceProvider` | `useChainRenderer` | `TemplateRendererInterface` |
|---|---|---|
| 追加済み | `true` | `ChainRenderer`（`PhpRenderer`、`TwigRenderer` の順） |
| 追加済み | `false` | `TwigRenderer` |
| なし | （影響しない） | `TwigRenderer` |

| 引数 | デフォルト | 説明 |
|---|---|---|
| `paths` | `[]` | テンプレートを検索するディレクトリ |
| `twigOptions` | `[]` | [Twig のオプション](#twig-のオプションを指定する) |
| `useChainRenderer` | `true` | `PhpRenderer` が登録されている場合に、`ChainRenderer` で併用する |

## リファレンス

### テンプレートの検索順序

1. 子テーマのディレクトリ
2. 親テーマのディレクトリ
3. `paths` に指定したディレクトリ

`paths` に存在しないディレクトリを指定すると、`TwigEnvironmentFactory::create()` で `Twig\Error\LoaderError` がスローされます。

### 登録されるサービス

| サービス | 説明 |
|---|---|
| `WordPressExtension` | WordPress の関数とフィルターを追加する拡張 |
| `TwigEnvironmentFactory` | `Twig\Environment` のファクトリ |
| `Twig\Environment` | ファクトリで作成した Twig の環境 |
| `TwigRenderer` | Twig テンプレートのレンダラー |
| `ChainRenderer` | `PhpRenderer` と併用する場合だけ登録される |
| `TemplateRendererInterface` | `ChainRenderer` または `TwigRenderer` のエイリアス |

### 例外

`TwigRenderer::render()` は、Twig の例外を [Templating の例外](reference.md#例外)に変換します。

| Twig の例外 | スローされる例外 |
|---|---|
| `Twig\Error\LoaderError` | `TemplateNotFoundException` |
| `Twig\Error\RuntimeError` | `RenderingException` |
| `Twig\Error\SyntaxError` | `RenderingException` |
