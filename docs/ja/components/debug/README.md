# Debug コンポーネント

[English](../../../components/debug/README.md) | 日本語

> [!WARNING]
> **このコンポーネントは開発環境専用です。**
>
> - **本番環境での利用は絶対に避けてください。** `wp_get_environment_type() === 'production'` の場合は自動的に無効化されます。
> - 収集データにはリクエストヘッダー、POST パラメータ、データベースクエリ等の**機密情報が含まれる可能性**があります。パスワードやトークン等の既知の機密キーは自動的にマスクされますが、すべてのケースをカバーするものではありません。
> - `ipWhitelist` と `roleWhitelist` を適切に設定し、アクセスを制限してください。
> - ステージング環境では `enabled: false` をデフォルトとし、必要時のみ有効化することを推奨します。

Debug コンポーネントは、Symfony スタイルの Web デバッグツールバーと美麗なエラーページを WordPress 環境で提供します。完全オリジナルの UI を `wp_footer` / `admin_footer` にレンダリングし、拡張可能なコレクター・パネルレンダラーシステムによるプロファイリング・モニタリング機能を備えています。

## このコンポーネントの機能

- **オリジナル Web デバッグツールバー** — ページ下部に固定表示、インライン CSS/JS で外部アセット不要
- **美麗なエラーページ** — コードコンテキスト付きスタックトレース、previous exception の表示、テキストのコピーボタン
- **データベースクエリ分析** — クエリ数、合計時間、重複・スロークエリ検出、最適化サジェスチョン
- **メモリ使用量トラッキング** — スナップショットベースの計測、メモリリミットとの比率表示
- **実行時間計測** — WordPress ライフサイクルフェーズ別タイミング、Stopwatch によるカスタム計測
- **`WP_Error` の追跡** — リクエスト中に作られた `WP_Error` のコード・メッセージ・発生箇所
- **キャッシュ統計** — オブジェクトキャッシュのヒット率、トランジェント操作追跡
- **拡張可能なコレクターシステム** — `#[AsDataCollector]` アトリビュートによるカスタムコレクター登録
- **パネルレンダラーシステム** — `#[AsPanelRenderer]` アトリビュートによるカスタムパネル登録
- **サードパーティ拡張統合** — Debug Bar パネル拡張をアダプター経由で取り込み表示

## インストール

```bash
composer require wppack/debug
```

## 基本コンセプト

### Before（従来の WordPress）

```php
// 限定的な情報での基本的なデバッグ
define('WP_DEBUG', true);
define('SAVEQUERIES', true);

global $wpdb;
print_r($wpdb->queries);

echo 'Memory: ' . memory_get_usage(true);

$start = microtime(true);
// Some code
echo 'Time: ' . (microtime(true) - $start);
```

### After（WPPack Debug）

```php
use WPPack\Component\Debug\DebugConfig;
use WPPack\Component\Debug\Profiler\Profiler;
use WPPack\Component\Stopwatch\Stopwatch;

// 設定 — コンストラクタ引数で渡す
$config = new DebugConfig(enabled: true, showToolbar: true);

// Stopwatch で任意の処理を計測
$stopwatch = new Stopwatch();
$stopwatch->start('my_operation', 'business');
// ... some work ...
$event = $stopwatch->stop('my_operation');
echo $event->duration; // ms

// Profiler でクロージャをプロファイリング
$profiler = new Profiler($stopwatch);
$result = $profiler->profile('order.create', function () use ($data) {
    return createOrder($data);
});

// ツールバーは ToolbarSubscriber::register() を呼ぶと wp_footer でレンダリング
// エラーページは ExceptionHandler::register() を呼ぶと未キャッチ例外で表示
```

## コア機能

### デバッグ設定（DebugConfig）

