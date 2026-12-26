# DynamoDB に保存する

[English](../../../../components/cache/dynamodb/README.md) | 日本語

`wppack/dynamodb-cache` は、オブジェクトキャッシュを Amazon DynamoDB に保存するパッケージです。サーバーの管理と VPC が不要なため、Lambda などのサーバーレス環境に適しています。1 回の読み取りに数ミリ秒かかるため、速度を優先する場合は [Redis / Valkey](../redis/README.md) を使用してください。

## 導入する

### 1. インストールする

```bash
composer require wppack/dynamodb-cache
```

### 2. テーブルを作成する

キーの名前（`p`、`k`）と TTL の属性名（`t`）は固定です。

```bash
aws dynamodb create-table \
    --table-name cache \
    --key-schema \
        AttributeName=p,KeyType=HASH \
        AttributeName=k,KeyType=RANGE \
    --attribute-definitions \
        AttributeName=p,AttributeType=S \
        AttributeName=k,AttributeType=S \
    --billing-mode PAY_PER_REQUEST

# TTL を有効化（期限切れアイテムのバックグラウンド削除）
aws dynamodb update-time-to-live \
    --table-name cache \
    --time-to-live-specification Enabled=true,AttributeName=t
```

<details>
<summary>CloudFormation</summary>

```yaml
Resources:
  CacheTable:
    Type: AWS::DynamoDB::Table
    Properties:
      TableName: cache
      BillingMode: PAY_PER_REQUEST
      KeySchema:
        - AttributeName: p
          KeyType: HASH
        - AttributeName: k
          KeyType: RANGE
      AttributeDefinitions:
        - AttributeName: p
          AttributeType: S
        - AttributeName: k
          AttributeType: S
      TimeToLiveSpecification:
        AttributeName: t
        Enabled: true
```

</details>

<details>
<summary>Terraform</summary>

```hcl
resource "aws_dynamodb_table" "cache" {
  name         = "cache"
  billing_mode = "PAY_PER_REQUEST"
  hash_key     = "p"
  range_key    = "k"

  attribute {
    name = "p"
    type = "S"
  }

  attribute {
    name = "k"
    type = "S"
  }

  ttl {
    attribute_name = "t"
    enabled        = true
  }
}
```

</details>

### 3. IAM ポリシーを設定する

WordPress を実行するロール（Lambda の実行ロール、ECS のタスクロールなど）に許可します。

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
                "dynamodb:Query",
                "dynamodb:Scan",
                "dynamodb:DescribeTable"
            ],
            "Resource": "arn:aws:dynamodb:ap-northeast-1:123456789012:table/cache"
        }
    ]
}
```

権限をさらに限定する場合は、[操作ごとの権限](reference.md#操作ごとの権限)を参照してください。

### 4. 接続先を設定する

`dynamodb://リージョン/テーブル名` の形式で指定します。テーブル名を省略した場合は `cache` になります。

```php
// wp-config.php
define('CACHE_DSN', 'dynamodb://ap-northeast-1/cache');
```

### 5. ドロップインを配置する

[ドロップインを配置](../README.md#3-ドロップインを配置する)し、[動作を確認](../README.md#4-動作を確認する)します。

## ローカルで使用する

DynamoDB Local を使用する場合は、`endpoint` を指定します。リージョンと認証情報には任意の値を使用できますが、省略はできません。

```bash
docker compose up -d dynamodb
export AWS_ACCESS_KEY_ID=dummy AWS_SECRET_ACCESS_KEY=dummy
```

```php
define('CACHE_DSN', 'dynamodb://us-east-1/cache?endpoint=http://localhost:8000');
```

テーブルは、手順 2 のコマンドに `--endpoint-url http://localhost:8000` を追加して作成します。

## 運用上の注意

- **1 件の上限は 400 KB です。** 超える値を保存すると、`AdapterException` がスローされます。
- **`wp_cache_flush()` はテーブル全体を読み取ります。** 件数に応じて時間と料金がかかります。グループ単位の削除（`wp_cache_flush_group()`）は、対象のグループだけを読み取ります。

## トラブルシューティング

リクエストの開始時に接続できない場合、エラーは表示されず、リクエスト内だけのキャッシュで動作します。次のコードで原因を確認できます。

```php
use WPPack\Component\Cache\Adapter\Adapter;

Adapter::fromDsn(CACHE_DSN)->get('test');
```

| エラー | 確認する項目 |
|---|---|
| `AccessDeniedException` | IAM ポリシーの操作と、テーブルの ARN |
| `ResourceNotFoundException` | テーブル名とリージョン |
| `ProvisionedThroughputExceededException` | プロビジョンドモードの容量。オンデマンドモードへの変更も検討する |
| `Item size has exceeded the maximum allowed size` | 保存する値のサイズ（400 KB まで） |
| `cURL error` | エンドポイントの URL と、ネットワークの経路 |
