# Templating

[English](../../../components/templating/README.md) | 日本語

テンプレートファイルに値を渡して、HTML を生成するコンポーネントです。PHP のテンプレートで、レイアウトの継承、部品の読み込み、エスケープを使用できます。[Twig](twig-templating.md) のテンプレートにも対応しています。

```mermaid
flowchart LR
    code["呼び出し元"] -->|"テンプレート名と値"| renderer["TemplateRendererInterface"]
    renderer --> php["PhpRenderer<br/>（.php）"]
    renderer --> twig["TwigRenderer<br/>（.html.twig）"]
    php --> html["HTML"]
    twig --> html
```

## 目的別の案内

| 目的 | ページ |
|---|---|
| 基本的な使い方を知る | このページの[最初のテンプレートを表示する](#最初のテンプレートを表示する) |
| エスケープ、レイアウト、部品を使用する | [PHP テンプレート](php-templates.md) |
| Twig のテンプレートを使用する | [Twig](twig-templating.md) |
| DI コンテナから使用する | このページの[DI コンテナに登録する](#di-コンテナに登録する) |
| `get_template_part()` の出力を文字列で取得する | このページの[テンプレートパーツの出力を取得する](#テンプレートパーツの出力を取得する) |
| 本文とタイトルのフックを使用する | [Templating Named Hook アトリビュート](../hook/templating.md) |
| テンプレートの検索順序、クラス、例外を調べる | [リファレンス](reference.md) |

## インストール

```bash
composer require wppack/templating
```

## 最初のテンプレートを表示する

### 1. テンプレートを作成する

渡した値は、変数として使用できます。出力する値は、`$view->e()` でエスケープします。

```php
<!-- templates/partials/card.php -->
<div class="card">
    <h3><?= $view->e($title) ?></h3>
    <p><?= $view->e($body) ?></p>
</div>
```

### 2. HTML を生成する

テンプレートを検索するディレクトリを `PhpRenderer` に渡します。テンプレート名には、ディレクトリからの相対パスを、拡張子を付けずに指定します。

```php
use WPPack\Component\Templating\PhpRenderer;

$renderer = new PhpRenderer([
    get_template_directory() . '/templates',
]);

// 文字列で取得する
$html = $renderer->render('partials/card', [
    'title' => 'Hello World',
    'body' => 'This is a card.',
]);

// 直接出力する
$renderer->display('partials/card', ['title' => 'Hello World', 'body' => 'This is a card.']);

// テンプレートの有無を確認する
if ($renderer->exists('partials/card')) {
    // ...
}
```

テンプレートが見つからない場合は、`TemplateNotFoundException` がスローされます。

## DI コンテナに登録する

`TemplatingServiceProvider` を追加すると、`TemplateRendererInterface` で `PhpRenderer` を取得できます。

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\Templating\DependencyInjection\TemplatingServiceProvider;
use WPPack\Component\Templating\TemplateRendererInterface;

$builder = new ContainerBuilder();
$builder->addServiceProvider(new TemplatingServiceProvider(
    paths: [get_template_directory() . '/templates'],
));

$container = $builder->compile();
$renderer = $container->get(TemplateRendererInterface::class);
```

コンストラクタの型に `TemplateRendererInterface` を指定すると、後から [Twig を追加](twig-templating.md#di-コンテナに登録する)しても、呼び出し側のコードを変更する必要がありません。

## 複数のエンジンを併用する

`ChainRenderer` は、渡した順にレンダラーを確認し、テンプレートに対応する最初のレンダラーで HTML を生成します。

```php
use WPPack\Component\Templating\Bridge\Twig\TwigRenderer;
use WPPack\Component\Templating\ChainRenderer;
use WPPack\Component\Templating\PhpRenderer;

$chain = new ChainRenderer([
    new PhpRenderer([get_template_directory() . '/templates']),
    new TwigRenderer($twig), // $twig は Twig\Environment
]);

// pages/about.php があれば PhpRenderer、なければ TwigRenderer を使用する
$html = $chain->render('pages/about', ['title' => 'About']);
```

レンダラーは、`addRenderer()` で後から追加できます。対応するレンダラーがない場合は、`TemplateNotFoundException` がスローされます。

## テンプレートパーツの出力を取得する

`TemplatePart` は、WordPress の `get_template_part()` を呼び出します。`capture()` は、出力を文字列で返します。

```php
use WPPack\Component\Templating\TemplatePart;

// 直接出力する（get_template_part() と同じ）
TemplatePart::render('template-parts/content', 'post');

// テンプレートに値を渡す
TemplatePart::render('template-parts/content', 'post', [
    'show_thumbnail' => true,
]);

// 出力を文字列で取得する
$html = TemplatePart::capture('template-parts/card', 'product', [
    'product' => $product,
]);
```

## テストする

テスト用のテンプレートのディレクトリを指定し、生成された HTML を検証します。

```php
use PHPUnit\Framework\TestCase;
use WPPack\Component\Templating\PhpRenderer;

final class TemplateTest extends TestCase
{
    private PhpRenderer $renderer;

    protected function setUp(): void
    {
        $this->renderer = new PhpRenderer([
            __DIR__ . '/Fixtures/templates',
        ]);
    }

    public function testRendersTemplateWithData(): void
    {
        $html = $this->renderer->render('simple', [
            'title' => 'Test Title',
        ]);

        self::assertStringContainsString('Test Title', $html);
    }

    public function testEscapesOutput(): void
    {
        $html = $this->renderer->render('simple', [
            'title' => '<script>alert("xss")</script>',
        ]);

        self::assertStringNotContainsString('<script>', $html);
    }

    public function testRendersWithLayout(): void
    {
        $html = $this->renderer->render('with-layout', [
            'title' => 'Page Title',
        ]);

        self::assertStringContainsString('<html><body>', $html);
        self::assertStringContainsString('Page Title', $html);
    }
}
```
