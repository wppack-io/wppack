# Kernel コンポーネント

[English](../../../components/kernel/README.md) | 日本語

**パッケージ:** `wppack/kernel`
**名前空間:** `WPPack\Component\Kernel\`
**Category:** Substrate (Runtime)

WordPress アプリケーション全体で1つの DI コンテナのライフサイクル（登録 → コンパイル → ブート）を管理するコンポーネントです。各プラグインは `PluginInterface`、テーマは `ThemeInterface` として Kernel に登録し、`boot()` を呼ぶことでコンテナの構築からサービスの初期化までを一括で行います。

## インストール

```bash
composer require wppack/kernel
```

## 基本コンセプト

### なぜ Kernel が必要か

WordPress では複数のプラグインやテーマがそれぞれ独立して動作します。しかし、DI コンテナを使う場合は、すべてのサービス登録が完了した後にコンテナをコンパイルし、その後に初期化処理を行うという一定の順序が必要です。

Kernel はこの順序を管理し、以下のフェーズを正しい順序で実行します：

1. **登録フェーズ** — 全プラグイン/テーマのサービスを ContainerBuilder に登録
2. **コンパイルフェーズ** — コンパイラーパスを適用し、コンテナを確定
3. **ブートフェーズ** — 確定したコンテナを使って初期化処理を実行

### WordPress フック実行順との対応

```mermaid
flowchart TB
    subgraph handler["$result = Handler::run()"]
        create["Kernel::create($request)<br/>Kernel インスタンス生成 + Request 保持（pre-WP）"] --> path["return $filePath"]
    end
    require["require $result<br/>WordPress 読み込み（グローバルスコープ）"]
    core["WordPress コア読み込み<br/>（$wpdb 等が利用可能）"]
    subgraph register["登録フェーズ: registerPlugin() / registerTheme()"]
        mu["MU プラグイン読み込み"] --> plugins["各プラグインファイル実行"] --> loaded["plugins_loaded"] --> theme["テーマ functions.php 実行"] --> after["after_setup_theme"]
    end
    init["init (priority 0)<br/>autoBoot() → boot()"]
    run["wp_loaded 以降<br/>ブートフェーズ完了"]
    handler --> require --> core --> register
    register -->|"初回の addPlugin/addTheme で autoBoot フック登録"| init
    init --> run
```

`Kernel::create()` を呼ぶのは [Handler コンポーネント](../handler/README.md) です。Handler を使わない場合は、最初の `registerPlugin()` / `registerTheme()` が Kernel インスタンスを生成します。

## 使い方

### 基本的な使い方

各プラグイン/テーマのメインファイルでワンライナーで Kernel に登録します。`init` フック（priority 0）で自動的に `boot()` が呼ばれます：

```php
// my-plugin.php
use WPPack\Component\Kernel\Kernel;

Kernel::registerPlugin(new MyPlugin(__FILE__));
```

```php
// functions.php
use WPPack\Component\Kernel\Kernel;

