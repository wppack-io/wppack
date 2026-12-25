# Database

[English](../../../components/database/README.md) | 日本語

SQL の実行と独自テーブルの管理を行うコンポーネントです。次の 2 つの機能を提供します。両者は個別に使用できます。

- **`DatabaseManager`**: `$wpdb` を基盤とする、例外ベースの型安全な API
- **`db.php` ドロップイン**: WordPress を MySQL 以外のデータベース（SQLite、PostgreSQL、Aurora DSQL など）で実行する仕組み

投稿、ユーザー、タームの検索には、[Query コンポーネント](../query/README.md)を使用してください。

## 目的別の案内

| 目的 | ページ |
|---|---|
| SQL を実行する、行を追加・更新・削除する | [クエリの実行](queries.md) |
| 独自のテーブルを作成する | [テーブルの作成](schema.md) |
| WordPress を SQLite、PostgreSQL、Aurora などで実行する | [データベースエンジン](engines/README.md) |
| 既存のプラグインが使用する `$wpdb` の動作を確認する | [`$wpdb` の置き換え](wpdb.md) |
| ログ、スロークエリ、読み書き分離、再接続を設定する | [運用](operations.md) |
| `Connection` や `Driver` を直接使用する | [リファレンス](reference.md) |
| MySQL の SQL がどのように変換されるかを調べる | [クエリ変換](translation/README.md) |
| 動作を確認した WordPress プラグインを調べる | [動作を確認したプラグイン](tested-plugins.md) |
| 既存の SQLite / PostgreSQL 対応プラグインと比較する | [プラグイン比較](plugin-comparison.md) |

## インストール

```bash
composer require wppack/database
```

## 基本的な使い方

`DatabaseManager` は、WordPress が接続しているデータベースを使用します。設定は不要です。

```php
use WPPack\Component\Database\DatabaseManager;

$db = new DatabaseManager();

// 行を追加する（テーブル名のプレフィックスは自動的に付加される）
$db->insert('analytics', ['url' => '/about', 'status' => 'active']);

// 行を取得する
$rows = $db->fetchAllAssociative(
    "SELECT * FROM {$db->prefix()}analytics WHERE status = %s",
    ['active'],
);
```

`$wpdb` との主な違いは次のとおりです。

| | `$wpdb` | `DatabaseManager` |
|---|---|---|
| 失敗した場合 | `false` または `null` を返す | `QueryException` をスローする |
| 値の指定 | `prepare()` で SQL に埋め込む | SQL とは別に渡す（プリペアドステートメント） |
| 取得のメソッド | 戻り値の形式を引数で指定する | 形式ごとに専用のメソッドがある |

## 動作条件

- PHP 8.2 以上、WordPress 7.2 以上
- MySQL / MariaDB 以外のエンジンでは、[エンジンごとのパッケージ](engines/README.md#対応エンジン)

## 関連ページ

- [アトリビュートによる Database のフックの登録](../hook/database.md)
- [データベースのエクスポート](../database-export/README.md)
