# DependencyInjection リファレンス

[English](../../../components/dependency-injection/reference.md) | 日本語

メソッドとクラスの一覧です。使い方は [DependencyInjection](README.md) を参照してください。

## ContainerBuilder

| メソッド | 戻り値 | 説明 |
|---|---|---|
| `register(string $id, ?string $class = null)` | `Definition` | サービスを登録する |
| `findDefinition(string $id)` | `Definition` | 定義を取得する。登録されていない場合は `ServiceNotFoundException` をスローする。エイリアスは対象外 |
| `hasDefinition(string $id)` | `bool` | 定義があるかを返す |
| `all()` | `array<string, Definition>` | すべての定義を取得する |
| `findTaggedServiceIds(string $tag)` | `array` | タグの付いたサービスの ID と、タグの属性を取得する |
| `addCompilerPass(CompilerPassInterface $pass)` | `self` | コンパイラーパスを追加する |
| `getCompilerPasses()` | `CompilerPassInterface[]` | コンパイラーパスの一覧を取得する |
| `compile()` | `Container` | コンテナをコンパイルする |
| `loadConfig(string $path)` | `self` | 設定ファイルを読み込む |
| `setParameter(string $name, mixed $value)` | `self` | パラメータを設定する |
| `getParameter(string $name)` | `mixed` | パラメータを取得する。設定されていない場合は `ParameterNotFoundException` をスローする |
| `hasParameter(string $name)` | `bool` | パラメータがあるかを返す |
| `setAlias(string $alias, string $id)` | `self` | エイリアスを設定する |
| `addServiceProvider(ServiceProviderInterface $provider)` | `self` | サービスプロバイダーを追加する |

## Definition

| メソッド | 戻り値 | 説明 |
|---|---|---|
| `getId()` | `string` | サービス ID を取得する |
| `getSymfonyDefinition()` | `Symfony\Component\DependencyInjection\Definition` | 内部で使用する Symfony の定義を取得する |
| `setClass(?string $class)` | `self` | クラスを設定する |
| `getClass()` | `?string` | クラスを取得する |
| `setArgument(int\|string $key, mixed $value)` | `self` | 名前または位置を指定して、引数を設定する |
| `addArgument(mixed $argument)` | `self` | 引数を追加する |
| `getArguments()` | `array` | 引数の一覧を取得する |
| `setFactory(array $factory)` | `self` | ファクトリを設定する |
| `getFactory()` | `?array` | ファクトリを取得する |
| `addMethodCall(string $method, array $arguments = [])` | `self` | 生成後に呼び出すメソッドを追加する |
| `getMethodCalls()` | `array` | 生成後に呼び出すメソッドの一覧を取得する |
| `addTag(string $tag, array $attributes = [])` | `self` | タグを追加する |
| `getTags()` | `list<string>` | タグの名前の一覧を取得する |
| `hasTag(string $tag)` | `bool` | タグがあるかを返す |
| `autowire()` | `self` | オートワイヤリングを有効にする |
| `setAutowired(bool $autowired)` | `self` | オートワイヤリングの有効・無効を設定する |
| `isAutowired()` | `bool` | オートワイヤリングが有効かを返す |
| `setPublic(bool $public)` | `self` | 公開・非公開を設定する |
| `isPublic()` | `bool` | 公開されているかを返す |
| `setLazy(bool $lazy)` | `self` | 遅延サービスにするかを設定する |
| `isLazy()` | `bool` | 遅延サービスかを返す |
| `setAbstract(bool $abstract)` | `self` | 抽象定義にするかを設定する |
| `setDecoratedService(?string $id, ?string $renamedId = null, int $priority = 0)` | `self` | デコレートするサービスを設定する |

## ServiceConfigurator

`ContainerConfigurator::set()` の戻り値です。

| メソッド | 戻り値 | 説明 |
|---|---|---|
| `autowire(bool $autowire = true)` | `self` | オートワイヤリングの有効・無効を設定する |
| `public(bool $public = true)` | `self` | 公開・非公開を設定する |
| `lazy(bool $lazy = true)` | `self` | 遅延サービスにするかを設定する |
| `tag(string $tag, array $attributes = [])` | `self` | タグを追加する |
| `arg(string\|int $key, mixed $value)` | `self` | 名前または位置を指定して、引数を設定する |
| `factory(array $factory)` | `self` | ファクトリを設定する |

## Container

| メソッド | 戻り値 | 説明 |
|---|---|---|
| `get(string $id)` | `mixed` | サービスを取得する。見つからない場合は `ServiceNotFoundException` をスローする |
| `has(string $id)` | `bool` | サービスがあるかを返す |

## ContainerValueResolver

メソッドの引数の型と同じ ID のサービスを、コンテナから取得します。[HttpFoundation](../http-foundation/README.md) の `ArgumentResolver` と組み合わせて使用します（`wppack/http-foundation` が必要です）。

```php
use WPPack\Component\DependencyInjection\ValueResolver\ContainerValueResolver;
use WPPack\Component\HttpFoundation\ArgumentResolver;
use WPPack\Component\HttpFoundation\RequestValueResolver;

$argumentResolver = new ArgumentResolver([
    new RequestValueResolver($request),
    new ContainerValueResolver($container),
]);
```

## クラス

| クラス | 説明 |
|---|---|
| `Container` | コンパイル済みのコンテナ（PSR-11 準拠） |
| `ContainerBuilder` | サービスの登録とコンパイル |
| `Definition` | サービスの定義 |
| `Reference` | ほかのサービスへの参照 |
| `ServiceDiscovery` | ディレクトリのスキャンによるサービスの登録 |
| `ServiceProviderInterface` | サービスの登録をまとめるインターフェース |
| `Dumper\PhpDumper` | コンパイル済みのコンテナを PHP のコードとして出力 |
| `Configurator\ContainerConfigurator` | 設定ファイルでのサービスの登録 |
| `Configurator\DefaultsConfigurator` | `defaults()` の戻り値 |
| `Configurator\ServiceConfigurator` | `set()` の戻り値 |
| `Configurator\PrototypeConfigurator` | `load()` の戻り値 |
| `Attribute\Exclude` | クラスをサービスの登録から除外 |
| `Attribute\Autowire` | 引数に注入する値の指定 |
| `Attribute\Env` | 環境変数の注入（`Autowire` を継承） |
| `Attribute\Option` | WordPress のオプションの注入（`Autowire` を継承） |
| `Attribute\Constant` | PHP の定数の注入（`Autowire` を継承） |
| `Attribute\AsAlias` | インターフェースと実装の対応付け |
| `Compiler\CompilerPassInterface` | コンパイラーパスのインターフェース |
| `WordPress\WordPressServiceProvider` | WordPress のグローバル変数をサービスとして登録 |
| `ValueResolver\ContainerValueResolver` | メソッドの引数へのサービスの注入 |
| `Exception\ExceptionInterface` | このコンポーネントの例外の共通インターフェース |
| `Exception\ServiceNotFoundException` | サービスが見つからない |
| `Exception\ParameterNotFoundException` | パラメータが見つからない |