```php
use WPPack\Component\Debug\DebugConfig;

$config = new DebugConfig(
    enabled: true,                                  // デバッグ有効化
    showToolbar: true,                              // ツールバー表示
    ipWhitelist: ['127.0.0.1', '::1'],             // 許可 IP
    roleWhitelist: ['administrator'],               // 許可ロール
);

$config->isEnabled();           // enabled + WP_DEBUG + !production チェック
$config->isAccessAllowed();    // isEnabled + IP ホワイトリスト + ロールホワイトリスト
$config->shouldShowToolbar();   // isAccessAllowed + showToolbar + !ajax/cron/REST
$config->isAllowedIp($ip);     // IP ホワイトリストチェック
$config->isAllowedRole();      // ロールホワイトリストチェック
```

`WP_DEBUG` が `false` に定義されているとき、または `wp_get_environment_type()` が `'production'` のとき、`isEnabled()` は `false` を返します。`roleWhitelist` を空配列にするとロールのチェックを行いません。

### Stopwatch（タイマー計測）

[Stopwatch コンポーネント](../stopwatch/)が提供するタイマー機能を使用します。

```php
use WPPack\Component\Stopwatch\Stopwatch;

$stopwatch = new Stopwatch();

// 計測開始・停止
$stopwatch->start('database.query', 'database');
// ... execute query ...
$event = $stopwatch->stop('database.query');

echo $event->name;       // 'database.query'
echo $event->category;   // 'database'
echo $event->duration;   // ms（float）
echo $event->memory;     // bytes（stop 時点）

// 複数の計測を並行実行
$stopwatch->start('cache.get');
$stopwatch->start('template.render');
$stopwatch->stop('cache.get');
$stopwatch->stop('template.render');

// 全イベント取得
$events = $stopwatch->getEvents();
```

### Profiler（クロージャプロファイリング）

```php
use WPPack\Component\Debug\Profiler\Profiler;
use WPPack\Component\Stopwatch\Stopwatch;

$profiler = new Profiler(new Stopwatch());

// 戻り値はクロージャの結果。第3引数でカテゴリを指定できる（デフォルト: 'default'）
$user = $profiler->profile('user.fetch', function () use ($id) {
    return $database->find('users', $id);
});

// ネストも可能
$result = $profiler->profile('order.create', function () use ($profiler, $data) {
    $user = $profiler->profile('order.user_lookup', function () use ($data) {
        return findUser($data['user_id']);
    });

    return $profiler->profile('order.save', function () use ($data) {
        return saveOrder($data);
    });
});

// Stopwatch イベントを取得
$events = $profiler->getStopwatch()->getEvents();
```

### Profile（リクエストプロファイルデータ）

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

## データコレクター

### 組み込みコレクター

