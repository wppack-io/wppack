# 値の注入

[English](../../../components/dependency-injection/values.md) | 日本語

文字列や数値など、型だけでは決まらない引数の値を指定します。

| 登録方法 | 指定方法 |
|---|---|
| ディレクトリのスキャン（`ServiceDiscovery`、`load()`） | [アトリビュート](#アトリビュートで指定する) |
| `ContainerBuilder::register()`、`set()` | [`setArgument()` / `arg()`](#引数に指定する) |

## アトリビュートで指定する

コンストラクターの引数に `#[Autowire]` を付けます。

```php
use WPPack\Component\DependencyInjection\Attribute\Autowire;

final class S3Client
{
    public function __construct(
        #[Autowire(env: 'AWS_REGION')]
        private readonly string $region,

        #[Autowire(param: 'app.debug')]
        private readonly bool $debug,

        #[Autowire(option: 'my_plugin_settings.bucket')]
        private readonly string $bucket,

        #[Autowire(constant: 'MY_PLUGIN_VERSION')]
        private readonly string $version,

        #[Autowire(service: 'logger.s3')]
        private readonly LoggerInterface $logger,
    ) {}
}
```

| 引数 | 注入する値 | 短縮形 |
|---|---|---|
| `env` | 環境変数 | `#[Env('NAME')]` |
| `option` | WordPress のオプション | `#[Option('NAME')]` |
| `constant` | PHP の定数 | `#[Constant('NAME')]` |
| `param` | コンテナの[パラメータ](#パラメータ) | — |
| `service` | 指定した ID のサービス | — |

```php
use WPPack\Component\DependencyInjection\Attribute\Constant;
use WPPack\Component\DependencyInjection\Attribute\Env;
use WPPack\Component\DependencyInjection\Attribute\Option;

final readonly class PluginConfig
{
    public function __construct(
        #[Env('MY_PLUGIN_API_KEY')]
        public string $apiKey = '',

        #[Option('my_plugin_settings.email')]
        public string $email = '',

        #[Constant('MY_PLUGIN_DEBUG')]
        public bool $debug = false,
    ) {}
}
```

> [!NOTE]
> これらのアトリビュートを処理するのは `ServiceDiscovery` です。`ContainerBuilder::register()` や `set()` だけで登録したクラスのアトリビュートは処理されません。

### 値の解決

環境変数、オプション、定数の値は、ディレクトリをスキャンしたときに解決されます。

| 項目 | 動作 |
|---|---|
| 環境変数 | `$_ENV`、`getenv()` の順に参照する |
| オプション | `get_option()` で取得する。`my_plugin_settings.email` のようにドットで区切ると、オプションの配列の中のキーを参照する |
| 型の変換 | 引数の型が `string`、`int`、`float`、`bool`、`array` の場合は、その型に変換する。`bool` では、文字列の `''`、`'0'`、`'false'`、`'no'`、`'off'`（大文字と小文字を区別しない）を `false` とする |
| 値がない場合 | 引数のデフォルト値を使用する。デフォルト値がない場合は `RuntimeException` をスローする。環境変数ではサービスの生成時、オプションと定数ではスキャン時にスローする |
| `%` を含む値 | そのまま注入する。パラメータの参照とは解釈しない |

## 引数に指定する

引数の名前または位置を指定して、値を設定します。

```php
$builder->register(S3Client::class)
    ->setArgument('$region', '%env(AWS_REGION)%')
    ->setArgument('$debug', '%app.debug%');
```

設定ファイルでは `arg()` を使用します。

```php
$services->set(S3Client::class)
    ->arg('$region', '%env(AWS_REGION)%');
```

### 環境変数を参照する

`%env(VAR)%` の値は、`compile()` を実行したときに解決されます。環境変数が設定されていない場合は、`compile()` が Symfony の `EnvNotFoundException` をスローします。

`%env(int:SMTP_PORT)%` のように、Symfony の環境変数プロセッサーも使用できます。

## パラメータ

複数のサービスで使用する値は、パラメータとしてコンテナに登録します。

```php
$builder->setParameter('app.debug', true);
$builder->setParameter('app.name', 'My Plugin');

$debug = $builder->getParameter('app.debug');
$exists = $builder->hasParameter('app.name');
```

サービスの引数では、`%パラメータ名%` の形式で参照します。`compile()` を実行したときに、実際の値に置き換えられます。

```php
$builder->register(AppService::class)
    ->setArgument(0, '%app.name%');
```
