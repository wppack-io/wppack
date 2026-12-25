# データベースエンジン

[English](../../../../components/database/engines/README.md) | 日本語

`db.php` ドロップインを導入すると、WordPress を MySQL 以外のデータベースで実行できます。WordPress とプラグインが生成する MySQL の SQL は、実行時に変換されます。

## 対応エンジン

| エンジン | パッケージ | 用途 |
|---|---|---|
| MySQL / MariaDB | 不要 | 標準。読み書き分離やログの機能を使用する場合にもドロップインを導入する |
| [SQLite](sqlite.md) | `wppack/sqlite-database` | ローカル開発、CI、小規模なサイト |
| [PostgreSQL](postgresql.md) | `wppack/postgresql-database` | PostgreSQL で運用する環境 |
| [Aurora DSQL](aurora-dsql.md) | `wppack/aurora-dsql-database` | AWS のサーバーレス環境 |
| [Aurora（Data API）](data-api.md) | `wppack/mysql-data-api-database`、`wppack/postgresql-data-api-database` | VPC に接続せずに Aurora を使用する環境 |

> [!NOTE]
> MySQL 以外のエンジンでは、変換できない SQL を使用するプラグインは動作しません。本番環境に導入する前に、使用するプラグインの動作を確認してください。変換の範囲は[クエリ変換](../translation/README.md)を参照してください。

## 導入

### 1. ドロップインを配置する

`wppack/database` の `drop-in/db.php` を、`wp-content/db.php` にコピーするか、シンボリックリンクを作成します。

```bash
ln -s /path/to/vendor/wppack/database/drop-in/db.php wp-content/db.php
```

Composer のオートローダーは、`ABSPATH`、その親、さらにその親の順に、`vendor/autoload.php` を検索します。

### 2. 接続先を設定する

環境変数 `DATABASE_DSN` を設定します。`DB_HOST` などの定数は不要です。

```bash
DATABASE_DSN=mysql://user:pass@host:3306/mydb
```

`wp-config.php` の定数でも設定できます。

```php
define('DATABASE_DSN', 'mysql://user:pass@host:3306/mydb');
```

| エンジン | DSN |
|---|---|
| MySQL | `mysql://user:pass@host:3306/mydb` |
| MariaDB | `mariadb://user:pass@host:3306/mydb` |
| SQLite | `sqlite:///path/to/database.db` |
| PostgreSQL | `pgsql://user:pass@host:5432/mydb` |
| Aurora DSQL | `dsql://admin@cluster-endpoint/postgres` |
| Aurora MySQL（Data API） | `mysql+dataapi://cluster-arn/mydb?secret_arn=...` |
| Aurora PostgreSQL（Data API） | `pgsql+dataapi://cluster-arn/mydb?secret_arn=...` |

ユーザー名とパスワードに記号が含まれる場合は、URL エンコードしてください。

`DATABASE_DSN` を定義しない場合は、`DB_HOST`、`DB_USER`、`DB_PASSWORD`、`DB_NAME` を使用して MySQL に接続します。既存の `wp-config.php` を変更する必要はありません。

### 3. 動作を確認する

```bash
wp eval 'echo get_class($GLOBALS["wpdb"]), PHP_EOL;'
```

`WPPack\Component\Database\WPPackWpdb` と表示されれば、導入は完了です。

`wpdb` と表示される場合は、ドロップインが WordPress の標準の接続に切り替えています。オートローダーが見つからない、または DSN からドライバを作成できないことが原因です。PHP の警告（`E_USER_WARNING`）を確認してください。

データベースに接続できない場合は、WordPress のデータベースエラー画面が表示されます。原因は PHP のエラーログに記録されます。

## 文字セットと照合順序

テーブルの作成に使用する値は、次の順に決定されます。

1. DSN の `?charset=` と `?collate=`
2. `DB_CHARSET` と `DB_COLLATE`
3. 文字セットは `utf8mb4`、照合順序は指定なし

```php
define('DATABASE_DSN', 'mysql://user:pass@host:3306/mydb?charset=utf8mb4&collate=utf8mb4_general_ci');
```

> [!TIP]
> 日本語のサイトでは、`utf8mb4_general_ci` を推奨します。`utf8mb4_unicode_ci` と `utf8mb4_unicode_520_ci` は、濁音と半濁音を区別しません（「ぱぱ」と「はは」が一致します）。

MySQL の接続の文字コードには、DSN の `?charset=` を使用します（既定値は `utf8mb4`）。`DATABASE_DSN` を定義した場合、`DB_CHARSET` は接続には使用されません。PostgreSQL の接続は、常に `UTF8` です。

## 無効にする

`wp-content/db.php` を残したまま WordPress の標準の接続を使用するには、`DATABASE_DSN` に `wpdb://default` を設定します。

```php
define('DATABASE_DSN', 'wpdb://default');
```
