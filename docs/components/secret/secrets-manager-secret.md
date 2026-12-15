# Secrets Manager Secret Bridge

**パッケージ:** `wppack/secrets-manager-secret`
**名前空間:** `WPPack\Component\Secret\Bridge\SecretsManager\`
**Category:** Identity & Security

[Secret](./README.md) コンポーネントの AWS Secrets Manager 実装です。

## インストール

```bash
composer require wppack/secrets-manager-secret
```

## 使い方

```php
use AsyncAws\SecretsManager\SecretsManagerClient;
use WPPack\Component\Secret\Bridge\SecretsManager\SecretsManagerSecretStore;

$store = new SecretsManagerSecretStore(
    new SecretsManagerClient(['region' => 'ap-northeast-1']),
    prefix: 'my-site/',
    kmsKeyId: null, // null なら aws/secretsmanager
);

$store->get('api-key')?->reveal(); // my-site/api-key
```

## 動作

- `get()` は `SecretString` を返します。バイナリの秘密情報なら `SecretBinary` を返します。
- `set()` は、あれば新しいバージョンを追加し、なければ作成します。`kmsKeyId` は作成時にだけ使います。
- `delete()` は復旧期間（30 日）付きの削除です。期間中、`get()` は `null` を返し、同じ名前への `set()` は例外になります。復元は AWS 側で行います。
- 権限不足などのエラーは `SecretStoreException` です。`null` にはなりません。

## IAM 権限

```json
{
  "Version": "2012-10-17",
  "Statement": [
    {
      "Effect": "Allow",
      "Action": [
        "secretsmanager:GetSecretValue",
        "secretsmanager:PutSecretValue",
        "secretsmanager:CreateSecret",
        "secretsmanager:DeleteSecret"
      ],
      "Resource": "arn:aws:secretsmanager:*:*:secret:my-site/*"
    }
  ]
}
```

読むだけなら `GetSecretValue` で足ります。独自の KMS キーを使う場合は、`kms:Decrypt` と `kms:GenerateDataKey` も必要です。

## 依存関係

- **wppack/secret**
- **async-aws/secrets-manager** ^2.0
