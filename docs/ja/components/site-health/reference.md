# SiteHealth リファレンス

[English](../../../components/site-health/reference.md) | 日本語

アトリビュート、メソッド、クラス、例外の一覧です。使い方は [SiteHealth](README.md) を参照してください。

## AsHealthCheck の引数

| 引数 | 型 | デフォルト | 説明 |
|---|---|---|---|
| `id` | `string` | （必須） | テストの ID |
| `label` | `string` | （必須） | テストの名前 |
| `category` | `string` | （必須） | バッジに表示するラベル。値はそのまま出力される |
| `async` | `bool` | `false` | 非同期テストとして登録する |

## AsDebugInfo の引数

| 引数 | 型 | デフォルト | 説明 |
|---|---|---|---|
| `section` | `string` | （必須） | セクションのキー |
| `label` | `string` | （必須） | セクションの見出し |
| `description` | `?string` | `null` | 見出しの下に表示する説明 |
| `showCount` | `bool` | `false` | 見出しに項目の数を表示する |
| `private` | `bool` | `false` | セクション全体を、クリップボードにコピーする情報から除外する |

## SiteHealthRegistry

| メソッド | 動作 |
|---|---|
| `add(HealthCheckInterface\|DebugSectionInterface $object): self` | テストまたはデバッグ情報を追加する |
| `register(): void` | 次の表のフックを登録する。2 回目以降の呼び出しでは何もしない |

| フック | 処理 |
|---|---|
| `site_status_tests` | テストを追加する |
| `debug_information` | デバッグ情報を追加する |
| `wp_ajax_health-check-{id}` | 非同期テストの AJAX リクエストに応答する。`{id}` は、テストの ID の最初の `_` を `-` に置き換えた値 |

## Result

| メソッド | 説明 |
|---|---|
| `good()`、`recommended()`、`critical()` | [結果を作成する](README.md#テストの結果)静的メソッド。引数は `label`、`description`、`actions`（省略可） |
| `getStatus()` | `Status`（`Good`、`Recommended`、`Critical`）を返す |
| `getLabel()`、`getDescription()`、`getActions()` | 指定した値を返す |
| `toArray(string $test, string $badgeLabel)` | WordPress 形式の配列を返す |

## クラス

| クラス | 説明 |
|---|---|
| `HealthCheckInterface` | テストのインターフェース |
| `DebugSectionInterface` | デバッグ情報のインターフェース |
| `Result` | テストの結果 |
| `Status` | テストのステータスの enum |
| `SiteHealthRegistry` | テストとデバッグ情報の登録 |
| `Attribute\AsHealthCheck` | テストを定義するアトリビュート |
| `Attribute\AsDebugInfo` | デバッグ情報を定義するアトリビュート |
| `DependencyInjection\SiteHealthServiceProvider` | `SiteHealthRegistry` をコンテナに登録するサービスプロバイダー |

## 例外

名前空間は `WPPack\Component\SiteHealth\Exception` です。どちらも `ExceptionInterface` を実装しています。

| 例外 | 条件 |
|---|---|
| `InvalidArgumentException` | `add()` に渡したクラスに、対応するアトリビュートがない |
| `LogicException` | `register()` の後に `add()` を呼び出した |
