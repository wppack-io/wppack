# Kernel

[English](../../../components/kernel/README.md) | 日本語

複数のプラグインとテーマで、1 つの DI コンテナを共有するためのコンポーネントです。プラグインとテーマを Kernel に登録すると、すべてのサービスの登録、コンテナのコンパイル、初期化処理を、決まった順序で実行します。

```mermaid
flowchart LR
    plugin["プラグイン"] -->|"registerPlugin()"| kernel["Kernel"]
    theme["テーマ"] -->|"registerTheme()"| kernel
    kernel -->|"init フック"| register["サービスの登録"] --> compile["コンパイル"] --> boot["初期化処理"]
```

## 目的別の案内

| 目的 | ページ |
|---|---|
| プラグインを登録する | このページの[プラグインを登録する](#プラグインを登録する) |
| テーマを登録する | このページの[テーマを登録する](#テーマを登録する) |
| テストなどで、実行の時点を制御する | このページの[手動でブートする](#手動でブートする) |
| 有効化時の処理、翻訳、ドロップインなどを追加する | [プラグインとテーマの実装](plugins-and-themes.md) |
| 実行順序、メソッド、例外を調べる | [リファレンス](reference.md) |

## インストール

```bash
composer require wppack/kernel
```

## プラグインを登録する

`src/` のクラスをサービスとして登録し、`#[AsHookSubscriber]` を付けたクラスのフックを WordPress に追加するプラグインの例です。フックの登録には、[Hook](../hook/README.md)（`wppack/hook`）を使用します。

### 1. プラグインのクラスを定義する

```php
// MyPlugin.php
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\ServiceDiscovery;
use WPPack\Component\Hook\DependencyInjection\HookServiceProvider;
use WPPack\Component\Hook\DependencyInjection\RegisterHookSubscribersPass;
use WPPack\Component\Hook\HookDiscovery;
use WPPack\Component\Kernel\AbstractPlugin;

final class MyPlugin extends AbstractPlugin
{
    // サービスを登録する
    public function register(ContainerBuilder $builder): void
    {
        $builder->addServiceProvider(new HookServiceProvider());

        $discovery = new ServiceDiscovery($builder);
        $discovery->discover(__DIR__ . '/src', 'MyPlugin\\');
    }

    // コンパイル時に実行する処理を返す
    public function getCompilerPasses(): array
    {
        return [new RegisterHookSubscribersPass()];
    }

    // コンパイル後の初期化処理を実行する
    public function boot(Container $container): void
    {
        // HookDiscovery の生成時に、フックが WordPress に追加される
        $container->get(HookDiscovery::class);
    }
}
```

### 2. メインファイルで登録する

```php
// my-plugin.php
use WPPack\Component\Kernel\Kernel;

Kernel::registerPlugin(new MyPlugin(__FILE__));
```

`init` フック（優先度 0）で、登録したすべてのプラグインとテーマが自動的にブートされます。プラグインとテーマは、互いの存在を意識する必要がありません。

`registerPlugin()` は、プラグインの有効化と無効化のフックも登録します。ブート後に呼び出した場合（管理画面でプラグインを有効化したリクエストなど）は、有効化と無効化のフックだけを登録し、`register()` と `boot()` は実行しません。

## テーマを登録する

`AbstractTheme` を継承したクラスを、`functions.php` で登録します。`register()`、`getCompilerPasses()`、`boot()` の役割は、プラグインと同じです。

```php
// MyTheme.php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\ServiceDiscovery;
use WPPack\Component\Kernel\AbstractTheme;

final class MyTheme extends AbstractTheme
{
    public function register(ContainerBuilder $builder): void
    {
        $discovery = new ServiceDiscovery($builder);
        $discovery->discover(__DIR__ . '/src', 'MyTheme\\');
    }
}
```

```php
// functions.php
use WPPack\Component\Kernel\Kernel;

Kernel::registerTheme(new MyTheme(__FILE__));
```

プラグインは、常にテーマより先に登録、ブートされます。そのため、テーマはプラグインが登録したサービスを上書き、拡張できます。

ブート後に `registerTheme()` を呼び出すと、`KernelAlreadyBootedException` がスローされます。

## 手動でブートする

テストや独自の起動処理では、`Kernel` のインスタンスを作成し、`boot()` を呼び出します。

```php
use WPPack\Component\Kernel\Kernel;

$kernel = new Kernel(debug: true, autoBoot: false);
$kernel->addPlugin(new MyPlugin('/path/to/my-plugin/my-plugin.php'));
$kernel->addTheme(new MyTheme('/path/to/my-theme/functions.php'));

$container = $kernel->boot();
```
