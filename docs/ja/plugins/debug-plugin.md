# DebugPlugin

[English](../../plugins/debug-plugin.md) | 日本語

WordPress の開発デバッグツールバーとプロファイラーを有効にするプラグイン。`wppack/debug` コンポーネントが提供するデータ収集・ツールバー描画・プロファイリング機能を、WordPress プラグインとしてブートストラップする薄いレイヤー。

## 概要

DebugPlugin は `wppack/debug` の薄いラッパーです:

- **データ収集**: `wppack/debug` の DataCollector 群がリクエスト・イベント・コンテナ等の情報を収集
- **ツールバー描画**: `wppack/debug` の `ToolbarRenderer` / `ToolbarSubscriber` がページ下部にツールバーを出力
- **プロファイリング**: `wppack/debug` の `Profiler` / `Profile` が実行時間を計測
- **エラーハンドラ**: `ExceptionHandler` / `WpDieHandler` がエラーを整形表示
- **リダイレクトハンドラ**: `RedirectHandler` が POST → redirect → GET フローでツールバー付き中間ページを表示
- **致命的エラーハンドラ**: `FatalErrorHandler` が `fatal-error-handler.php` ドロップイン経由で致命的エラーを整形表示
- **早期例外ハンドラ**: `ExceptionHandler`（軽量モード）が同ドロップイン経由で DI コンテナ起動前の未キャッチ例外を整形表示
- **早期リダイレクトハンドラ**: 同じドロップインが、DI コンテナ起動前のリダイレクト用に軽量モードの `RedirectHandler` も登録する。ただしドロップイン側の設定（ツールバー無効）では働かないため、起動前のリダイレクトはインターセプトされない
- **DebugPlugin** はプラグインブートストラップ、`DebugConfig` のオーバーライド（`enabled: true`, `showToolbar: true`）、コンパイラーパス登録、ドロップイン管理を担当

## アーキテクチャ

### パッケージ構成

```
wppack/debug            ← デバッグ基盤（DataCollector, Profiler, Toolbar, ErrorHandler, FatalErrorHandler, ExceptionHandler）
    ↑
wppack/logger           ← PSR-3 ロガー（エラーハンドラのログ出力）
    ↑
wppack/debug-plugin     ← WordPress 統合（ブートストラップ, 設定, DI, ドロップイン管理）
```

### レイヤー構成

```
src/Plugin/DebugPlugin/
├── wppack-debug.php                              ← Bootstrap（Kernel::registerPlugin）
├── src/
│   ├── DebugPlugin.php                           ← PluginInterface 実装
│   └── DependencyInjection/
│       └── DebugPluginServiceProvider.php         ← サービス登録
└── tests/
```

## 依存パッケージ

| パッケージ | 用途 |
|-----------|------|
| wppack/debug | デバッグ基盤（DataCollector, Profiler, Toolbar, ErrorHandler） |
| wppack/dependency-injection | DI コンテナ |
| wppack/kernel | プラグインブートストラップ（PluginInterface） |
| wppack/hook | WordPress フック統合 |
| wppack/logger | PSR-3 ロガー（エラーハンドラのログ出力） |
| wppack/stopwatch | コード実行時間の計測 |
| wppack/templating | テンプレートエンジン（パネルレンダリング） |

## 名前空間

```
WPPack\Plugin\DebugPlugin\
```

## 設定

`wp-config.php` で `WP_DEBUG` を `true` にし、環境タイプを `production` 以外にしてプラグインを有効化すると動作します。環境タイプを指定しないと WordPress は `production` とみなすため、ツールバーもエラーページも表示されません。

```php
// wp-config.php
define('WP_DEBUG', true);
define('WP_ENVIRONMENT_TYPE', 'local'); // または 'development' / 'staging'
```

### Fatal Error Handler ドロップイン

プラグイン有効化時に `fatal-error-handler.php` を `wp-content/` に設置します。シンボリックリンクを作り、作れない環境ではコピーします。このドロップインは 3 つのサービスを早期登録します:

1. **`ExceptionHandler`** — ドロップインロード時に `set_exception_handler()` で登録（DI 依存なしの軽量モード）。プラグインロード中、DI コンテナコンパイル中、`Kernel::boot()` 内部等で発生する未キャッチ例外をキャッチ。`DebugPlugin::boot()` 後は DI 依存注入済みの `ExceptionHandler` が上書きし、早期インスタンスは previous handler として保持される
2. **`RedirectHandler`** — `wp_redirect` フィルタでリダイレクトをインターセプト（DI 依存なしの軽量モード、ツールバーなし）。ドロップイン側の設定では働かない。`DebugPlugin::boot()` 後は DI 依存注入済みの `RedirectHandler` が上書き
3. **`FatalErrorHandler`** — `WP_Fatal_Error_Handler` 実装として return。致命的な PHP エラー（`E_ERROR`, `E_PARSE` 等）をシャットダウン時にキャッチ

