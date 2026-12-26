# PHP テンプレート

[English](../../../components/templating/php-templates.md) | 日本語

`PhpRenderer` で使用するテンプレートの書き方です。レンダラーの作成方法は [Templating](README.md) を参照してください。

テンプレートの中では、`$view` のメソッドで次の機能を使用します。

| 機能 | メソッド |
|---|---|
| [エスケープ](#値を出力する) | `e()`、`raw()` |
| [レイアウト](#レイアウトを使用する) | `layout()`、`section()` |
| [セクション](#セクションを定義する) | `start()`、`stop()` |
| [部品の読み込み](#部品を読み込む) | `include()` |

## 値を出力する

`render()` に渡した配列のキーが、変数名になります。`view` というキーは無視され、`$view` は上書きされません。

### エスケープして出力する

`$view->e()` は、出力する場所に合わせて値をエスケープします。`<?= $title ?>` のような直接の出力は、エスケープされません。

```php
<!-- HTML（デフォルト） -->
<h1><?= $view->e($title) ?></h1>

<!-- 属性 -->
<input value="<?= $view->e($value, 'attr') ?>">

<!-- URL -->
<a href="<?= $view->e($url, 'url') ?>">Link</a>

<!-- JavaScript -->
<script>var name = '<?= $view->e($name, 'js') ?>';</script>

<!-- textarea -->
<textarea><?= $view->e($text, 'textarea') ?></textarea>
```

それ以外の種類を指定すると、`\InvalidArgumentException` がスローされます。エスケープの内容は [Escaper](../escaper/README.md) を参照してください。

### エスケープせずに出力する

エスケープ済みの HTML や、信頼できる HTML は、`$view->raw()` で出力します。

```php
<div class="content"><?= $view->raw($trustedHtml) ?></div>
```

### 値の変換

`e()` と `raw()` は、値を次のように文字列へ変換します。

| 型 | 変換結果 |
|---|---|
| `null` | 空文字列 |
| `string` | 変換しない |
| `int`、`float`、`Stringable` | `(string)` によるキャスト |
| `bool` | `true` は `'1'`、`false` は空文字列 |
| 配列、`Stringable` 以外のオブジェクト | `RenderingException` がスローされる |

## レイアウトを使用する

ページに共通する HTML をレイアウトに記述します。レイアウトでは、`$view->section('content')` でページの内容を出力します。

```php
<!-- layouts/base.php -->
<html>
<head>
    <title><?= $view->e($title ?? 'My Site') ?></title>
</head>
<body>
    <?= $view->section('content') ?>
</body>
</html>
```

ページのテンプレートでは、`$view->layout()` でレイアウトを指定します。

```php
<!-- pages/about.php -->
<?php $view->layout('layouts/base'); ?>
<article>
    <h1><?= $view->e($title) ?></h1>
    <p><?= $view->e($description) ?></p>
</article>
```

`pages/about` を表示した結果は、次のとおりです。レイアウトには、ページと同じ値が渡されます。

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

### レイアウトをネストする

レイアウトから、別のレイアウトを指定できます。`section()` の第 2 引数は、セクションが定義されていない場合に出力する HTML です。

```php
<!-- layouts/two-column.php -->
<?php $view->layout('layouts/base'); ?>
<div class="main"><?= $view->section('content') ?></div>
<div class="sidebar"><?= $view->section('sidebar', '<p>No sidebar content.</p>') ?></div>
```

レイアウトの参照が循環すると、`RenderingException` がスローされます。

## セクションを定義する

`$view->start()` と `$view->stop()` で囲んだ部分は、名前付きのセクションとして保存され、レイアウトの任意の位置に出力できます。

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

セクションはネストできません。セクションの中で `start()` を呼び出すと、`RenderingException` がスローされます。

## 部品を読み込む

`$view->include()` は、別のテンプレートの HTML を返します。読み込まれたテンプレートで使用できるのは、第 2 引数で渡した値だけです。

```php
<div class="cards">
    <?php foreach ($posts as $post): ?>
        <?= $view->include('partials/card', [
            'title' => $post->post_title,
            'body' => $post->post_excerpt,
        ]) ?>
    <?php endforeach; ?>
</div>
```

## バリアントを指定する

バリアントを指定すると、`{テンプレート名}-{バリアント}.php` を優先して使用します。ファイルがない場合は、`{テンプレート名}.php` を使用します。

| 呼び出し | 指定する引数 |
|---|---|
| `$renderer->render()`、`$renderer->display()`、`$view->include()` | 第 3 引数 |
| `$renderer->exists()`、`$view->layout()` | 第 2 引数 |

```php
// partials/card-featured.php、なければ partials/card.php
$renderer->render('partials/card', ['title' => 'Hello'], 'featured');
```

## WordPress の関数を使用する

テンプレートでは、WordPress のテンプレート関数を通常どおり呼び出せます。直接出力する関数の出力も、`render()` の戻り値に含まれます。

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

`get_header()` と `get_footer()` の代わりに、レイアウトを使用することもできます。両方の書き方を、1 つのテーマで併用できます。

| WordPress 関数 | テンプレートでの書き方 |
|---|---|
| `get_header()`、`get_footer()` | そのまま呼び出すか、`$view->layout()` に置き換える |
| `get_template_part()` | そのまま呼び出すか、`$view->include()` に置き換える。`$view` を使用できるのは、`include()` で読み込んだテンプレートだけ |
| `wp_head()`、`wp_footer()` | レイアウトで呼び出す |
| `get_sidebar()`、`dynamic_sidebar()`、`the_content()`、`the_title()`、`have_posts()`、`the_post()` | そのまま呼び出す |