| コレクター | 名前 | Indicator 表示 | 説明 |
|-----------|------|---------------|------|
| `RequestDataCollector` | request | Method + Status | HTTP リクエスト/レスポンス情報 |
| `StopwatchDataCollector` | stopwatch | —（アイコンのみ） | WP ライフサイクルフェーズ別タイミング |
| `MemoryDataCollector` | memory | Peak memory | メモリ使用量スナップショット |
| `DatabaseDataCollector` | database | 合計秒数 | クエリ分析（重複/スロー検出） |
| `CacheDataCollector` | cache | Hit rate | オブジェクトキャッシュ統計 |
| `HttpClientDataCollector` | http_client | リクエスト数 | 外部 HTTP リクエスト（タイミング/ステータス） |
| `RouterDataCollector` | router | テンプレート名 | マッチしたルール・テンプレート・クエリ変数 |
| `PluginDataCollector` | plugin | プラグイン数 | アクティブプラグイン情報 |
| `ThemeDataCollector` | theme | —（アイコンのみ） | アクティブテーマ情報 |
| `EventDataCollector` | event | フックの合計秒数 | WordPress フックモニタリング |
| `AjaxDataCollector` | ajax | AJAX 数 | 登録済み AJAX アクションと、ページから送られた `admin-ajax.php` リクエスト |
| `RestDataCollector` | rest | —（アイコンのみ） | REST API エンドポイント情報 |
| `AssetDataCollector` | asset | エンキュー数 | スクリプト/スタイルシートの登録・エンキュー状況 |
| `AdminDataCollector` | admin | スクリーン ID | 管理画面情報 |
| `LoggerDataCollector` | logger | ログ数 | ログメッセージ・PHP エラー・非推奨警告 |
| `DumpDataCollector` | dump | dump 数 | `capture()` に渡した変数のダンプ |
| `MailDataCollector` | mail | メール数 | wp_mail() 送信メール追跡 |
| `SecurityDataCollector` | security | ユーザー名 | 現在のユーザー・ロール・権限 |
| `WpErrorDataCollector` | wp_error | エラー数 | リクエスト中に発生した `WP_Error` |
| `WidgetDataCollector` | widget | ウィジェット数 | 登録済みウィジェット情報 |
| `ContainerDataCollector` | container | サービス数 | DI コンテナのサービス情報 |
| `ShortcodeDataCollector` | shortcode | ショートコード数 | 登録済みショートコード情報 |
| `FeedDataCollector` | feed | フィード数 | RSS/Atom フィード情報 |
| `EnvironmentDataCollector` | environment | PHP バージョン + サーバー | PHP/サーバー/実行環境の情報 |
| `SchedulerDataCollector` | scheduler | WP-Cron イベント数 | WP-Cron と Action Scheduler の情報 |
| `TranslationDataCollector` | translation | 未翻訳数 | テキストドメイン・翻訳漏れ検出 |
| `WordPressDataCollector` | wordpress | WP version | WordPress のバージョン・環境タイプ・デバッグ定数 |

> 各コレクターの詳細（収集データ、Indicator 色の基準、WordPress フック等）は [collectors.md](./collectors.md) を参照してください。

### 代表的なコレクター

#### RequestDataCollector

HTTP リクエスト/レスポンス情報を収集。

- `$_SERVER`, `$_GET`, `$_POST`, `$_COOKIE` を収集
- `status_header` フィルターでステータスコードをキャプチャ
- `wp_headers` フィルターでレスポンスヘッダーをキャプチャ
- `http_api_debug` アクションで外部 HTTP API 呼び出しも追跡
- 機密データ自動マスク: `$_POST` / `$_COOKIE` 内のパスワード・トークン・API キー等、`Authorization` / `Cookie` 等のヘッダー
- Indicator 色: green（3xx 未満）、yellow（3xx）、red（4xx/5xx）

#### DatabaseDataCollector

WordPress クエリログを分析。`SAVEQUERIES` 有効時に動作（Debug コンポーネントは `SAVEQUERIES` を定義しません）。

- `log_query_custom_data` フィルターでリアルタイム収集
- `$wpdb->queries` からのフォールバック一括収集
- 重複クエリ検出（同一の SQL とパラメータの組み合わせが複数回実行）
- スロークエリ検出（>100ms）
- 最適化サジェスチョン自動生成
- Indicator 色: green（<0.5s）、yellow（<1s）、red（>=1s）

#### MemoryDataCollector

メモリ使用量をスナップショットベースで計測。

```php
use WPPack\Component\Debug\DataCollector\MemoryDataCollector;

$collector = new MemoryDataCollector();

// 手動スナップショット
$collector->takeSnapshot('before_heavy_operation');
// ... heavy operation ...
$collector->takeSnapshot('after_heavy_operation');

// WordPress フック経由の自動スナップショット:
// wp_loaded, template_redirect, wp_footer, shutdown
```

`wp_footer` のスナップショットは priority 9998 で、ツールバーの描画（priority 9999）の直前に撮られます。`shutdown` のスナップショットは描画より後に撮られるため、ページ下部のツールバーには出ません。

- Indicator 色: green（<70% of limit）、yellow（<90%）、red（>=90%）

#### CacheDataCollector

WordPress オブジェクトキャッシュの統計を収集。

