# Kernel リファレンス

[English](../../../components/kernel/reference.md) | 日本語

実行順序と、クラスの一覧です。使い方は [Kernel](README.md) を参照してください。

## WordPress の読み込みとの関係

[Handler](../handler/README.md) を使用する場合は、WordPress を読み込む前に `Kernel::create()` が呼び出されます。使用しない場合は、最初の `registerPlugin()` または `registerTheme()` が、共有インスタンスを作成します。

```mermaid
flowchart TB
    subgraph handler["Handler::run()"]
        create["Kernel::create($request)<br/>共有インスタンスを作成し、Request を保持"]
    end
    core["WordPress コアの読み込み"]
    subgraph collect["registerPlugin() / registerTheme() の呼び出し"]
        mu["MU プラグインの読み込み"] --> plugins["プラグインの読み込み"] --> loaded["plugins_loaded"] --> theme["テーマの functions.php"] --> after["after_setup_theme"]
    end
    init["init（優先度 0）<br/>boot()"]
    run["wp_loaded 以降"]
    handler --> core --> collect --> init --> run
```

## boot() の処理順序

```mermaid
flowchart TB
    request["Request をサービスとして登録"]
    register["register()<br/>プラグイン → テーマ"]
    passes["getCompilerPasses() のパスを追加<br/>プラグイン → テーマ"]
    compile["コンテナをコンパイル"]
    plugins["プラグインごとに<br/>#[TextDomain] を処理し、boot()"]
    themes["テーマの boot()"]
    request --> register --> passes --> compile --> plugins --> themes
```

`Request` は、`create($request)` で渡されたものを使用します。渡されていない場合は、`Request::createFromGlobals()` で作成します。

## Kernel

`final` クラスのため、継承できません。

### コンストラクタ

| 引数 | デフォルト | 説明 |
|---|---|---|
| `environment` | `null` | 環境名。`null` の場合は `wp_get_environment_type()` の値 |
| `debug` | `null` | デバッグモード。`null` の場合は `WP_DEBUG` の値（未定義の場合は `false`） |
| `autoBoot` | `true` | `init` フック（優先度 0）で、共有インスタンスを自動的にブートする |

自動的にブートされるのは、`getInstance()` と `create()` が返す共有インスタンスだけです。`new Kernel()` で作成したインスタンスは、`autoBoot` の値にかかわらず、`boot()` を呼び出す必要があります。共有インスタンスは、すべてデフォルト値で作成されます。

### 静的メソッド

| メソッド | 戻り値 | 説明 |
|---|---|---|
| `create(?Request $request = null)` | `self` | 共有インスタンスを取得し、`Request` を保持する。WordPress の読み込み前でも呼び出せる |
| `getInstance()` | `self` | 共有インスタンスを取得する。ない場合は作成する |
| `registerPlugin(PluginInterface $plugin)` | `void` | 共有インスタンスにプラグインを追加し、有効化と無効化のフックを登録する。ブート後は、フックだけを登録する |
| `registerTheme(ThemeInterface $theme)` | `void` | 共有インスタンスにテーマを追加する |

### インスタンスメソッド

| メソッド | 戻り値 | 説明 |
|---|---|---|
| `addPlugin(PluginInterface $plugin)` | `self` | プラグインを追加する |
| `addTheme(ThemeInterface $theme)` | `self` | テーマを追加する |
| `boot()` | `Container` | 登録、コンパイル、初期化処理を実行する |
| `getContainer()` | `Container` | コンパイル済みのコンテナを取得する |
| `getEnvironment()` | `string` | 環境名（`production`、`staging`、`development`、`local`） |
| `isDebug()` | `bool` | デバッグモードかどうか |
| `isBooted()` | `bool` | ブート済みかどうか |
| `getPlugins()` | `PluginInterface[]` | 追加したプラグイン |
| `getThemes()` | `ThemeInterface[]` | 追加したテーマ |

### 例外

| 操作 | 例外 |
|---|---|
| `boot()` を 2 回呼び出す | `KernelAlreadyBootedException` |
| ブート後に `addPlugin()`、`addTheme()`、`registerTheme()` を呼び出す | `KernelAlreadyBootedException` |
| `boot()` の完了前に `getContainer()` を呼び出す | `LogicException` |

プラグインとテーマの `boot()` の中では、`getContainer()` ではなく、引数の `$container` を使用してください。

`KernelAlreadyBootedException` は `LogicException` を継承し、`WPPack\Component\Kernel\Exception\ExceptionInterface` を実装しています。

## PluginInterface

`ServiceProviderInterface` を継承したインターフェースです。`AbstractPlugin` は、`register()` 以外のメソッドを実装しています。

| メソッド | 戻り値 | 説明 | `AbstractPlugin` の実装 |
|---|---|---|---|
| `getFile()` | `string` | メインファイルのパス | コンストラクタの引数 |
| `getPath()` | `string` | プラグインのディレクトリのパス（末尾にスラッシュ） | `plugin_dir_path()` |
| `getUrl()` | `string` | プラグインのディレクトリの URL（末尾にスラッシュ） | `plugin_dir_url()` |
| `getBasename()` | `string` | プラグインのベース名 | `plugin_basename()` |
| `register(ContainerBuilder $builder)` | `void` | サービスを登録する | なし |
| `getCompilerPasses()` | `CompilerPassInterface[]` | コンパイラーパスを返す | 空の配列 |
| `boot(Container $container)` | `void` | コンパイル後の初期化処理 | 何もしない |
| `onActivate()` | `void` | 有効化時の処理 | 何もしない |
| `onDeactivate()` | `void` | 無効化時の処理 | 何もしない |

`AbstractPlugin` には、[`isNetworkActivated()`](plugins-and-themes.md#ネットワーク有効化を確認する) もあります。

## ThemeInterface

`ServiceProviderInterface` を継承したインターフェースです。`AbstractTheme` は、`register()` 以外のメソッドを実装しています。

| メソッド | 戻り値 | 説明 | `AbstractTheme` の実装 |
|---|---|---|---|
| `getFile()` | `string` | `functions.php` のパス | コンストラクタの引数 |
| `getPath()` | `string` | テーマのディレクトリのパス（末尾にスラッシュ） | `dirname()` |
| `getUrl()` | `string` | テーマのディレクトリの URL（末尾にスラッシュ） | `get_theme_root_uri()` |
| `register(ContainerBuilder $builder)` | `void` | サービスを登録する | なし |
| `getCompilerPasses()` | `CompilerPassInterface[]` | コンパイラーパスを返す | 空の配列 |
| `boot(Container $container)` | `void` | コンパイル後の初期化処理 | 何もしない |

## そのほかのクラス

| クラス | 説明 |
|---|---|
| `Attribute\TextDomain` | [テキストドメインを指定するアトリビュート](plugins-and-themes.md#翻訳を読み込む) |
| `ManagesDropin` | [ドロップインを設置、削除するトレイト](plugins-and-themes.md#ドロップインを設置する) |
