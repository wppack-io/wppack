# トラブルシューティング

[English](../../../components/dependency-injection/troubleshooting.md) | 日本語

## ServiceNotFoundException

`Container::get()` でサービスが見つからない場合にスローされます。

```text
Service "unknown.service" not found.
```

| 原因 | 対処 |
|---|---|
| サービスが登録されていない | [登録を確認する](#サービスの定義を確認する) |
| サービスが非公開である | 設定ファイルで `defaults()->public()` または `public()` を指定する（設定ファイルのデフォルトは非公開、`ContainerBuilder::register()` のデフォルトは公開） |
| エイリアスの名前が誤っている | `alias()`、`setAlias()`、`#[AsAlias]` の指定を確認する |

`ContainerBuilder::findDefinition()` も、定義がない場合にこの例外をスローします。エイリアスは検索の対象外です。

## ParameterNotFoundException

`ContainerBuilder::getParameter()` に指定したパラメータが設定されていない場合にスローされます。

```text
Parameter "unknown.param" not found.
```

## サービスの定義を確認する

コンパイルの前に、`ContainerBuilder` で登録の内容を確認します。

```php
// 登録されているか
$builder->hasDefinition(MyService::class);

// 定義の内容
$definition = $builder->findDefinition(MyService::class);
$definition->getClass();      // クラス名
$definition->isAutowired();   // オートワイヤリングが有効か
$definition->isPublic();      // 公開されているか
$definition->getTags();       // タグの一覧

// タグの付いたサービスの一覧
$builder->findTaggedServiceIds('app.handler');
// ['handler.a' => [...], 'handler.b' => [...]]
```
