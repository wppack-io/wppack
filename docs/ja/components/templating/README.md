# Templating コンポーネント

[English](../../../components/templating/README.md) | 日本語

**パッケージ:** `wppack/templating`
**名前空間:** `WPPack\Component\Templating\`
**Category:** Presentation

Templating コンポーネントは、PHP テンプレートをレンダリングするためのエンジンです。レイアウト継承、セクション、エスケープヘルパー、パーシャルインクルードを提供し、Plates / Symfony PhpEngine のパターンに倣った設計です。エンジン非依存のインターフェース（`TemplateRendererInterface`）で抽象化されており、[Twig ブリッジ](twig-templating.md)と組み合わせられます。

## インストール

```bash
composer require wppack/templating
```

## このコンポーネントの機能

- **PHP テンプレートエンジン** — `PhpRenderer` による `include` + `ob_start()` ベースのレンダリング
- **エスケープ** — テンプレート内で `$view->e()` による安全な出力（`wppack/escaper` に委譲）。`<?= $title ?>` のような直接の出力は自動ではエスケープされません
- **レイアウト継承** — Plates パターンの `$view->layout()` / `$view->section()` でテンプレート構造を定義
- **セクション定義** — `$view->start()` / `$view->stop()` でコンテンツブロックをキャプチャ
- **パーシャルインクルード** — `$view->include()` で部品テンプレートを再利用
- **テンプレート検索** — `TemplateLocator` が WordPress テーマディレクトリ + カスタムパスを検索
- **WordPress 完全互換** — テンプレート内で `get_header()` / `the_content()` 等をそのまま呼べる
- **複数エンジン対応** — `ChainRenderer` で `PhpRenderer` と `TwigRenderer` を共存可能
- **DI 統合** — `TemplatingServiceProvider` で登録

## 基本コンセプト

### Before（従来の WordPress）

```php
<?php get_header(); ?>
<div class="content">
    <h1><?php echo esc_html(get_the_title()); ?></h1>
    <div class="meta">
        By <?php echo esc_html(get_the_author()); ?>
        on <?php echo esc_html(get_the_date()); ?>
    </div>
    <div class="content">
        <?php echo wp_kses_post(get_the_content()); ?>
    </div>
</div>
<?php get_footer(); ?>
```

### After（WPPack）

```php
use WPPack\Component\Templating\PhpRenderer;

$renderer = $container->get(PhpRenderer::class);

echo $renderer->render('content/single', [
    'title' => get_the_title(),
    'author' => get_the_author(),
    'date' => get_the_date(),
    'content' => get_the_content(),
]);
```

テンプレートファイル（`content/single.php`）:

```php
<?php $view->layout('layouts/base'); ?>
<article>
    <h1><?= $view->e($title) ?></h1>
    <div class="meta">
        By <?= $view->e($author) ?> on <?= $view->e($date) ?>
    </div>
    <div class="content"><?= $view->raw($content) ?></div>
</article>
```

## クイックスタート

### PhpRenderer の基本使用法

```php
use WPPack\Component\Templating\PhpRenderer;

// テンプレート検索パスを指定してレンダラーを作成
$renderer = new PhpRenderer([
    get_template_directory() . '/templates',
]);

// テンプレートをレンダリング
$html = $renderer->render('partials/card', [
    'title' => 'Hello World',
    'body' => 'This is a card.',
]);

// 直接出力
$renderer->display('partials/card', ['title' => 'Hello']);

// テンプレートの存在チェック
if ($renderer->exists('partials/card')) {
    // ...
}
```

## テンプレート変数とエスケープ

テンプレート内では `$view` が `TemplateContext` インスタンスを参照します。コンテキスト配列のキーがそのまま変数として展開されます。`view` というキーは `$view` を上書きせず、無視されます。

### エスケープ出力 `$view->e()`

```php
<!-- HTML エスケープ（デフォルト） -->
<h1><?= $view->e($title) ?></h1>

<!-- 属性エスケープ -->
<input value="<?= $view->e($value, 'attr') ?>">

