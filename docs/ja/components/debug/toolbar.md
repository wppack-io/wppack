# ツールバー・パネルレンダラー

[English](../../../components/debug/toolbar.md) | 日本語

## 概要

Debug コンポーネントのツールバーは、以下のパイプラインで HTML を生成します:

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

1. **DataCollector** がリクエスト処理中にデータを収集
2. **Profile** がコレクターのデータを保持
3. **PanelRenderer** が各コレクターのデータをインジケーター + パネル HTML に変換
4. **ToolbarRenderer** が全パネルを統合し、インジケーターバーとサイドバーを描画

## ToolbarRenderer

`ToolbarRenderer` はツールバー全体のレイアウトを管理します。

### インジケーターバー

ページ下部に固定表示されるバーに、以下の順序でインジケーターを配置:

```
plugin → theme → performance → request → router → rest → ajax → http_client →
wp_error → stopwatch → memory → database → cache → event → security → logger → container →
asset → widget → shortcode → admin → mail → scheduler → translation → feed → dump
```

- 左端に WordPress アイコン（WordPress パネルへのリンク）
- 右端に Environment インジケーター（PHP バージョンとサーバー表示）
- 上記以外のカスタムコレクターは末尾に自動追加

### サイドバー

インジケータークリックで開くサイドバーは、以下のグループでパネルを配置:

| グループ | パネル |
|---------|--------|
| WordPress | `wordpress`, `plugin`, `theme` |
| Performance | `performance` |
| Request & Routing | `request`, `router`, `rest`, `ajax`, `http_client`, `wp_error` |
| Performance Metrics | `stopwatch`, `memory`, `database`, `cache` |
| Events & Security | `event`, `security`, `logger`, `container` |
| Content | `asset`, `widget`, `shortcode`, `admin` |
| Communication | `mail`, `scheduler`, `translation`, `feed` |
| Environment | `environment` |
| Debug | `dump` |

グループ間はディバイダーで区切られます。カスタムコレクターのパネルはグループ外として末尾に追加されます。

### デフォルトパネル

最初に選択されているパネルは `wordpress`（利用可能な場合）、なければ `performance`。

### GenericPanelRenderer

専用のパネルレンダラーが登録されていないコレクターには、`GenericPanelRenderer` がフォールバックとして使用されます。収集データをキー/値テーブルとして汎用的に表示します。

## RendererInterface

すべてのパネルレンダラーが実装するインターフェース:

```php
interface RendererInterface
{
    public function getName(): string;
    public function isEnabled(): bool;
    public function renderPanel(): string;
    public function renderIndicator(): string;
}
```

| メソッド | 説明 |
|---------|------|
| `getName()` | パネルの識別名（対応するコレクターの `getName()` と一致させる） |
| `isEnabled()` | パネルを表示するかどうか（`AbstractPanelRenderer` のデフォルトは `true`） |
| `renderPanel()` | サイドバーに表示するパネル HTML を返す |
| `renderIndicator()` | インジケーターバーに表示するボタン HTML を返す |

## AbstractPanelRenderer

パネルレンダラーの抽象基底クラス。`getName()` と `renderPanel()` 以外の `RendererInterface` のメソッドを実装しています。基底クラス自体は `RendererInterface` を実装しないため、`ToolbarRenderer` に渡すクラスでは `extends AbstractPanelRenderer implements RendererInterface` と書きます。

### インジケーターレンダリング

`renderIndicator()` のデフォルト実装は、対応するコレクターの `getLabel()`、`getIndicatorValue()`、`getIndicatorColor()` を使用してインジケーターボタンを自動生成します。コレクターがなければ空文字列を返します。

`ToolbarRenderer` がパネルレンダラーの `renderIndicator()` を呼ぶのは、上記のインジケーターバーの順序に載っている名前と `wordpress`・`environment` だけです。それ以外のカスタムコレクターのインジケーターは、コレクターのラベル・値・色から標準の形で描画されます。

#### インジケーターの色

色の定義は `AbstractPanelRenderer::getIndicatorColors()` で取得できます。

| 色キー | 用途 |
|-------|------|
| `green` | 正常 |
| `yellow` | 警告 |
| `red` | エラー/異常 |
| `default` | 中立（色なし） |

各色は `bg`（背景）と `fg`（文字）の組で、`var(--wpd-green)` のような CSS カスタムプロパティを指します。

