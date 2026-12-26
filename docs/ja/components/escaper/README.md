# Escaper

[English](../../../components/escaper/README.md) | 日本語

出力する値を、HTML、属性、URL などの出力先に合わせてエスケープするコンポーネントです。`esc_html()` などの WordPress 関数をクラスのメソッドとして提供するため、DI コンテナから注入できます。

入力された値のサニタイズには、[Sanitizer](../sanitizer/README.md) を使用します。

## 目的別の案内

| 目的 | ページ |
|---|---|
| 値をエスケープする | このページの[値をエスケープする](#値をエスケープする) |
| 出力先に合うメソッドを調べる | このページの[メソッド](#メソッド) |
| URL の処理を `Sanitizer` と使い分ける | このページの [URL の処理](#url-の処理) |
| エスケープ関数のフックを使用する | [Escaper Named Hook アトリビュート](../hook/escaper.md) |

## インストール

```bash
composer require wppack/escaper
```

## 値をエスケープする

```php
use WPPack\Component\Escaper\Escaper;

$escaper = new Escaper();

echo '<p>' . $escaper->html($title) . '</p>';
echo '<input value="' . $escaper->attr($value) . '">';
echo '<a href="' . $escaper->url($url) . '">Link</a>';
echo '<script>var name = "' . $escaper->js($name) . '";</script>';
echo '<textarea>' . $escaper->textarea($text) . '</textarea>';
```

出力先を文字列で指定する場合は、`escape()` を使用します。

```php
$escaper->escape($value, 'attr');
```

## メソッド

| メソッド | WordPress 関数 | 用途 | 処理 |
|---|---|---|---|
| `html($value)` | `esc_html()` | HTML のテキスト | `&`、`<`、`>`、`"`、`'` を HTML エンティティに変換する |
| `attr($value)` | `esc_attr()` | HTML の属性値 | `html()` と同じ文字を変換する |
| `url($value)` | `esc_url()` | `href`、`src` 属性の URL | URL のスキームを検証し、`&` などを HTML エンティティに変換する |
| `js($value)` | `esc_js()` | インラインの JavaScript の文字列リテラル | `'` と改行をエスケープし、バックスラッシュを取り除き、`&`、`<`、`>`、`"` を HTML エンティティに変換する |
| `textarea($value)` | `esc_textarea()` | `<textarea>` の内容 | `html()` と同じ文字に加えて、既存の HTML エンティティも変換する |
| `escape($value, $strategy = 'html')` | なし | 上のメソッドを名前で指定する | `html`、`attr`、`url`、`js`、`textarea` のメソッドを呼び出す。それ以外の値では、`\InvalidArgumentException` がスローされる |

変換の例は、次のとおりです。

| 呼び出し | 結果 |
|---|---|
| `html('<script>alert("XSS")</script>')` | `&lt;script&gt;alert(&quot;XSS&quot;)&lt;/script&gt;` |
| `attr('" onclick="alert(1)')` | `&quot; onclick=&quot;alert(1)` |
| `url('http://example.com/?a=1&b=2')` | `http://example.com/?a=1&#038;b=2` |
| `js('He said "hello"')` | `He said &quot;hello&quot;` |
| `textarea('&lt;b&gt; <b>')` | `&amp;lt;b&amp;gt; &lt;b&gt;` |

## URL の処理

HTML に出力する URL には `Escaper::url()`、それ以外の用途の URL には `Sanitizer::url()` を使用します。

| メソッド | WordPress 関数 | 用途 | `http://example.com/?a=1&b=2` の結果 |
|---|---|---|---|
| `Escaper::url()` | `esc_url()` | HTML への出力 | `http://example.com/?a=1&#038;b=2` |
| `Sanitizer::url()` | `esc_url_raw()` | データベースへの保存、リダイレクト、API リクエスト | `http://example.com/?a=1&b=2` |
