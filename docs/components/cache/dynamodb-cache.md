# DynamoDB Cache bridge

English | [日本語](../../ja/components/cache/dynamodb-cache.md)

**Package:** `wppack/dynamodb-cache`
**Namespace:** `WPPack\Component\Cache\Bridge\DynamoDb\`
**Category:** Data

The AWS DynamoDB adapter of the Cache component. It provides a serverless, fully managed cache backend. There is no infrastructure to manage, unlike Redis / Valkey, and on-demand capacity makes the cache storage scalable.

## Installation

```bash
composer require wppack/dynamodb-cache
```

> [!NOTE]
> `async-aws/dynamo-db` is installed automatically as a dependency. If you already use `async-aws/ses` (a dependency of `wppack/amazon-mailer`) or `async-aws/core` (a dependency of `wppack/elasticache-auth`), they share the same `async-aws/core`.

## Use cases

- **Serverless architecture**: No Redis infrastructure to manage in a Lambda + API Gateway environment
- **On-demand scaling**: Scales automatically with the traffic (PAY_PER_REQUEST)
- **Managed service**: AWS manages it completely, so operation takes little effort
- **No VPC needed**: DynamoDB is a public service and works without a VPC endpoint (a VPC endpoint is recommended in production)

### Comparison with Redis / Valkey

| | DynamoDB | Redis / Valkey (ElastiCache) |
|---|---|---|
| **Infrastructure management** | None (fully managed) | Serverless or node management |
| **Latency** | A few milliseconds (HTTP based) | Sub-millisecond (TCP connection) |
| **Scaling** | Automatic (unlimited) | Manual or auto scaling |
| **Cost model** | Requests + storage | Instance hours |
| **Connection** | HTTP/HTTPS (stateless) | TCP (persistent connection) |
| **VPC requirement** | None (VPC endpoint recommended) | Must be inside a VPC |
| **Data persistence** | Always (replicated over 3 AZs) | Optional (snapshots / AOF) |
| **Maximum item size** | 400 KB | 512 MB |
| **Fits** | Serverless, low to medium access frequency | High access frequency, low latency requirements |

> [!TIP]
> If you need very low latency (sub-millisecond), we recommend Redis / Valkey. DynamoDB is HTTP based, so its network round trips take longer.

## Requirements

- An AWS account
- A DynamoDB table (created with the schema below)
- IAM permissions (see the policies below)
- `async-aws/dynamo-db` ^3.0 (installed automatically)

## Table design

### Schema

The DynamoDB adapter uses a **composite key** (partition key + sort key). To support the group-based flush of WordPress, it splits the cache key into the partition key (group) and the sort key (the key itself).

| Attribute | Type | Key | Description |
|------|-----|------|------|
| `p` | String (S) | Partition key (HASH) | Group prefix (e.g. `wp:1:posts`) |
| `k` | String (S) | Sort key (RANGE) | Cache key (e.g. `my_cache_key`) |
| `v` | String (S) | — | Cache value (serialized string, UTF-8 only) |
| `t` | Number (N) | — | TTL Unix timestamp (the DynamoDB TTL attribute) |

> [!IMPORTANT]
> Values are stored in a string attribute (S), so storing data that is not valid UTF-8 throws an `AdapterException`. Do not set `WPPACK_CACHE_REDIS_SERIALIZER` to `igbinary` or `msgpack`.

### Benefits of the composite key

- **Fast flush of a group**: `Query(PK = "wp:1:posts")` reads one partition only (no `Scan`)
- **Partition distribution**: Data spreads naturally by site + group, which avoids hot partitions
- **Multisite support**: The partition key contains the `blogId`, so the data of the sites is clearly separated

### Creating the table

#### AWS CLI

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

#### CloudFormation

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
      PointInTimeRecoverySpecification:
        PointInTimeRecoveryEnabled: false
      SSESpecification:
        SSEEnabled: true   # Encryption at rest (AWS managed key)
      Tags:
        - Key: Application
          Value: wordpress-cache
```