### フォーマッターメソッド

`getFormatters()` は `TemplateFormatters` を返します。`value()` 以外はプレーンテキストを返すので、HTML に埋め込むときはエスケープしてください。

| メソッド | 説明 |
|---------|------|
| `ms(float $ms)` | ミリ秒を文字列にフォーマット（例: `"123.4 ms"`, `"1.23 s"`） |
| `bytes(int $bytes)` | バイト数を文字列にフォーマット（例: `"12.5 MB"`） |
| `msCard(float $ms)` | `[value, unit]` 配列を返す（パフォーマンスカード用） |
| `bytesCard(int $bytes)` | `[value, unit]` 配列を返す（パフォーマンスカード用） |
| `relativeTime(float $absoluteTimestamp, float $requestTimeFloat)` | リクエスト開始からの相対時間（例: `"+123 ms"`）。`$this->requestTimeFloat` を渡す |
| `percentage(float $value)` | パーセント表記（例: `"82.3%"`） |
| `methodColor(string $method)` | HTTP メソッドに対応するバッジの色キー |
| `statusColor(int $statusCode)` | HTTP ステータスに対応する文字色の CSS クラス |
| `paramType(mixed $value)` | 値の型の短い表記（例: `"string(7)"`） |
| `paramValue(mixed $value, int $maxLength = 80)` | 値の短い表記。長い値は省略する |
| `value(mixed $value)` | 任意の値を HTML にフォーマット（エスケープ済み） |

### 部分テンプレート

`getPhpRenderer()` は Debug コンポーネントの `templates/` を参照する `PhpRenderer`（Templating コンポーネント）を返します。次の部分テンプレートを `render()` で描画できます:

| テンプレート | 変数 | 説明 |
|------------|------|------|
| `toolbar/partials/badge` | `label`, `color` | カラーバッジ（`green` / `yellow` / `red` / `primary` / `purple` / `gray` / `rust`） |
| `toolbar/partials/table-row` | `key`, `value`, `valueClass`（省略可） | キー/値テーブルの行。`value` は HTML としてそのまま出力 |
| `toolbar/partials/key-value-section` | `title`, `items`, `fmt` | タイトル付きキー/値セクション |
| `toolbar/partials/perf-card` | `label`, `value`, `unit`, `sub` | パフォーマンスカード（大きな数値表示）。`value` と `sub` は HTML としてそのまま出力 |
| `toolbar/partials/progress-bar` | `percentage`, `barColor`, `textClass`, `label` | インラインの進捗バー |
| `toolbar/partials/timeline-row` | `entry`, `color`, `totalTime`, `fmt`, `unmeasuredMs`, `unmeasuredPct` | タイムラインバー行 |
| `toolbar/partials/asset-tables` | `styleHandles`, `scriptHandles`, `allStyles`, `allScripts`, `fmt` | スクリプト/スタイル一覧テーブル |

`fmt` には `getFormatters()` の戻り値を渡します。

### データアクセス

```php
// 自パネルのコレクターデータを取得（getName() がデフォルト）
$data = $this->getCollectorData();

// 他のコレクターのデータを取得
$data = $this->getCollectorData('collector_name');
```

コンストラクタで DI 注入された `Profile` からコレクターデータを安全に取得。コレクターが存在しない場合は空配列を返します。

## `#[AsPanelRenderer]` アトリビュート

```php
#[\Attribute(\Attribute::TARGET_CLASS)]
final class AsPanelRenderer
{
    public function __construct(
        public readonly string $name,
        public readonly int $priority = 0,
    ) {}
}
```

- `name` — パネルの識別名（`getName()` の戻り値と一致させる）
- `priority` — 登録順序（大きいほど先に登録される）。`RegisterPanelRenderersPass` が降順ソートして `ToolbarRenderer` に注入

## 組み込みパネルレンダラー一覧