Kernel::registerTheme(new MyTheme(__FILE__));
```

`registerPlugin()` は初回呼び出し時に共有の Kernel インスタンスを自動生成し、`init` フックで `boot()` をスケジュールします。`PluginInterface::getFile()` から取得したエントリーポイントのパスを使って、`register_activation_hook()` / `register_deactivation_hook()` が自動登録されます。

`registerTheme()` も同様に Kernel インスタンスの自動生成と `boot()` のスケジュールを行います。各プラグイン/テーマは互いの存在を意識する必要がありません。

ブート後に `registerPlugin()` を呼ぶと（管理画面でプラグインを有効化したリクエストなど）、有効化・無効化フックだけが登録され、サービスの登録と `boot()` は行われません。ブート後の `registerTheme()` は `KernelAlreadyBootedException` をスローします。

### コンストラクタオプション

```php
$kernel = new Kernel(
    environment: null,   // null → wp_get_environment_type() で自動取得（未設定時は 'production'）
    debug: null,         // null → WP_DEBUG 定数から自動取得（未定義時は false）
    autoBoot: true,      // true → init (priority 0) で共有インスタンスを自動 boot()
);
```

自動ブートの対象は共有インスタンス（`getInstance()` / `create()` が返すもの）だけです。`new Kernel()` で生成したインスタンスは、自分で `boot()` を呼んでください。

`getInstance()` 経由（`registerPlugin` / `registerTheme` 含む）で生成される場合は、すべてデフォルト値（WordPress から自動取得）が使用されます。

### 手動ブート

テストやカスタムブートストラップでは、インスタンスを直接操作できます：

```php
$kernel = new Kernel(debug: true, autoBoot: false);
$kernel->addPlugin(new MyPlugin('/path/to/my-plugin/my-plugin.php'));
$kernel->addTheme(new MyTheme('/path/to/my-theme/functions.php'));

$container = $kernel->boot();
```

### プラグインの実装

`PluginInterface` は `ServiceProviderInterface` を拡張し、パス解決・コンパイラーパスの提供・ブート処理・アクティベーション/ディアクティベーションのフックを追加します。`AbstractPlugin` を継承すると、パス解決メソッドとデフォルト実装が自動的に提供されます：

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ServiceDiscovery;
use WPPack\Component\Kernel\AbstractPlugin;

final class MyPlugin extends AbstractPlugin
{
    public function register(ContainerBuilder $builder): void
    {
        $discovery = new ServiceDiscovery($builder);
        $discovery->discover(__DIR__ . '/src', 'MyPlugin\\');
    }

    public function getCompilerPasses(): array
    {
        return [new RegisterHandlersPass()];
    }

    public function boot(Container $container): void
    {
        // Container 確定後の初期化処理
    }

    public function onActivate(): void
    {
        // プラグイン有効化時の処理（テーブル作成等）
    }

    public function onDeactivate(): void
    {
        // プラグイン無効化時の処理
    }
}
```

### テーマの実装

`ThemeInterface` は `ServiceProviderInterface` を拡張し、パス解決・コンパイラーパスの提供・ブート処理を追加します。`AbstractTheme` を継承すると、パス解決メソッドとデフォルト実装が自動的に提供されます：

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ServiceDiscovery;
use WPPack\Component\Kernel\AbstractTheme;

final class MyTheme extends AbstractTheme
{
    public function register(ContainerBuilder $builder): void
    {
        $discovery = new ServiceDiscovery($builder);
        $discovery->discover(__DIR__ . '/src', 'MyTheme\\');
    }

    public function getCompilerPasses(): array
    {
        return [];
    }

    public function boot(Container $container): void
    {
        // Container 確定後の初期化処理
    }
}
```

## ブートシーケンス

`Kernel::boot()` は以下の順序で処理を実行します：

```
1. Request サービスを登録
2. 全プラグインの register() を呼ぶ
3. 全テーマの register() を呼ぶ
4. 全プラグインの getCompilerPasses() を収集し addCompilerPass()
5. 全テーマの getCompilerPasses() を収集し addCompilerPass()
6. ContainerBuilder::compile() でコンテナを確定
7. プラグインごとに #[TextDomain] の翻訳を読み込み、boot() を呼ぶ
8. 全テーマの boot() を呼ぶ
```

コンテナには `WPPack\Component\HttpFoundation\Request` が公開サービスとして登録されます。`create($request)` で渡された Request があればそれを、無ければ `Request::createFromGlobals()` の結果を使います。

**プラグインが常にテーマより先に登録・ブートされます。** これにより、テーマはプラグインが登録したサービスをオーバーライドしたり拡張したりできます。

コンパイラーパスは1つのコンテナに対して実行されます。複数のプラグインが同じクラスのパスを返すと、そのパスはプラグインの数だけ実行されます。自作のパスは、複数回実行されても問題ないように実装してください。

## ガード

Kernel は以下の不正な操作を防止します：

### 二重ブート防止

```php
$kernel = new Kernel();
$kernel->boot();
$kernel->boot(); // KernelAlreadyBootedException
```

### ブート後のプラグイン/テーマ追加防止

```php
$kernel = new Kernel();
$kernel->boot();
$kernel->addPlugin(new MyPlugin($pluginFile)); // KernelAlreadyBootedException
$kernel->addTheme(new MyTheme($themeFile));    // KernelAlreadyBootedException
```

### ブート前のコンテナ取得防止

```php
$kernel = new Kernel();
$kernel->getContainer(); // LogicException
```

`getContainer()` を使えるのは `boot()` の完了後です。プラグインやテーマの `boot()` の中では、引数で渡される `$container` を使ってください。

## 実践例

WordPress プラグインメインファイルでの完全なワークフロー例：

```php
// my-plugin.php（プラグインメインファイル）
use WPPack\Component\Kernel\Kernel;

