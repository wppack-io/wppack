# プラグインとテーマの実装

[English](../../../components/kernel/plugins-and-themes.md) | 日本語

`AbstractPlugin` と `AbstractTheme` で使用できる機能です。登録の手順は [Kernel](README.md) を参照してください。

## サービスとパラメータを登録する

`register()` では、サービスプロバイダーや設定ファイルを追加し、パラメータを設定できます。プラグインのパスと URL は、`getPath()`、`getUrl()`、`getBasename()` で取得します。

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\WordPress\WordPressServiceProvider;

public function register(ContainerBuilder $builder): void
{
    // WordPress のサービス
    $builder->addServiceProvider(new WordPressServiceProvider());

    $builder->setParameter('plugin.dir', $this->getPath());
    $builder->setParameter('plugin.url', $this->getUrl());
}
```

コンテナには、`WPPack\Component\HttpFoundation\Request` が公開サービスとして登録されます。

## コンパイラーパスを追加する

`getCompilerPasses()` で返したコンパイラーパスは、ほかのプラグインが登録したサービスも含めて、定義を変更できます。

コンパイラーパスは、共有する 1 つのコンテナに対して実行されます。複数のプラグインが同じクラスのパスを返すと、そのパスはプラグインの数だけ実行されます。独自のパスは、複数回実行しても問題がないように実装してください。

## 有効化と無効化の処理を定義する

`onActivate()` と `onDeactivate()` は、WordPress の有効化と無効化のフックに自動的に登録されます。

```php
public function onActivate(): void
{
    // 有効化時の処理（テーブルの作成など）
}

public function onDeactivate(): void
{
    // 無効化時の処理
}
```

## ネットワーク有効化を確認する

`AbstractPlugin` の `isNetworkActivated()` は、マルチサイトでプラグインがネットワーク有効化されている場合に `true` を返します。シングルサイトでは、常に `false` を返します。

`boot()` で、`AdminPageRegistry` などに有効化の状態を渡す場合に使用します。

```php
public function boot(Container $container): void
{
    $pageRegistry = $container->get(AdminPageRegistry::class);
    $pageRegistry->register($page, $this->isNetworkActivated());
}
```

## 翻訳を読み込む

プラグインのクラスに `#[TextDomain]` を付けると、`boot()` の前に `load_plugin_textdomain()` が呼び出されます。テキストドメインが複数ある場合は、繰り返し指定できます。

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

| 引数 | 型 | デフォルト | 説明 |
|---|---|---|---|
| `domain` | `string` | （必須） | テキストドメイン |
| `path` | `string` | `'languages'` | 言語ファイルのディレクトリ（プラグインのディレクトリからの相対パス） |

テーマのクラスに付けた `#[TextDomain]` は読み取られません。テーマでは、`boot()` で `load_theme_textdomain()` を呼び出してください。

翻訳した文字列の取得には、[Translation](../translation/README.md) の `Translator` を使用できます。

## ドロップインを設置する

`object-cache.php` などのドロップインを `WP_CONTENT_DIR` に設置するプラグインでは、`ManagesDropin` トレイトを使用します。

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

| メソッド | 動作 |
|---|---|
| `installDropin()` | シンボリックリンクを作成する。作成できない場合は、ファイルをコピーする。同名のファイルがすでにある場合と、`WP_CONTENT_DIR` に書き込めない場合は、何もしない |
| `uninstallDropin()` | リンク先がこのプラグインのファイルであるシンボリックリンクか、先頭 512 バイトに `getDropinSignature()` の文字列を含むファイルの場合だけ、削除する |
