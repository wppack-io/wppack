# OptionsResolver

[English](../../../components/options-resolver/README.md) | 日本語

配列で渡されたオプションに、デフォルト値の設定、検証、型の変換を行うコンポーネントです。[Symfony の OptionsResolver](https://symfony.com/doc/current/components/options_resolver.html) を継承しているため、そのすべての機能を使用できます。

ショートコードの属性のように、値がすべて文字列で渡される場合でも、指定した型に自動的に変換します。

## 目的別の案内

| 目的 | ページ |
|---|---|
| オプションのデフォルト値と型を指定する | このページの[オプションを定義する](#オプションを定義する) |
| 型の変換の規則を調べる | このページの[型の自動変換](#型の自動変換) |
| 変換後の値をさらに加工する | このページの[独自の変換を追加する](#独自の変換を追加する) |
| ショートコードの属性を定義する | [Shortcode](../shortcode/README.md) |

## インストール

```bash
composer require wppack/options-resolver
```

## オプションを定義する

```php
use WPPack\Component\OptionsResolver\OptionsResolver;

$resolver = new OptionsResolver();

// デフォルト値
$resolver->setDefaults([
    'count' => 5,
    'enabled' => false,
    'style' => 'primary',
]);

// 必須のオプション
$resolver->setRequired('title');

// 型。文字列は自動的に変換される
$resolver->setAllowedTypes('count', 'int');
$resolver->setAllowedTypes('enabled', 'bool');

// 許可する値
$resolver->setAllowedValues('style', ['primary', 'secondary', 'danger']);

$options = $resolver->resolve([
    'title' => 'Hello',
    'count' => '10',
    'enabled' => 'yes',
]);
// ['count' => 10, 'enabled' => true, 'style' => 'primary', 'title' => 'Hello']
```

## 型の自動変換

`setAllowedTypes()` に次の型を 1 つだけ指定すると、文字列の値が変換されます。

| 型 | 変換 |
|---|---|
| `'int'` | `(int)` によるキャスト |
| `'float'` | `(float)` によるキャスト |
| `'bool'` | `'true'`、`'1'`、`'yes'` は `true`、それ以外は `false`。大文字と小文字は区別しない |

次の場合は変換されません。

- 型を配列で指定した場合（`['int', 'string']` など）
- 上の表にない型を指定した場合。`'string'`、別名の `'integer'` や `'boolean'`、`'int|string'` も含む
- 値がすでに指定した型の場合

変換は、Symfony の OptionsResolver のノーマライザーとして登録されます。型の検証はノーマライザーより先に実行されるため、変換する型には文字列も許可されます。

## 独自の変換を追加する

`addNormalizer()` で、値を変換する関数を追加します。ノーマライザーは登録した順に実行されます。`setAllowedTypes()` の後に追加すると、型を変換した後の値を受け取ります。

```php
use WPPack\Component\OptionsResolver\OptionsResolver;

$resolver = new OptionsResolver();
$resolver->setDefaults(['count' => 0]);
$resolver->setAllowedTypes('count', 'int');
$resolver->addNormalizer('count', static fn($resolver, $value) => max(1, $value));

$options = $resolver->resolve(['count' => '0']); // '0' → 0（型の変換） → 1（max）
// ['count' => 1]
```

`setNormalizer()` は、登録済みのノーマライザーを置き換えます。`setAllowedTypes()` の後に呼び出すと、型は自動的に変換されません。
