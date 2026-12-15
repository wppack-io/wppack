# WPPack Parameter Store Secret

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=parameter_store_secret)](https://codecov.io/github/wppack-io/wppack)

AWS Systems Manager Parameter Store for the WPPack Secret component. Secrets are saved as `SecureString` parameters.

## Installation

```bash
composer require wppack/parameter-store-secret
```

## Usage

```php
use AsyncAws\Ssm\SsmClient;
use WPPack\Component\Secret\Bridge\ParameterStore\ParameterStoreSecretStore;

$store = new ParameterStoreSecretStore(new SsmClient(['region' => 'ap-northeast-1']), '/my-site/');
$store->get('api-key')?->reveal();
```

A value can have up to 4 KB, and cannot be empty.

## Documentation

See [docs/components/secret/parameter-store-secret.md](../../../../../docs/components/secret/parameter-store-secret.md) for IAM permissions and details.

## License

MIT