| パネルレンダラー | 名前 | 対応コレクター | 説明 |
|----------------|------|--------------|------|
| `RequestPanelRenderer` | request | RequestDataCollector | リクエスト/レスポンス詳細 |
| `DatabasePanelRenderer` | database | DatabaseDataCollector | クエリ一覧・呼び出し元別の集計・重複/スロー分析 |
| `StopwatchPanelRenderer` | stopwatch | StopwatchDataCollector | 合計時間・イベント一覧 |
| `MemoryPanelRenderer` | memory | MemoryDataCollector | メモリスナップショット |
| `CachePanelRenderer` | cache | CacheDataCollector | ヒット率・トランジェント |
| `RouterPanelRenderer` | router | RouterDataCollector | ルーティング・テンプレート |
| `HttpClientPanelRenderer` | http_client | HttpClientDataCollector | 外部 HTTP リクエスト |
| `EventPanelRenderer` | event | EventDataCollector | フック発火・リスナー |
| `SecurityPanelRenderer` | security | SecurityDataCollector | ユーザー・ロール・権限 |
| `LoggerPanelRenderer` | logger | LoggerDataCollector | ログメッセージ |
| `WpErrorPanelRenderer` | wp_error | WpErrorDataCollector | `WP_Error` の内容と発生箇所 |
| `MailPanelRenderer` | mail | MailDataCollector | メール送信 |
| `TranslationPanelRenderer` | translation | TranslationDataCollector | 翻訳・未翻訳 |
| `DumpPanelRenderer` | dump | DumpDataCollector | 変数のダンプ |
| `WordPressPanelRenderer` | wordpress | WordPressDataCollector | WP + Plugin + Theme 集約 |
| `PluginPanelRenderer` | plugin | PluginDataCollector | プラグイン一覧 |
| `ThemePanelRenderer` | theme | ThemeDataCollector | テーマ情報 |
| `AdminPanelRenderer` | admin | AdminDataCollector | 管理画面 |
| `RestPanelRenderer` | rest | RestDataCollector | REST API エンドポイント |
| `AjaxPanelRenderer` | ajax | AjaxDataCollector | AJAX リクエスト |
| `AssetPanelRenderer` | asset | AssetDataCollector | スクリプト/スタイル |
| `WidgetPanelRenderer` | widget | WidgetDataCollector | ウィジェット |
| `ShortcodePanelRenderer` | shortcode | ShortcodeDataCollector | ショートコード |
| `ContainerPanelRenderer` | container | ContainerDataCollector | DI コンテナ |
| `SchedulerPanelRenderer` | scheduler | SchedulerDataCollector | スケジュールタスク |
| `FeedPanelRenderer` | feed | FeedDataCollector | フィード |
| `EnvironmentPanelRenderer` | environment | EnvironmentDataCollector | 環境情報（ツールバー右端） |
| `DebugBarPanelRenderer` | debug_bar_panel | DebugBarPanelAdapter | Debug Bar パネル拡張（パネルがあるときだけ表示） |
| `PerformancePanelRenderer` | performance | *(複数)* | 時間・メモリ・クエリ・キャッシュ・HTTP・フック等を集約 |
| `GenericPanelRenderer` | generic | *(任意)* | 専用レンダラーなしのフォールバック |

## 特殊パネル

### PerformancePanelRenderer

対応するコレクターを持たない集約パネル。Stopwatch、Memory、Database、Cache、HTTP Client、Event、Mail などのコレクターのデータをまとめて、概要カード・時間の内訳・タイムラインを表示します。

インジケーターには合計時間を表示します。色は、合計時間が 1000ms 以上、メモリ使用率が 90% 以上、スロークエリありのいずれかで red、200ms 以上で yellow、それ以外は default です。

### EnvironmentPanelRenderer

ツールバー右端に PHP のバージョンと、実行環境（Lambda / ECS / K8s）または Web サーバー名を表示する特殊なインジケーター。ツールチップには WordPress のバージョン、環境タイプ（`local` / `development` / `staging`）、メモリリミットも表示します。

### WordPressPanelRenderer

`WordPressDataCollector`、`PluginDataCollector`、`ThemeDataCollector` のデータを集約し、WordPress 環境の全体像を 1 つのパネルに表示します。

## カスタムパネルレンダラーの作成

### ステップ 1: DataCollector を作成

```php
namespace App\Debug;

use WPPack\Component\Debug\Attribute\AsDataCollector;
use WPPack\Component\Debug\DataCollector\AbstractDataCollector;

#[AsDataCollector(name: 'api_calls', priority: 40)]
final class ApiCallsDataCollector extends AbstractDataCollector
{
    /** @var list<array{url: string, time: float, status: int}> */
    private array $calls = [];

    public function getName(): string
    {
        return 'api_calls';
    }

    public function trackCall(string $url, float $time, int $status): void
    {
        $this->calls[] = compact('url', 'time', 'status');
    }

    public function collect(): void
    {
        $this->data = [
            'calls' => $this->calls,
            'total_count' => count($this->calls),
            'total_time' => array_sum(array_column($this->calls, 'time')),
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

### ステップ 2: PanelRenderer を作成

```php
namespace App\Debug;