<!-- URL エスケープ -->
<a href="<?= $view->e($url, 'url') ?>">Link</a>

<!-- JavaScript エスケープ -->
<script>var name = '<?= $view->e($name, 'js') ?>';</script>

<!-- textarea エスケープ -->
<textarea><?= $view->e($text, 'textarea') ?></textarea>
```

上記以外の戦略名を渡すと `\InvalidArgumentException` がスローされます。

`$view->e()` は `mixed` 型を受け付けます:

| 型 | 変換 |
|---|---|
| `null` | `''`（空文字列） |
| `string` | そのまま |
| `int` / `float` | `(string)` キャスト |
| `bool` | `true→'1'`, `false→''` |
| `Stringable` | `(string)` キャスト |
| `array` / 非Stringableオブジェクト | `RenderingException` |

### 非エスケープ出力 `$view->raw()`

事前にエスケープ済み、または信頼済みコンテンツの出力に使用します。受け付ける型は `$view->e()` と同じです:

```php
<div class="content"><?= $view->raw($trustedHtml) ?></div>
```

## レイアウト継承

Plates パターンの `$view->layout()` でレイアウトを宣言し、子テンプレートの出力を `content` セクションとして注入します。レイアウトには子テンプレートと同じコンテキスト変数が渡されます。

### レイアウトテンプレート（`layouts/base.php`）

```php
<html>
<head>
    <title><?= $view->e($title ?? 'My Site') ?></title>
</head>
<body>
    <?= $view->section('content') ?>
</body>
</html>
```

### 子テンプレート（`pages/about.php`）

```php
<?php $view->layout('layouts/base'); ?>
<article>
    <h1><?= $view->e($title) ?></h1>
    <p><?= $view->e($description) ?></p>
</article>
```

レンダリング結果:

```html
<html>
<head>
    <title>About Us</title>
</head>
<body>
    <article>
        <h1>About Us</h1>
        <p>We are a team of developers.</p>
    </article>
</body>
</html>
```

### ネストされたレイアウト

レイアウトはさらに別のレイアウトを継承できます:

```php
<!-- layouts/two-column.php -->
<?php $view->layout('layouts/base'); ?>
<div class="main"><?= $view->section('content') ?></div>
<div class="sidebar"><?= $view->section('sidebar', 'Default sidebar') ?></div>
```

## セクション定義

`$view->start()` / `$view->stop()` で名前付きセクションをキャプチャし、レイアウトの任意の場所に挿入します。セクションは入れ子にできません（開いたまま `start()` を呼ぶと `RenderingException`）。

```php
<?php $view->layout('layouts/two-column'); ?>

<?php $view->start('sidebar'); ?>
<nav>
    <ul>
        <li><a href="/">Home</a></li>
        <li><a href="/about">About</a></li>
    </ul>
</nav>
<?php $view->stop(); ?>

<article>
    <h1><?= $view->e($title) ?></h1>
    <p><?= $view->e($content) ?></p>
</article>
```

セクションのデフォルト値:

```php
<!-- セクションが定義されていない場合のフォールバック -->
<?= $view->section('sidebar', '<p>No sidebar content.</p>') ?>
```

## パーシャルインクルード

`$view->include()` で別のテンプレートをインクルードします。インクルードされたテンプレートは独自の `TemplateContext` を持ち、渡されたコンテキスト変数のみアクセスできます。第 3 引数で variant を指定できます（`$view->layout()` は第 2 引数）。

```php
<!-- 記事一覧ページ -->
<div class="cards">
    <?php foreach ($posts as $post): ?>
        <?= $view->include('partials/card', [
            'title' => $post->title,
            'body' => $post->excerpt,
        ]) ?>
    <?php endforeach; ?>
</div>
```

パーシャルテンプレート（`partials/card.php`）:

```php
<div class="card">
    <h3><?= $view->e($title) ?></h3>
    <p><?= $view->e($body) ?></p>