- `$wp_object_cache` に `getMetrics()` があればその値、なければ `cache_hits` / `cache_misses` から取得
- `set_transient`, `deleted_transient`, `set_site_transient`, `deleted_site_transient` フックでトランジェント操作も追跡
- Indicator 色: green（>=80%）、yellow（>=50%）、red（<50%）

### カスタムコレクターの作成

```php
use WPPack\Component\Debug\Attribute\AsDataCollector;
use WPPack\Component\Debug\DataCollector\AbstractDataCollector;

#[AsDataCollector(name: 'api_calls', priority: 40)]
final class ApiCallsDataCollector extends AbstractDataCollector
{
    /** @var list<array{url: string, method: string, time: float, status: int}> */
    private array $calls = [];

    public function getName(): string
    {
        return 'api_calls';
    }

    public function trackCall(string $url, string $method, float $time, int $status): void
    {
        $this->calls[] = compact('url', 'method', 'time', 'status');
    }

    public function collect(): void
    {
        $totalTime = array_sum(array_column($this->calls, 'time'));

        $this->data = [
            'calls' => $this->calls,
            'total_count' => count($this->calls),
            'total_time' => $totalTime,
        ];
    }

    public function getIndicatorValue(): string
    {
        return (string) ($this->data['total_count'] ?? 0);
    }

    public function getIndicatorColor(): string
    {
        $count = $this->data['total_count'] ?? 0;

        return match (true) {
            $count < 5 => 'green',
            $count < 15 => 'yellow',
            default => 'red',
        };
    }
}
```

## パネルレンダラー

ツールバーの各パネル（インジケーター + サイドバーパネル）は、`AbstractPanelRenderer` を継承し `RendererInterface` を実装するパネルレンダラーが描画します。`AbstractPanelRenderer` からは、コレクターのデータ、フォーマッター（`getFormatters()`）、テーブル・パフォーマンスカード・タイムライン等の部分テンプレートを描く `getPhpRenderer()` を利用できます。

```mermaid
flowchart LR
    n1["DataCollector"]
    n2["Profile"]
    n1 --> n2
    n3["PanelRenderer"]
    n2 --> n3
    n4["ToolbarRenderer"]
    n3 --> n4
    n5["HTML"]
    n4 --> n5
```

組み込みパネルレンダラーは 30 個。`PerformancePanelRenderer` のように複数コレクターのデータを集約するパネルや、`GenericPanelRenderer`（専用レンダラーがないコレクターのフォールバック）もあります。

カスタムパネルレンダラーの作成方法やアーキテクチャの詳細は [toolbar.md](./toolbar.md) を参照してください。

## エラーハンドラー

Debug コンポーネントは 4 つのエラーハンドラーを提供します。ツールバーやプロファイルなどの DI 依存はコンストラクタで nullable になっており、`ExceptionHandler` はドロップインによる早期登録（DI なし軽量モード）と、[DebugPlugin](../../plugins/debug-plugin.md) の `DebugPlugin::boot()` による DI 版への置換の両方で使われます。

### ExceptionHandler

`set_exception_handler()` で未キャッチ例外をインターセプトし、HTML エラーページを表示:

1. 例外クラス名 + コード + メッセージ
2. 折りたたみ可能なスタックトレース（各フレームにファイル:行、引数、コードスニペット。該当行をハイライト、±10行コンテキスト）
3. Previous exception チェーン
4. 例外とトレースをプレーンテキストでコピーする Copy ボタン
5. デバッグツールバー（コンストラクタに `ToolbarRenderer` と `Profile` を渡したとき）

リクエスト・環境・パフォーマンスの情報はツールバーのパネルで確認します。

