# データコレクター一覧

[English](../../../components/debug/collectors.md) | 日本語

データコレクターは、リクエスト処理中にプロファイリングデータを収集し、ツールバーに表示するための仕組みです。

## DataCollectorInterface

すべてのコレクターが実装するインターフェース:

```php
interface DataCollectorInterface
{
    public function getName(): string;
    public function collect(): void;
    /** @return array<string, mixed> */
    public function getData(): array;
    public function getLabel(): string;
    public function getIndicatorValue(): string;
    public function getIndicatorColor(): string;
    public function reset(): void;
}
```

| メソッド | 説明 |
|---------|------|
| `getName()` | コレクターの一意な識別名（例: `'request'`, `'database'`） |
| `collect()` | データ収集を実行（ツールバー、エラーページ、リダイレクトの中間ページを描画する直前に呼ばれる） |
| `getData()` | 収集済みデータの連想配列を返す |
| `getLabel()` | ツールバー表示用のラベル（デフォルト: `ucfirst(getName())`） |
| `getIndicatorValue()` | インジケーターに表示する値（例: 秒数、メモリ量）。空文字列ならアイコンだけを表示 |
| `getIndicatorColor()` | インジケーターの色（`'green'`, `'yellow'`, `'red'`, `'default'`） |
| `reset()` | 収集データをリセット |

## AbstractDataCollector

デフォルト実装を提供する抽象基底クラス:

- `getData()` — `$this->data` 配列を返す
- `getLabel()` — `ucfirst($this->getName())` を返す
- `getIndicatorValue()` — 空文字列を返す
- `getIndicatorColor()` — `'default'` を返す
- `reset()` — `$this->data` を空配列にリセット

カスタムコレクターはこのクラスを継承し、`getName()` と `collect()` のみ実装すればよい。

## `#[AsDataCollector]` アトリビュート

```php
#[\Attribute(\Attribute::TARGET_CLASS)]
final class AsDataCollector
{
    public function __construct(
        public readonly string $name,
        public readonly int $priority = 0,
    ) {}
}
```

- `name` — コレクターの識別名（`getName()` の戻り値と一致させる）
- `priority` — 登録順序（大きいほど先に登録される）。`RegisterDataCollectorsPass` が降順ソートして `Profile`・`ToolbarSubscriber`・`RedirectHandler` に注入

## 全コレクター一覧

priority 降順:

| コレクター | 名前 | Priority | Indicator 表示 | Indicator 色の基準 |
|-----------|------|----------|---------------|-------------------|
| `RequestDataCollector` | request | 255 | Method + Status | green(<300) / yellow(3xx) / red(4xx+) |
| `StopwatchDataCollector` | stopwatch | 250 | —（アイコンのみ） | — |
| `MemoryDataCollector` | memory | 245 | Peak memory | green(<70%) / yellow(<90%) / red(>=90%) |
| `DatabaseDataCollector` | database | 200 | 合計秒数 | green(<0.5s) / yellow(<1s) / red(>=1s) |
| `CacheDataCollector` | cache | 195 | Hit rate | green(>=80%) / yellow(>=50%) / red(<50%) |
| `HttpClientDataCollector` | http_client | 190 | リクエスト数 | red(エラーあり) / default |
| `RouterDataCollector` | router | 150 | テンプレート名 | red(404) / green(match) / default |
| `PluginDataCollector` | plugin | 145 | プラグイン数 | green(<20) / yellow(<40) / red(>=40) |
| `ThemeDataCollector` | theme | 140 | —（アイコンのみ） | — |
| `EventDataCollector` | event | 135 | フックの合計秒数 | green(<1s) / yellow(<2s) / red(>=2s) |
| `AjaxDataCollector` | ajax | 130 | AJAX 数 | — |
| `RestDataCollector` | rest | 125 | —（アイコンのみ） | default(REST リクエスト以外) / green(2xx) / yellow / red(4xx+) |
| `AssetDataCollector` | asset | 120 | エンキュー数 | — |
| `AdminDataCollector` | admin | 115 | スクリーン ID | — |
| `LoggerDataCollector` | logger | 100 | ログ数 | red(error+) / yellow(deprecation) / green |
| `DumpDataCollector` | dump | 95 | dump 数 | yellow(dump あり) / default(0) |
| `MailDataCollector` | mail | 90 | メール数 | green(成功) / yellow(保留) / red(失敗) / default(0) |
| `SecurityDataCollector` | security | 85 | ユーザー名（匿名は `anon.`） | red(nonce 検証の失敗あり) / default |
| `WpErrorDataCollector` | wp_error | 85 | エラー数 | yellow(エラーあり) / default(0) |
| `WidgetDataCollector` | widget | 80 | ウィジェット数 | — |
| `ContainerDataCollector` | container | 75 | サービス数 | — |
| `ShortcodeDataCollector` | shortcode | 70 | ショートコード数 | — |
| `FeedDataCollector` | feed | 65 | フィード数 | — |
| `EnvironmentDataCollector` | environment | 50 | PHP バージョン + サーバー | — |
| `SchedulerDataCollector` | scheduler | 50 | WP-Cron イベント数 | red(期限超過あり) / yellow(>=50) / green |
| `TranslationDataCollector` | translation | 45 | 未翻訳数 | red(>20) / yellow(>0) / green(0) |
| `WordPressDataCollector` | wordpress | 40 | WP version | — |