Kernel::registerPlugin(new MyPlugin(__FILE__));
```

`AbstractPlugin` のコンストラクタにエントリーポイントの `__FILE__` を渡すことで、`onActivate()` / `onDeactivate()` が WordPress の有効化・無効化フックに自動登録されます。また、`getPath()` / `getUrl()` / `getBasename()` でプラグインのパス情報にアクセスできます。

```php
// MyPlugin.php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ServiceDiscovery;
use WPPack\Component\DependencyInjection\WordPress\WordPressServiceProvider;
use WPPack\Component\Hook\DependencyInjection\HookServiceProvider;
use WPPack\Component\Hook\DependencyInjection\RegisterHookSubscribersPass;
use WPPack\Component\Hook\HookDiscovery;
use WPPack\Component\Kernel\AbstractPlugin;

final class MyPlugin extends AbstractPlugin
{
    public function register(ContainerBuilder $builder): void
    {
        // WordPress サービスの登録
        $builder->addServiceProvider(new WordPressServiceProvider());

        // フック登録用サービス（Hook コンポーネント）
        $builder->addServiceProvider(new HookServiceProvider());

        // パラメータの設定（AbstractPlugin のパス解決メソッドを利用）
        $builder->setParameter('plugin.dir', $this->getPath());
        $builder->setParameter('plugin.url', $this->getUrl());

        // サービスの自動検出
        $discovery = new ServiceDiscovery($builder);
        $discovery->discover(
            __DIR__ . '/src',
            'MyPlugin\\',
        );
    }

    public function getCompilerPasses(): array
    {
        return [
            new RegisterHookSubscribersPass(),
        ];
    }

    public function boot(Container $container): void
    {
        // Container 確定後の初期化処理
        // HookDiscovery の生成時に #[AsHookSubscriber] クラスのフックが登録される
        $container->get(HookDiscovery::class);
    }

    public function onActivate(): void
    {
        // プラグイン有効化時の処理（テーブル作成等）
    }

    public function onDeactivate(): void
    {
        // プラグイン無効化時の処理
    }
}
```

## 拡張性

`Kernel` クラスは `final` で、継承できません。コンテナの構築は次の方法で拡張します：

- `register()` でサービスプロバイダーや設定ファイルを追加する
- `getCompilerPasses()` でコンパイラーパスを追加し、ほかのプラグインが登録したサービスも含めて定義を変更する
- `boot()` で確定後のコンテナからサービスを取得し、初期化する

### ドロップインの設置（`ManagesDropin`）

`object-cache.php` などのドロップインを `WP_CONTENT_DIR` に設置するプラグインは、`ManagesDropin` トレイトを使えます：

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\Kernel\AbstractPlugin;
use WPPack\Component\Kernel\ManagesDropin;

final class MyCachePlugin extends AbstractPlugin
{
    use ManagesDropin;

    public function register(ContainerBuilder $builder): void {}

    public function onActivate(): void
    {
        $this->installDropin();
    }

    public function onDeactivate(): void
    {
        $this->uninstallDropin();
    }

    private function getDropinFilename(): string
    {
        return 'object-cache.php';
    }

    private function getDropinSignature(): string
    {
        return 'My Object Cache Drop-in';
    }

    private function resolveDropinSource(): ?string
    {
        return $this->getPath() . 'drop-in/object-cache.php';
    }
}
```

