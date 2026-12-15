# WPPack Secret

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=secret)](https://codecov.io/github/wppack-io/wppack)

Keeps API keys, passwords and tokens encrypted in the database, and out of logs, dumps and settings screens.

## Installation

```bash
composer require wppack/secret
```

## The key

Generate a key and set it outside the database, as a constant or an environment variable:

```bash
openssl rand -base64 32
```

```php
define('WPPACK_SECRET_KEY', '...');
```

Back it up apart from the database: without it, the secrets cannot be recovered.

## Usage

### Store secrets

```php
use WPPack\Component\Secret\Encryption\SecretEncrypter;
use WPPack\Component\Secret\SecretValue;
use WPPack\Component\Secret\Store\OptionSecretStore;

$encrypter = SecretEncrypter::fromEnvironment() ?? throw new \RuntimeException('WPPACK_SECRET_KEY is not set.');
$store = new OptionSecretStore($encrypter);

$store->set('my-plugin/api-key', new SecretValue($apiKey));
$store->get('my-plugin/api-key')?->reveal();
$store->delete('my-plugin/api-key');
```

`SecretStoreInterface` is also implemented for AWS:

| Package | Store |
|---------|-------|
| `wppack/secrets-manager-secret` | AWS Secrets Manager |
| `wppack/parameter-store-secret` | AWS Systems Manager Parameter Store |

### Secrets among the settings of a plugin

```php
use WPPack\Component\Secret\SecretSettings;

$secrets = SecretSettings::fromEnvironment('my_plugin');
$stored = get_option('my_plugin', []);

// To the browser: "********" in place of the secrets
$response = SecretSettings::mask($stored, ['api_key']);

// From the browser: a mask keeps the stored secret
$settings = SecretSettings::keep($submitted, $stored, ['api_key']);
$settings['api_key'] = $secrets->encrypt($settings['api_key'] ?? '', 'api_key');
update_option('my_plugin', $settings);

// To use it
$apiKey = $secrets->read($settings['api_key'], 'api_key');
```

Without a key, values are stored as they are.

## Documentation

See [docs/components/secret/](../../../docs/components/secret/) for full documentation.

## License

MIT
