# ElastiCache IAM authentication

English | [日本語](../../ja/components/cache/elasticache-auth.md)

**Package:** `wppack/elasticache-auth`
**Namespace:** `WPPack\Component\Cache\Bridge\ElastiCacheAuth\`

A bridge package that supports IAM authentication for AWS ElastiCache (Redis / Valkey). It uses SigV4-signed tokens as the AUTH password, so there is no static password to manage.

## Overview

With ElastiCache IAM authentication, you connect to Redis / Valkey with AWS IAM credentials (access keys, instance profiles, task roles, etc.).

**How it works:**

1. `ElastiCacheIamTokenGenerator` generates an AWS SigV4 presigned URL
2. The presigned URL (without the `http://` prefix) is sent as the AUTH password, together with the user ID
3. The token is valid for **15 minutes**
4. A new token is generated each time an adapter connects

**Benefits:**

- No static password to manage
- Fine-grained access control with IAM policies
- Automatic credential rotation

## Requirements

- **ElastiCache Redis 7.0+** or **Valkey 7.2+**
- **TLS** (the `rediss://` or `valkeys://` scheme)
- An **IAM user or role** with permission to connect to ElastiCache
- **IAM authentication enabled** on the ElastiCache cache

## Installation

```bash
composer require wppack/elasticache-auth
```

> [!NOTE]
> `async-aws/core` is installed automatically as a dependency. If you already use `async-aws/ses` (a dependency of `wppack/amazon-mailer`), this adds no further dependencies.

## Configuration

### Option 1: The `iam_auth` shortcut (recommended)

The simplest configuration. `RedisAdapterFactory` sets up `ElastiCacheIamTokenGenerator` automatically.

```php
// wp-config.php
define('CACHE_DSN', 'rediss://my-cluster.xxxxx.apne1.cache.amazonaws.com:6379');
define('WPPACK_CACHE_OPTIONS', [
    'iam_auth' => true,
    'iam_region' => 'ap-northeast-1',
    'iam_user_id' => 'my-iam-user',
]);
```

With cluster mode and serverless caches, give the endpoint with `host[...]`:

```php
// wp-config.php
define('CACHE_DSN', 'rediss:?host[my-cache-xxxxx.serverless.apne1.cache.amazonaws.com:6379]&redis_cluster=1');
```

### Option 2: DSN query parameters

```php
// wp-config.php
define('CACHE_DSN', 'rediss://my-cluster.xxxxx.apne1.cache.amazonaws.com:6379?iam_auth=1&iam_region=ap-northeast-1&iam_user_id=my-iam-user');
```

### Option 3: Manual `credential_provider`

Use this when you need custom credential resolution.

```php
// wp-config.php
use WPPack\Component\Cache\Bridge\ElastiCacheAuth\ElastiCacheIamTokenGenerator;

$generator = new ElastiCacheIamTokenGenerator(
    region: 'ap-northeast-1',
    userId: 'my-iam-user',
);

define('CACHE_DSN', 'rediss://my-cluster.xxxxx.apne1.cache.amazonaws.com:6379');
define('WPPACK_CACHE_OPTIONS', [
    // The ID of the replication group. For a serverless cache:
    // createProvider('my-cache', serverless: true)
    'credential_provider' => $generator->createProvider('my-cluster'),
]);
```

### Parameters

| Parameter | Type | Description |
|-----------|-----|------|
| `iam_auth` | bool | Enables IAM authentication |
| `iam_region` | string | AWS region (e.g. `ap-northeast-1`). Read from the endpoint if omitted |
| `iam_user_id` | string | ElastiCache IAM user ID (required). In ElastiCache, the user name must be the same |
| `iam_access_key` / `iam_secret_key` | string | AWS access key. Used only when both are set. If omitted, the credentials are looked up in the standard order |

The token is signed for the name of the cache, not for its endpoint. Options 1 and 2 read the name, and whether the cache is serverless, from the endpoint that AWS shows (`...cache.amazonaws.com`). Other host names, such as a CNAME, therefore do not work. To use another host name, give the name with option 3.

## AWS IAM policy

The following permission is required to connect to ElastiCache with IAM authentication.

