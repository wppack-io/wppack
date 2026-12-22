# AzureMailer component

English | [日本語](../../ja/components/mailer/azure-mailer.md)

**Package:** `wppack/azure-mailer`
**Namespace:** `WPPack\Component\Mailer\Bridge\Azure\`
**Category:** Substrate (Async & Delivery)

The Azure Communication Services Email transport for the Mailer component. It sends email with the Azure REST API. No external SDK is needed; the API is called through `wppack/http-client`.

## Installation

```bash
composer require wppack/azure-mailer
```

## DSN configuration

```php
// wp-config.php

// Azure REST API (recommended)
define('MAILER_DSN', 'azure://ACS_RESOURCE_NAME:ACCESS_KEY@default');

// Azure structured API (explicit)
define('MAILER_DSN', 'azure+api://ACS_RESOURCE_NAME:ACCESS_KEY@default');

// With an API version
define('MAILER_DSN', 'azure://ACS_RESOURCE_NAME:ACCESS_KEY@default?api_version=2024-07-01-preview');
```

`ACS_RESOURCE_NAME` is the resource name in Azure Communication Services. If the endpoint URL is `https://my-resource.communication.azure.com/`, the resource name is `my-resource`.

`wppack/mailer` itself does not read `MAILER_DSN`. Pass it yourself, as in the [quick start](#quick-start).

### DSN list

| DSN | Transport | Method |
|-----|-------------|---------|
| `azure://` | AzureApiTransport | **Structured API**: default (alias of `azure+api://`) |
| `azure+api://` | AzureApiTransport | **Structured API**: sends From/To/Subject/Body as separate fields (attachments supported) |

### DSN format

```
azure://ACS_RESOURCE_NAME:ACCESS_KEY@default
azure+api://ACS_RESOURCE_NAME:ACCESS_KEY@default
```

- `user` = ACS resource name (for example `my-resource`). It is mapped to `{resourceName}.communication.azure.com` internally
- `password` = Access key (Base64-encoded). It can contain `+`, `/`, and `=`, so URL-encode it, for example with `rawurlencode()`. A `+` that is not encoded is treated as a space, and authentication fails

A DSN without a resource name or access key throws an `InvalidArgumentException`.

### DSN options

| Option | Default | Description |
|-----------|-----------|------|
| `api_version` | `2024-07-01-preview` | Azure REST API version |

## Authentication

Azure Communication Services uses HMAC-SHA256 authentication with an access key.

### Access key

Get it from the Communication Services resource in the Azure portal:

```php
define('MAILER_DSN', 'azure://my-resource:BASE64_ACCESS_KEY@default');
```

## Transport classes

### AzureApiTransport

Extends `AbstractApiTransport`. Builds a request from the PHPMailer data and sends it with the Azure Communication Services Email REST API. It supports To / Cc / Bcc / Reply-To, text and HTML bodies, attachments, and inline images. The From name, custom headers, and priority are not sent.

```php
final class AzureApiTransport extends AbstractApiTransport
{
    private const HOST = '%s.communication.azure.com';

    public function __construct(
        private readonly string $resourceName,
        private readonly string $accessKey,
        private readonly string $apiVersion = '2024-07-01-preview',
        private readonly ?HttpClient $httpClient = null,
        private readonly JsonEncoder $jsonEncoder = new JsonEncoder(),
    ) {}

    public function getName(): string { return 'azure+api'; }

    protected function doSendApi(PhpMailer $phpMailer): string
    {
        // Send to {resourceName}.communication.azure.com with the REST API
    }
}
```

### AzureTransportFactory

The factory that creates the Azure transport from a DSN.

```php
// Detected by fromDsn() if wppack/azure-mailer is installed
$transport = Transport::fromDsn('azure://ACS_RESOURCE_NAME:KEY@default');
```

## Setting up Azure Communication Services

### Prerequisites

1. Create an Azure Communication Services resource
2. Connect an email communication service
3. Verify the sender domain (a custom domain or an Azure managed domain)

### Required permissions

The access key of Communication Services (from the connection string) includes permission to send email.

## Quick start

```php
use WPPack\Component\Mailer\Mailer;
use WPPack\Component\Mailer\Transport\Transport;

// Load PHPMailer first (see "Loading PHPMailer" in the README)

// Initialize the Azure transport (detected automatically once wppack/azure-mailer is installed)
$transport = Transport::fromDsn(MAILER_DSN);
$mailer = new Mailer($transport);
$mailer->boot();

// wp_mail() is sent through Azure
wp_mail('user@example.com', 'Hello', 'World');
```

See also [Loading PHPMailer](README.md#loading-phpmailer).

## Class list

| Class | Description |
|-------|------|
| `Transport\AzureApiTransport` | Structured API transport (`azure://`, `azure+api://`) |
| `Transport\AzureTransportFactory` | DSN factory |

## Dependencies

### Required
- **wppack/mailer** -- Transport foundation (`TransportInterface`, `AbstractApiTransport`)
- **wppack/http-client** -- HTTP client
- **wppack/dsn** -- DSN parser
- **wppack/serializer** -- JSON encoding
