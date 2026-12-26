# S3StoragePlugin

English | [日本語](../ja/plugins/s3-storage-plugin.md)

Keeps the media of WordPress in Amazon S3. Uploads from the admin go straight from the browser to S3, without passing through the server. The plugin can also register only files that passed a malware scan in the media library.

```mermaid
flowchart LR
    browser["Browser"] -->|"1. Gets a signed form"| wp["WordPress"]
    browser -->|"2. Sends the file"| s3[("Amazon S3")]
    browser -->|"3. Registers it as an attachment"| wp
    wp -->|"Saves thumbnails"| s3
    s3 --> cdn["Served from S3 or a CDN URL"]
```

| Goal | Page |
|---|---|
| Keep media in S3 | [Setting up](#setting-up) |
| Look up a setting | [Settings](#settings) |
| Move existing media to S3 | [Migrating existing media](#migrating-existing-media) |
| Register files placed directly in S3 as media | [Registration via S3 events](#registration-via-s3-events) |
| Scan uploaded files | [Malware scan](#malware-scan) |
| Upload from PHP or JavaScript | [Using it from code](#using-it-from-code) |
| Look up the REST API and how it works | [Reference](s3-storage-plugin/reference.md) |

## Setting up

PHP 8.2 or later and WordPress 7.2 or later are required.

```bash
composer require wppack/s3-storage-plugin
```

### 1. Configure CORS for the bucket

Set CORS on the bucket so that browsers can send files straight to S3. Set the origin of the WordPress site in `AllowedOrigins`. For security, `"*"` is not recommended.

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

With the AWS CLI:

```bash
aws s3api put-bucket-cors --bucket my-bucket --cors-configuration file://cors.json
```

### 2. Configure the storage

Activate the plugin, choose **Add Storage** at **Settings > Storage**, and enter the bucket name and region. With an IAM role, no access key is needed.

You can also use a constant or environment variable, which takes precedence over the settings page.

```php
// wp-config.php
define('STORAGE_DSN', 's3://my-bucket?region=ap-northeast-1');
```

### Migrating existing media

Configuring the plugin does not move the existing files on the server to S3. Copy them before you configure it, for example with the AWS CLI. The key in S3 is the uploads path followed by the path relative to the `uploads` directory.

```bash
aws s3 sync wp-content/uploads s3://my-bucket/wp-content/uploads
```

This plugin does not register the [migration command](../components/media/storage-migration.md) of the Media component.

## Settings

| Field in the admin | Constant or environment variable | Default | Meaning |
|---|---|---|---|
| Storages | `STORAGE_DSN` | (required) | Bucket to use. As a constant or environment variable, a [DSN](#dsn) |
| Uploads Path | `STORAGE_UPLOADS_PATH` | `wp-content/uploads` | Path in the bucket. The constant or environment variable applies only if `STORAGE_DSN` is set |
| Require Malware Scan | `STORAGE_MALWARE_SCAN` | `false` | [Register only files that passed the scan](#malware-scan) |
| Infected Files | `STORAGE_MALWARE_SCAN_INFECTED_ACTION` | `quarantine` | What to do with files in which a threat was found: `quarantine` (Move to quarantine) or `delete` (Delete) |
| Quarantine Prefix | `STORAGE_MALWARE_SCAN_QUARANTINE_PREFIX` | `quarantine/` | Key prefix of the quarantine, from the root of the bucket and outside the uploads path |

A field that is set as a constant or environment variable cannot be changed in the admin.

Register one or more storages under **Storages**, and choose the one for uploads with **Make primary**. Each storage has these fields.

| Field | Required | Meaning |
|---|---|---|
| Bucket | Yes | Bucket name |
| Region | Yes | Region |
| Access Key ID, Secret Access Key | — | Access key. Not needed with an IAM role |
| Endpoint | — | Endpoint of an S3-compatible storage such as MinIO or Cloudflare R2 |
| CDN URL | — | URL of the CDN for the public URLs. The uploads path follows this URL |

With `STORAGE_DSN`, no CDN URL can be set. The public URLs are those of S3.

### DSN

```
s3://accessKey:secretKey@bucket?region=ap-northeast-1
```

| Part | Meaning |
|---|---|
| `accessKey:secretKey` | Access key. If left out, an IAM role or similar is used. URL-encode characters such as `/` and `+` |
| `bucket` | Bucket name |
| `region` | Region (default: `us-east-1`) |
| `endpoint` | URL of the endpoint of an S3-compatible storage |

### Multisite

The media of all sites are kept in the same bucket, so there is one set of settings for the whole network. The settings page is in the network admin, and changing the settings requires `manage_network_options` in addition to `manage_options`.

As in WordPress, the files of a subsite are kept in `sites/{ID}/`.

## Uploading

Uploads from the media library and the media modal go straight from the browser to S3. A file can be up to 100 MB. The file types that can be uploaded are those WordPress allows.

Uploads from the "Add New Media File" screen and the block editor pass through the server to S3.

The [storage integration of the Media component](../components/media/storage.md) reads and writes the objects in S3 and converts the URLs. [Private attachments](../components/media/storage.md#private-attachments) use signed URLs, and the ACL of their objects is set to `private`.

## Registration via S3 events

Files placed directly in S3, for example with the AWS CLI, can be registered in the media library. Send the event notifications of S3 to SQS, and pass them to WordPress from a consumer such as Lambda.

```mermaid
flowchart LR
    s3[("S3")] -->|"event notification"| sqs["SQS"]
    sqs --> consumer["Consumer<br/>(Lambda or similar)"]
    consumer --> handler["S3StoragePlugin"]
    handler --> attachment["Attachment<br/>Thumbnails"]
```

The plugin does not include anything that receives events from SQS. In the consumer, load WordPress, convert the event to messages with `S3EventNormalizer`, and dispatch them. `SqsEventHandler` of `wppack/sqs-messenger` handles only messages sent by `SqsTransport`, so it cannot process event notifications of S3.

```php
use WPPack\Component\Kernel\Kernel;
use WPPack\Component\Messenger\MessageBusInterface;
use WPPack\Plugin\S3StoragePlugin\Message\S3EventNormalizer;

// Run this after WordPress is loaded (after init). $sqsEvent is the SQS event Lambda received
$container = Kernel::getInstance()->getContainer();
$normalizer = $container->get(S3EventNormalizer::class);
$bus = $container->get(MessageBusInterface::class);

foreach ($sqsEvent['Records'] as $record) {
    $event = json_decode($record['body'], true, flags: JSON_THROW_ON_ERROR);

    foreach ($normalizer->normalize($event) as $message) {
        $bus->dispatch($message);
    }
}
```

Configure the event notifications of S3 as follows.

- Set the prefix to the uploads path, for example `wp-content/uploads/`. Without it, files with other keys are registered too.
- If you send removal notifications (`ObjectRemoved`), the matching attachment is deleted without going through the trash. To keep attachments, send only creation notifications (`ObjectCreated`).

Files already registered by an upload from the browser, and resized images such as thumbnails, are not registered.

## Malware scan

[Amazon GuardDuty Malware Protection for S3](https://docs.aws.amazon.com/guardduty/latest/ug/gdu-malware-protection-s3.html) scans the objects saved in a bucket and writes the result to a tag of the object. With the malware scan enabled, files uploaded from the browser are registered in the media library only if no threat was found.

```mermaid
flowchart LR
    upload["Upload"] --> s3[("S3")] --> scan["GuardDuty<br/>scan"]
    scan -->|"no threat"| register["Registered as media"]
    scan -->|"threat found"| quarantine["Quarantined or deleted"]
    scan -->|"cannot be scanned"| keep["Not registered<br/>(stays in the bucket)"]
```

### Enabling it

1. Create a GuardDuty Malware Protection plan for the bucket, with **tagging enabled**. If you limit the protected prefixes, include the uploads path.
2. Add these permissions to the IAM role of WordPress.
   - `s3:GetObjectTagging`
   - To quarantine files: `s3:GetObject`, `s3:GetObjectTagging` and `s3:DeleteObject` for the uploads path, and `s3:PutObject` and `s3:PutObjectTagging` for the quarantine
3. Refuse to serve files that have not passed the scan with a [bucket policy](#refusing-to-serve-files-that-have-not-passed-the-scan).
4. Enable **Require Malware Scan** on the settings page, or `STORAGE_MALWARE_SCAN`.

The browser waits up to 5 minutes for the scan. To register the file after the scan even if the browser was closed, send the following event to SQS with an EventBridge rule, and process it with the same consumer as in [Registration via S3 events](#registration-via-s3-events).

```json
{
    "source": ["aws.guardduty"],
    "detail-type": ["GuardDuty Malware Protection Object Scan Result"]
}
```

### Refusing to serve files that have not passed the scan

WordPress never outputs the URL of a file that is not registered, but it cannot refuse requests that name the key in the bucket or CloudFront directly. Refuse them with the following bucket policy. The role of GuardDuty is excepted for the scan, and that of WordPress for the quarantine.

```json
{
    "Version": "2012-10-17",
    "Statement": [
        {
            "Sid": "DenyUnscannedOrInfectedObjects",
            "Effect": "Deny",
            "Principal": "*",
            "Action": "s3:GetObject",
            "Resource": "arn:aws:s3:::my-bucket/wp-content/uploads/*",
            "Condition": {
                "StringNotEquals": {
                    "s3:ExistingObjectTag/GuardDutyMalwareScanStatus": "NO_THREATS_FOUND"
                },
                "ArnNotEquals": {
                    "aws:PrincipalArn": [
                        "arn:aws:iam::123456789012:role/GuardDutyMalwareProtectionRole",
                        "arn:aws:iam::123456789012:role/WordPressRole"
                    ]
                }
            }
        }
    ]
}
```

### Limitations

- Only direct uploads from the browser and the registration via S3 events wait for the scan. Uploads that pass through the server, and thumbnails, are scanned but registered without waiting. The bucket policy above refuses to serve them.
- Files that cannot be scanned because of their encryption or size, and files whose scan failed, are not registered and stay in the bucket. An administrator can check them if necessary.
- If GuardDuty does not protect the bucket, the plugin keeps waiting for the scan, and uploaded files are not registered.

## Using it from code

### Uploading from PHP

Get `StorageAdapterInterface` from the container. Paths are relative to the uploads path.

```php
use WPPack\Component\Storage\Adapter\StorageAdapterInterface;

$adapter = $container->get(StorageAdapterInterface::class);

// The key in S3 is wp-content/uploads/2024/01/document.pdf
$adapter->write(
    path: '2024/01/document.pdf',
    contents: file_get_contents($localPath),
    metadata: ['Content-Type' => 'application/pdf'],
);
```

### Getting a public URL

Returns the URL of the CDN if a CDN URL is set, and that of S3 otherwise.

```php
use WPPack\Component\Media\Storage\UrlResolver;

$resolver = $container->get(UrlResolver::class);

$url = $resolver->resolve('2024/01/photo.jpg');
// => https://cdn.example.com/wp-content/uploads/2024/01/photo.jpg
```

### Uploading from JavaScript

On a screen of your own that does not use the media modal of WordPress, use the [REST API](s3-storage-plugin/reference.md#rest-api).

```javascript
const post = async ( path, body ) =>
    fetch( `/wp-json/wppack/v1/s3/${ path }`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-WP-Nonce': wpApiSettings.nonce,
        },
        body: JSON.stringify( body ),
    } );

// 1. Get a signed form
const presigned = await post( 'presigned-url', {
    filename: file.name,
    content_type: file.type,
    content_length: file.size,
} );
const { url, key, fields } = await presigned.json();

// 2. Send the file to S3 (all fields first, then the file as "file")
const form = new FormData();
Object.entries( fields ).forEach( ( [ name, value ] ) => form.append( name, value ) );
form.append( 'file', file );
await fetch( url, { method: 'POST', body: form } );

// 3. Register it as an attachment
const registered = await post( 'register-attachment', { key } );
const attachment = await registered.json();
// On a 202, the scan is not finished. Send the same request again after retry_after seconds
```

## Related documentation

- [S3StoragePlugin reference](s3-storage-plugin/reference.md): REST API, how it works, verdicts of the malware scan
- [Storage integration of Media](../components/media/storage.md)
- [Amazon S3 adapter](../components/storage/s3-storage.md)
- [Stream wrapper](../components/storage/stream-wrapper.md)