#### Terraform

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

  server_side_encryption {
    enabled = true   # AWS managed key
  }

  tags = {
    Application = "wordpress-cache"
  }
}
```

> [!IMPORTANT]
> After creating the table, always enable TTL on the `t` attribute. TTL deletes expired items in the background and keeps the storage cost down (at no additional DynamoDB cost).

## DSN configuration

```php
// wp-config.php

// Basic (region / table name)
define('CACHE_DSN', 'dynamodb://ap-northeast-1/cache');

// Without a table name (default "cache")
define('CACHE_DSN', 'dynamodb://ap-northeast-1');

// DynamoDB Local (development / testing)
define('CACHE_DSN', 'dynamodb://us-east-1/cache?endpoint=http://localhost:8000');

// Key prefix (default "wp:")
define('WPPACK_CACHE_PREFIX', 'mysite:');
```

### DSN syntax

```
dynamodb://region[/table-name][?options]
```

- **Region**: Give the AWS region as the host of the DSN (required; without it, the `region` option is used)
- **Table name**: Give it as the path of the DSN (`cache` if omitted)
- **Options**: Give them as query parameters

### DSN options

| Option | Type | Default | Description |
|-----------|-----|-----------|------|
| `endpoint` | string | — | Custom endpoint URL (DynamoDB Local etc.) |
| `key_prefix` | string | `wp:` | Key prefix. Must be the same as `prefix` of `ObjectCacheConfig` |

The drop-in passes the value of `WPPACK_CACHE_PREFIX` as `key_prefix`, so a `key_prefix` in the DSN has no effect. Set it in the DSN only when you create an adapter without the drop-in.

### Overriding with the options array

The `WPPACK_CACHE_OPTIONS` constant overrides / completes the query parameters of the DSN.

```php
// wp-config.php
define('CACHE_DSN', 'dynamodb://ap-northeast-1');
define('WPPACK_CACHE_OPTIONS', [
    'table' => 'my_custom_table',          // Table name (when the DSN has none)
    'endpoint' => 'http://localhost:8000', // Override the endpoint
]);
```

Values in `WPPACK_CACHE_OPTIONS` take precedence over the query parameters of the DSN. `region` and `table`, however, are used only when the host and path of the DSN do not have them.

## AWS IAM policies

### Basic policy (all features)

This policy allows all cache operations (read / write / delete / flush).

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

### Operations and IAM actions

| Adapter method | DynamoDB API | IAM actions |
|----------------|-------------|---------------|
| `get()` | `GetItem` | `dynamodb:GetItem` |
| `getMultiple()` | `GetItem` × N | `dynamodb:GetItem` |
| `set()` | `PutItem` | `dynamodb:PutItem` |
| `setMultiple()` | `BatchWriteItem` (Put) | `dynamodb:BatchWriteItem`, `dynamodb:PutItem` |
| `add()` | `PutItem` (conditional) | `dynamodb:PutItem` |
| `delete()` | `DeleteItem` | `dynamodb:DeleteItem` |
| `deleteMultiple()` | `BatchWriteItem` (Delete) | `dynamodb:BatchWriteItem`, `dynamodb:DeleteItem` |
| `increment()` / `decrement()` | `GetItem` + `PutItem` | `dynamodb:GetItem`, `dynamodb:PutItem` |
| `flush(prefix)` | `Query` + `BatchWriteItem` | `dynamodb:Query`, `dynamodb:BatchWriteItem`, `dynamodb:DeleteItem` |
| `flush('')` | `Scan` + `BatchWriteItem` | `dynamodb:Scan`, `dynamodb:BatchWriteItem`, `dynamodb:DeleteItem` |
| `isAvailable()` | `DescribeTable` | `dynamodb:DescribeTable` |

### Restricted policy (without Scan)

In production, we recommend forbidding full table scans (`flush('')`) and allowing only the flush of groups.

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
                "dynamodb:DescribeTable"
            ],
            "Resource": "arn:aws:dynamodb:ap-northeast-1:123456789012:table/cache"
        }
    ]
}
```

