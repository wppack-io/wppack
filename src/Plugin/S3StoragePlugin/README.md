# wppack/s3-storage-plugin

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=s3_storage_plugin)](https://codecov.io/github/wppack-io/wppack)

WordPress plugin for S3-based media storage. A thin S3-specific layer that provides browser-direct S3 uploads via signed POST forms, synchronous attachment registration, and attachment registration from S3 events.

## Architecture

S3StoragePlugin is a thin layer on top of provider-agnostic components:

- **Stream wrapper** (`s3://` protocol) is provided by `wppack/storage` (`StorageStreamWrapper`)
- **WordPress upload integration** (upload_dir, attachment URLs, image editor) is provided by `wppack/media` (Subscriber classes)
- **S3 adapter** is provided by `wppack/s3-storage` (`S3StorageAdapter`)
- **S3StoragePlugin** provides only S3-specific features: plugin bootstrap, browser-direct upload JS, pre-signed URLs, synchronous attachment registration, S3 event handling, and S3 configuration

## Installation

```bash
composer require wppack/s3-storage-plugin
```

## Requirements

- PHP 8.2+
- WordPress 7.2 or higher
- AWS account with S3 (and SQS to process S3 events)

## Features

### Browser-Direct S3 Upload

`s3-upload.js` automatically intercepts WordPress's media uploader (`wp.Uploader`) and replaces the default upload flow with S3 direct uploads:

1. Fetches a signed POST form from the REST API; S3 checks its policy (exact key, Content-Type, size) on upload
2. Uploads the file directly to S3 via XMLHttpRequest (with progress tracking)
3. Registers the attachment synchronously via REST API (retrying while a malware scan is pending)
4. Updates the media modal with the new attachment

No custom JavaScript is required — the script is automatically enqueued on admin pages where the media uploader is active.

### Pre-signed URL Upload (Custom Implementation)

For custom upload flows, use the REST API directly:

```javascript
// 1. Get pre-signed URL
const response = await fetch('/wp-json/wppack/v1/s3/presigned-url', {
    method: 'POST',
    headers: {
        'Content-Type': 'application/json',
        'X-WP-Nonce': wpApiSettings.nonce,
    },
    body: JSON.stringify({
        filename: file.name,
        content_type: file.type,
        content_length: file.size,
    }),
});

const { url, key, fields } = await response.json();

// 2. Upload directly to S3: every field, then the file as "file"
const form = new FormData();
Object.entries(fields).forEach(([name, value]) => form.append(name, value));
form.append('file', file);
await fetch(url, { method: 'POST', body: form });

// 3. Register attachment synchronously
const regResponse = await fetch('/wp-json/wppack/v1/s3/register-attachment', {
    method: 'POST',
    headers: {
        'Content-Type': 'application/json',
        'X-WP-Nonce': wpApiSettings.nonce,
    },
    body: JSON.stringify({ key }),
});

const attachment = await regResponse.json();
```

### Malware Scan (Amazon GuardDuty Malware Protection for S3)

Off by default. When enabled (Settings → Storage, or `WPPACK_STORAGE_MALWARE_SCAN=true`), a direct upload is registered as an attachment only once GuardDuty has tagged it `GuardDutyMalwareScanStatus=NO_THREATS_FOUND`. While the scan is pending the registration endpoint answers `202`; infected files are quarantined or deleted. See the [full documentation](../../../docs/plugins/s3-storage-plugin.md) for the bucket policy and EventBridge setup.

### S3 Event Handling

The plugin does not read from SQS itself. A consumer you provide (Lambda, etc.) turns S3 Event Notifications into messages and dispatches them; see [Registration via S3 events](../../../docs/plugins/s3-storage-plugin.md#registration-via-s3-events) for an example:

1. `S3EventNormalizer::normalize()` parses the notification into messages for the `MessageBus`
2. `S3ObjectCreatedHandler` delegates to `AttachmentRegistrar`
3. `AttachmentRegistrar` detects duplicates (idempotent) and skips resized images
4. `GenerateThumbnailsHandler` generates thumbnails
5. `S3ObjectRemovedHandler` deletes the attachment of a removed object

If a browser-direct upload has already registered the attachment, the S3 event is idempotently skipped via `_wp_attached_file` meta lookup.

### Multisite Support

Multisite environments are automatically detected. `AttachmentRegistrar` parses `sites/{blog_id}/` after the uploads path from S3 keys and uses `switch_to_blog()` to register attachments in the correct blog context.

## Configuration

### Settings UI

Configure via Settings → Storage in WordPress admin. Storages have a CDN URL each, and one is the primary. The page also lists Azure, GCS and Local storages, but uploads work only with an S3 storage as the primary.

### Environment Variable / Constant

Set `STORAGE_DSN` as an environment variable or PHP constant:

```bash
# DSN format: s3://accessKey:secretKey@bucket?region=region
STORAGE_DSN=s3://AKIAIOSFODNN7EXAMPLE:secretKey@my-bucket?region=ap-northeast-1

# Uploads path prefix (optional, defaults to wp-content/uploads; read only together with STORAGE_DSN)
WPPACK_STORAGE_UPLOADS_PATH=wp-content/uploads
```

When using IAM roles, credentials can be omitted:

```bash
STORAGE_DSN=s3://my-bucket?region=ap-northeast-1
```

Constants and environment variables take precedence over the saved settings. There is no CDN URL option for `STORAGE_DSN`.

### S3 CORS Configuration

Browser-direct uploads require CORS configuration on the S3 bucket:

```json
[
    {
        "AllowedOrigins": ["https://example.com"],
        "AllowedMethods": ["POST"],
        "AllowedHeaders": ["Content-Type"],
        "MaxAgeSeconds": 3600
    }
]
```

```bash
aws s3api put-bucket-cors --bucket my-wordpress-media --cors-configuration file://cors.json
```

## Documentation

See [full documentation](../../../docs/plugins/s3-storage-plugin.md) for details.

## License

MIT