### アダプター

| アダプター | 名前 | Priority | 説明 |
|-----------|------|----------|------|
| `DebugBarPanelAdapter` | debug_bar_panel | -100 | Debug Bar パネル拡張を取り込み |

## カテゴリ別詳細

### Infrastructure

#### StopwatchDataCollector（priority: 250）

WordPress ライフサイクルフェーズ別のタイミングを自動計測。

計測フェーズ（フロントエンド）:
`muplugins_loaded` → `plugins_loaded` → `setup_theme` → `after_setup_theme` → `init` → `wp_loaded` → `wp` → `template_redirect` → `wp_head` → `wp_footer`

計測フェーズ（管理画面）:
`muplugins_loaded` → `plugins_loaded` → `setup_theme` → `after_setup_theme` → `init` → `wp_loaded` → `admin_init` → `admin_menu` → `admin_enqueue_scripts` → `admin_head` → `admin_footer`

コレクターが生成される前に発火したフックは計測されません。

- [Stopwatch コンポーネント](../stopwatch/)を注入して使用
- `$_SERVER['REQUEST_TIME_FLOAT']` からのトータル時間
- 注入された `Stopwatch` の完了済みイベントもすべて収集
- Indicator はアイコンのみ。合計時間と色は `performance` パネルのインジケーターが表示する

#### MemoryDataCollector（priority: 245）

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

### Request & Routing

#### RequestDataCollector（priority: 255）

HTTP リクエスト/レスポンス情報を収集。

- `$_SERVER`, `$_GET`, `$_POST`, `$_COOKIE` を収集
- `status_header` フィルターでステータスコードをキャプチャ
- `wp_headers` フィルターでレスポンスヘッダーをキャプチャ
- `http_api_debug` アクションで外部 HTTP API 呼び出しも追跡
- 機密データ自動マスク: `$_POST` / `$_COOKIE` 内のパスワード・トークン・API キー等、`Authorization` / `Cookie` 等のヘッダー
- `$_POST` / `$_COOKIE` / ヘッダーと違い、`$_GET` とレスポンスヘッダーはマスクしない
- Indicator 色: green（3xx 未満）、yellow（3xx）、red（4xx/5xx）

#### RouterDataCollector（priority: 150）

WordPress ルーティング情報を収集。FSE（ブロックテーマ）とクラシックテーマの両方に対応。

- `parse_request` アクションでマッチしたリライトルールをキャプチャ
- `template_include` フィルターでテンプレートファイルをキャプチャ（クラシックテーマ）
- `wp_is_block_theme()` でブロックテーマを検出し、`$_wp_current_template_id`（WP 6.4+）+ `get_block_template()` でブロックテンプレート情報を収集（FSE）
- テンプレートコンテンツから `wp:template-part` を正規表現で抽出し、各パーツの slug/area/source を表示
- `is_front_page()`, `is_singular()`, `is_archive()`, `is_404()` 等の条件タグ
- Indicator 表示: クラシックテーマは PHP ファイル名（例: `single.php`）、FSE はテンプレートスラッグ（例: `single`）
- Indicator 色: red（404）、green（ルールマッチ）、default（その他）

