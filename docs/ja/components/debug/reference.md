# Debug リファレンス

[English](../../../components/debug/reference.md) | 日本語

使い方は [Debug](README.md) を参照してください。

## コンパイラーパス

| クラス | 動作 |
|---|---|
| `RegisterDataCollectorsPass` | `#[AsDataCollector]` または `debug.data_collector` タグを付けたサービスを、`Profile`、`ToolbarSubscriber`、`RedirectHandler` に渡す |
| `RegisterPanelRenderersPass` | `#[AsPanelRenderer]` または `debug.panel_renderer` タグを付けたサービスを、`ToolbarRenderer` に渡す |
| `InjectContainerSnapshotPass` | コンパイル時のサービス、タグ、コンパイラーパス、パラメータの一覧を `ContainerDataCollector` に渡す |

コレクターとレンダラーは、アトリビュートの `priority` の順に渡されます。タグだけを付けたサービスの優先度は 0 です。

## DI コンテナを使用せずにツールバーを表示する

`ToolbarSubscriber` に、`ToolbarRenderer` と同じ `Profile` を渡します。

```php
use WPPack\Component\Debug\DebugConfig;
use WPPack\Component\Debug\Profiler\Profile;
use WPPack\Component\Debug\Toolbar\ToolbarRenderer;
use WPPack\Component\Debug\Toolbar\ToolbarSubscriber;

$config = new DebugConfig(enabled: true, showToolbar: true);
$profile = new Profile();

$subscriber = new ToolbarSubscriber(
    config: $config,
    renderer: new ToolbarRenderer($profile), // 同じ Profile を渡す
    profile: $profile,
    collectors: $collectors,  // iterable<DataCollectorInterface>
);

// wp_footer / admin_footer (priority: 9999) にフック
$subscriber->register();
```

## Profile

リクエストの情報と、コレクターを保持します。

```php
use WPPack\Component\Debug\Profiler\Profile;

$profile = new Profile(token: 'abc123');
$profile->setUrl('/wp-admin/edit.php');
$profile->setMethod('GET');
$profile->setStatusCode(200);

// コレクターを追加
$profile->addCollector($requestCollector);
$profile->addCollector($databaseCollector);

// 経過時間（REQUEST_TIME_FLOAT からの ms）
echo $profile->getTime();
```

## クラス

| クラス | 説明 |
|---|---|
| `DebugConfig` | 設定 |
| `DependencyInjection\DebugServiceProvider` | Debug のサービスを登録する |
| `Profiler\Profile` | リクエストの情報とコレクターを保持する |
| `Profiler\Profiler` | クロージャの実行時間を計測する |
| `DataCollector\DataCollectorInterface` | [データコレクター](collectors.md)のインターフェース |
| `DataCollector\AbstractDataCollector` | データコレクターの基底クラス |
| `Toolbar\ToolbarRenderer` | ツールバーの HTML を生成する |
| `Toolbar\ToolbarSubscriber` | `wp_footer` と `admin_footer` でツールバーを出力する |
| `Toolbar\Panel\RendererInterface` | [パネルレンダラー](toolbar.md)のインターフェース |
| `Toolbar\Panel\AbstractPanelRenderer` | パネルレンダラーの基底クラス |
| `ErrorHandler\ErrorRenderer` | [エラーページ](error-pages.md)の HTML を生成する |
| `ErrorHandler\ExceptionHandler` | キャッチされなかった例外を表示する |
| `ErrorHandler\WpDieHandler` | `wp_die()` を表示する |
| `ErrorHandler\FatalErrorHandler` | 致命的なエラーを表示する |
| `ErrorHandler\RedirectHandler` | リダイレクトの中間ページを表示する |
| `ErrorHandler\FlattenException` | 例外を表示用の情報に変換する |
| `Handler\DebugHandler` | Logger のログをツールバーに渡す |