use WPPack\Component\Debug\Attribute\AsPanelRenderer;
use WPPack\Component\Debug\Toolbar\Panel\AbstractPanelRenderer;
use WPPack\Component\Debug\Toolbar\Panel\RendererInterface;

#[AsPanelRenderer(name: 'api_calls')]
final class ApiCallsPanelRenderer extends AbstractPanelRenderer implements RendererInterface
{
    public function getName(): string
    {
        return 'api_calls';
    }

    public function renderPanel(): string
    {
        $data = $this->getCollectorData();
        $calls = $data['calls'] ?? [];
        $view = $this->getPhpRenderer();
        $fmt = $this->getFormatters();

        // パフォーマンスカード
        [$timeVal, $timeUnit] = $fmt->msCard((float) ($data['total_time'] ?? 0.0));
        $html = '<div class="wpd-section"><div class="wpd-perf-cards">';
        $html .= $view->render('toolbar/partials/perf-card', [
            'label' => 'Total', 'value' => (string) count($calls), 'unit' => 'calls', 'sub' => '',
        ]);
        $html .= $view->render('toolbar/partials/perf-card', [
            'label' => 'Time', 'value' => $timeVal, 'unit' => $timeUnit, 'sub' => '',
        ]);
        $html .= '</div></div>';

        // 呼び出し一覧テーブル
        $html .= '<div class="wpd-section"><table class="wpd-table wpd-table-full"><thead><tr>';
        $html .= '<th>URL</th><th>Status</th><th>Time</th>';
        $html .= '</tr></thead><tbody>';

        foreach ($calls as $call) {
            $html .= '<tr>';
            $html .= '<td>' . esc_html($call['url']) . '</td>';
            $html .= '<td>' . $view->render('toolbar/partials/badge', [
                'label' => (string) $call['status'],
                'color' => $call['status'] >= 400 ? 'red' : 'green',
            ]) . '</td>';
            $html .= '<td>' . esc_html($fmt->ms($call['time'])) . '</td>';
            $html .= '</tr>';
        }

        return $html . '</tbody></table></div>';
    }
}
```

`renderPanel()` の戻り値は `ToolbarRenderer` が `.wpd-panel-content` の要素で包みます。このクラスは表示切り替えに使われるので、パネルの中では使わないでください。

### ステップ 3: DI に登録

```php
use App\Debug\ApiCallsDataCollector;
use App\Debug\ApiCallsPanelRenderer;
use WPPack\Component\Debug\DependencyInjection\DebugServiceProvider;
use WPPack\Component\Debug\DependencyInjection\RegisterDataCollectorsPass;
use WPPack\Component\Debug\DependencyInjection\RegisterPanelRenderersPass;
use WPPack\Component\DependencyInjection\ContainerBuilder;

$builder = new ContainerBuilder();
$builder->addServiceProvider(new DebugServiceProvider());

// コレクターとレンダラーを登録（レンダラーは Profile を受け取るため autowire が必要）
$builder->register(ApiCallsDataCollector::class);
$builder->register(ApiCallsPanelRenderer::class)->autowire();

// コンパイラーパスが #[AsDataCollector] / #[AsPanelRenderer] を自動検出
$builder->addCompilerPass(new RegisterDataCollectorsPass());
$builder->addCompilerPass(new RegisterPanelRenderersPass());
```

## DI 統合

### RegisterPanelRenderersPass

`#[AsPanelRenderer]` アトリビュートまたは `debug.panel_renderer` タグを持つサービスを自動検出し、`ToolbarRenderer` に priority 順で注入するコンパイラーパス。

```php
use WPPack\Component\Debug\DependencyInjection\DebugServiceProvider;
use WPPack\Component\Debug\DependencyInjection\RegisterDataCollectorsPass;
use WPPack\Component\Debug\DependencyInjection\RegisterPanelRenderersPass;

$builder->addServiceProvider(new DebugServiceProvider());
$builder->addCompilerPass(new RegisterDataCollectorsPass());
$builder->addCompilerPass(new RegisterPanelRenderersPass());
```
