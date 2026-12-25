# Aurora DSQL

[English](../../../../components/database/engines/aurora-dsql.md) | 日本語

Aurora DSQL は、PostgreSQL と互換性のある AWS のサーバーレスデータベースです。IAM で認証し、ロックの代わりに楽観的同時実行制御（OCC）を使用します。

> [!IMPORTANT]
> 1 トランザクションで変更できる行数や、テーブル数などに上限があります。導入する前に、[制限事項](#制限事項)と [MySQL と異なる動作](#mysql-と異なる動作)を確認してください。

## 導入

```bash
composer require wppack/aurora-dsql-database async-aws/core
```

PHP の `pgsql` 拡張が必要です。`async-aws/core` は、IAM の認証トークンの生成に使用します。

[ドロップインを配置](README.md#導入)し、クラスターのエンドポイントを指定します。

```php
define('DATABASE_DSN', 'dsql://admin@abc123.dsql.us-east-1.on.aws/postgres');
```

- データベースは常に `postgres` です。省略できます。
- ユーザーは必ず指定してください。省略すると `ConnectionException` がスローされます。
- リージョンはエンドポイントから取得されます。独自のホスト名を使用する場合は、`?region=` または環境変数 `AWS_REGION` で指定してください。

### 認証

AWS の認証情報（環境変数、IAM ロールなど）から、認証トークンが自動的に生成されます。次の IAM アクションを許可してください。

| ユーザー | IAM アクション |
|---|---|
| `admin` | `dsql:DbConnectAdmin` |
| その他 | `dsql:DbConnect` |

`admin` 以外のユーザーは、`public` スキーマにテーブルを作成できません。専用のスキーマを作成して権限を付与し、`?schema=` で指定してください。

### SSL 証明書

サーバー証明書は常に検証されます。libpq 16 以降では、OS のルート証明書を使用します。libpq 15 以前では、[Amazon Root CA 1](https://docs.aws.amazon.com/aurora-dsql/latest/userguide/configure-root-certificates.html) を `~/.postgresql/root.crt` に配置するか、環境変数 `PGSSLROOTCERT` でファイルを指定してください。

### オプション

DSN のクエリ文字列で指定します。

| オプション | 既定値 | 内容 |
|---|---|---|
| `region` | エンドポイントから取得 | AWS リージョン |
| `schema` / `search_path` | サーバーの設定 | 使用するスキーマ |
| `occMaxRetries` | `3` | 競合した場合の再試行の上限。`0` を指定すると再試行しない |
| `identityCache` | `1` | 自動採番の割り当て単位。`1`、または `65536` 以上を指定する |
| `tokenDurationSecs` | `900` | 認証トークンの有効期間（秒） |

`identityCache` に `65536` 以上を指定すると、同時に多数の行を追加する処理の性能が向上します。ただし、ID に欠番が生じ、追加した順にも並ばなくなります。

## 競合と再試行

DSQL はロックを待機しません。同じ行を同時に変更すると、一方のトランザクションが `COMMIT` 時にエラーになります。

| 実行方法 | 競合した場合の動作 |
|---|---|
| トランザクション外のクエリ | 自動的に再試行する |
| `Connection::transactional()` | コールバック全体を自動的に再実行する |
| `beginTransaction()`、`$wpdb->query('START TRANSACTION')` | 再試行しない。呼び出し元で、トランザクション全体を再実行する |

再試行の間隔は 100 ミリ秒から始まり、最大 5 秒まで延長されます。

DSQL が一時的に利用できない場合（SQLSTATE `XX000`）は、読み取りと、`transactional()` の `COMMIT` より前の失敗のみを再試行します。`COMMIT` または単独の書き込みが失敗した場合は、変更が保存されている可能性があるため、例外がスローされます。

> [!IMPORTANT]
> `transactional()` のコールバックは、複数回実行される場合があります。メールの送信など、データベース以外の処理はコールバックの外で行ってください。

## 制限事項

2026-12-18 時点の [AWS のドキュメント](https://docs.aws.amazon.com/aurora-dsql/latest/userguide/CHAP_quotas.html)に基づきます。○ の項目は、AWS に上限の引き上げを申請できます。

### トランザクション

| 項目 | 上限 | 影響 |
|---|---|---|
| 変更できる行数 | 3,000 行 | 大量の更新や削除は分割する。外部キーの `CASCADE` による変更も含まれる |
| 変更できるデータ量 | 10 MiB | 行数の上限とは別に適用される |
| 実行時間 | 5 分 | 時間のかかる処理は分割する |
| メモリ | 128 MiB | 大量の並べ替えや集計は `out of memory` で失敗する場合がある |
| スキーマの変更 | 1 文 | `INSERT` などと同じトランザクションでは実行できない |

分離レベルは `REPEATABLE READ` のみです。

### サイズと個数

| 項目 | 上限 | 申請 | 影響 |
|---|---|---|---|
| テーブル | 1,000 | | マルチサイトは 1 サイトにつき 10 テーブルを使用するため、100 サイト未満が目安となる |
| 1 テーブルのカラム | 255 | | 削除したカラムを含め、累計 1,600 まで |
| 1 テーブルのインデックス | 24 | | |
| 主キー、インデックスのカラム | 8 | | 超過すると `UnsupportedFeatureException` がスローされる |
| 主キー、インデックスのサイズ | 1 KiB | | カラムの合計 |
| 1 行 | 2 MiB | | |
| 1 カラム | 1 MiB | | 投稿の本文、メタ、オプションの値にも適用される。圧縮後のサイズで判定される |
| `char` / `varchar` | 4,096 / 65,535 バイト | | 文字数ではなくバイト数 |
| 1 つの SQL 文 | 10 MiB | | |
| シーケンス / ビュー / スキーマ | 5,000 / 5,000 / 1,000 | | `AUTO_INCREMENT` のカラム 1 つにつき、シーケンスを 1 つ使用する |
| ストレージ | 10 TiB | ○ | 申請により 256 TiB まで |

### 接続

| 項目 | 上限 | 申請 | 影響 |
|---|---|---|---|
| 同時接続 | 10,000 | ○ | |
| 新規接続 | 毎秒 100 | | 1,000 までは一時的に超過できる。アクセスが集中すると `rate exceeded` になる場合がある |
| 接続の継続時間 | 60 分 | | 55 分を過ぎると、トランザクションの外で自動的に再接続する |

DSN に認証トークンを直接指定した場合、自動的な再接続は行われません。

## MySQL と異なる動作

[PostgreSQL](postgresql.md#mysql-と異なる動作) の内容に加えて、次の点が異なります。

| 項目 | 動作 |
|---|---|
| 並べ替え | 文字コードの順になる。大文字は小文字より前に並ぶ |
| 一時テーブル | 通常のテーブルで代替し、接続を閉じるときに削除する（[詳細](../translation/aurora-dsql.md#一時テーブル)） |
| 既存のカラム | 型の変更では、値を新しいカラムに移す（[詳細](../translation/aurora-dsql.md#カラムの型を変更する)）。`NOT NULL` の追加と主キーの変更はできない |
| `DEFAULT` または `NOT NULL` を指定したカラムの追加 | 対応。既存の行には、3,000 行以下ずつ値を設定する。`NOT NULL` 制約は付加されない（[詳細](../translation/aurora-dsql.md#カラムを追加する)） |
| `TRUNCATE` | `DELETE` に変換される。3,000 行を超える場合は失敗する |
| インデックスの作成 | 非同期で行われる。ユニークインデックスは、作成が完了するまで重複を拒否しない |
| PL/pgSQL | `EXCEPTION` ブロックと明示的なカーソルは使用できない |

カラムの型を変更する手順は、[カラムの型を変更する](../translation/aurora-dsql.md#カラムの型を変更する)を参照してください。

## 動作を確認したバージョン

一般提供されている `MVR.2025.1`（PostgreSQL 16 ベース）の仕様に基づきます。プレビューの `MVR.2026.1`（PostgreSQL 18 ベース）は未確認です。

自動テストでは、DSQL と同じ応答を返すプロキシ（[dsqlproxy](https://github.com/winebarrel/pistachio)）を使用しています。IAM 認証と接続の継続時間の制限は、自動テストの対象外です。

## 参考資料

- [PostgreSQL との互換性](https://docs.aws.amazon.com/aurora-dsql/latest/userguide/working-with-postgresql-compatibility.html)
- [対応している SQL](https://docs.aws.amazon.com/aurora-dsql/latest/userguide/working-with-postgresql-compatibility-supported-sql-features.html)
- [PostgreSQL との違い](https://docs.aws.amazon.com/aurora-dsql/latest/userguide/working-with-postgresql-compatibility-migration-guide.html#working-with-postgresql-compatibility-unsupported-limitations)
- [同時実行制御](https://docs.aws.amazon.com/aurora-dsql/latest/userguide/working-with-concurrency-control.html)