`ExceptionHandler` と `FatalErrorHandler` は `ErrorRenderer` による詳細なエラーページを表示します。

この段階ではログイン中のユーザーをまだ判定できないため、ロールは確認せず、環境タイプと IP（`127.0.0.1` / `::1`）だけで表示するかどうかを決めます。

プラグイン無効化時には、WPPack が設置したドロップインのみ削除します（シンボリックリンクはリンク先、コピーはシグネチャで判定）。

### `WPPACK_DEBUG_ENABLED` キルスイッチ

サーバーレス環境等でドロップインファイルを削除できない場合は、`WPPACK_DEBUG_ENABLED` 定数で無効化できます:

```php
// wp-config.php
define('WPPACK_DEBUG_ENABLED', false);
```

| 状態 | 動作 |
|------|------|
| 未定義 + `WP_DEBUG=true` | 有効（カスタムハンドラ。環境タイプが `production` なら表示しない） |
| 未定義 + `WP_DEBUG=false` | 無効（WordPress デフォルト） |
| `= false` | 強制無効（ファイル削除不要のキルスイッチ。止まるのはドロップインだけで、プラグインは動く） |
| `= true` + `WP_DEBUG=true` | 有効 |
| `= true` + `WP_DEBUG=false` | 無効（`WP_DEBUG` が優先） |

### セーフティガード

`WP_DEBUG` が `false` のとき、プラグインはロードされません。

ロードされていても、次のどれかに当てはまるとツールバーもエラーページも表示しません:

- `wp_get_environment_type()` が `'production'` を返す
- リクエスト元 IP がホワイトリスト外
- 現在のユーザーが許可されたロールを持っていない

ツールバーは、AJAX・WP-Cron・REST API のリクエストでも表示しません。

WordPress 7.2 以降、`wp-config.php` で `WP_DEBUG` を定義しない場合、環境タイプが `local` / `development`（または開発モードが有効）なら WordPress 本体が `WP_DEBUG` を `true` に定義します。そのため、環境タイプが `local` / `development` ならプラグインを有効化するだけでデバッグ機能が動きます（IP・ロールのホワイトリストは引き続き適用されます）。止めたい場合は `define('WP_DEBUG', false);` を明示してください。

ツールバーの表示条件（IP・ロール）は `DebugConfig` で制御されます。デフォルトでは localhost（`127.0.0.1` / `::1`）からの管理者アクセスのみ表示されます。Docker やプロキシ経由で `REMOTE_ADDR` が別の IP になる環境では、自分のプラグインの `register()` で `DebugConfig` を登録し直してください（DebugPlugin より後に登録されたプラグインの定義が使われます）:

```php
use WPPack\Component\Debug\DebugConfig;

$builder->register(DebugConfig::class)
    ->setArgument('$enabled', true)
    ->setArgument('$showToolbar', true)
    ->setArgument('$ipWhitelist', ['127.0.0.1', '::1', '172.18.0.1'])
    ->setArgument('$roleWhitelist', ['administrator']);
```

ドロップインの IP ホワイトリストは固定で、この設定は効きません。

## 主要クラス

### DebugPlugin

`PluginInterface` 実装。`Kernel::registerPlugin()` で登録される。

```php
namespace WPPack\Plugin\DebugPlugin;

final class DebugPlugin extends AbstractPlugin
{
    public function register(ContainerBuilder $builder): void;
    public function getCompilerPasses(): array;
    public function boot(Container $container): void;
    public function onActivate(): void;   // fatal-error-handler.php drop-in install
    public function onDeactivate(): void; // fatal-error-handler.php drop-in removal
}
```

#### コンパイラーパス

`getCompilerPasses()` は以下のパスを登録します:

| パス | 説明 |
|-----|------|
| `RegisterLoggerPass` | ロガーチャンネルの登録 |
| `RegisterDataCollectorsPass` | コンテナに登録されたサービスのうち、`#[AsDataCollector]` または `debug.data_collector` タグ付きのものを登録 |
| `RegisterPanelRenderersPass` | コンテナに登録されたサービスのうち、`#[AsPanelRenderer]` または `debug.panel_renderer` タグ付きのものを登録 |
| `RegisterHookSubscribersPass` | `hook.subscriber` タグ付きサービスの登録 |
| `InjectContainerSnapshotPass` | コンパイル時のコンテナ状態を `ContainerDataCollector` に注入 |

#### boot()

