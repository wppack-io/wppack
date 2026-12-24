# PostgreSQL

[English](../../../../components/database/engines/postgresql.md) | 日本語

## 導入

```bash
composer require wppack/postgresql-database
```

PHP の `pgsql` 拡張が必要です。

[ドロップインを配置](README.md#導入)し、接続先を指定します。`postgres://` と `postgresql://` も使用できます。

```php
define('DATABASE_DSN', 'pgsql://user:pass@host:5432/mydb');
```

TLS の設定は、libpq の環境変数（`PGSSLMODE=require` など）で行います。DSN では指定できません。

## スキーマを指定する

1 つのデータベースを複数のサイトで共有する場合などに、使用するスキーマを指定できます。

```php
define('DATABASE_DSN', 'pgsql://user:pass@host/mydb?schema=tenant_42');

// 複数のスキーマを順に検索する
define('DATABASE_DSN', 'pgsql://user:pass@host/mydb?search_path=tenant_42,public');
```

- 省略した場合は、サーバーの設定（通常は `"$user", public`）が使用されます。
- 再接続した場合も、自動的に適用されます。
- 大文字、予約語、非 ASCII 文字を含む名前も指定できます。改行または NUL を含む名前を指定すると、`ConnectionException` がスローされます。
- `SHOW TABLES` は、`search_path` の先頭のスキーマのテーブルを返します。

## MySQL と異なる動作

| 項目 | 動作 |
|---|---|
| 大文字と小文字 | `=`、並べ替え、ユニークキーでは**区別する**。`LIKE` では区別しない |
| ゼロ日付（`0000-00-00`） | `0001-01-01` として保存し、取得時に元の値に戻す |
| 文字列に含まれる NUL バイト | 別の文字に置き換えて保存し、取得時に元の値に戻す（[詳細](../query-translation.md#変換できないもの)） |
| 全文検索（`MATCH ... AGAINST`） | 非対応。`UnsupportedFeatureException` がスローされる |
| 空間関数（`ST_*` など） | 変換せずに実行する。PostGIS が必要 |

変換の一覧は[クエリ変換](../query-translation.md)を、そのほかの違いは[変換できないもの](../query-translation.md#変換できないもの)を参照してください。
