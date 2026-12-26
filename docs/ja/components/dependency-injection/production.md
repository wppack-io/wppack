# 本番環境用のコンパイル

[English](../../../components/dependency-injection/production.md) | 日本語

`PhpDumper` は、コンパイル済みのコンテナを PHP のコードとして出力します。出力したファイルを本番環境で読み込むと、リクエストごとのコンパイルを省略できます。

Kernel を使用せずにコンテナを作成する場合の方法です。Kernel は `boot()` のたびにコンテナをコンパイルします。

## コンテナを出力する

デプロイ時に実行します。

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\Dumper\PhpDumper;

$builder = new ContainerBuilder();
// ... サービスを登録 ...
$builder->compile();

$dumper = new PhpDumper($builder);
$code = $dumper->dump(['class' => 'CachedContainer']);
file_put_contents(__DIR__ . '/cache/container.php', $code);
```

> [!WARNING]
> `%env(VAR)%`、`#[Env]`、`#[Option]`、`#[Constant]` の値は出力の前に解決され、生成されたファイルに書き込まれます。秘密情報を含む場合はファイルの取り扱いに注意し、値を変更した場合は出力し直してください。

引数にオブジェクトのインスタンスを直接指定したサービスがある場合、`dump()` は例外をスローします。インスタンスの代わりに `Reference` を指定してください。

### dump() のオプション

| オプション | 説明 | デフォルト |
|---|---|---|
| `class` | 生成するクラスの名前 | `ProjectServiceContainer` |
| `namespace` | 生成するクラスの名前空間 | なし |
| `base_class` | 基底クラス | Symfony の `Container` |

## 出力したコンテナを使用する

```php
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ContainerBuilder;

$cachePath = __DIR__ . '/cache/container.php';

if (file_exists($cachePath)) {
    require_once $cachePath;
    $container = new Container(new \CachedContainer());
} else {
    // 開発環境ではリクエストごとにコンパイルする
    $builder = new ContainerBuilder();
    // ... サービスを登録 ...
    $container = $builder->compile();
}
```

生成されるクラスは Symfony のコンテナです。`Container` に渡すと、`compile()` の戻り値と同じ型で使用できます。
