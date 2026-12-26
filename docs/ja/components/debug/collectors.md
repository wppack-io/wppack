# Debug のデータコレクター

[English](../../../components/debug/collectors.md) | 日本語

データコレクターは、リクエストの処理中に情報を収集し、[ツールバー](toolbar.md)に渡します。組み込みのコレクターが収集する内容と、独自のコレクターの作成方法を説明します。

## カスタムコレクターの作成

`AbstractDataCollector` を継承し、`#[AsDataCollector]` アトリビュートを付けます。実装が必要なメソッドは `getName()` と `collect()` だけです。

```php
namespace App\Debug;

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

DI コンテナにサービスとして登録すると、`RegisterDataCollectorsPass` が検出します。

```php
$builder->register(ApiCallsDataCollector::class);
```

収集したデータは、キーと値の表としてパネルに表示されます。表示を変更する場合は、[パネルレンダラー](toolbar.md#カスタムパネルレンダラーの作成)を作成します。

### AsDataCollector

| 引数 | 型 | デフォルト | 説明 |
|---|---|---|---|
| `name` | `string` | （必須） | コレクター名。`getName()` の戻り値と一致させる |
| `priority` | `int` | `0` | 登録する順序。値が大きいコレクターから順に登録される |

### DataCollectorInterface

すべてのコレクターが実装するインターフェースです。「デフォルト」は `AbstractDataCollector` の実装です。

| メソッド | デフォルト | 説明 |
|---|---|---|
| `getName(): string` | （実装が必要） | コレクターの一意な名前（例: `request`） |
| `collect(): void` | （実装が必要） | データを収集する。ツールバー、エラーページ、リダイレクトの中間ページを出力する直前に呼び出される |
| `getData(): array` | `$this->data` | 収集したデータを返す |
| `getLabel(): string` | `ucfirst($this->getName())` | ツールバーに表示する名前を返す |
| `getIndicatorValue(): string` | 空文字列 | インジケーターに表示する値を返す。空文字列の場合は、アイコンだけを表示する |
| `getIndicatorColor(): string` | `default` | インジケーターの色（`green`、`yellow`、`red`、`default`）を返す |
| `reset(): void` | `$this->data` を空にする | 収集したデータを削除する |

## 組み込みコレクター

優先度の高い順に示します。色の列が「—」のコレクターは、常に `default` です。

| コレクター | 名前 | 優先度 | インジケーターの値 | インジケーターの色 |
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
| `RestDataCollector` | rest | 125 | —（アイコンのみ） | default(REST リクエスト以外) / green(REST リクエスト) |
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

Debug Bar の拡張を表示する `DebugBarPanelAdapter`（名前: `debug_bar_panel`、優先度: -100）については、[Debug Bar の拡張を表示する](toolbar.md#debug-bar-の拡張を表示する)を参照してください。

## 収集する内容

### 実行時間とメモリ

#### StopwatchDataCollector

リクエストの開始（`$_SERVER['REQUEST_TIME_FLOAT']`）からの合計時間、WordPress のフックごとの時間、注入された [Stopwatch](../stopwatch/README.md) の完了済みイベントを収集します。計測するフックは次のとおりです。

| 画面 | フック |
|---|---|
| 共通 | `muplugins_loaded`、`plugins_loaded`、`setup_theme`、`after_setup_theme`、`init`、`wp_loaded` |
| フロントエンド | `wp`、`template_redirect`、`wp_head`、`wp_footer` |
| 管理画面 | `admin_init`、`admin_menu`、`admin_enqueue_scripts`、`admin_head`、`admin_footer` |

コレクターの生成前に実行されたフックは計測されません。合計時間とその色は、`performance` パネルのインジケーターに表示されます。

#### MemoryDataCollector

`wp_loaded`、`template_redirect`、`wp_footer`、`shutdown` のメモリ使用量を記録します。`takeSnapshot()` を呼び出すと、任意の時点の使用量を記録できます。

```php
use WPPack\Component\Debug\DataCollector\MemoryDataCollector;

$collector = new MemoryDataCollector();