> [!TIP]
> Without `dynamodb:Scan`, `flush('')` of the adapter (deleting all items) fails with an `AdapterException`, but `wp_cache_flush_group()` (deleting a group) works normally. This prevents an unintended deletion of everything in a large table.

### Read-only policy

This policy is for inspecting the contents of the table. Writes fail with an `AdapterException`, so do not use it for the role that runs WordPress.

```json
{
    "Version": "2012-10-17",
    "Statement": [
        {
            "Effect": "Allow",
            "Action": [
                "dynamodb:GetItem",
                "dynamodb:Query",
                "dynamodb:DescribeTable"
            ],
            "Resource": "arn:aws:dynamodb:ap-northeast-1:123456789012:table/cache"
        }
    ]
}
```

### Restriction with condition keys

To allow access to certain partition keys only:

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
                "dynamodb:DescribeTable"
            ],
            "Resource": "arn:aws:dynamodb:ap-northeast-1:123456789012:table/cache",
            "Condition": {
                "ForAllValues:StringLike": {
                    "dynamodb:LeadingKeys": ["wp:1:*"]
                }
            }
        }
    ]
}
```

This example allows access only to the cache of site 1 (`wp:1:*`). It is useful for separating the access of the sites in a multi-tenant environment. If you use global groups (`users` etc.), also allow `wp:0:*`.

Every policy needs `dynamodb:DescribeTable`. If `isAvailable()` fails, the drop-in does not use DynamoDB and works with in-request memory only.

## Credential resolution

`async-aws/dynamo-db` uses the default credential chain of `async-aws/core`.

| Priority | Source | Environment |
|---------|--------|------|
| 1 | Environment variables (`AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`) | All |
| 2 | Web identity token (`AWS_WEB_IDENTITY_TOKEN_FILE`) | EKS (IRSA) |
| 3 | Shared credentials file (`~/.aws/credentials`) | Local development |
| 4 | SSO credentials (needs `async-aws/sso`, and `async-aws/sso-oidc` for SSO sessions) | Local development |
| 5 | ECS container credentials (`AWS_CONTAINER_CREDENTIALS_*`) | ECS |
| 6 | EC2 instance metadata (IMDS) | EC2 |

### EC2 instance profile

On EC2, attach an IAM role with the DynamoDB permissions to the instance profile. Nothing else is needed.

```bash
# Attach the instance profile to the EC2 instance
aws ec2 associate-iam-instance-profile \
    --instance-id i-1234567890abcdef0 \
    --iam-instance-profile Name=WordPress-CacheRole
```

### ECS task role

On ECS, give the DynamoDB permissions to the task role. Use `taskRoleArn` in the task definition.

```json
{
    "taskRoleArn": "arn:aws:iam::123456789012:role/wordpress-cache-role",
    "containerDefinitions": [
        {
            "name": "wordpress",
            "image": "wordpress:latest"
        }
    ]
}
```

### EKS IRSA (IAM Roles for Service Accounts)

On EKS, annotate the service account with the IAM role.

```yaml
apiVersion: v1
kind: ServiceAccount
metadata:
  name: wordpress
  annotations:
    eks.amazonaws.com/role-arn: arn:aws:iam::123456789012:role/wordpress-cache-role
```

### Lambda execution role

On Lambda, give the DynamoDB permissions to the execution role.

```yaml
# SAM template example
Resources:
  WordPressFunction:
    Type: AWS::Serverless::Function
    Properties:
      Policies:
        - DynamoDBCrudPolicy:
            TableName: !Ref CacheTable
```

### Local development

Set the credentials with environment variables or the `~/.aws/credentials` file.

```bash
# Environment variables
export AWS_ACCESS_KEY_ID=AKIAIOSFODNN7EXAMPLE
export AWS_SECRET_ACCESS_KEY=wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY
export AWS_DEFAULT_REGION=ap-northeast-1

