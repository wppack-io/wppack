# SQLite

[English](../../../../components/database/engines/sqlite.md) | 日本語

MySQL を用意せずに WordPress を実行できます。ローカル開発、CI、投稿数が 1 万件程度までの小規模なサイトに適しています。

## 導入

```bash
composer require wppack/sqlite-database
```

PHP の `pdo_sqlite` 拡張が必要です。`GROUP_CONCAT` を使用するクエリには、SQLite 3.44 以降が必要です。

[ドロップインを配置](README.md#導入)し、データベースファイルのパスを指定します。

```php
define('DATABASE_DSN', 'sqlite:///path/to/database.db');
```

- パスは絶対パスで指定します。相対パスには対応していません。
- データベースファイルは、Web サーバーの公開ディレクトリの外に配置してください。公開ディレクトリの中に置く場合は、アクセスを拒否する設定が必要です。
- テストでは `sqlite:///:memory:` を指定できます。データはプロセスの終了時に破棄されます。

## MySQL と異なる動作

| 項目 | 動作 |
|---|---|
| 大文字と小文字 | 文字列の列は、MySQL と同様に区別しない。ただし、同一とみなすのは ASCII の英字のみ。`BINARY` の列と `_bin` の照合順序の列は区別する。この設定はテーブルの作成時に適用されるため、以前に作成したテーブルには反映されない |
| カラムの型の変更 | `SHOW COLUMNS` で返される型のみが変更される。SQLite は値ごとに型を持つため、保存済みの値は変わらない |
| 全文検索（`MATCH ... AGAINST`） | 非対応。`UnsupportedFeatureException` がスローされる |
| 空間関数（`ST_*` など） | 点（`POINT`）のみ対応。それ以外は `UnsupportedFeatureException` がスローされる |

SQLite にない MySQL の関数（`REGEXP`、`DATE_FORMAT`、`CONCAT_WS`、`MD5`、`GET_LOCK` など）は、PHP で実装して登録されます（[一覧](../translation/sqlite.md#登録される関数)）。そのほかの違いと、変換できない SQL は、[SQLite での変換](../translation/sqlite.md#制限事項)を参照してください。
