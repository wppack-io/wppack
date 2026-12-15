# Parameter Store Secret Bridge

**パッケージ:** `wppack/parameter-store-secret`
**名前空間:** `WPPack\Component\Secret\Bridge\ParameterStore\`
**Category:** Identity & Security

[Secret](./README.md) コンポーネントの AWS Systems Manager Parameter Store 実装です。`SecureString` として保存します。

## インストール

```bash
composer require wppack/parameter-store-secret
```

## 使い方

```php
use AsyncAws\Ssm\SsmClient;
use WPPack\Component\Secret\Bridge\ParameterStore\ParameterStoreSecretStore;

$store = new ParameterStoreSecretStore(
    new SsmClient(['region' => 'ap-northeast-1']),
    prefix: '/my-site/',
    kmsKeyId: null, // null なら alias/aws/ssm
);

$store->get('api-key')?->reveal(); // /my-site/api-key
```

## 動作

- 値は 4 KB までで、空文字は保存できません。大きい値には [Secrets Manager](./secrets-manager-secret.md) を使います。
- `delete()` した値は復元できません。
- 権限不足などのエラーは `SecretStoreException` です。`null` にはなりません。

## IAM 権限

```json
{
  "Version": "2012-10-17",
  "Statement": [
    {
      "Effect": "Allow",
      "Action": ["ssm:GetParameter", "ssm:PutParameter", "ssm:DeleteParameter"],
      "Resource": "arn:aws:ssm:*:*:parameter/my-site/*"
    }
  ]
}
```

独自の KMS キーを使う場合は、`kms:Decrypt` と `kms:Encrypt` も必要です。

## 依存関係

- **wppack/secret**
- **async-aws/ssm** ^2.0