```php
use WPPack\Component\Debug\DebugConfig;
use WPPack\Component\Debug\ErrorHandler\ErrorRenderer;
use WPPack\Component\Debug\ErrorHandler\ExceptionHandler;

$config = new DebugConfig(enabled: true);
$renderer = new ErrorRenderer();
$handler = new ExceptionHandler($renderer, $config);

// PHP 例外ハンドラーとして登録
$handler->register();

// Routing コンポーネントの wppack_routing_exception アクションにもフック可能
add_action('wppack_routing_exception', [$handler, 'onRoutingException']);
```

`isAccessAllowed()` が `false` のとき（本番環境、許可していない IP・ロールなど）は、前に登録されていた例外ハンドラーに渡します。なければ例外を投げ直します。

### WpDieHandler

`wp_die_handler` / `wp_die_ajax_handler` / `wp_die_json_handler` フィルタで `wp_die()` をインターセプトし、コンテキストに応じた 3 つのハンドラバリアントで整形表示:

- **HTML ハンドラ** — 美麗なエラーページ（ExceptionHandler と同じ UI）をレンダリング
- **Ajax ハンドラ** — JSON レスポンスで返却
- **JSON ハンドラ** — JSON レスポンスで返却

JSON のキーは `error`, `message`, `status`, `wp_error_codes`, `file`, `line` です。`isAccessAllowed()` が `false` のとき、および `wp_send_json()` の終了処理では、元のハンドラーに渡します。

`wp_die()` の呼び出し元をバックトレースから特定し、正確なファイル:行をエラーページに表示します。`WP_Error` が渡された場合はエラーコード・データも収集し、`WP_Error` が作られた箇所を previous exception として表示します。

### RedirectHandler

`wp_redirect` フィルタ（priority: `PHP_INT_MAX`）でリダイレクトをインターセプトし、プロファイルデータ付きの中間ページを表示:

- shutdown function ベースで中間ページをレンダリング
- コンストラクタに `ToolbarRenderer` と `Profile` を渡すとツールバー付き、渡さなければツールバーなしの中間ページを表示
- `DebugConfig::shouldShowToolbar()` が `false` のときはインターセプトせず、通常どおりリダイレクトする
- 中間ページのリンク（Follow redirect）でリダイレクト先に進む。`http` / `https` 以外のスキームはリンクにしない
- CLI（WP-CLI など）では中間ページを表示しない
- POST → redirect → GET パターンでのリクエストプロファイリングに有用

### FatalErrorHandler

WordPress の `WP_Fatal_Error_Handler` の代わりに使われる、`handle()` メソッドを持つクラスです。致命的な PHP エラー（`E_ERROR`, `E_PARSE`, `E_CORE_ERROR`, `E_COMPILE_ERROR`, `E_USER_ERROR`）をシャットダウン時にキャッチし、`ErrorRenderer` で整形表示します。`fatal-error-handler.php` ドロップインから return されることで WordPress に登録されます。

### ドロップインによる二段階アーキテクチャ

`fatal-error-handler.php` ドロップインは、DI コンテナ起動前（WordPress の `mu-plugins` ロード前）に以下を早期登録します:

1. **ExceptionHandler**（軽量モード） — `set_exception_handler()` で登録
2. **WpErrorDataCollector** — `wp_error_added` アクションで登録。DI コンテナの起動前に作られた `WP_Error` も記録する
3. **ErrorLogInterceptor** — `wppack/logger` があるとき、`error_log()` の出力をキャプチャする
4. **FatalErrorHandler** — `WP_Fatal_Error_Handler` の代わりとして return

ドロップインは `WP_DEBUG` が `true` のときだけ動き、`define('WPPACK_DEBUG_ENABLED', false)` で止められます。この段階では IP（`127.0.0.1` / `::1`）だけを確認し、ロールは確認しません。

`DebugPlugin::boot()` 実行後、DI コンテナから取得した完全版のハンドラーが `register()` で上書きします。これにより、プラグインロード中や DI コンテナコンパイル中の例外もキャッチできます。

### FlattenException

例外をレンダリング可能な形式に変換:

