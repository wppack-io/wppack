# Debug のツールバー

[English](../../../components/debug/toolbar.md) | 日本語

ツールバーに独自のパネルを追加する方法と、パネルの構成を説明します。ツールバーの表示方法は [Debug](README.md) を参照してください。

```mermaid
flowchart LR
    collector["DataCollector<br/>データを収集する"] --> profile["Profile<br/>データを保持する"]
    profile --> panel["PanelRenderer<br/>パネルの HTML を生成する"]
    panel --> toolbar["ToolbarRenderer<br/>全体を出力する"]
```

## カスタムパネルレンダラーの作成

パネルレンダラーは、[データコレクター](collectors.md)のデータを HTML に変換します。次の例は、[カスタムコレクターの作成](collectors.md#カスタムコレクターの作成)の `ApiCallsDataCollector` のデータを表示します。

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

`renderPanel()` の戻り値は、`ToolbarRenderer` が `.wpd-panel-content` の要素で囲みます。このクラスは表示の切り替えに使用するため、パネルの中では使用しないでください。

コレクターとレンダラーを DI コンテナに登録します。レンダラーは `Profile` を受け取るため、`autowire()` が必要です。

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

### AsPanelRenderer

| 引数 | 型 | デフォルト | 説明 |
|---|---|---|---|
| `name` | `string` | （必須） | パネル名。`getName()` の戻り値と一致させる |
| `priority` | `int` | `0` | 登録する順序。値が大きいレンダラーから順に登録される |

### RendererInterface

すべてのパネルレンダラーが実装するインターフェースです。`AbstractPanelRenderer` は、`getName()` と `renderPanel()` 以外を実装しています。`AbstractPanelRenderer` 自体は `RendererInterface` を実装しないため、`extends AbstractPanelRenderer implements RendererInterface` と宣言します。

| メソッド | 説明 |
|---|---|
| `getName(): string` | パネル名を返す。対応するコレクターの `getName()` と一致させる |
| `isEnabled(): bool` | パネルを表示するかどうかを返す（`AbstractPanelRenderer` のデフォルトは `true`） |
| `renderPanel(): string` | サイドバーに表示するパネルの HTML を返す |
| `renderIndicator(): string` | インジケーターバーに表示するボタンの HTML を返す。`AbstractPanelRenderer` は、コレクターのラベル、値、色から生成する。コレクターがない場合は空文字列を返す |

`ToolbarRenderer` が `renderIndicator()` を呼び出すのは、[インジケーターバー](#インジケーターバー)に示す組み込みの名前だけです。独自の名前のパネルでは、コレクターのラベル、値、色から標準の形式で表示します。

## パネルで使用できるメソッド

`AbstractPanelRenderer` には、パネルの HTML を生成するためのメソッドがあります。

### コレクターのデータ

```php
// 自パネルのコレクターデータを取得（getName() がデフォルト）
$data = $this->getCollectorData();

// 他のコレクターのデータを取得
$data = $this->getCollectorData('collector_name');
```

コレクターが存在しない場合は、空の配列を返します。

### 値の書式

`getFormatters()` は `TemplateFormatters` を返します。`value()` 以外の戻り値はエスケープされていないテキストです。HTML に出力する場合はエスケープしてください。

| メソッド | 説明 |
|---------|------|
| `ms(float $ms)` | ミリ秒を文字列に変換する（例: `"123.4 ms"`, `"1.23 s"`） |
| `bytes(int $bytes)` | バイト数を文字列に変換する（例: `"12.5 MB"`） |
| `msCard(float $ms)` | `[value, unit]` 配列を返す（`perf-card` で使用する） |
| `bytesCard(int $bytes)` | `[value, unit]` 配列を返す（`perf-card` で使用する） |
| `relativeTime(float $absoluteTimestamp, float $requestTimeFloat)` | リクエスト開始からの相対時間（例: `"+123 ms"`）。`$this->requestTimeFloat` を渡す |
| `percentage(float $value)` | パーセント表記（例: `"82.3%"`） |
| `methodColor(string $method)` | HTTP メソッドに対応するバッジの色キー |
| `statusColor(int $statusCode)` | HTTP ステータスに対応する文字色の CSS クラス |
| `paramType(mixed $value)` | 値の型の短い表記（例: `"string(7)"`） |
| `paramValue(mixed $value, int $maxLength = 80)` | 値の短い表記。長い値は省略する |
| `value(mixed $value)` | 任意の値を HTML に変換する（エスケープ済み） |

### 部分テンプレート

`getPhpRenderer()` が返す `PhpRenderer` の `render()` で、次のテンプレートを出力できます。`fmt` には `getFormatters()` の戻り値を渡します。

| テンプレート | 変数 | 説明 |
|------------|------|------|
| `toolbar/partials/badge` | `label`, `color` | カラーバッジ（`green` / `yellow` / `red` / `primary` / `purple` / `gray` / `rust`） |
| `toolbar/partials/table-row` | `key`, `value`, `valueClass`（省略可） | キー/値テーブルの行。`value` は HTML としてそのまま出力 |
| `toolbar/partials/key-value-section` | `title`, `items`, `fmt` | タイトル付きキー/値セクション |
| `toolbar/partials/perf-card` | `label`, `value`, `unit`, `sub` | パフォーマンスカード（大きな数値の表示）。`value` と `sub` は HTML としてそのまま出力 |
| `toolbar/partials/progress-bar` | `percentage`, `barColor`, `textClass`, `label` | インラインの進捗バー |
| `toolbar/partials/timeline-row` | `entry`, `color`, `totalTime`, `fmt`, `unmeasuredMs`, `unmeasuredPct` | タイムラインバー行 |
| `toolbar/partials/asset-tables` | `styleHandles`, `scriptHandles`, `allStyles`, `allScripts`, `fmt` | スクリプト/スタイル一覧テーブル |

### 色

`AbstractPanelRenderer::getIndicatorColors()` は、色ごとの `bg`（背景）と `fg`（文字）を返します。値は `var(--wpd-green)` のような CSS カスタムプロパティです。

| 色 | 用途 |
|-------|------|
| `green` | 正常 |
| `yellow` | 警告 |
| `red` | エラー |
| `default` | 中立（色なし） |

## Debug Bar の拡張を表示する

Debug Bar プラグイン用に作成された拡張のパネルを、ツールバーに表示できます。`DebugBarPanelAdapter` が `debug_bar_panels` フィルターからパネルを取得し、`title()` と `render()` の出力を 1 つのパネルにまとめます。`render()` の出力には `wp_kses_post()` を適用します。

```php
add_filter('debug_bar_panels', function (array $panels): array {
    $panels[] = new My_Debug_Bar_Panel('My Panel'); // Debug_Bar_Panel を継承したクラス

    return $panels;
});
```

Debug Bar プラグインは不要です。互換用の `Debug_Bar` と `Debug_Bar_Panel` クラスを同梱しており、同じ名前のクラスがない場合に定義します。パネルが 1 つもない場合は表示しません。

## 表示の構成

### インジケーターバー

ページの下部に固定され、次の順序でインジケーターを表示します。左端は `wordpress`、右端は `environment` です。独自のコレクターは末尾に追加されます。

```
plugin → theme → performance → request → router → rest → ajax → http_client →
wp_error → stopwatch → memory → database → cache → event → security → logger → container →
asset → widget → shortcode → admin → mail → scheduler → translation → feed → dump
```

### サイドバー

インジケーターを選択すると開きます。パネルは次のグループに分かれます。独自のコレクターのパネルは、グループの後に追加されます。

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

最初に表示されるパネルは `wordpress` です。使用できない場合は `performance` を表示します。

### スタイル

CSS は `#wppack-debug` の範囲に限定され、`z-index` は 99999 です。配色は `CssTheme::cssVariables()` の CSS カスタムプロパティで定義しています。

## 組み込みパネルレンダラー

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

### 複数のコレクターを使用するパネル

- **`PerformancePanelRenderer`**: Stopwatch、Memory、Database、Cache、HTTP Client、Event、Mail などのデータから、概要、時間の内訳、タイムラインを表示します。インジケーターには合計時間を表示します。
- **`EnvironmentPanelRenderer`**: インジケーターに PHP のバージョンと、実行環境（Lambda、ECS、K8s）または Web サーバーの名前を表示します。ツールチップには WordPress のバージョン、環境タイプ、メモリの上限も表示します。
- **`WordPressPanelRenderer`**: WordPress、プラグイン、テーマのデータを 1 つのパネルに表示します。

`PerformancePanelRenderer` のインジケーターの色は、次の条件で決まります。

| 色 | 条件 |
|---|---|
| `red` | 合計時間が 1000 ミリ秒以上、メモリ使用率が 90% 以上、時間のかかるクエリがある、のいずれか |
| `yellow` | 合計時間が 200 ミリ秒以上 |
| `default` | それ以外 |
