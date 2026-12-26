# Sanitizer

[English](../../../components/sanitizer/README.md) | 日本語

入力された値から不正な文字や HTML タグを取り除くコンポーネントです。`sanitize_text_field()` などの WordPress 関数をクラスのメソッドとして提供するため、DI コンテナから注入できます。

出力する値のエスケープには、[Escaper](../escaper/README.md) を使用します。

## 目的別の案内

| 目的 | ページ |
|---|---|
| 入力された値をサニタイズする | このページの[値をサニタイズする](#値をサニタイズする) |
| 値の種類に合うメソッドを調べる | このページの[メソッド](#メソッド) |
| URL の処理を `Escaper` と使い分ける | [Escaper の URL の処理](../escaper/README.md#url-の処理) |
| サニタイズのフックを使用する | [Sanitizer Named Hook アトリビュート](../hook/sanitizer.md) |

## インストール

```bash
composer require wppack/sanitizer
```

## 値をサニタイズする

```php
use WPPack\Component\Sanitizer\Sanitizer;

$sanitizer = new Sanitizer();

$title = $sanitizer->text($_POST['title'] ?? '');
$content = $sanitizer->ksesPost($_POST['content'] ?? '');
$email = $sanitizer->email($_POST['email'] ?? '');
$url = $sanitizer->url($_POST['url'] ?? '');
$filename = $sanitizer->filename($_POST['filename'] ?? '');
```

各メソッドは、対応する WordPress 関数を呼び出します。そのため、`sanitize_text_field` などのフィルターも適用されます。

## メソッド

### テキストと HTML

| メソッド | WordPress 関数 | 処理 |
|---|---|---|
| `text($value)` | `sanitize_text_field()` | HTML タグ、不正な UTF-8、改行、余分な空白を取り除く |
| `textarea($value)` | `sanitize_textarea_field()` | `text()` と同じ処理を行い、改行は残す |
| `ksesPost($value)` | `wp_kses_post()` | 投稿の本文で許可されている HTML タグだけを残す。`<script>`、`<form>` などのタグは取り除くが、タグの内容は残る |
| `kses($value, $allowedHtml)` | `wp_kses()` | 指定した HTML タグだけを残す。`$allowedHtml` は、タグの配列またはコンテキスト名（`'post'`、`'strip'` など） |
| `stripTags($value)` | `wp_strip_all_tags()` | すべての HTML タグを取り除く。`<script>` と `<style>` は、内容も取り除く |

### 形式の決まった値

| メソッド | WordPress 関数 | 処理 |
|---|---|---|
| `email($value)` | `sanitize_email()` | メールアドレスに使用できない文字を取り除く |
| `url($value)` | `esc_url_raw()` | URL のスキームを検証し、使用できない文字を取り除く。HTML エンティティへの変換は行わない |
| `filename($value)` | `sanitize_file_name()` | 特殊文字を取り除き、スペースをハイフンに変換する |
| `mimeType($value)` | `sanitize_mime_type()` | 英数字と `-+*./` 以外の文字を取り除く。形式は検証しない |
| `hexColor($value)` | `sanitize_hex_color()` | `#RRGGBB` または `#RGB` 形式の値を返す。それ以外の値では、空文字列を返す |

### 識別子

| メソッド | WordPress 関数 | 処理 |
|---|---|---|
| `key($value)` | `sanitize_key()` | 小文字に変換し、英数字、ハイフン、アンダースコアだけを残す |
| `title($value)` | `sanitize_title()` | 小文字のハイフン区切りに変換する。アクセント記号は取り除く（`é` は `e`） |
| `slug($value)` | `sanitize_title_with_dashes()` | 小文字のハイフン区切りに変換する。アクセント記号の付いた文字は、パーセントエンコードする |
| `htmlClass($value)` | `sanitize_html_class()` | 英数字、アンダースコア、ハイフンだけを残す |
| `user($value, $strict = false)` | `sanitize_user()` | HTML タグなど、ユーザー名に使用できない文字を取り除く。`$strict` が `true` の場合は、ASCII の英数字、スペース、`_.-@` だけを残す |

### 変換の例

| 呼び出し | 結果 |
|---|---|
| `text('  Hello <script>alert("XSS")</script>  ')` | `Hello` |
| `textarea("line1\nline2<script>XSS</script>")` | `"line1\nline2"` |
| `ksesPost('<p>Hello</p><script>alert("XSS")</script>')` | `<p>Hello</p>alert("XSS")` |
| `kses('<p>Hello</p>', ['p' => []])` | `<p>Hello</p>` |
| `kses('<p>Hello</p>', 'strip')` | `Hello` |
| `stripTags('<p>Hello</p>')` | `Hello` |
| `email('john (doe)@example.com')` | `johndoe@example.com` |
| `url('http://example.com/<script>')` | `http://example.com/script` |
| `filename('my file (1).pdf')` | `my-file-1.pdf` |
| `mimeType('image/png')` | `image/png` |
| `hexColor('#ff0000')` | `#ff0000` |
| `hexColor('invalid')` | 空文字列 |
| `key('My_Option-KEY!')` | `my_option-key` |
| `title('Hello World!')` | `hello-world` |
| `slug('Hello World!')` | `hello-world` |
| `htmlClass('my-class!@#')` | `my-class` |
| `user('john doe!')` | `john doe!` |
| `user('john doe!', true)` | `john doe` |
