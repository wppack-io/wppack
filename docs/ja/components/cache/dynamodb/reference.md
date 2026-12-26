# DynamoDB リファレンス

[English](../../../../components/cache/dynamodb/reference.md) | 日本語

DSN のオプション、操作ごとの権限、データの構造です。導入の手順は [DynamoDB に保存する](README.md)を参照してください。

## DSN

```
dynamodb://region[/table-name][?options]
```

| オプション | 説明 |
|---|---|
| `endpoint` | エンドポイントの URL（DynamoDB Local など） |
| `region`、`table` | DSN にリージョン、テーブル名がない場合に使用する（`CACHE_OPTIONS` だけ） |
| `key_prefix` | キーの接頭辞（デフォルト `wp:`）。ドロップインは `CACHE_PREFIX` の値を設定する |

`CACHE_OPTIONS` にも指定でき、DSN のオプションより優先されます。

## 認証情報

AWS の標準の順序で取得します。

| 優先順位 | ソース | 環境 |
|---------|--------|------|
| 1 | 環境変数 (`AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`) | すべて |
| 2 | Web Identity Token (`AWS_WEB_IDENTITY_TOKEN_FILE`) | EKS（IRSA） |
| 3 | 共有クレデンシャルファイル (`~/.aws/credentials`) | ローカル開発 |
| 4 | SSO クレデンシャル（`async-aws/sso`、SSO セッションを使う場合は `async-aws/sso-oidc` も必要） | ローカル開発 |
| 5 | ECS コンテナクレデンシャル (`AWS_CONTAINER_CREDENTIALS_*`) | ECS |
| 6 | EC2 インスタンスメタデータ (IMDS) | EC2 |

## 操作ごとの権限

| アダプタメソッド | DynamoDB API | IAM アクション |
|----------------|-------------|---------------|
| `get()` | `GetItem` | `dynamodb:GetItem` |
| `getMultiple()` | `GetItem` × N | `dynamodb:GetItem` |
| `set()` | `PutItem` | `dynamodb:PutItem` |
| `setMultiple()` | `BatchWriteItem` (Put) | `dynamodb:BatchWriteItem`, `dynamodb:PutItem` |
| `add()` | `PutItem` (条件付き) | `dynamodb:PutItem` |
| `delete()` | `DeleteItem` | `dynamodb:DeleteItem` |
| `deleteMultiple()` | `BatchWriteItem` (Delete) | `dynamodb:BatchWriteItem`, `dynamodb:DeleteItem` |
| `increment()` / `decrement()` | `GetItem` + `PutItem` | `dynamodb:GetItem`, `dynamodb:PutItem` |
| `flush(prefix)`（1 グループ） | `Query` + `BatchWriteItem` | `dynamodb:Query`, `dynamodb:BatchWriteItem`, `dynamodb:DeleteItem` |
| `flush(prefix)`（キャッシュ全体） | `Scan`（フィルタ付き） + `BatchWriteItem` | `dynamodb:Scan`, `dynamodb:BatchWriteItem`, `dynamodb:DeleteItem` |
| `flush('')` | `Scan` + `BatchWriteItem` | `dynamodb:Scan`, `dynamodb:BatchWriteItem`, `dynamodb:DeleteItem` |
| `isAvailable()` | `DescribeTable` | `dynamodb:DescribeTable` |

- `dynamodb:DescribeTable` は必須です。許可しない場合、ドロップインは DynamoDB を使用しません。
- `dynamodb:Scan` を許可しない場合、`wp_cache_flush()` は `AdapterException` で失敗します。WordPress も、データベースの更新時などに `wp_cache_flush()` を呼び出します。

### サイトごとにアクセスを限定する

`dynamodb:LeadingKeys` で、パーティションキーを限定できます。サイト 1 だけを許可する例です。`wp:0:*` は、全サイトで共有するグループ（`users` など）です。