`installDropin()` はシンボリックリンクを作成し、作成できなければファイルをコピーします。同名のファイルが既にある場合や、`WP_CONTENT_DIR` に書き込めない場合は何もしません。`uninstallDropin()` が削除するのは、リンク先がこのプラグインのファイルであるシンボリックリンクと、先頭 512 バイトに `getDropinSignature()` の文字列を含むファイルだけです。

## API リファレンス

### Kernel

#### Static メソッド

| メソッド | 戻り値 | 説明 |
|---------|--------|------|
| `create(?Request $request = null)` | `self` | 共有インスタンスを生成・取得し、Request を保持。WordPress 読み込み前でも安全 |
| `registerPlugin(PluginInterface $plugin)` | `void` | 共有インスタンスにプラグインを登録し、有効化・無効化フックを自動登録（boot 後はフックのみ登録） |
| `registerTheme(ThemeInterface $theme)` | `void` | 共有インスタンスにテーマを登録（boot 後は `KernelAlreadyBootedException`） |
| `getInstance()` | `self` | 共有インスタンスを取得（初回呼び出し時に自動生成） |

#### インスタンスメソッド

| メソッド | 戻り値 | 説明 |
|---------|--------|------|
| `addPlugin(PluginInterface $plugin)` | `self` | プラグインを追加（boot 後は `KernelAlreadyBootedException`） |
| `addTheme(ThemeInterface $theme)` | `self` | テーマを追加（boot 後は `KernelAlreadyBootedException`） |
| `boot()` | `Container` | 登録→コンパイル→ブートを実行（二重呼び出しは `KernelAlreadyBootedException`） |
| `getContainer()` | `Container` | コンパイル済みコンテナを取得（boot 前は `LogicException`） |
| `getEnvironment()` | `string` | 環境名（`production`, `development`, `staging`, `local`） |
| `isDebug()` | `bool` | デバッグモードかどうか |
| `isBooted()` | `bool` | ブート済みかどうか |
| `getPlugins()` | `PluginInterface[]` | 登録済みプラグイン一覧 |
| `getThemes()` | `ThemeInterface[]` | 登録済みテーマ一覧 |

### PluginInterface

`ServiceProviderInterface` を拡張。

| メソッド | 戻り値 | 説明 |
|---------|--------|------|
| `getFile()` | `string` | プラグインエントリーポイントのファイルパス |
| `getPath()` | `string` | プラグインディレクトリパス（末尾スラッシュ付き） |
| `getUrl()` | `string` | プラグインディレクトリ URL（末尾スラッシュ付き） |
| `getBasename()` | `string` | プラグインベース名（`plugin_basename()` 相当） |
| `register(ContainerBuilder $builder)` | `void` | サービスを ContainerBuilder に登録 |
| `getCompilerPasses()` | `CompilerPassInterface[]` | コンパイラーパスを返す |
| `boot(Container $container)` | `void` | コンテナ確定後の初期化処理 |
| `onActivate()` | `void` | プラグイン有効化時の処理 |
| `onDeactivate()` | `void` | プラグイン無効化時の処理 |

### ThemeInterface

`ServiceProviderInterface` を拡張。

