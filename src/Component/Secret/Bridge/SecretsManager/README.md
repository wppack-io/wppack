# WPPack Secrets Manager Secret

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=secrets_manager_secret)](https://codecov.io/github/wppack-io/wppack)

AWS Secrets Manager store for the WPPack Secret component.

## Installation

```bash
composer require wppack/secrets-manager-secret
```

## Usage

```php
use AsyncAws\SecretsManager\SecretsManagerClient;
use WPPack\Component\Secret\Bridge\SecretsManager\SecretsManagerSecretStore;

$store = new SecretsManagerSecretStore(new SecretsManagerClient(['region' => 'ap-northeast-1']), 'my-site/');
$store->get('api-key')?->reveal();
```

A deleted secret can be restored in AWS for 30 days, and its name cannot be used again until then.

## Documentation

See [docs/components/secret/secrets-manager-secret.md](../../../../../docs/components/secret/secrets-manager-secret.md) for IAM permissions and details.

## License

MIT
