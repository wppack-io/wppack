# クエリ変換

[English](../../../../components/database/translation/README.md) | 日本語

MySQL 以外のエンジンでは、WordPress とプラグインが生成する MySQL の SQL を、実行時にエンジンの構文へ変換します。このページでは変換の範囲と、変換できない場合の動作を説明します。

## 目的別の案内

| 目的 | ページ |
|---|---|
| 関数の変換を調べる（`DATE_FORMAT()`、`GROUP_CONCAT()` など） | [関数の変換](functions.md) |
| 文の変換を調べる（`INSERT`、`CREATE TABLE`、`SHOW` など） | [文の変換](statements.md) |
| SQLite での違いと制限を確認する | [SQLite での変換](sqlite.md) |
| PostgreSQL での違いと制限を確認する | [PostgreSQL での変換](postgresql.md) |
| Aurora DSQL での違いと制限を確認する | [Aurora DSQL での変換](aurora-dsql.md) |
| 変換の仕組みと設計の理由を理解する | [変換の設計](design.md) |

## 変換の対象

| エンジン | 変換 |
|---|---|
| MySQL、MariaDB、Aurora MySQL（Data API） | 変換しない |
| SQLite | SQLite の構文に変換する |
| PostgreSQL、Aurora PostgreSQL（Data API） | PostgreSQL の構文に変換する |
| Aurora DSQL | スキーマを変更する文は DSQL 専用の構文に、その他は PostgreSQL の構文に変換する |

文字列の値の中にある関数名や記号は変換しません。

利用者の多いプラグイン 470 種類の SQL を調査し、必要な変換を追加しています。代表的な書き方は、MySQL 8.4 と同じ結果になることを自動テストで確認しています。ただし、すべての SQL に対応しているわけではありません。

## 変換できない場合の動作

変換できない SQL は、実行せずに例外をスローします。誤った結果を返すことを防ぐためです。

| 例外 | 原因 |
|---|---|
| `UnsupportedFeatureException` | エンジンが対応していない機能を使用している |
| `ParserFailureException` | SQL を解析できない |

`$wpdb` では例外の代わりに `false` が返され、`$wpdb->last_error` に `[Translation]` で始まるメッセージが設定されます。

次の機能は、SQLite と PostgreSQL のどちらでも変換できません。

- 全文検索（`MATCH ... AGAINST`）
- 複数のテーブルを同時に更新する `UPDATE`

エンジンごとの制限は、[SQLite](sqlite.md#制限事項)、[PostgreSQL](postgresql.md#制限事項)、[Aurora DSQL](aurora-dsql.md#対応していない文)を参照してください。