```php
use WPPack\Component\Debug\ErrorHandler\FlattenException;

$flat = FlattenException::createFromThrowable($exception);

$flat->getClass();      // 例外クラス名
$flat->getMessage();    // メッセージ
$flat->getFile();       // ファイルパス
$flat->getLine();       // 行番号
$flat->getStatusCode(); // HTTP ステータスコード（HttpException 対応）
$flat->getTrace();      // コードコンテキスト付きトレース
$flat->getChain();      // 例外自身から始まる Previous exception チェーン
$flat->toPlainText(fn(string $path): string => $path); // プレーンテキスト表現（引数はパスの短縮処理）
```

## ツールバー

### ToolbarRenderer

ページ下部に固定表示するオリジナルデバッグツールバー:

- **インジケーターバー**: 各コレクターのインジケーター（アイコン + 値）を横並び表示
- **サイドバーパネル**: インジケータークリックで展開するパネル
- コンストラクタの第1引数に `Profile` が必須
- インライン CSS/JS（外部アセット不要）
- CSS は `#wppack-debug` スコープで名前衝突回避
- z-index: 99999 で常に最前面
- 背景は白。配色は `CssTheme::cssVariables()` の CSS カスタムプロパティで定義

### ToolbarSubscriber

WordPress フックと統合して自動表示。`wp_footer` / `admin_footer`（priority: 9999）にフックし、ページ下部にツールバーをレンダリングします:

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

リダイレクト処理は `RedirectHandler` が担当します（`wp_redirect` フィルタ経由）。

## アダプター（サードパーティ拡張統合）

Debug Bar プラグインの UI とは別に、サードパーティ製の拡張パネルをアダプター経由で WPPack ツールバーに取り込み表示。

### DebugBarPanelAdapter

`debug_bar_panels` フィルターから登録済みパネルを取得し、各パネルの `title()` と `render()` の出力（`wp_kses_post()` 済み）を 1 つのパネルにまとめて表示します。パネルが 1 つもなければ表示しません。

Debug Bar プラグインがなくても動くよう、互換用の `Debug_Bar` / `Debug_Bar_Panel` クラスを同梱しています（同名のクラスがすでにあれば定義しません）:

```php
add_filter('debug_bar_panels', function (array $panels): array {
    $panels[] = new My_Debug_Bar_Panel('My Panel'); // Debug_Bar_Panel を継承したクラス

    return $panels;
});
```

## DI 統合

### DebugServiceProvider

```php
use WPPack\Component\Debug\DebugConfig;
use WPPack\Component\Debug\DependencyInjection\DebugServiceProvider;
use WPPack\Component\Debug\DependencyInjection\InjectContainerSnapshotPass;
use WPPack\Component\Debug\DependencyInjection\RegisterDataCollectorsPass;
use WPPack\Component\Debug\DependencyInjection\RegisterPanelRenderersPass;
use WPPack\Component\Debug\ErrorHandler\ExceptionHandler;
use WPPack\Component\Debug\Toolbar\ToolbarSubscriber;
use WPPack\Component\DependencyInjection\ContainerBuilder;

$builder = new ContainerBuilder();
$builder->addServiceProvider(new DebugServiceProvider());

// DebugServiceProvider が登録する DebugConfig はデフォルト値（無効）なので上書きする
$builder->register(DebugConfig::class)
    ->setArgument('$enabled', true)
    ->setArgument('$showToolbar', true);

$builder->addCompilerPass(new RegisterDataCollectorsPass());
$builder->addCompilerPass(new RegisterPanelRenderersPass());
$builder->addCompilerPass(new InjectContainerSnapshotPass());
$container = $builder->compile();

// フックとハンドラーの登録は明示的に行う
$container->get(ToolbarSubscriber::class)->register();
$container->get(ExceptionHandler::class)->register();
```

WordPress では [DebugPlugin](../../plugins/debug-plugin.md) がこの設定をまとめて行います。

### RegisterDataCollectorsPass