$collector->takeSnapshot('before_heavy_operation');
// ... 計測する処理 ...
$collector->takeSnapshot('after_heavy_operation');
```

`wp_footer` の記録は、ツールバーの出力（優先度 9999）の直前（優先度 9998）に行われます。`shutdown` の記録は出力の後になるため、ページ下部のツールバーには表示されません。インジケーターの色は、メモリの上限に対する割合で決まります。

### リクエストとルーティング

#### RequestDataCollector

HTTP リクエストとレスポンスの情報を収集します。

- `$_SERVER`、`$_GET`、`$_POST`、`$_COOKIE`
- `status_header` フィルターから取得したステータスコード
- `wp_headers` フィルターから取得したレスポンスヘッダー
- `http_api_debug` アクションから取得した外部 HTTP API の呼び出し

`$_POST` と `$_COOKIE` のパスワード、トークン、API キーなどの値と、`Authorization`、`Cookie` などのリクエストヘッダーはマスクします。`$_GET` とレスポンスヘッダーはマスクしません。

#### RouterDataCollector

リライトルール、テンプレート、クエリの種類を収集します。クラシックテーマとブロックテーマの両方に対応しています。

- `parse_request` アクションから取得した、一致したリライトルール
- `is_front_page()`、`is_singular()`、`is_archive()`、`is_404()` などの条件タグの値
- クラシックテーマ: `template_include` フィルターから取得したテンプレートファイル。インジケーターにはファイル名（例: `single.php`）を表示する
- ブロックテーマ: `$_wp_current_template_id`（WordPress 6.4 以降）と `get_block_template()` から取得したテンプレートと、使用しているテンプレートパーツ（スラッグ、エリア、ソース）。インジケーターにはスラッグ（例: `single`）を表示する

#### RestDataCollector

REST API の情報を収集します。

- 登録されているルート（名前空間、メソッド、コールバック）
- REST リクエストの場合は、エンドポイント、パラメータ、認証方式（`bearer`、`basic`、`nonce`、`cookie`、`none`）

REST リクエストではツールバーを表示しないため、リクエストの情報を確認できるのは、エラーページのツールバーだけです。

#### AjaxDataCollector

`admin-ajax.php` の情報を収集します。

- `wp_ajax_*` と `wp_ajax_nopriv_*` に登録されているアクションとコールバック
- 表示中のページが `XMLHttpRequest` または `fetch` で送信したリクエスト（アクション名、メソッド、ステータス、所要時間、サイズ）。ツールバーの JavaScript が記録し、インジケーターの数も更新する

#### HttpClientDataCollector

WordPress の HTTP API で送信したリクエストを収集します。

- `pre_http_request` フィルターで記録した開始時刻と、`http_api_debug` アクションから取得したレスポンス
- 1000 ミリ秒を超えたリクエストの数

リクエストヘッダーとレスポンスヘッダーの機密情報はマスクします。通信エラーまたは 4xx、5xx の応答がある場合、インジケーターは `red` になります。

### WordPress

#### WordPressDataCollector

WordPress の環境を収集します。

- バージョン、環境タイプ、マルチサイトかどうか
- `WP_DEBUG`、`SAVEQUERIES`、`SCRIPT_DEBUG`、`WP_DEBUG_LOG`、`WP_DEBUG_DISPLAY`、`WP_CACHE` の値

#### PluginDataCollector

有効なプラグインの情報を収集します。

- プラグインごとの名前、バージョン、読み込み時間、フック数、リスナー数、クエリの数と時間（クエリの集計には `SAVEQUERIES` が必要）
- MU プラグイン、ドロップイン、読み込み順

#### ThemeDataCollector

有効なテーマの情報を収集します。

- テーマ名、バージョン、親テーマ、ブロックテーマかどうか
- テンプレートファイル、テンプレートパーツ、body のクラス
- セットアップの時間（`setup_theme` から `after_setup_theme` まで）と、出力の時間（`template_redirect` から `wp_footer` まで）

#### AdminDataCollector

管理画面の情報を収集します。管理画面以外では収集しません。

- 現在の画面（ID、base、投稿タイプ、タクソノミー）
- 管理メニューの構造と、管理バーの最上位の項目

#### SecurityDataCollector

現在のユーザーの情報を収集します。

- `wp_get_current_user()` から取得したユーザー、ロール、権限。メールアドレスはマスクしない
- 認証方法（`cookie`、`application_password`）
- `wp_verify_nonce` フィルターから取得した nonce の検証結果。WordPress 本体はこのフィルターを実行しないため、独自に実行しない限り件数は 0 になる

#### WpErrorDataCollector

リクエスト中に生成された `WP_Error` を記録します。

- `wp_error_added` アクションから取得したコード、メッセージ、データ、生成した箇所、スタックトレース

記録は `register()` の呼び出し後に開始します。[ドロップイン](error-pages.md#プラグインの読み込み中のエラー)がある場合は、`WpErrorDataCollector::fromGlobal()` でドロップインのインスタンスを引き継ぎます。`getOrigin(\WP_Error $error)` は、`WP_Error` を生成したファイル、行、引数を返します。

### データベースとキャッシュ

#### DatabaseDataCollector

WordPress のクエリログを収集します。`SAVEQUERIES` を有効にする必要があります。Debug コンポーネントは `SAVEQUERIES` を定義しません。

- `log_query_custom_data` フィルターから取得したクエリ。取得できない場合は `$wpdb->queries` から取得する
- 重複したクエリ、100 ミリ秒を超えたクエリ
- 重複したクエリ、時間のかかるクエリ、50 件を超えるクエリに対する改善の提案

SQL とパラメータの値はマスクしません。データベース接続のクラスによって、記録される内容が異なります。

| 接続 | SQL | パラメータ |
|---|---|---|
| WPPack の `WPPackWpdb` | `?` のプレースホルダーを含む SQL | SQL の下に `#1 string(4) 'post'` の形式で表示する |
| 標準の `wpdb` | 値を埋め込んだ SQL | なし |