#### RestDataCollector（priority: 125）

WordPress REST API エンドポイントの情報を収集。

- 登録済み REST ルートの一覧（名前空間ごと、メソッドとコールバック付き）
- REST リクエスト中は、エンドポイント・パラメータ・認証方式（`bearer` / `basic` / `nonce` / `cookie` / `none`）

REST リクエストではツールバーを表示しないため、リクエストの情報が見えるのはエラーページのツールバーだけです。

#### AjaxDataCollector（priority: 130）

WordPress AJAX リクエストの追跡。

- `wp_ajax_*` / `wp_ajax_nopriv_*` に登録済みのアクションとコールバックの一覧
- ツールバーの JavaScript がページから送られた `admin-ajax.php` へのリクエスト（`XMLHttpRequest` / `fetch`）を記録し、アクション名・メソッド・ステータス・所要時間・サイズを表示。Indicator の数もその場で増える

#### HttpClientDataCollector（priority: 190）

外部 HTTP リクエスト（WP_Http）を追跡。

- `pre_http_request` フィルターでリクエスト開始時刻を記録
- `http_api_debug` アクションでレスポンスをキャプチャ
- リクエスト/レスポンスヘッダーの機密情報マスク
- 1000ms を超えたリクエストをスローとして数える
- Indicator 色: red（通信エラーまたは 4xx/5xx あり）、default（その他）

### WordPress Core

#### WordPressDataCollector（priority: 40）

WordPress 環境情報を収集。

- WordPress バージョン、環境タイプ、マルチサイトかどうか
- デバッグ定数（`WP_DEBUG`, `SAVEQUERIES`, `SCRIPT_DEBUG`, `WP_DEBUG_LOG`, `WP_DEBUG_DISPLAY`, `WP_CACHE`）

#### PluginDataCollector（priority: 145）

アクティブプラグインの情報を収集。

- プラグイン一覧（名前、バージョン、読み込み時間、フック数、リスナー数、クエリ数・時間）
- MU プラグイン、ドロップイン、読み込み順
- クエリの集計には `SAVEQUERIES` が必要

#### ThemeDataCollector（priority: 140）

アクティブテーマの情報を収集。

- テーマ名、バージョン、テンプレートファイル、テンプレートパーツ、body クラス
- 親テーマ（子テーマの場合）
- ブロックテーマかクラシックテーマかの判定
- セットアップ時間（`setup_theme` から `after_setup_theme` まで）とレンダリング時間（`template_redirect` から `wp_footer` まで）

#### AdminDataCollector（priority: 115）

管理画面の情報を収集。

- 現在のスクリーン（ID、base、投稿タイプ、タクソノミー）
- 管理メニュー構造、管理バーのトップレベル項目
- 管理画面以外では収集しない

#### SecurityDataCollector（priority: 85）

現在のユーザー情報を収集。

- `wp_get_current_user()` でユーザー情報取得
- ロール・権限一覧、認証方法（cookie / application_password）
- メールアドレスはマスクせずに表示
- nonce 検証の結果は `wp_verify_nonce` フィルターから記録する。WordPress 本体はこのフィルターを発火しないため、独自に発火させない限り件数は 0 のまま
- Indicator 色: red（nonce 検証の失敗あり）、default（その他）

#### WpErrorDataCollector（priority: 85）

リクエスト中に作られた `WP_Error` を記録。

- `wp_error_added` アクションでコード・メッセージ・データ・発生箇所・トレースをキャプチャ
- `register()` を呼んだ時点から記録を始める。ドロップインがあれば、そのインスタンスを `WpErrorDataCollector::fromGlobal()` で引き継ぐ
- `getOrigin(\WP_Error $error)` で `WP_Error` が生成されたファイル・行・引数を取得できる（`WpDieHandler` が使用）
- Indicator 色: yellow（エラーあり）、default（0）

### Data & Cache

#### DatabaseDataCollector（priority: 200）

WordPress クエリログを分析。`SAVEQUERIES` 有効時に動作（Debug コンポーネントは `SAVEQUERIES` を定義しません）。**WPPackWpdb 経由 / 標準 `wpdb` 経由いずれも対応**。