```json
{
    "Version": "2012-10-17",
    "Statement": [
        {
            "Effect": "Allow",
            "Action": [
                "dynamodb:GetItem",
                "dynamodb:PutItem",
                "dynamodb:DeleteItem",
                "dynamodb:BatchWriteItem",
                "dynamodb:Query"
            ],
            "Resource": "arn:aws:dynamodb:ap-northeast-1:123456789012:table/cache",
            "Condition": {
                "ForAllValues:StringLike": {
                    "dynamodb:LeadingKeys": ["wp:1:*", "wp:0:*"]
                }
            }
        },
        {
            "Effect": "Allow",
            "Action": "dynamodb:DescribeTable",
            "Resource": "arn:aws:dynamodb:ap-northeast-1:123456789012:table/cache"
        }
    ]
}
```

## テーブルの構造

| 属性 | 型 | キー | 説明 |
|------|-----|------|------|
| `p` | String (S) | パーティションキー (HASH) | グループプレフィックス（例: `wp:1:posts`） |
| `k` | String (S) | ソートキー (RANGE) | キャッシュキー（例: `my_cache_key`） |
| `v` | String (S) または Binary (B) | — | キャッシュ値（シリアライズ済み）。UTF-8 として正しくない値は B |
| `t` | Number (N) | — | TTL Unix タイムスタンプ（DynamoDB TTL 対象属性） |

キーは `{接頭辞}{サイト ID}:{グループ}:{キー}` の形式です。グループまでをパーティションキー、残りをソートキーに保存するため、グループ単位の削除で読み取る範囲は、そのグループだけです。

| キー全体 | PK (`p`) | SK (`k`) |
|---------|----------|----------|
| `wp:1:posts:my_key` | `wp:1:posts` | `my_key` |
| `wp:2:options:my_setting` | `wp:2:options` | `my_setting` |
| `wp:0:users:user_1` | `wp:0:users` | `user_1` |
| `wp:1:posts:sub:key:value` | `wp:1:posts` | `sub:key:value` |

シングルサイトのサイト ID は、常に `0` です。

## 削除の範囲

| 操作 | 対象 | DynamoDB API | コスト |
|------|------|-------------|--------|
| `wp_cache_flush_group('posts')` | サイト固有の posts グループ | `Query(PK="wp:1:posts")` → `BatchWriteItem` | **低**（パーティション内のみ） |
| `wp_cache_flush()` | プレフィックス（`wp:`）の全アイテム | `Scan`（フィルタ付き） → `BatchWriteItem` | **高**（テーブル全体を読み取る） |
| アダプタの `flush('')` | 全アイテム | `Scan` → `BatchWriteItem` | **高**（テーブル全体） |

## 有効期限

期限切れの値は、読み取り時に除外されます。テーブルからの削除は DynamoDB の TTL 機能が後から行うため、期限が切れた後もしばらくテーブルに残ります。`0`（期限なし）で保存した値には `t` 属性がなく、削除するまで残ります。

## 読み書きの単位

| 操作 | 消費する容量 |
|---|---|
| `get()` | 強い整合性の読み取り（4 KB ごとに 1 RCU） |
| `getMultiple()` | キーごとに 1 回の `get()` |
| `set()` | 書き込み（1 KB ごとに 1 WCU） |
| `setMultiple()`、`deleteMultiple()` | 25 件ずつまとめて送信する。消費する容量は 1 件ずつの場合と同じ |

## クラス

名前空間は `WPPack\Component\Cache\Bridge\DynamoDb\` です。

| クラス | 説明 |
|-------|------|
| `DynamoDbAdapter` | DynamoDB テーブルへの CRUD アダプタ |
| `DynamoDbAdapterFactory` | `dynamodb://` DSN ファクトリ |

## テストの実行

Apple container では、`bin/test-services up` で DynamoDB Local を起動します。

```bash
# DynamoDB Local 起動
docker compose up -d dynamodb

# テスト実行
vendor/bin/phpunit src/Component/Cache/Bridge/DynamoDb/tests/

# DynamoDB Local 停止
docker compose down dynamodb
```