`#[AsDataCollector]` アトリビュートまたは `debug.data_collector` タグを持つサービスを自動検出し、`Profile`・`ToolbarSubscriber`・`RedirectHandler` に priority 順で注入。priority はアトリビュートから読み、タグだけのサービスは 0 になります。

### RegisterPanelRenderersPass

`#[AsPanelRenderer]` アトリビュートまたは `debug.panel_renderer` タグを持つサービスを自動検出し、`ToolbarRenderer` に priority 順で注入。

### InjectContainerSnapshotPass

コンパイル時のサービス・タグ・コンパイラーパス・パラメータの一覧を `ContainerDataCollector` に渡します。このパスを登録しないと Container パネルは空になります。

## テスト

```php
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Stopwatch\Stopwatch;

final class StopwatchTest extends TestCase
{
    #[Test]
    public function startAndStop(): void
    {
        $stopwatch = new Stopwatch();
        $stopwatch->start('test');

        $event = $stopwatch->stop('test');

        self::assertGreaterThan(0, $event->duration);
        self::assertSame('test', $event->name);
        self::assertSame('default', $event->category);
    }
}
```

## 設定リファレンス

| パラメータ | 型 | デフォルト | 説明 |
|-----------|------|-----------|------|
| `enabled` | `bool` | `false` | デバッグ有効化 |
| `showToolbar` | `bool` | `false` | ツールバー表示 |
| `ipWhitelist` | `list<string>` | `['127.0.0.1', '::1']` | 許可 IP リスト |
| `roleWhitelist` | `list<string>` | `['administrator']` | 許可ロールリスト |

## このコンポーネントの使用場面

**最適な用途：**
- Symfony スタイルのデバッグ体験を WordPress で実現したい場合
- パフォーマンスプロファイリングが必要な開発環境
- データベースクエリの最適化分析
- カスタムコレクター・パネルレンダラーによる独自のデバッグ情報収集
- サードパーティ Debug Bar 拡張の統合表示

**代替を検討すべき場合：**
- 基本的な `WP_DEBUG` で十分なシンプルなサイト
- 本番環境のみのデプロイ（開発環境でのみ使用推奨）

## 依存関係

### 必須
- PHP 8.2+
- WordPress 7.2+
- **Stopwatch コンポーネント** — タイマー計測・ライフサイクルプロファイリング用
- **Templating コンポーネント** — ツールバー・エラーページのテンプレート描画用

### 推奨
- **DependencyInjection コンポーネント** — サービスコンテナと `#[AsDataCollector]` / `#[AsPanelRenderer]` 自動検出用
- **HttpFoundation コンポーネント** — `HttpException` のステータスコードをエラーページの HTTP ステータスに使う場合

### オプション
- **psr/log** — `ExceptionHandler` / `WpDieHandler` の内部エラーのログ出力用
- **Logger コンポーネント** — PHP エラーキャプチャ、チャンネル自動解決、ログパイプライン統合
- **Database コンポーネント** — データベースクエリプロファイリング用
- **Cache コンポーネント** — キャッシュ操作モニタリング用

## Logger コンポーネント統合

Logger コンポーネント（`wppack/logger`）の `LoggerServiceProvider` が `DebugServiceProvider` より先に登録されている場合、以下の統合が有効化されます:

### PHP エラーキャプチャ

Logger の `ErrorHandler` が `set_error_handler()` で PHP エラー（`E_WARNING`, `E_DEPRECATED`, `E_NOTICE` 等）をキャプチャし、PSR-3 ログに変換します。ログは `ErrorLogHandler`（`error_log()` 出力）と `DebugHandler`（ツールバー表示）の両方に流れます。

ハンドラーが登録されるのは `ErrorHandler` サービスがコンテナから生成されたときです。DebugPlugin の `boot()` はこのサービスを取得しないため、使うには `$container->get(\WPPack\Component\Logger\ErrorHandler::class)` を呼びます。呼ばない場合も、PHP の `log_errors` が有効なら PHP エラーは `error_log()` のキャプチャ経由でツールバーに表示されます。

