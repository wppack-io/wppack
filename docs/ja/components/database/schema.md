# テーブルの作成

[English](../../../components/database/schema.md) | 日本語

独自テーブルの定義をクラスに記述し、WordPress の `dbDelta()` で作成・更新します。

## テーブルを定義する

```php
use WPPack\Component\Database\Attribute\Table;
use WPPack\Component\Database\DatabaseManager;
use WPPack\Component\Database\TableInterface;

#[Table('analytics')]
final class AnalyticsTable implements TableInterface
{
    public function schema(DatabaseManager $db): string
    {
        return "CREATE TABLE {$db->prefix()}analytics (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            url varchar(255) NOT NULL,
            view_count bigint(20) DEFAULT 0,
            status varchar(20) DEFAULT 'active',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY status (status)
        ) {$db->charsetCollate()};";
    }
}
```

SQL は MySQL の構文で記述します。ほかのエンジンでは自動的に変換されます。記述の形式は [`dbDelta()` の規則](https://developer.wordpress.org/plugins/creating-tables-with-plugins/)に従ってください。

テーブル名は `schema()` が返す SQL によって決まります。`#[Table]` の名前は目印であり、作成処理では使用されません。

## テーブルを作成する

定義は自動では収集されません。`SchemaManager` に渡し、プラグインの有効化時や更新時に実行します。

```php
use WPPack\Component\Database\DatabaseManager;
use WPPack\Component\Database\SchemaManager;

$schemaManager = new SchemaManager(new DatabaseManager(), [new AnalyticsTable()]);

$schemaManager->updateSchema();
```

| メソッド | 内容 |
|---|---|
| `updateSchema()` | すべてのテーブルに `dbDelta()` を実行し、結果を返す |
| `updateTable($table)` | 1 つのテーブルに `dbDelta()` を実行し、結果を返す |
| `getSchemas()` | すべてのテーブルの SQL を返す（確認用） |

## エンジンごとの注意事項

Aurora DSQL では、既存のカラムの型の変更など、作成後に行えない変更があります。詳細は [Aurora DSQL](engines/aurora-dsql.md#mysql-と異なる動作) を参照してください。