</div>
```

## テンプレート検索（TemplateLocator）

`TemplateLocator` はテンプレート名から `.php` ファイルのパスを解決します。`PhpRenderer` が内部で使用します。

### 検索順序

1. **WordPress `locate_template()`** — 子テーマ → 親テーマ → `wp-includes/theme-compat/`。WordPress がこの関数を読み込む前は省略
2. **カスタムパス** — 登録順に検索

候補ファイルはまず 1 ですべて試し、見つからない場合だけ 2 に進みます。そのため、テーマにある `partials/card.php` はカスタムパスの `partials/card-featured.php` より優先されます。

### テンプレート名の解決

| テンプレート名 | variant | 候補ファイル |
|---|---|---|
| `partials/card` | `''` | `partials/card.php` |
| `partials/card` | `'featured'` | `partials/card-featured.php` → `partials/card.php` |
| `layouts/base` | `''` | `layouts/base.php` |

```php
use WPPack\Component\Templating\TemplateLocator;

$locator = new TemplateLocator([
    get_template_directory() . '/templates',
    __DIR__ . '/fallback-templates',
]);

// ファイルパスを取得（見つからなければ null）
$file = $locator->locate('partials/card');
$file = $locator->locate('partials/card', 'featured'); // variant 付き

// パスの追加
$locator->addPath('/additional/path');
```

テンプレート名または variant に `..` か NULL バイトが含まれると `\InvalidArgumentException` がスローされます。

## TemplatePart（get_template_part ラッパー）

WordPress の `get_template_part()` をラップし、出力をキャプチャする機能を追加します。

```php
use WPPack\Component\Templating\TemplatePart;

// 直接出力（get_template_part() と同等）
TemplatePart::render('template-parts/content', 'post');

// データを渡す
TemplatePart::render('template-parts/content', 'post', [
    'show_thumbnail' => true,
]);

// 出力を文字列として取得
$html = TemplatePart::capture('template-parts/card', 'product', [
    'product' => $product,
]);
```

## WordPress 互換性

PhpRenderer は `include` + `ob_start()` を使用するため、テンプレート内で WordPress のテンプレート関数をそのまま呼べます。

```php
<?php get_header(); ?>

<?php if (have_posts()): while (have_posts()): the_post(); ?>
    <article>
        <h2><?= $view->e(get_the_title()) ?></h2>
        <?php the_content(); ?>
    </article>
<?php endwhile; endif; ?>

<?php dynamic_sidebar('main-sidebar'); ?>
<?php get_footer(); ?>
```

### 使い分けガイド

| WordPress 関数 | WPPack 対応 | 備考 |
|---|---|---|
| `get_header()` / `get_footer()` | `$view->layout()` | レイアウト継承で置換可能。直接呼び出しも可 |
| `get_template_part()` | `$view->include()` | PhpRenderer パイプライン経由で `$view` 利用可能 |
| `get_sidebar()` / `dynamic_sidebar()` | そのまま呼び出し | output buffering でキャプチャ |
| `the_content()` / `the_title()` | そのまま呼び出し | 直接出力は ob でキャプチャ |
| `have_posts()` / `the_post()` | そのまま呼び出し | WordPress ループはそのまま |
| `wp_head()` / `wp_footer()` | そのまま呼び出し | レイアウト内で呼ぶ |

### 2 つのスタイルの共存

**スタイル A: WordPress ネイティブ**（既存テーマからの移行向け）

```php
<?php get_header(); ?>
<article><?= $view->e($title) ?></article>
<?php get_footer(); ?>
```

**スタイル B: レイアウト継承**（モダン設計向け）

```php
<?php $view->layout('layouts/base'); ?>
<article><?= $view->e($title) ?></article>
```

どちらも PhpRenderer 内で動作します。段階的な移行が可能です。

## ChainRenderer（複数エンジン対応）

`ChainRenderer` は `supports()` メソッドで振り分けを行い、複数のテンプレートエンジンを統合します。

```php
use WPPack\Component\Templating\Bridge\Twig\TwigRenderer;
use WPPack\Component\Templating\ChainRenderer;
use WPPack\Component\Templating\PhpRenderer;

$chain = new ChainRenderer([
    new PhpRenderer(['/templates']),
    new TwigRenderer($twig), // $twig は Twig\Environment
]);