- `log_query_custom_data` フィルターでリアルタイム収集
- `$wpdb->queries` からのフォールバック一括収集
- **params を SQL と分離して保持** (Symfony / Doctrine 流儀):
  - WPPackWpdb 環境では `$q[0]` に `?` プレースホルダ付き SQL、`$q[4]` に `['params' => [...], 'interpolated_sql' => '...']` が入る
  - 標準 `wpdb` 環境では `$q[0]` に補間済み SQL、`$q[4]` は空（`params: []` として扱う）
  - 正規化エントリに top-level `params` フィールドを昇格 (両経路で共通)
- **param-aware な重複検出**: `DatabaseDataCollector::dupKey(sql, params)` で `(SQL, params)` の複合キー判定。同じ prepared SQL が異なる値で複数回実行されても重複扱いしない
- スロークエリ検出（>100ms）
- 最適化サジェスチョン自動生成（重複、スロー、50 件を超えるクエリ）
- SQL 整形: 各行の leading/trailing 空白を除去し wpdb の `\t\t\t` インデントをフラットに。**SQL とパラメータの値はマスクしない**
- Indicator 色: green（<0.5s）、yellow（<1s）、red（>=1s）

表示側 (`DatabasePanelRenderer` + `database.php` テンプレート) は SQL の下に `PARAMS` ラベル付きの pill ブロックを差し込んで `#1 string(4) 'post'` 形式で並べます。params が空 (標準 wpdb) の場合は pill 自体を出しません。

#### CacheDataCollector（priority: 195）

WordPress オブジェクトキャッシュの統計を収集。

- `$wp_object_cache` に `getMetrics()` があればその値、なければ `cache_hits` / `cache_misses` から取得
- オブジェクトキャッシュのドロップイン名と、グループごとのキー数
- `set_transient`, `deleted_transient`, `set_site_transient`, `deleted_site_transient` フックでトランジェント操作も追跡
- Indicator 色: green（>=80%）、yellow（>=50%）、red（<50%）

### Assets & UI

#### AssetDataCollector（priority: 120）

登録・エンキューされたスクリプト/スタイルシートの情報を収集。

- `$wp_scripts` / `$wp_styles` グローバルから登録済みアセットを取得
- エンキュー済みのハンドル、依存関係、バージョン

#### WidgetDataCollector（priority: 80）

登録済みウィジェットの情報を収集。

- `wp_get_sidebars_widgets()` からサイドバーごとのウィジェットを取得（非アクティブなウィジェットは除く）
- `dynamic_sidebar_before` / `dynamic_sidebar_after` でサイドバーの描画時間を計測

#### ShortcodeDataCollector（priority: 70）

登録済みショートコードの情報を収集。

- `$shortcode_tags` グローバルから一覧取得
- ショートコードのコールバック情報
- 現在の投稿の本文で使われているショートコード
- `pre_do_shortcode_tag` / `do_shortcode_tag` フィルターで実行時間を計測

### Events & Logging

#### EventDataCollector（priority: 135）

WordPress フック（アクション/フィルター）の発火を監視。

- `all` フックでリアルタイム監視
- フック発火回数、ユニークフック数、リスナー数
- 上位 20 フック一覧
- 孤立フック（リスナーなしで発火）検出
- プラグイン・テーマ・コアごとのリスナー数と推定時間
- Indicator はフックの合計時間（次のフックが発火するまでの時間の合計）。色: green（<1s）、yellow（<2s）、red（>=2s）

#### LoggerDataCollector（priority: 100）

ログメッセージ、PHP エラー、`error_log()` 出力、WordPress 非推奨警告を収集。

- `log()` メソッドで外部からログ注入可能
- Logger コンポーネントの `DebugHandler` 経由でアプリケーションログを受信
- Logger コンポーネントの `ErrorHandler` 経由で PHP エラー（`E_WARNING`, `E_DEPRECATED` 等）を受信
- `ErrorLogInterceptor` 経由で `error_log()` 出力をキャプチャ（`collect()` 時に仮ファイルから読み取り、Logger の `error_log` チャンネルとして受信）
- `deprecated_function_run`, `deprecated_argument_run`, `deprecated_hook_run`, `doing_it_wrong_run` アクションで WordPress 非推奨警告を直接キャプチャ
- deprecation カウントは `context['_type'] === 'deprecation'` コンテキストで集計
- ログレベル別・チャンネル別集計。表示するのは先頭 200 件、メッセージは 1000 バイトまで
- コンテキスト内のパスワード・トークン・API キー等のキーは自動マスク
- Indicator 色: red（error 以上あり）、yellow（deprecation あり）、green（その他）
- `DebugServiceProvider` では、`LoggerFactory` が登録済みのときだけ登録される

