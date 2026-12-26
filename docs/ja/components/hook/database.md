# Database Named Hook アトリビュート

[English](../../../components/hook/database.md) | 日本語

データベースのフック（クエリ、スキーマの更新）に対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\Database\Action` と `WPPack\Component\Hook\Attribute\Database\Filter` です。使い方は [Hook](README.md) を参照してください。

## アクション

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[WpUpgradeAction]` | `wp_upgrade` | WordPress のアップグレード時にデータベースのスキーマを更新する |

## フィルター

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[QueryFilter]` | `query` | SQL クエリを実行前に変更する |
| `#[DbDeltaQueriesFilter]` | `dbdelta_queries` | `dbDelta()` が処理するクエリを変更する |
| `#[DbDeltaCreateQueriesFilter]` | `dbdelta_create_queries` | `dbDelta()` のテーブル作成のクエリを変更する |
| `#[DbDeltaInsertQueriesFilter]` | `dbdelta_insert_queries` | `dbDelta()` の INSERT と UPDATE のクエリを変更する |

## 例

```php
use WPPack\Component\Hook\Attribute\Database\Action\WpUpgradeAction;
use WPPack\Component\Hook\Attribute\Database\Filter\DbDeltaQueriesFilter;
use WPPack\Component\Hook\Attribute\Database\Filter\QueryFilter;

final class DatabaseSubscriber
{
    #[QueryFilter]
    public function addQueryComment(string $query): string
    {
        return stripos($query, 'SELECT') === 0 ? '/* my-plugin */ ' . $query : $query;
    }

    #[WpUpgradeAction]
    public function upgradeSchema(int $wpDbVersion, int $wpCurrentDbVersion): void
    {
        // dbDelta() で独自のテーブルを更新する
    }

    #[DbDeltaQueriesFilter]
    public function modifyDbDeltaQueries(array $queries): array
    {
        return $queries;
    }
}
```