# Or an AWS CLI profile
aws configure --profile wordpress-dev
```

## Multisite

### Key prefix structure

The structure of the keys that `ObjectCache` passes to the adapter:

```
{prefix}{blogId}:{group}:{key}
```

Examples:
- The posts group of site 1: `wp:1:posts:my_cache_key`
- The options group of site 2: `wp:2:options:my_setting`
- A global group (`users` etc.): `wp:0:users:user_1`

On a single site, the `blogId` is always `0`.

### Mapping to the DynamoDB table

The `splitKey()` method of the adapter splits the key into the partition key (PK) and the sort key (SK).

| Full key | PK (`p`) | SK (`k`) |
|---------|----------|----------|
| `wp:1:posts:my_key` | `wp:1:posts` | `my_key` |
| `wp:2:options:my_setting` | `wp:2:options` | `my_setting` |
| `wp:0:users:user_1` | `wp:0:users` | `user_1` |
| `wp:1:posts:sub:key:value` | `wp:1:posts` | `sub:key:value` |

### Flush scope and the DynamoDB API

| Operation | Target | DynamoDB API | Cost |
|------|------|-------------|--------|
| `wp_cache_flush_group('posts')` | The posts group of one site | `Query(PK="wp:1:posts")` → `BatchWriteItem` | **Low** (one partition only) |
| `flush('')` of the adapter | All items | `Scan` → `BatchWriteItem` | **High** (the whole table) |

- **With a prefix (group flush)**: Gets the PK with `rtrim(prefix, ':')` → gets the sort keys with `Query` → deletes them with `BatchWriteItem`, 25 at a time
- **Without a prefix (full flush)**: Loops over `Scan` → `BatchWriteItem` (with pagination)

Global groups use `blogId=0`, so a flush of one site does not affect them.

> [!WARNING]
> `wp_cache_flush()` does not delete any items in DynamoDB (it returns `true`). `ObjectCache` passes the prefix (`wp:`), but the adapter treats it as a query for the partition key `wp`, which matches no items. To delete all items, call `flush('')` on the adapter:
>
> `Adapter::fromDsn(CACHE_DSN)->flush('');`

## How TTL works

The DynamoDB adapter **checks the TTL twice**.

### 1. Application-level check (immediate)

`get()` inspects the `t` attribute and immediately returns `null` if `time() > t`. Users never see expired items.

### 2. DynamoDB TTL (background deletion)

The TTL feature of DynamoDB deletes expired items in the background.

- **Cost**: Uses no additional read / write units
- **Delay**: **Up to 48 hours** after expiration (usually minutes to hours)
- **Order**: Not guaranteed

> [!IMPORTANT]
> DynamoDB TTL deletes items with a delay, so the results of `Scan` / `Query` can contain expired items. The application-level check filters them on read, so users are not affected.

### No TTL (persistent cache)

With `ttl = 0` (default), the `t` attribute is not stored and the item is persistent. It stays until you delete it with `delete()` or `flush()`.

## Adapter classes

### DynamoDbAdapter

Extends `AbstractAdapter`. It uses `DynamoDbClient` of `async-aws/dynamo-db` for HTTP-based CRUD operations on a DynamoDB table.

```php
final class DynamoDbAdapter extends AbstractAdapter
{
    public function __construct(
        private readonly string $table,
        string $region,
        private readonly string $keyPrefix = 'wp:',
        ?string $endpoint = null,
    ) {}

    public function getName(): string { return 'dynamodb'; }
}
```

### DynamoDbAdapterFactory

The factory that creates a `DynamoDbAdapter` from a DSN. It handles the `dynamodb` scheme and resolves the region, table name, endpoint, and key prefix from the DSN and the options array.

```php
use WPPack\Component\Cache\Adapter\Adapter;