`boot()` で以下のサービスを起動します:

- `ToolbarSubscriber::register()` — `wp_footer` / `admin_footer` フックでツールバーを出力
- `RedirectHandler::register()` — `wp_redirect` フィルタでリダイレクトをインターセプトし中間ページを表示
- `ExceptionHandler::register()` — `set_exception_handler()` で例外を整形表示
- `WpDieHandler::register()` — `wp_die_handler` / `wp_die_ajax_handler` / `wp_die_json_handler` フィルタでエラーを整形表示

#### onActivate() / onDeactivate()

`fatal-error-handler.php` ドロップインのライフサイクル管理:

- **`onActivate()`**: `wp-content/fatal-error-handler.php` が未存在かつ書き込み可能な場合、`wppack/debug` の `drop-in/fatal-error-handler.php` へのシンボリックリンクを作成（失敗したらコピー）
- **`onDeactivate()`**: リンク先またはシグネチャ（`WPPack Fatal Error Handler Drop-in`）を確認し、WPPack 製のドロップインのみ削除

### DependencyInjection\DebugPluginServiceProvider

DI サービスプロバイダ。

```php
namespace WPPack\Plugin\DebugPlugin\DependencyInjection;

final class DebugPluginServiceProvider implements ServiceProviderInterface
{
    public function register(ContainerBuilder $builder): void;
}
```

主な処理:

1. `LoggerServiceProvider` を登録（未登録の場合）
2. `DebugServiceProvider` を登録（DataCollector 群、Profiler、Toolbar、ErrorHandler）
3. `logger.debug` チャンネルを登録（未登録の場合）
4. `DebugConfig` を `enabled: true`, `showToolbar: true` でオーバーライド

## データ収集パネル

`wppack/debug` が提供する標準 DataCollector:

| パネル | 説明 |
|-------|------|
| `wordpress` | WordPress バージョン、環境タイプ、マルチサイト、デバッグ定数 |
| `plugin` | 有効なプラグイン |
| `theme` | 有効なテーマ |
| `request` | リクエスト/レスポンス情報（メソッド、URL、ヘッダー、パラメータ） |
| `router` | マッチしたリライトルール、テンプレート、クエリ変数 |
| `rest` | REST API のエンドポイント |
| `ajax` | WordPress の AJAX |
| `http_client` | HTTP API 呼び出しの記録（URL、ステータス、時間） |
| `wp_error` | 発生した `WP_Error` |
| `stopwatch` | WordPress のライフサイクルと Stopwatch の計測時間 |
| `memory` | メモリ使用量 |
| `database` | クエリの一覧、重複、遅いクエリ |
| `cache` | オブジェクトキャッシュのヒット率 |
| `event` | WordPress フックの発火状況と実行時間 |
| `security` | 現在のユーザー、ロール、権限 |
| `logger` | ログ、PHP エラー、非推奨の警告 |
| `container` | DI コンテナのサービス一覧、コンパイラーパス、タグ |
| `asset` | スクリプトとスタイルシート |
| `widget` | ウィジェット |
| `shortcode` | ショートコード |
| `admin` | 管理画面のページ |
| `mail` | `wp_mail()` で送ったメール |
| `scheduler` | WP-Cron と Action Scheduler のタスク |
| `translation` | 翻訳の読み込みと未翻訳の文字列 |
| `feed` | フィード |
| `environment` | PHP のバージョン・拡張・ini 設定、OPcache、サーバー、実行環境（Lambda、ECS、Docker など） |
| `dump` | `DumpDataCollector::capture()` に渡した値 |
| `debug_bar_panel` | Debug Bar プラグイン互換パネル（有効時のみ表示） |

このほか、コレクターを持たない `performance` パネルが、ほかのパネルの結果をまとめて表示します。各コレクターの詳細は [データコレクター一覧](../components/debug/collectors.md) を参照してください。

### カスタム DataCollector の追加

`#[AsDataCollector]` アトリビュートを付けたクラスを作り、自分のプラグインの `register()` でサービスとして登録すると、ツールバーに表示されます:

```php
use WPPack\Component\Debug\Attribute\AsDataCollector;
use WPPack\Component\Debug\DataCollector\AbstractDataCollector;

#[AsDataCollector(name: 'my_collector', priority: 50)]
final class MyDataCollector extends AbstractDataCollector
{
    public function getName(): string { return 'my_collector'; }
    public function getLabel(): string { return 'My Data'; }

    public function collect(): void
    {
        $this->data = ['key' => 'value'];
    }

    public function getIndicatorValue(): string { return '42'; }
}

// 自分のプラグインの register(ContainerBuilder $builder) で登録する
$builder->register(MyDataCollector::class);
```
