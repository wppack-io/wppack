# Amazon ElastiCache に接続する

[English](../../../../components/cache/redis/elasticache.md) | 日本語

Amazon ElastiCache（Valkey、Redis OSS）への接続の設定と、IAM 認証の手順です。

## 構成の選択

| | Serverless | ノードベース |
|---|---|---|
| 容量の管理 | 不要（自動で調整） | ノードの種類と台数を指定 |
| Cluster モード | 常に有効 | 選択できる |
| TLS | 常に有効 | 選択できる |
| 適した環境 | トラフィックを予測できないサイト、小規模な環境 | トラフィックが安定したサイト |

## 接続先の設定

### Serverless

Cluster モードと TLS が必須のため、`redis_cluster=1` と `valkeys:`（または `rediss:`）を指定します。

```php
define('CACHE_DSN', 'valkeys:?host[my-cache-xxxxx.serverless.apne1.cache.amazonaws.com:6379]&redis_cluster=1');
```

### ノードベース（Cluster モード無効）

プライマリエンドポイントを指定します。

```php
define('CACHE_DSN', 'rediss://master.my-cluster.xxxxx.apne1.cache.amazonaws.com:6379');

// 認証トークン（AUTH）を使用する場合
define('CACHE_DSN', 'rediss://my-auth-token@master.my-cluster.xxxxx.apne1.cache.amazonaws.com:6379');
```

### ノードベース（Cluster モード有効）

設定エンドポイントを指定します。認証トークンは `auth` に指定します。

```php
define('CACHE_DSN', 'rediss:?host[my-cluster.xxxxx.clustercfg.apne1.cache.amazonaws.com:6379]&redis_cluster=1&auth=my-auth-token');
```

TLS を無効にしたキャッシュでは、`rediss` の代わりに `redis` を指定します。

## IAM で認証する

パスワードの代わりに、IAM ロールの権限で接続します。接続のたびに有効期限 15 分のトークンを生成するため、パスワードの管理は不要です。

### 1. 条件を確認する

- Valkey 7.2 以上、または Redis OSS 7.0 以上
- TLS が有効
- ElastiCache に、認証方式が IAM のユーザーがあり、キャッシュのユーザーグループに含まれている
- そのユーザーの**ユーザー ID とユーザー名が同じ**

### 2. インストールする

```bash
composer require wppack/elasticache-auth
```

### 3. IAM ポリシーを設定する

WordPress を実行するロールに、キャッシュとユーザーの両方への `elasticache:Connect` を許可します。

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

Serverless では、`replicationgroup:my-cluster` を `serverlesscache:my-cache` に変更します。

### 4. 接続を設定する

```php
define('CACHE_DSN', 'valkeys:?host[my-cache-xxxxx.serverless.apne1.cache.amazonaws.com:6379]&redis_cluster=1');
define('CACHE_OPTIONS', [
    'iam_auth' => true,
    'iam_user_id' => 'my-iam-user',
]);
```

| オプション | 説明 |
|---|---|
| `iam_auth` | IAM 認証を有効にする |
| `iam_user_id` | ElastiCache のユーザー ID（必須） |
| `iam_region` | リージョン。省略した場合は、エンドポイントから取得する |
| `iam_access_key`、`iam_secret_key` | アクセスキー。省略した場合は、ロールなど AWS の標準の順序で取得する |

DSN のクエリパラメータ（`iam_auth=1&iam_user_id=...`）でも指定できます。

### 独自のホスト名を使用する場合

トークンの生成にはキャッシュの名前が必要です。通常は `cache.amazonaws.com` のエンドポイントから取得します。CNAME などの別のホスト名で接続する場合は、名前を直接指定します。

```php
use WPPack\Component\Cache\Bridge\ElastiCacheAuth\ElastiCacheIamTokenGenerator;

$generator = new ElastiCacheIamTokenGenerator(region: 'ap-northeast-1', userId: 'my-iam-user');

define('CACHE_OPTIONS', [
    // Serverless では createProvider('my-cache', serverless: true)
    'credential_provider' => $generator->createProvider('my-cluster'),
]);
```

### 接続を維持する場合

`persistent` を指定した場合も、リクエストごとに新しいトークンを生成します。ElastiCache は、IAM 認証の接続を 12 時間で切断します。

## トラブルシューティング

ドロップインは接続の失敗を表示しません。次のコードを `wp eval-file` などで実行すると、原因を確認できます。

```php
use WPPack\Component\Cache\Adapter\Adapter;

Adapter::fromDsn(CACHE_DSN, CACHE_OPTIONS)->get('test');
```

| メッセージ | 確認する項目 |
|---|---|
| `Connection refused`、`SSL handshake failed` | スキームが `rediss` または `valkeys` であること。セキュリティグループが接続を許可していること |
| `WRONGPASS` | `iam_user_id` がユーザー ID、ユーザー名と一致すること。IAM ポリシーに両方の ARN があること |
| `Unable to resolve AWS credentials` | インスタンスプロファイル、タスクロールなどが設定されていること |
| `requires the wppack/elasticache-auth package` | パッケージがインストールされていること |
