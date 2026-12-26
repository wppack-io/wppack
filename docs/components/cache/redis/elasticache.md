# Connecting to Amazon ElastiCache

English | [日本語](../../../ja/components/cache/redis/elasticache.md)

How to connect to Amazon ElastiCache (Valkey, Redis OSS), and how to authenticate with IAM.

## Choosing a deployment

| | Serverless | Node-based |
|---|---|---|
| Managing capacity | Not needed (adjusted automatically) | You choose the type and number of nodes |
| Cluster mode | Always on | Your choice |
| TLS | Always on | Your choice |
| Suited to | Unpredictable traffic, small environments | Steady traffic |

## Setting the connection

### Serverless

Cluster mode and TLS are required, so set `redis_cluster=1` and `valkeys:` (or `rediss:`).

```php
define('CACHE_DSN', 'valkeys:?host[my-cache-xxxxx.serverless.apne1.cache.amazonaws.com:6379]&redis_cluster=1');
```

### Node-based, cluster mode disabled

Use the primary endpoint.

```php
define('CACHE_DSN', 'rediss://master.my-cluster.xxxxx.apne1.cache.amazonaws.com:6379');

// With an authentication token (AUTH)
define('CACHE_DSN', 'rediss://my-auth-token@master.my-cluster.xxxxx.apne1.cache.amazonaws.com:6379');
```

### Node-based, cluster mode enabled

Use the configuration endpoint. An authentication token goes into `auth`.

```php
define('CACHE_DSN', 'rediss:?host[my-cluster.xxxxx.clustercfg.apne1.cache.amazonaws.com:6379]&redis_cluster=1&auth=my-auth-token');
```

For a cache without TLS, use `redis` instead of `rediss`.

## Authenticating with IAM

Connects with the permissions of an IAM role instead of a password. Each connection generates a token that is valid for 15 minutes, so there is no password to manage.

### 1. Check the requirements

- Valkey 7.2 or later, or Redis OSS 7.0 or later
- TLS enabled
- ElastiCache has a user with IAM authentication, and the user is in the user group of the cache
- The **user ID and the user name of that user are the same**

### 2. Install

```bash
composer require wppack/elasticache-auth
```

### 3. Set the IAM policy

Allow `elasticache:Connect` on both the cache and the user for the role that runs WordPress.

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

For Serverless, change `replicationgroup:my-cluster` to `serverlesscache:my-cache`.

### 4. Set the connection

```php
define('CACHE_DSN', 'valkeys:?host[my-cache-xxxxx.serverless.apne1.cache.amazonaws.com:6379]&redis_cluster=1');
define('CACHE_OPTIONS', [
    'iam_auth' => true,
    'iam_user_id' => 'my-iam-user',
]);
```

| Option | Description |
|---|---|
| `iam_auth` | Turns IAM authentication on |
| `iam_user_id` | The user ID in ElastiCache (required) |
| `iam_region` | The region. Taken from the endpoint when omitted |
| `iam_access_key`, `iam_secret_key` | Access key. When omitted, the credentials come from the role and the other standard sources of AWS |

They can also be query parameters of the DSN (`iam_auth=1&iam_user_id=...`).

### With a host name of your own

A token is generated for the name of the cache, which is normally taken from the `cache.amazonaws.com` endpoint. To connect with another host name, such as a CNAME, set the name yourself.

```php
use WPPack\Component\Cache\Bridge\ElastiCacheAuth\ElastiCacheIamTokenGenerator;

$generator = new ElastiCacheIamTokenGenerator(region: 'ap-northeast-1', userId: 'my-iam-user');

define('CACHE_OPTIONS', [
    // For Serverless: createProvider('my-cache', serverless: true)
    'credential_provider' => $generator->createProvider('my-cluster'),
]);
```

### With persistent connections

With `persistent`, a new token is still generated for each request. ElastiCache closes connections with IAM authentication after 12 hours.

## Troubleshooting

The drop-in does not show a failed connection. Run this code, with `wp eval-file` for example, to see the cause.

```php
use WPPack\Component\Cache\Adapter\Adapter;

Adapter::fromDsn(CACHE_DSN, CACHE_OPTIONS)->get('test');
```

| Message | What to check |
|---|---|
| `Connection refused`, `SSL handshake failed` | The scheme is `rediss` or `valkeys`. The security group allows the connection |
| `WRONGPASS` | `iam_user_id` equals the user ID and the user name. The IAM policy has both ARNs |
| `Unable to resolve AWS credentials` | An instance profile, a task role or the like is set |
| `requires the wppack/elasticache-auth package` | The package is installed |
