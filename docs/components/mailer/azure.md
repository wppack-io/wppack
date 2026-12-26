# Sending with Azure Communication Services

English | [日本語](../../ja/components/mailer/azure.md)

## Set it up

### 1. Set up Azure

1. Create a Communication Services resource.
2. Connect Email Communication Services to it.
3. Verify the sending domain. A domain managed by Azure works as well.

### 2. Install

```bash
composer require wppack/azure-mailer
```

### 3. Set the transport

If the endpoint is `https://my-resource.communication.azure.com/`, the resource name is `my-resource`. The access key is in the Azure portal.

```php
use WPPack\Component\Mailer\Mailer;

$key = rawurlencode(getenv('AZURE_ACCESS_KEY')); // it contains symbols, so convert it

$mailer = new Mailer("azure://my-resource:{$key}@default");
$mailer->boot();
```

Every `wp_mail()` after that is sent through Azure.

## Supported fields

| Field | Sent |
|---|---|
| To, Cc, Bcc, Reply-To, subject, HTML and text body | Yes |
| Attachments, images in the body | Yes |
| Name of From, custom headers, priority | — |

## DSN options

| Option | Default | Description |
|-----------|-----------|------|
| `api_version` | `2024-07-01-preview` | Azure REST API version |

`azure+api://` is the same as `azure://`.

## Classes

| Class | Description |
|-------|------|
| `Transport\AzureApiTransport` | Structured API transport (`azure://`, `azure+api://`) |
| `Transport\AzureTransportFactory` | DSN factory |