### Communication

#### MailDataCollector（priority: 90）

`wp_mail()` で送信されたメールを追跡。

- `wp_mail` フィルターでメール送信をキャプチャ
- `wp_mail_succeeded` / `wp_mail_failed` アクションで送信結果を記録
- 宛先アドレス（To）のマスク（`u***@example.com`）、メッセージ本文の 2000 文字での切り詰め
- Cc / Bcc / Reply-To、Content-Type、添付ファイルの名前とサイズ
- Indicator 色: green（全件成功）、yellow（保留あり）、red（失敗あり）、default（0 件）

#### TranslationDataCollector（priority: 45）

翻訳（i18n）の使用状況を監視。

- `gettext`, `gettext_with_context`, `ngettext` フィルターで翻訳ルックアップを追跡
- `load_textdomain`, `unload_textdomain` アクションでドメインロードを監視
- 未翻訳文字列の検出（原文 === 翻訳文）。`default` ドメインは対象外
- Indicator 色: red（>20 未翻訳）、yellow（>0 未翻訳）、green（0）

### Scheduling

#### SchedulerDataCollector（priority: 50）

スケジュールタスクの情報を収集。

- WP-Cron イベントの一覧
- スケジュール間隔、次回実行時刻、期限超過、コールバック数
- `DISABLE_WP_CRON` / `ALTERNATE_WP_CRON` の状態
- Action Scheduler があれば、保留・失敗・完了のアクション数
- Indicator 色: red（期限超過あり）、yellow（50 件以上）、green（その他）

### Environment

#### EnvironmentDataCollector（priority: 50）

PHP / サーバー環境の詳細情報を収集。

- PHP バージョン、SAPI、拡張モジュール
- サーバーソフトウェア、OS 情報
- PHP 設定値（`memory_limit`, `max_execution_time` 等）、OPcache の状態
- 実行環境（Lambda / ECS / Kubernetes / Docker / EC2）の検出

### Development

#### DumpDataCollector（priority: 95）

`capture()` に渡した変数をダンプしツールバーに表示。

- `capture(mixed ...$vars)` メソッドで変数ダンプを記録。`dump()` 関数とは自動では連携しない
- `capture()` を呼んだ関数の呼び出し元のファイル・行番号を記録する。独自の `dump()` 関数などのラッパーから呼ぶ想定
- 長い出力は自動切り詰め（文字列は 500 バイト、配列・オブジェクトは 10000 バイト）
- Indicator 色: yellow（dump あり — 本番前に削除推奨）、default（0）

#### ContainerDataCollector（priority: 75）

DI コンテナのサービス情報を収集。

- 登録済みサービスの一覧（クラス、public / autowired / lazy、タグ）
- コンパイラーパス、タグ付きサービス、コンテナパラメータ（値はマスクしない）
- `InjectContainerSnapshotPass` が渡すコンパイル時のスナップショットを使う。このパスを登録しないと空になる

#### FeedDataCollector（priority: 65）

RSS / Atom フィードの情報を収集。

- 登録済みフィードの一覧
- フィード URL とタイプ

### Adapter

#### DebugBarPanelAdapter（priority: -100）

Debug Bar プラグインのサードパーティ拡張パネルを `DataCollectorInterface` に変換。

- `debug_bar_panels` フィルターから登録済みパネルを取得
- 各パネルの `title()` と、`wp_kses_post()` を通した `render()` の出力を収集
- Debug Bar プラグインがなくても、同梱の互換クラス `Debug_Bar_Panel` を継承したパネルを表示できる
- パネルが 1 つもなければツールバーに表示しない

## カスタムコレクターの作成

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

DI コンテナ使用時は、クラスをサービスとして登録すると `RegisterDataCollectorsPass` が `#[AsDataCollector]` を検出し、priority 順で `Profile` に登録します。専用のパネルレンダラーがなければ、データはキー/値テーブルとして表示されます。
