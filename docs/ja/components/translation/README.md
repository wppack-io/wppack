# Translation

[English](../../../components/translation/README.md) | 日本語

翻訳した文字列を取得するコンポーネントです。`__()`、`_n()` などの関数をクラスのメソッドとして提供するため、テキストドメインを 1 か所で指定し、DI コンテナから注入できます。

## 目的別の案内

| 目的 | ページ |
|---|---|
| 翻訳した文字列を取得する | このページの[文字列を翻訳する](#文字列を翻訳する) |
| 翻訳する文字列を 1 つのクラスにまとめる | このページの[翻訳クラスを定義する](#翻訳クラスを定義する) |
| 翻訳ファイルを読み込む | [Kernel の翻訳を読み込む](../kernel/plugins-and-themes.md#翻訳を読み込む) |
| 翻訳とロケールのフックを使用する | [Translation Named Hook アトリビュート](../hook/translation.md) |

## インストール

```bash
composer require wppack/translation
```

## 文字列を翻訳する

テキストドメインを `Translator` に渡します。

```php
use WPPack\Component\Translation\Translator;

$translator = new Translator('my-plugin');

$text = $translator->translate('Hello');

// 数に応じて単数形と複数形を選択する
$text = sprintf($translator->plural('%d comment', '%d comments', $count), $count);

// 同じ語に、文脈ごとの翻訳を使用する
$text = $translator->translateWithContext('Post', 'verb');

// 翻訳した文字列を HTML 用にエスケープする
$html = $translator->escHtml('Save & Continue');
```

| メソッド | WordPress 関数 | 説明 |
|---|---|---|
| `translate($text)` | `__()` | 翻訳を返す |
| `echo($text)` | `_e()` | 翻訳を出力する |
| `plural($single, $plural, $count)` | `_n()` | 数に応じた翻訳を返す |
| `translateWithContext($text, $context)` | `_x()` | 文脈を指定して、翻訳を返す |
| `pluralWithContext($single, $plural, $count, $context)` | `_nx()` | 文脈を指定して、数に応じた翻訳を返す |
| `escHtml($text)` | `esc_html__()` | 翻訳を HTML 用にエスケープして返す |
| `escAttr($text)` | `esc_attr__()` | 翻訳を HTML 属性用にエスケープして返す |

## 翻訳クラスを定義する

`Translator` を継承すると、翻訳する文字列をメソッドとして定義できます。テキストドメインは、[Kernel](../kernel/README.md)（`wppack/kernel`）の `#[TextDomain]` で指定します。

```php
use WPPack\Component\Kernel\Attribute\TextDomain;
use WPPack\Component\Translation\Translator;

#[TextDomain(domain: 'my-shop')]
final class ShopTranslator extends Translator
{
    public function productCount(int $count): string
    {
        return sprintf(
            $this->plural('%s product', '%s products', $count),
            number_format_i18n($count),
        );
    }

    public function price(float $amount): string
    {
        return sprintf($this->translate('Price: %s'), number_format_i18n($amount, 2));
    }

    public function addToCart(): string
    {
        return $this->translate('Add to Cart');
    }

    public function orderStatus(string $status): string
    {
        return match ($status) {
            'pending' => $this->translate('Pending'),
            'processing' => $this->translate('Processing'),
            'completed' => $this->translate('Completed'),
            'cancelled' => $this->translate('Cancelled'),
            default => $this->translate('Unknown'),
        };
    }
}
```

コンストラクタの引数でも指定できます。両方を指定した場合は、引数を使用します。どちらもない場合は、`\LogicException` がスローされます。指定したテキストドメインは、`$translator->domain` で取得できます。

> [!NOTE]
> `Translator` に付けた `#[TextDomain]` では、翻訳ファイルは読み込まれません。翻訳ファイルを読み込むには、プラグインのクラスにも [`#[TextDomain]` を付けます](../kernel/plugins-and-themes.md#翻訳を読み込む)。

### テンプレートで使用する

```php
<?php $t = $container->get(ShopTranslator::class); ?>
<div class="product">
    <h2><?php echo $t->escHtml('Featured Products'); ?></h2>
    <p><?php echo esc_html($t->productCount($total)); ?></p>

    <button type="button">
        <?php echo esc_html($t->addToCart()); ?>
    </button>
</div>
```

### サービスで使用する

翻訳クラスをコンストラクタで受け取ります。

```php
use WPPack\Component\Hook\Attribute\Admin\Action\AdminNoticesAction;
use WPPack\Component\Hook\Attribute\AsHookSubscriber;

#[AsHookSubscriber]
final class ShopAdmin
{
    public function __construct(
        private readonly ShopTranslator $translator,
    ) {}

    #[AdminNoticesAction]
    public function showNotice(): void
    {
        printf(
            '<div class="notice notice-success"><p>%s</p></div>',
            $this->translator->escHtml('Shop settings updated.'),
        );
    }
}
```