### チャンネル自動解決

Logger の `WordPressChannelResolver` がエラー発生元のファイルパスからプラグイン/テーマ名をチャンネルとして自動解決します（詳細は [Logger ドキュメント](../logger/) を参照）:

```
WP_PLUGIN_DIR/akismet/...              → チャンネル "plugin:akismet"
WPMU_PLUGIN_DIR/custom-mu/...          → チャンネル "plugin:custom-mu"
ABSPATH/wp-content/themes/mytheme/...  → チャンネル "theme:mytheme"
ABSPATH/wp-includes/... or wp-admin/... → チャンネル "wordpress"
その他                                  → チャンネル "php"
```

### WordPress 非推奨警告のキャプチャ

`LoggerDataCollector` は WordPress の deprecation フック（`deprecated_function_run` 等）を直接リッスンし、`wordpress` チャンネルの `notice` レベルとして記録します。この記録は Logger パイプラインを通らず、ツールバーにだけ表示されます。

### error_log() のキャプチャ

Logger の `ErrorLogInterceptor` が `error_log()` の出力を仮ファイルに集め、`error_log` チャンネルとしてツールバーに表示します。キャプチャした出力は元のログにも書かれます（詳細は [Logger ドキュメント](../logger/) を参照）。

### データフロー

```mermaid
flowchart TB
    php["PHP Error<br/>(E_WARNING, E_DEPRECATED, etc.)"] --> eh["ErrorHandler (Logger)"]
    eh --> resolver["WordPressChannelResolver<br/>例: plugin:akismet"]
    resolver --> log["LoggerFactory::create($channel)->log()"]
    raw["error_log('...')"] --> temp["仮ファイル"]
    temp --> interceptor["ErrorLogInterceptor::collect()"]
    interceptor --> rawlog["LoggerFactory::create('error_log')->log()"]
    app["アプリケーションコード<br/>$logger->info('...')"]
    log --> elh["ErrorLogHandler"]
    log --> dh["DebugHandler"]
    app --> elh
    app --> dh
    rawlog --> dh
    elh --> errorlog["error_log()"]
    dh --> collector["LoggerDataCollector"]
    dep["WordPress deprecation hook"] -->|"captureDeprecation()"| collector
    collector --> toolbar["ツールバー"]
```

### DI 設定

`DebugServiceProvider` は `LoggerFactory` が登録済みのときに以下を行います:

1. `DebugHandler` を登録し、`LoggerFactory::pushHandler()` で追加
2. `LoggerDataCollector` と `LoggerPanelRenderer` を登録
3. `ErrorHandler` のサービス生成時に `ErrorHandler::register()` を呼び出す設定を追加
4. `ErrorLogInterceptor` を `LoggerDataCollector` に接続
5. `ExceptionHandler` / `WpDieHandler` に `logger.debug` サービスを注入

`logger.debug` は `DebugServiceProvider` では登録しないため、自分でコンテナを組み立てる場合は登録が必要です:

```php
use Psr\Log\LoggerInterface;
use WPPack\Component\Debug\DependencyInjection\DebugServiceProvider;
use WPPack\Component\DependencyInjection\Reference;
use WPPack\Component\Logger\DependencyInjection\LoggerServiceProvider;
use WPPack\Component\Logger\LoggerFactory;

$builder->addServiceProvider(new LoggerServiceProvider());
$builder->addServiceProvider(new DebugServiceProvider());

$builder->register('logger.debug', LoggerInterface::class)
    ->setFactory([new Reference(LoggerFactory::class), 'create'])
    ->setArgument(0, 'debug');
```

## 関連ドキュメント

- [データコレクター一覧](./collectors.md) — 全 27 コレクターの詳細リファレンス
- [ツールバー・パネルレンダラー](./toolbar.md) — ToolbarRenderer アーキテクチャとカスタムパネルの作成方法