```json
{
    "Version": "2012-10-17",
    "Statement": [
        {
            "Effect": "Allow",
            "Action": "elasticache:Connect",
            "Resource": [
                "arn:aws:elasticache:ap-northeast-1:123456789012:replicationgroup:my-cluster",
                "arn:aws:elasticache:ap-northeast-1:123456789012:user:my-iam-user"
            ]
        }
    ]
}
```

> [!IMPORTANT]
> `Resource` needs both the **replication group ARN** and the **user ARN**.

### Serverless

```json
{
    "Version": "2012-10-17",
    "Statement": [
        {
            "Effect": "Allow",
            "Action": "elasticache:Connect",
            "Resource": [
                "arn:aws:elasticache:ap-northeast-1:123456789012:serverlesscache:my-cache",
                "arn:aws:elasticache:ap-northeast-1:123456789012:user:my-iam-user"
            ]
        }
    ]
}
```

## Credential resolution

`ElastiCacheIamTokenGenerator` uses the default credential chain of `async-aws/core`.

| Priority | Source | Environment |
|---------|--------|------|
| 1 | Environment variables | All |
| 2 | Web identity token | EKS (IRSA) |
| 3 | Shared credentials file | Local development |
| 4 | SSO credentials (needs `async-aws/sso`, and `async-aws/sso-oidc` for SSO sessions) | Local development |
| 5 | ECS container credentials | ECS |
| 6 | EC2 instance metadata | EC2 |

### EC2 instance profile

On EC2, attach an IAM role with the ElastiCache Connect permission to the instance profile. Nothing else is needed.

### ECS task role

On ECS, give the ElastiCache Connect permission to the task role (`taskRoleArn` of the task definition).

### EKS IRSA (IAM Roles for Service Accounts)

On EKS, annotate the service account with the IAM role.

```yaml
apiVersion: v1
kind: ServiceAccount
metadata:
  name: my-app
  annotations:
    eks.amazonaws.com/role-arn: arn:aws:iam::123456789012:role/my-app-role
```

## Token lifecycle

### PHP-FPM

An adapter generates a new token when it first connects to the cache in a request. The token is valid for 15 minutes, which is enough for the processing time of a normal PHP request.

### Notes on persistent connections

With persistent connections (`persistent=1`), an adapter also generates a new token for each request. In Standalone mode it sends `AUTH` again on a reused connection, so the expiration of the token is not a problem. ElastiCache disconnects IAM-authenticated connections after 12 hours at most.

- The drop-in closes its connection at the end of the request. With ext-redis this also closes persistent connections
- We recommend setting `tcp_keepalive` to check that the connection is alive (Standalone only)

```php
define('WPPACK_CACHE_OPTIONS', [
    'iam_auth' => true,
    'iam_region' => 'ap-northeast-1',
    'iam_user_id' => 'my-iam-user',
    'persistent' => 1,
    'tcp_keepalive' => 60,
]);
```

## Troubleshooting

When the connection or authentication fails, the drop-in reports no error and works with in-request memory only. To see the errors below, call `get()` directly on an adapter created with `Adapter::fromDsn()`. `isAvailable()` throws no exception and returns `false`.

### TLS connection error

```
Error: Connection refused / SSL handshake failed
```

IAM authentication requires TLS. Check that the DSN scheme is `rediss://` or `valkeys://`.

### Authentication failure (AUTH failed)

```
Error: WRONGPASS invalid username-password pair
```

Check that:

1. **iam_user_id** matches the ID of the IAM user created in ElastiCache
2. **iam_region** matches the region of the ElastiCache cluster
3. The IAM policy has the `elasticache:Connect` permission
4. IAM authentication is enabled on the ElastiCache cache

### Credential resolution error

```
RuntimeException: Unable to resolve AWS credentials for ElastiCache IAM authentication.
```

Through an adapter, this is an `AdapterException` with the same message.

Check that AWS credentials are available:

- EC2: an instance profile is set
- ECS: a task role is set
- EKS: the service account has the IRSA annotation
- Local: environment variables or `~/.aws/credentials` are set

### Package not installed

```
AdapterException: IAM authentication requires the wppack/elasticache-auth package.
```

Install the `wppack/elasticache-auth` package:

```bash
composer require wppack/elasticache-auth
```

## Dependencies

### Required
- **async-aws/core** ^1.28 — SigV4 signing, credential resolution

### Related
- **wppack/redis-cache** — Redis / Valkey adapters (support `credential_provider`)
- **wppack/cache** — Cache foundation