重複は、SQL とパラメータの組み合わせで判定します。同じ SQL でも、パラメータの値が異なる場合は重複になりません。

#### CacheDataCollector

オブジェクトキャッシュとトランジェントの情報を収集します。

- ヒット率。`$wp_object_cache` の `getMetrics()` があればその値、ない場合は `cache_hits` と `cache_misses` から取得する
- オブジェクトキャッシュのドロップイン名と、グループごとのキーの数
- `set_transient`、`deleted_transient`、`set_site_transient`、`deleted_site_transient` から取得したトランジェントの操作

### コンテンツ

#### AssetDataCollector

スクリプトとスタイルシートの情報を収集します。

- `$wp_scripts` と `$wp_styles` に登録されているアセット
- 出力の対象になっているハンドル、依存関係、バージョン

#### WidgetDataCollector

ウィジェットの情報を収集します。

- `wp_get_sidebars_widgets()` から取得した、サイドバーごとのウィジェット。使用停止中のウィジェットは含まない
- `dynamic_sidebar_before` から `dynamic_sidebar_after` までの、サイドバーの出力時間

#### ShortcodeDataCollector

ショートコードの情報を収集します。

- `$shortcode_tags` に登録されているショートコードとコールバック
- 現在の投稿の本文で使用しているショートコード
- `pre_do_shortcode_tag` から `do_shortcode_tag` までの実行時間

#### FeedDataCollector

RSS と Atom のフィードの情報を収集します。

- 登録されているフィードの URL と種類

### フックとログ

#### EventDataCollector

`all` フックで、アクションとフィルターの実行を記録します。

- 実行回数、フックの種類の数、リスナーの数
- 実行回数が多い 20 件のフック
- リスナーのないフック
- プラグイン、テーマ、WordPress 本体ごとのリスナーの数と推定時間

インジケーターに表示する時間は、各フックの実行から次のフックの実行までの時間の合計です。

#### LoggerDataCollector

ログ、PHP エラー、`error_log()` の出力、WordPress の非推奨警告を収集します。収集の経路は [Logger との連携](logger.md)を参照してください。`log()` メソッドで直接追加することもできます。

- レベルごと、チャンネルごとの件数と、非推奨警告の件数（コンテキストの `_type` が `deprecation` のログ）
- 先頭から 200 件のログ。メッセージは 1000 バイトまで表示する

コンテキストのパスワード、トークン、API キーなどの値はマスクします。DI コンテナでは、`LoggerFactory` が登録されている場合だけ登録されます。

### メール、翻訳、スケジュール

#### MailDataCollector

`wp_mail()` で送信したメールを収集します。

- `wp_mail` フィルターから取得した宛先、Cc、Bcc、Reply-To、Content-Type、本文（2000 文字まで）、添付ファイルの名前とサイズ
- `wp_mail_succeeded` と `wp_mail_failed` から取得した送信結果

宛先（To）のアドレスは `u***@example.com` の形式でマスクします。

#### TranslationDataCollector

翻訳の使用状況を収集します。

- `gettext`、`gettext_with_context`、`ngettext` フィルターから取得した翻訳の参照
- `load_textdomain`、`unload_textdomain` アクションから取得したテキストドメインの読み込み
- 原文と訳文が同じ、未翻訳の文字列。`default` ドメインは対象外

#### SchedulerDataCollector

スケジュールされた処理の情報を収集します。

- WP-Cron のイベント（間隔、次回の実行時刻、期限の超過、コールバックの数）
- `DISABLE_WP_CRON` と `ALTERNATE_WP_CRON` の値
- Action Scheduler がある場合は、保留中、失敗、完了のアクションの数

### 実行環境と開発

#### EnvironmentDataCollector

PHP とサーバーの情報を収集します。

- PHP のバージョン、SAPI、拡張モジュール、OPcache の状態、`memory_limit` や `max_execution_time` などの設定
- サーバーソフトウェアと OS
- 実行環境（Lambda、ECS、Kubernetes、Docker、EC2）

#### DumpDataCollector

`capture(mixed ...$vars)` に渡した変数の内容を表示します。`dump()` 関数とは連携しません。

- 変数の内容。文字列は 500 バイト、配列とオブジェクトは 10000 バイトまで表示する
- `capture()` を呼び出した関数の、呼び出し元のファイルと行。独自の `dump()` 関数などから呼び出すことを想定している

#### ContainerDataCollector

DI コンテナの情報を収集します。

- 登録されているサービス（クラス、public、autowired、lazy、タグ）
- コンパイラーパス、タグが付いたサービス、パラメータ（値はマスクしない）

[`InjectContainerSnapshotPass`](reference.md#コンパイラーパス) を追加していない場合は、空になります。
