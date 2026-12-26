# S3StoragePlugin reference

English | [日本語](../../ja/plugins/s3-storage-plugin/reference.md)

The REST API, and how uploads, the registration and the malware scan work. For how to set the plugin up, see [S3StoragePlugin](../s3-storage-plugin.md).

## What does what

| Function | Provided by |
|---|---|
| Reading and writing `s3://` paths | [Stream wrapper of the Storage component](../../components/storage/stream-wrapper.md) |
| Connecting to S3, creating signed forms | [Amazon S3 adapter](../../components/storage/s3-storage.md) |
| Changing the uploads directory and URLs of WordPress | [Storage integration of the Media component](../../components/media/storage.md) |
| Settings page, direct uploads from the browser, registering attachments, handling S3 events, malware scan | S3StoragePlugin |

While no storage is configured, the plugin registers only the settings page.

## REST API

| Method | Route | Capability | Content |
|---|---|---|---|
| POST | `/wppack/v1/s3/presigned-url` | `upload_files` | [Issuing a signed form](#issuing-a-signed-form) |
| POST | `/wppack/v1/s3/register-attachment` | `upload_files` | [Registering an attachment](#registering-an-attachment) |
| GET, POST | `/wppack/v1/storage/settings` | `manage_options` (on a multisite, `manage_network_options` too) | Gets and saves the settings |

The settings are stored in the network option `wppack_storage` (in `wp_options` on a single site). The secret key is returned as `********`.

### Issuing a signed form

```json
{ "filename": "photo.jpg", "content_type": "image/jpeg", "content_length": 1048576 }
```

```json
{
    "url": "https://my-bucket.s3.ap-northeast-1.amazonaws.com/",
    "key": "2024/01/a1b2c3d4e5f6a7b8-photo.jpg",
    "expires_in": 3600,
    "method": "POST",
    "content_type": "image/jpeg",
    "fields": {
        "key": "wp-content/uploads/2024/01/a1b2c3d4e5f6a7b8-photo.jpg",
        "Content-Type": "image/jpeg",
        "x-amz-algorithm": "AWS4-HMAC-SHA256",
        "x-amz-credential": "...",
        "x-amz-date": "...",
        "Policy": "...",
        "X-Amz-Signature": "..."
    }
}
```

- `key` is `{year}/{month}/{16 random digits}-{file name}`, with the year and month in UTC. On a subsite, it starts with `sites/{ID}/`.
- `content_type` is not the value the browser sent but the one WordPress gives the extension. S3 stores the file with this value.
- An extension that the current user may not upload, or a size over 100 MB, returns 400.
- The form contains the exact key, `Content-Type` and size as conditions. S3 refuses uploads that do not meet them.

If the `StorageAdapterInterface` service is replaced by an adapter other than S3, `method` is `PUT` and `url` is a signed URL for a PUT.

### Registering an attachment

```json
{ "key": "2024/01/a1b2c3d4e5f6a7b8-photo.jpg" }
```

| Status | Meaning |
|---|---|
| 201 | Registered. The response has the format of `wp_prepare_attachment_for_js()` |
| 202 | The scan is not finished. Returns `{ "status": "pending", "key": "...", "retry_after": 2 }` and the `Retry-After` header |
| 400 | There is no `key`, it is not a valid key (empty segments, `.`, `..` and so on), or it is a resized image |
| 403 | The key is in the uploads of another site |
| 404 | The file is not in S3 |
| 422 | A threat was found (`"status": "infected"`), or the file cannot be scanned (`"status": "unscannable"`) |
| 500 | The registration failed |

## Direct uploads from the browser

```mermaid
sequenceDiagram
    participant B as Browser<br/>(s3-upload.js)
    participant W as WordPress
    participant S as Amazon S3

    B->>W: POST /s3/presigned-url
    W-->>B: Signed form
    B->>S: POSTs the file (S3 checks the conditions)
    B->>W: POST /s3/register-attachment
    Note over B,W: With the malware scan enabled,<br/>202 → retry until the scan is done
    W->>S: Saves the thumbnails
    W-->>B: Data of the attachment
    B->>B: Updates the media modal
```

`s3-upload.js` wraps `wp.Uploader.prototype.init` and replaces the uploads of WordPress with sending the file to S3. It is enqueued on admin screens that load the `media-upload` or `media-views` script.

In Chromium-based browsers that are cross-origin isolated, `media-frame-upload.js` of WordPress changes the uploads of the media library and the media modal to a process that passes through the server. The plugin dequeues this script on the `wp_enqueue_media` action to keep the direct uploads. The process of the block editor is not changed.

## How attachments are registered

`AttachmentRegistrar` registers both uploads from the browser and S3 events. Even if the same file is processed several times, there is one attachment.

```mermaid
flowchart TB
    api["POST /s3/register-attachment"] --> resized
    event["S3ObjectCreatedHandler<br/>MalwareScanResultHandler"] --> resized
    subgraph registrar["AttachmentRegistrar::register()"]
        resized{"Resized image"} -->|"no"| site{"Site of the key exists"}
        site -->|"yes"| lock["Switches to the site and takes a lock"]
        lock --> exists{"Attachment with the same<br/>_wp_attached_file"}
        exists -->|"none"| insert["wp_insert_attachment()"]
    end
    insert -->|"GenerateThumbnailsMessage"| thumbs["GenerateThumbnailsHandler<br/>generates the thumbnails"]
    exists -->|"found"| done["Uses the existing attachment"]
```

These file names are left out as resized images generated by WordPress.

| Pattern | Example | Content |
|---|---|---|
| `-{width}x{height}` | `photo-100x200.jpg` | Thumbnail |
| `-scaled` | `photo-scaled.jpg` | Big image scaled down |
| `-rotated` | `photo-rotated.png` | Rotated image |
| `-e{timestamp}` (10 digits or more) | `photo-e1234567890.jpg` | Edited image |

The key decides the site in which the attachment is registered.

| Key | Site |
|---|---|
| `wp-content/uploads/2024/01/photo.jpg` | Main site |
| `wp-content/uploads/sites/2/2024/01/photo.jpg` | Site with ID 2 |
| `sites/3/2024/01/photo.jpg` (relative to the uploads path) | Site with ID 3 |

### Messages and handlers

| Message | Handler | Behavior |
|---|---|---|
| `S3ObjectCreatedMessage` | `S3ObjectCreatedHandler` | Registers the attachment. With the malware scan enabled, only objects that passed |
| `S3ObjectRemovedMessage` | `S3ObjectRemovedHandler` | Deletes the matching attachment permanently. Ignores resized images |
| `MalwareScanResultMessage` | `MalwareScanResultHandler` | Registers or quarantines the object after the scan |
| `GenerateThumbnailsMessage` | `GenerateThumbnailsHandler` | Generates the thumbnails and saves them in S3 |

`S3EventNormalizer::normalize()` converts the event notifications of S3, and the GuardDuty events of EventBridge, to the first three messages. Events of buckets other than the configured one are ignored.

The `MessageBus` that the plugin registers is synchronous. `GenerateThumbnailsMessage` too is handled within the process that dispatched it. If another `MessageBusInterface` is already registered in the container, it is used.

## Verdicts of the malware scan

`MalwareScanGuard` reads the tag `GuardDutyMalwareScanStatus` of the object. A scan result event only triggers another check; the result in the event is not used.

| Value of the tag | Verdict | Behavior | REST API for the registration |
|---|---|---|---|
| None | `pending` | Not registered | 202 |
| `NO_THREATS_FOUND` | `clean` | Registered | 201 |
| `THREATS_FOUND` | `infected` | Quarantined or deleted | 422 |
| `UNSUPPORTED`, `ACCESS_DENIED`, `FAILED` and other values | `unscannable` | Not registered. The object is kept and a warning is logged | 422 |
| The object does not exist | `missing` | Not registered | 404 |

Quarantining moves the object, with its tags, to `{quarantine prefix}{original key}`, for example `quarantine/wp-content/uploads/2026/12/photo.jpg`.

A quarantine prefix inside the uploads path cannot be saved on the settings page. If it is set as a constant or environment variable, quarantined files would be served, so they are deleted instead.

Files are registered and quarantined in these ways.

```mermaid
flowchart LR
    s3[("S3")] --> register["Registration from the browser<br/>(retries on 202)"] --> guard{"MalwareScanGuard"}
    s3 --> created["Event notification of S3<br/>(usually before the scan is done)"] --> guard
    s3 --> duty["GuardDuty → EventBridge → SQS<br/>(after the scan)"] --> guard
    guard -->|"clean"| ok["Registered"]
    guard -->|"infected"| bad["Quarantined or deleted"]
```

## Tests

The integration tests of the direct upload and the malware scan use the [AWS Emulator](https://github.com/aws/aws-emulator). They are skipped if its environment variables are not set.

```bash
bin/test-services up
eval "$(bin/test-services env)"
vendor/bin/phpunit src/Plugin/S3StoragePlugin/tests
```

The emulator does not verify signatures, so the unit tests check them. It does not deliver from EventBridge to SQS either, so scan result events are tested by calling the handler directly.
