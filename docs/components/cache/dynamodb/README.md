# Storing the cache in DynamoDB

English | [日本語](../../../ja/components/cache/dynamodb/README.md)

`wppack/dynamodb-cache` stores the object cache in Amazon DynamoDB. It needs no servers and no VPC, which suits serverless environments such as Lambda. A read takes a few milliseconds; when speed matters most, use [Redis / Valkey](../redis/README.md).

## Set it up

### 1. Install

```bash
composer require wppack/dynamodb-cache
```

### 2. Create the table

The names of the keys (`p`, `k`) and of the TTL attribute (`t`) are fixed.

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

# Enable TTL (expired items are deleted in the background)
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

### 3. Set the IAM policy

Grant it to the role that runs WordPress (the execution role of Lambda, the task role of ECS and so on).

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

To narrow it down, see [Permissions of each operation](reference.md#permissions-of-each-operation).

### 4. Set the connection

The format is `dynamodb://region/table`. The table defaults to `cache`.

```php
// wp-config.php
define('CACHE_DSN', 'dynamodb://ap-northeast-1/cache');
```

### 5. Put the drop-in in place

[Put the drop-in in place](../README.md#3-put-the-drop-in-in-place) and [check that it works](../README.md#4-check-that-it-works).

## Using it locally

For DynamoDB Local, set `endpoint`. The region and the credentials can have any value, but they are required.

```bash
docker compose up -d dynamodb
export AWS_ACCESS_KEY_ID=dummy AWS_SECRET_ACCESS_KEY=dummy
```

```php
define('CACHE_DSN', 'dynamodb://us-east-1/cache?endpoint=http://localhost:8000');
```

Create the table with the commands of step 2 and `--endpoint-url http://localhost:8000`.

## In operation

- **A value can have up to 400 KB.** Saving a larger one throws an `AdapterException`.
- **`wp_cache_flush()` reads the whole table.** The time and cost grow with the number of items. Deleting a group (`wp_cache_flush_group()`) reads only that group.

## Troubleshooting

When the table cannot be reached at the start of a request, no error is shown and the cache lasts for one request. This code shows the cause.

```php
use WPPack\Component\Cache\Adapter\Adapter;

Adapter::fromDsn(CACHE_DSN)->get('test');
```

| Error | What to check |
|---|---|
| `AccessDeniedException` | The actions in the IAM policy and the ARN of the table |
| `ResourceNotFoundException` | The table name and the region |
| `ProvisionedThroughputExceededException` | The capacity in provisioned mode. Consider on-demand mode |
| `Item size has exceeded the maximum allowed size` | The size of the value (up to 400 KB) |
| `cURL error` | The URL of the endpoint and the network route |
