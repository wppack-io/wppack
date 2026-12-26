# Templating リファレンス

[English](../../../components/templating/reference.md) | 日本語

テンプレートの検索順序、処理の流れ、クラスと例外の一覧です。使い方は [Templating](README.md) を参照してください。

## テンプレートの検索

`PhpRenderer` は、`TemplateLocator` でテンプレートのファイルを検索します。

1. WordPress の `locate_template()`（子テーマ、親テーマ、`wp-includes/theme-compat/` の順）。WordPress がこの関数を読み込む前は省略する
2. `paths` に指定したディレクトリ（登録順）

[バリアント](php-templates.md#バリアントを指定する)を指定した場合は、次のファイルを左から順に確認します。

| テンプレート名 | バリアント | ファイル |
|---|---|---|
| `partials/card` | なし | `partials/card.php` |
| `partials/card` | `featured` | `partials/card-featured.php`、`partials/card.php` |

手順 1 ですべてのファイルを確認し、見つからない場合だけ手順 2 に進みます。そのため、テーマにある `partials/card.php` は、`paths` のディレクトリにある `partials/card-featured.php` より優先されます。

`TemplateLocator` は、単独でも使用できます。

```php
use WPPack\Component\Templating\TemplateLocator;

$locator = new TemplateLocator([
    get_template_directory() . '/templates',
    __DIR__ . '/fallback-templates',
]);

// ファイルのパスを返す。見つからない場合は null を返す
$file = $locator->locate('partials/card');
$file = $locator->locate('partials/card', 'featured'); // バリアントを指定

// ディレクトリを追加する
$locator->addPath('/additional/path');
```

テンプレート名またはバリアントに `..` か NULL バイトが含まれる場合は、`\InvalidArgumentException` がスローされます。

## PhpRenderer の処理

```mermaid
flowchart TB
    locate["TemplateLocator でファイルを検索"]
    context["TemplateContext（$view）を作成"]
    include["値を変数に展開し、ファイルを読み込んで出力を取得"]
    layout{"レイアウトの指定"}
    section["出力を content セクションに設定し、<br/>レイアウトのファイルを検索"]
    result["HTML を返す"]
    locate --> context --> include --> layout
    layout -->|"あり"| section --> include
    layout -->|"なし"| result
```

## クラス

| クラス | 説明 |
|---|---|
| `TemplateRendererInterface` | レンダラーの共通インターフェース（`render()`、`exists()`、`supports()`） |
| `PhpRenderer` | PHP テンプレートのレンダラー |
| `TemplateContext` | テンプレートの `$view` |
| `TemplateLocator` | テンプレートのファイルの検索 |
| `ChainRenderer` | 複数のレンダラーの併用 |
| `TemplatePart` | `get_template_part()` のラッパー |
| `Bridge\Twig\TwigRenderer` | [Twig](twig-templating.md) テンプレートのレンダラー（`wppack/twig-templating`） |

## 登録されるサービス

`TemplatingServiceProvider` は、次のサービスを登録します。

| サービス | 説明 |
|---|---|
| `Escaper` | [出力のエスケープ](../escaper/README.md)。登録済みの場合は追加しない |
| `TemplateLocator` | `paths` のディレクトリを使用する |
| `PhpRenderer` | 上の 2 つのサービスを使用する |
| `TemplateRendererInterface` | `PhpRenderer` のエイリアス |

## 例外

次の例外は、`\RuntimeException` を継承し、`ExceptionInterface` を実装しています。名前空間は `WPPack\Component\Templating\Exception` です。

| 例外 | 条件 |
|---|---|
| `TemplateNotFoundException` | テンプレートまたはレイアウトが見つからない |
| `RenderingException` | レイアウトの参照が循環している、テンプレートのネストが 20 階層を超えている、値を文字列に変換できない、セクションの中で別のセクションを開始した、開始していないセクションを終了した |