// Auto-detection
$adapter = Adapter::fromDsn('dynamodb://ap-northeast-1/cache');

// DynamoDB Local
$adapter = Adapter::fromDsn('dynamodb://us-east-1/cache?endpoint=http://localhost:8000');
```

## Quick start

```php
// 1. Set the DSN in wp-config.php
define('CACHE_DSN', 'dynamodb://ap-northeast-1/cache');
define('WPPACK_CACHE_PREFIX', 'wp:');

// 2. Install the drop-in
// cp vendor/wppack/cache/drop-in/object-cache.php wp-content/object-cache.php

// 3. The WordPress object cache uses DynamoDB automatically
// CacheManager works transparently
use WPPack\Component\Cache\CacheManager;

$cache = new CacheManager();
$cache->set('key', 'value', 'my_app', 3600);
$data = $cache->get('key', 'my_app');
```

### Programmatic use

You can also use `ObjectCache` directly, without the drop-in.

```php
use WPPack\Component\Cache\Adapter\Adapter;
use WPPack\Component\Cache\ObjectCache;
use WPPack\Component\Cache\ObjectCacheConfig;

$adapter = Adapter::fromDsn('dynamodb://ap-northeast-1/cache');
$cache = new ObjectCache($adapter, new ObjectCacheConfig(prefix: 'wp:'));

$cache->set('key', 'value', 'my_group', 3600);
$data = $cache->get('key', 'my_group');
```

## DynamoDB Local (development / testing)

### Docker setup

`docker-compose.yml` includes a DynamoDB Local service. With Apple container, start it with `bin/test-services up`.

```bash
# Start DynamoDB Local
docker compose up -d dynamodb

# Run the tests
vendor/bin/phpunit src/Component/Cache/Bridge/DynamoDb/tests/

# Stop DynamoDB Local
docker compose down dynamodb
```

### wp-config.php

```php
define('CACHE_DSN', 'dynamodb://us-east-1/cache?endpoint=http://localhost:8000');
```

> [!NOTE]
> DynamoDB Local accepts any region, but the DSN needs one. It also accepts any AWS credentials, but they must exist, because `async-aws` generates the authentication header (the test code sets dummy values automatically).

### Creating the table manually (DynamoDB Local)

```bash
aws dynamodb create-table \
    --table-name cache \
    --key-schema \
        AttributeName=p,KeyType=HASH \
        AttributeName=k,KeyType=RANGE \
    --attribute-definitions \
        AttributeName=p,AttributeType=S \
        AttributeName=k,AttributeType=S \
    --billing-mode PAY_PER_REQUEST \
    --endpoint-url http://localhost:8000