| メソッド | 戻り値 | 説明 |
|---------|--------|------|
| `getFile()` | `string` | テーマエントリーポイントのファイルパス（`functions.php`） |
| `getPath()` | `string` | テーマディレクトリパス（末尾スラッシュ付き） |
| `getUrl()` | `string` | テーマディレクトリ URL（末尾スラッシュ付き） |
| `register(ContainerBuilder $builder)` | `void` | サービスを ContainerBuilder に登録 |
| `getCompilerPasses()` | `CompilerPassInterface[]` | コンパイラーパスを返す |
| `boot(Container $container)` | `void` | コンテナ確定後の初期化処理 |

### AbstractPlugin

`PluginInterface` のデフォルト実装。コンストラクタで `$pluginFile` を受け取り、`plugin_dir_path()` / `plugin_dir_url()` / `plugin_basename()` を使ってパス解決を提供する。`getCompilerPasses()`, `boot()`, `onActivate()`, `onDeactivate()` は空のデフォルト実装を持つ。

#### `isNetworkActivated(): bool`

マルチサイトでプラグインがネットワーク有効化されているかどうかを返す。シングルサイトでは常に `false` を返す。内部で `is_plugin_active_for_network()` を呼び出す（必要なら `wp-admin/includes/plugin.php` を読み込む）。

主に `boot()` で、ネットワーク有効化の状態を `AdminPageRegistry` などのレジストリに渡すために使う：

```php
public function boot(Container $container): void
{
    $pageRegistry = $container->get(AdminPageRegistry::class);
    $pageRegistry->register($page, $this->isNetworkActivated());
}
```

### AbstractTheme

`ThemeInterface` のデフォルト実装。コンストラクタで `$themeFile` を受け取り、`dirname()` / `get_theme_root_uri()` を使ってパス解決を提供する。`getCompilerPasses()`, `boot()` は空のデフォルト実装を持つ。

### KernelAlreadyBootedException

`LogicException` を継承し、`Exception\ExceptionInterface` を実装。二重ブートやブート後のプラグイン/テーマ追加時にスローされます。

## `#[TextDomain]` アトリビュート

Kernel は `#[TextDomain]` アトリビュートを提供し、プラグインのテキストドメインを宣言的に登録できます。プラグインクラスに付与すると、プラグインの `boot()` の前に Kernel がリフレクションでこのアトリビュートを読み取り、`load_plugin_textdomain()` を呼び出します。複数のテキストドメインがある場合は繰り返し付与できます。

テーマクラスに付与しても読み取られません。テーマでは `boot()` で `load_theme_textdomain()` を呼んでください。

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\Kernel\AbstractPlugin;
use WPPack\Component\Kernel\Attribute\TextDomain;

#[TextDomain(domain: 'my-plugin')]
final class MyPlugin extends AbstractPlugin
{
    public function register(ContainerBuilder $builder): void
    {
        // ...
    }
}
```

| パラメータ | 型 | デフォルト | 説明 |
|-----------|-----|-----------|------|
| `domain` | `string` | *(必須)* | テキストドメイン名 |
| `path` | `string` | `'languages'` | 言語ファイルのディレクトリ（プラグインディレクトリからの相対パス） |

Translation コンポーネントの `Translator` クラスと組み合わせて使用します。詳細は [Translation コンポーネント](../translation/) を参照してください。

## 主要クラス

| クラス | 説明 |
|-------|------|
| `Kernel` | アプリケーションカーネル（ライフサイクル管理） |
| `PluginInterface` | プラグイン用インターフェース |
| `AbstractPlugin` | `PluginInterface` のデフォルト実装（パス解決付き） |
| `ThemeInterface` | テーマ用インターフェース |
| `AbstractTheme` | `ThemeInterface` のデフォルト実装（パス解決付き） |
| `ManagesDropin` | ドロップインの設置・削除用トレイト |
| `Attribute\TextDomain` | テキストドメイン自動登録アトリビュート |
| `Exception\KernelAlreadyBootedException` | 二重ブート防止例外 |
| `Exception\ExceptionInterface` | このコンポーネントの例外の共通インターフェース |
