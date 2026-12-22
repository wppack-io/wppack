# Azure Mailer

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=azure_mailer)](https://codecov.io/github/wppack-io/wppack)

Azure Communication Services Email transport implementation for WPPack Mailer.

## Installation

```bash
composer require wppack/azure-mailer
```

## DSN Configuration

```php
// wp-config.php
define('MAILER_DSN', 'azure://my-resource:ACCESS_KEY@default');
```

The user is the resource name (`my-resource` for `my-resource.communication.azure.com`). URL-encode the access key.

Pass the DSN to the mailer: `new Mailer(MAILER_DSN)`.

| DSN | Transport | Method |
|-----|-----------|--------|
| `azure://` | AzureApiTransport | REST API delivery |
| `azure+api://` | AzureApiTransport | Same as `azure://` |

No external SDK required. Azure REST API calls are made via `wppack/http-client`.

## Dependencies

- `wppack/mailer` ^1.0
- `wppack/http-client` ^1.0

## Documentation

For details, see [docs/components/mailer/azure-mailer.md](../../../../../docs/components/mailer/azure-mailer.md).

## Resources

- [Issues](https://github.com/wppack-io/wppack/issues)
- [Pull Requests](https://github.com/wppack-io/wppack/pulls)

Developed in the main repository [wppack-io/wppack](https://github.com/wppack-io/wppack).