```

## Performance considerations

### On-demand vs. provisioned capacity

| | On-demand (PAY_PER_REQUEST) | Provisioned |
|---|---|---|
| **Overview** | Billed per request automatically | RCU / WCU set in advance |
| **Scaling** | Automatic (immediate) | Manual or Auto Scaling |
| **Cost** | Higher price per request | Reserved capacity is cheaper |
| **Fits** | Unpredictable traffic | Steady traffic |
| **Recommended for** | **New projects** (default) | The cost optimization phase |

### DAX (DynamoDB Accelerator)

To add an in-memory cache in front of DynamoDB, consider [DAX](https://docs.aws.amazon.com/amazondynamodb/latest/developerguide/DAX.html).

- Microsecond latency
- API-compatible with DynamoDB (switch the endpoint only, no code changes)
- Must be inside a VPC

> [!NOTE]
> To use DAX, set the `endpoint` option to the endpoint of the DAX cluster. `async-aws/dynamo-db` does not support the DAX protocol directly, so use the DynamoDB-compatible endpoint of DAX.

### Notes on large flushes

- `flush('')` (deleting everything) uses `Scan` and reads the whole table
- With many items, it consumes many read capacity units
- Whenever possible, delete by group with `flushGroup()`
- In production, we recommend leaving `dynamodb:Scan` out of the IAM policy

### Cost optimization

| Operation | Units consumed | Hint |
|------|------------|-------------|
| `get()` | 0.5 RCU (eventually consistent) / 1 RCU (strongly consistent) | The adapter uses strong consistency |
| `set()` | 1 WCU (below 1 KB) | Large values cost in proportion to their size |
| `flush(prefix)` | Query RCU + Delete WCU | In proportion to the group size |
| `flush('')` | Scan RCU + Delete WCU | **In proportion to the whole table** |

> [!TIP]
> The free tier of DynamoDB includes 25 GB of storage and 25 WCU / 25 RCU (provisioned) per month. Small sites can run within the free tier.

## Security

### Encryption at rest

DynamoDB **encrypts data at rest by default**. You can choose one of the following options:

| Option | Key management | Cost |
|-----------|---------|--------|
| AWS managed key (default) | Managed by AWS | Free |
| Customer managed key (CMK) | You manage the KMS key | KMS charges |
| AWS owned key | Managed by AWS (the simplest) | Free |

### Encryption in transit

Connections to DynamoDB use HTTPS (TLS) by default. If you set `endpoint`, the scheme of that URL is used.

### VPC endpoint

In production, we recommend a VPC endpoint (Gateway type) for DynamoDB.

```hcl
resource "aws_vpc_endpoint" "dynamodb" {
  vpc_id       = aws_vpc.main.id
  service_name = "com.amazonaws.ap-northeast-1.dynamodb"

  route_table_ids = [aws_route_table.private.id]
}
```

With a VPC endpoint:
- Traffic stays inside the AWS network
- The data transfer cost of the NAT Gateway goes down
- Traffic does not go through the public internet

## Troubleshooting

If the connection check at the start of the request fails, the drop-in reports no error and works with in-request memory only. Errors in operations after that check are thrown as an `AdapterException`.

### Connection error

```
AdapterException: ... cURL error ...
```

- Check the endpoint URL (`http://localhost:8000` for DynamoDB Local)
- Check that AWS credentials are available
- Check that the region is correct
- Check that the VPC endpoint or NAT Gateway is configured correctly

### Missing permissions

```
AccessDeniedException: User: arn:aws:iam::123456789012:user/xxx is not authorized to perform: dynamodb:GetItem on resource: arn:aws:dynamodb:...
```

Check that:

1. The IAM policy is attached correctly
2. The table ARN matches (region, account ID, table name)
3. No condition key (`dynamodb:LeadingKeys` etc.) restricts the access
4. No SCP (service control policy) blocks the access

### Throttling

```
ProvisionedThroughputExceededException: The level of configured provisioned throughput for the table was exceeded.
```

What to do:

1. **In provisioned mode**: Increase the RCU / WCU or set up Auto Scaling
2. Consider **switching to on-demand mode**
3. Consider **DAX** (for read throttling)
4. **Exponential backoff**: `async-aws` retries automatically

### Table not found

```
ResourceNotFoundException: Requested resource not found: Table: cache not found
```

- Check that the table name in the DSN / options is correct
- Check that the region is correct (tables belong to a region)
- Check that the table is in the `ACTIVE` state

### Item too large

```
ValidationException: Item size has exceeded the maximum allowed size
```

The maximum item size in DynamoDB is **400 KB**. If a cache value exceeds it:

- Review the structure of the cached data and remove what you do not need
- Store large data in S3 and cache only the key
- Consider switching to Redis / Valkey (up to 512 MB)

## Class list

| Class | Description |
|-------|------|
| `DynamoDbAdapter` | CRUD adapter for a DynamoDB table |
| `DynamoDbAdapterFactory` | Factory for `dynamodb://` DSNs |

## Dependencies

### Required
- **wppack/cache** — Adapter foundation (`AdapterInterface`, `AbstractAdapter`)
- **wppack/dsn** — DSN parser (`Dsn`)
- **async-aws/dynamo-db** ^3.0 — DynamoDB client
