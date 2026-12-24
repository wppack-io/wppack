# 変換の設計

[English](../../../../components/database/translation/design.md) | 日本語

クエリ変換の仕組みと、現在の方式を選択した理由を説明します。変換の処理を変更する開発者を対象としています。

## 方式の比較

| 方式 | 内容 | 利点 | 欠点 |
|---|---|---|---|
| ユーザー定義関数（UDF） | MySQL の関数を PHP で実装し、エンジンに登録する | SQL を書き換えずに済み、MySQL の動作を正確に再現できる | 行ごとに PHP が呼び出され、低速になる。インデックスを使用できない。PostgreSQL では使用できない。`INTERVAL` などの構文は変換できない |
| トークンの書き換え | SQL を字句に分解し、先頭から順に書き換える | 高速で、元の書式を維持できる | 文の構造を把握できない。`LEFT JOIN` と `LEFT()` の区別や、`CREATE TABLE` の処理が難しい |
| 抽象構文木（AST） | SQL を構文解析し、構造に基づいて変換する | 文の構造を正確に把握できる。同じ解析結果を複数のエンジンに使用できる | 解析の負荷がある。使用しているパーサーは、式の内部を分解しない |

## 採用した方式

AST を基本とし、式の内部はトークンの書き換えで処理します。

```mermaid
flowchart TB
    sql["SQL"] --> parser["Parser"]
    parser --> ast["AST（構造理解）"]
    parser --> tokens["TokensList（トークン列）"]
    ast --> routing["文タイプルーティング"]
    routing --> handler["文タイプ別ハンドラ"]
    tokens --> rewriter["QueryRewriter<br/>(consume / skip / add)"]
    handler <-->|"AST コンテキスト参照"| rewriter
    handler --> target["ターゲット SQL"]
```

| レイヤー | 役割 | 使用技術 |
|---------|------|---------|
| 文ルーティング | SELECT/INSERT/CREATE 等の判定 | AST (`$stmt instanceof SelectStatement`) |
| 構造変換 | LIMIT, INSERT IGNORE, ON DUPLICATE KEY | AST 情報（`$stmt->limit`, `$stmt->options`） |
| DDL 構築 | CREATE TABLE の型変換・制約処理 | AST `CreateDefinition[]` 直接走査 |
| 式変換 | 関数リネーム、構造変換（LEFT、IF 等） | QueryRewriter トークン操作 |
| リテラル保護 | 文字列内の関数名を変換しない | `TokenType::String` 自動スキップ |
| 識別子変換 | バッククォート → ダブルクォート | QueryRewriter 自動変換（consume 時） |

## UDF を使用する範囲

UDF は、SQLite でのみ、次の場合に使用します。

- SQLite に同等の機能がない（`REGEXP` など）
- MySQL と同じ結果を得るために計算が必要である（`DATE_ADD` の月末の処理、`DATE_FORMAT`、`WEEK` など）

`NOW()` や `IF()` のように、SQLite の機能で表現できるものは、SQL を変換します。UDF は行ごとに PHP を呼び出しますが、変換した SQL は SQLite だけで実行されるためです。

## 変換を追加する場合

- 変換は `Bridge/{Sqlite,PostgreSQL,AuroraDSQL}/src/Translator/` に実装します。
- 対応できない SQL は、変換せずに通過させるのではなく、`UnsupportedFeatureException` をスローします。
- プラグインの SQL は `src/Component/Database/tests/Fixtures/plugin-queries.php` に追加します。MySQL 8.4 の結果（`mysql-results.php`）と比較されます。

既存のプラグインとの違いは、[プラグイン比較](../plugin-comparison.md)を参照してください。
