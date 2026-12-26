# DynamoDB reference

English | [日本語](../../../ja/components/cache/dynamodb/reference.md)

The options of the DSN, the permissions of each operation, and the structure of the data. For the setup, see [Storing the cache in DynamoDB](README.md).

## DSN

```
dynamodb://region[/table-name][?options]
```

| Option | Description |
|---|---|
| `endpoint` | URL of the endpoint (DynamoDB Local, for example) |
| `region`, `table` | Used when the DSN has no region or table (only in `CACHE_OPTIONS`) |
| `key_prefix` | Prefix of the keys (`wp:` by default). The drop-in sets it to `CACHE_PREFIX` |

They can also be set in `CACHE_OPTIONS`, which takes precedence over the options of the DSN.

## Credentials

They are looked up in the standard order of AWS.

| Priority | Source | Environment |
|---------|--------|------|
| 1 | Environment variables (`AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`) | All |
| 2 | Web identity token (`AWS_WEB_IDENTITY_TOKEN_FILE`) | EKS (IRSA) |
| 3 | Shared credentials file (`~/.aws/credentials`) | Local development |
| 4 | SSO credentials (needs `async-aws/sso`, and `async-aws/sso-oidc` for SSO sessions) | Local development |
| 5 | ECS container credentials (`AWS_CONTAINER_CREDENTIALS_*`) | ECS |
| 6 | EC2 instance metadata (IMDS) | EC2 |

## Permissions of each operation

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
| `flush(prefix)`, one group | `Query` + `BatchWriteItem` | `dynamodb:Query`, `dynamodb:BatchWriteItem`, `dynamodb:DeleteItem` |
| `flush(prefix)`, whole cache | `Scan` (with a filter) + `BatchWriteItem` | `dynamodb:Scan`, `dynamodb:BatchWriteItem`, `dynamodb:DeleteItem` |
| `flush('')` | `Scan` + `BatchWriteItem` | `dynamodb:Scan`, `dynamodb:BatchWriteItem`, `dynamodb:DeleteItem` |
| `isAvailable()` | `DescribeTable` | `dynamodb:DescribeTable` |

- `dynamodb:DescribeTable` is required. Without it, the drop-in does not use DynamoDB.
- Without `dynamodb:Scan`, `wp_cache_flush()` fails with an `AdapterException`. WordPress calls `wp_cache_flush()` as well, for example when it updates the database.

### Limiting access to a site

`dynamodb:LeadingKeys` limits the partition keys. This example allows only site 1. `wp:0:*` covers the groups shared by all sites, such as `users`.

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

## Structure of the table

| Attribute | Type | Key | Description |
|------|-----|------|------|
| `p` | String (S) | Partition key (HASH) | Group prefix (e.g. `wp:1:posts`) |
| `k` | String (S) | Sort key (RANGE) | Cache key (e.g. `my_cache_key`) |
| `v` | String (S) or Binary (B) | — | Cache value (serialized). B when it is not valid UTF-8 |
| `t` | Number (N) | — | TTL Unix timestamp (the DynamoDB TTL attribute) |

A key has the form `{prefix}{site ID}:{group}:{key}`. The part up to the group is the partition key and the rest is the sort key, so deleting a group reads only that group.

| Full key | PK (`p`) | SK (`k`) |
|---------|----------|----------|
| `wp:1:posts:my_key` | `wp:1:posts` | `my_key` |
| `wp:2:options:my_setting` | `wp:2:options` | `my_setting` |
| `wp:0:users:user_1` | `wp:0:users` | `user_1` |
| `wp:1:posts:sub:key:value` | `wp:1:posts` | `sub:key:value` |

On a single site, the site ID is always `0`.

## What a flush reads

| Operation | Target | DynamoDB API | Cost |
|------|------|-------------|--------|
| `wp_cache_flush_group('posts')` | The posts group of one site | `Query(PK="wp:1:posts")` → `BatchWriteItem` | **Low** (one partition only) |
| `wp_cache_flush()` | All items under the prefix (`wp:`) | `Scan` (with a filter) → `BatchWriteItem` | **High** (reads the whole table) |
| `flush('')` of the adapter | All items | `Scan` → `BatchWriteItem` | **High** (the whole table) |

## Expiration

Expired values are left out when they are read. The TTL feature of DynamoDB removes them from the table later, so they stay in the table for a while. Values saved with `0` (no expiration) have no `t` attribute and stay until they are deleted.

## Reads and writes

| Operation | Consumed capacity |
|---|---|
| `get()` | A strongly consistent read (1 RCU for each 4 KB) |
| `getMultiple()` | One `get()` for each key |
| `set()` | A write (1 WCU for each 1 KB) |
| `setMultiple()`, `deleteMultiple()` | Sent in batches of 25. The capacity is the same as one by one |

## Classes

The namespace is `WPPack\Component\Cache\Bridge\DynamoDb\`.

| Class | Description |
|-------|------|
| `DynamoDbAdapter` | CRUD adapter for a DynamoDB table |
| `DynamoDbAdapterFactory` | Factory for `dynamodb://` DSNs |

## Running the tests

With Apple container, start DynamoDB Local with `bin/test-services up`.

```bash
# Start DynamoDB Local
docker compose up -d dynamodb

# Run the tests
vendor/bin/phpunit src/Component/Cache/Bridge/DynamoDb/tests/

# Stop DynamoDB Local
docker compose down dynamodb
```