// supports() が true を返す最初のレンダラーに委譲
$html = $chain->render('pages/about', ['title' => 'About']);
```

どのレンダラーも対応しない場合は `TemplateNotFoundException` がスローされます。`addRenderer()` で後からレンダラーを追加できます。

`TwigRenderer` は `wppack/twig-templating` パッケージが提供します。詳細は [TwigTemplating ブリッジ](twig-templating.md)を参照してください。

## DI 統合

`TemplatingServiceProvider` で PhpRenderer を DI コンテナに登録します。

```php
use WPPack\Component\Templating\DependencyInjection\TemplatingServiceProvider;
use WPPack\Component\Templating\PhpRenderer;
use WPPack\Component\Templating\TemplateRendererInterface;

$builder->addServiceProvider(new TemplatingServiceProvider(
    paths: [
        get_template_directory() . '/templates',
    ],
));

// コンテナから取得
$renderer = $container->get(PhpRenderer::class);

// インターフェース経由でも取得可能
$renderer = $container->get(TemplateRendererInterface::class);
```

### 登録されるサービス

| サービス | 説明 |
|---------|------|
| `Escaper` | 出力エスケープ（既に登録済みの場合はスキップ） |
| `TemplateLocator` | テンプレート検索（paths 引数付き） |
| `PhpRenderer` | PHP テンプレートエンジン（autowire） |
| `TemplateRendererInterface` | PhpRenderer へのエイリアス |

### Twig の追加

`TemplatingServiceProvider` の後に `TwigTemplatingServiceProvider` を登録すると、`TwigRenderer` が登録され、`TemplateRendererInterface` のエイリアスが `ChainRenderer`（`PhpRenderer` + `TwigRenderer`）に切り替わります。`TemplateRendererInterface` を注入しているコードの変更は不要です。

## テスト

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

## アーキテクチャ

```
TemplateRendererInterface         ← エンジン非依存の契約
├── PhpRenderer                   ← PHP テンプレートエンジン
│   ├── TemplateLocator           ← テンプレート検索（locate_template + カスタムパス）
│   ├── TemplateContext           ← テンプレート内の $view（e, raw, layout, section, start, stop, include）
│   └── Escaper                   ← 出力エスケープ（wppack/escaper）
├── ChainRenderer                 ← 複数エンジンへのデリゲート
└── TwigRenderer                  ← Twig ブリッジ（wppack/twig-templating）

TemplatePart                      ← WordPress get_template_part() ラッパー
```

### レンダリングフロー

```mermaid
%%{init: {"flowchart": {"wrappingWidth": 700}}}%%
flowchart TB
    n1["PhpRenderer::render()"]
    n2["TemplateLocator::locate() でファイルパス解決"]
    n1 --> n2
    n3["TemplateContext 生成（Escaper + PhpRenderer 注入）"]
    n2 --> n3
    n4["$view 変数として TemplateContext を渡す"]
    n3 --> n4
    n5["extract() でコンテキスト変数展開"]
    n4 --> n5
    n6["ob_start() → include $file → ob_get_clean()"]
    n5 --> n6
    n7["layoutTemplate がセットされていればレイアウトを再帰レンダリング"]
    n6 --> n7
    n8["結果返却"]
    n7 --> n8
```

## Named Hook アトリビュート

→ [Hook コンポーネントのドキュメント](../hook/templating.md) を参照してください。

## 例外

| 例外 | 説明 |
|-----|------|
| `TemplateNotFoundException` | テンプレートファイルが見つからない |
| `RenderingException` | レンダリング中のエラー（循環レイアウト検出、20 階層を超えるネスト、型変換エラー等） |

どちらも `WPPack\Component\Templating\Exception\` 名前空間にあり、`\RuntimeException` を継承し `ExceptionInterface` を実装します。

## 依存関係

### 必須
- **wppack/escaper** — 出力エスケープ

### 推奨
- **wppack/dependency-injection** — DI コンテナ統合
- **wppack/hook** — Named Hook アトリビュート
- **wppack/twig-templating** — Twig テンプレート
