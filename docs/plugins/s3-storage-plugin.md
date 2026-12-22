# S3StoragePlugin

English | [日本語](../ja/plugins/s3-storage-plugin.md)

A plugin that replaces WordPress media storage with Amazon S3. It provides browser-direct uploads with signed POST forms, and attachment registration from S3 events. Publication can also be made conditional on the scan result of Amazon GuardDuty Malware Protection for S3.

## Overview

S3StoragePlugin is a thin layer that provides the S3-specific features. The generic features live in the underlying components:

| Feature | Provided by |
|------|-----------|
| Stream wrapper (`s3://` protocol) | [Storage component](../ja/components/storage/stream-wrapper.md) (Japanese) `StorageStreamWrapper` |
| WordPress hook integration (upload_dir, attachment URLs, etc.) | [Media component](../ja/components/media/storage.md) (Japanese) subscribers |
| S3 adapter | [S3Storage Bridge](../ja/components/storage/s3-storage.md) (Japanese) `S3StorageAdapter` |
| Pre-signed URL generation (`temporaryUploadUrl`) | [Storage component](../ja/components/storage/README.md) (Japanese) `StorageAdapterInterface` |
| Pre-signed URL REST API / policy | S3StoragePlugin |
| S3 event handling | S3StoragePlugin |
| S3-specific settings | S3StoragePlugin |
| Plugin bootstrap | S3StoragePlugin (`PluginInterface`) |
| REST API for synchronous attachment registration | S3StoragePlugin (`RegisterAttachmentController`) |
| Browser-direct S3 upload JS | S3StoragePlugin (`s3-upload.js` + `AdminAssetSubscriber`) |

S3StoragePlugin is responsible for the following S3-specific features only:

- **Pre-signed URL REST API**: Provides a REST endpoint and an upload policy on top of `temporaryUploadUrl()` of the Storage component
- **S3 event handling**: Registers and deletes attachments from S3 events (receiving the events and passing them on is up to you; see [Registration via S3 events](#registration-via-s3-events))
- **S3-specific settings**: `S3StorageConfiguration` (builds the S3 connection settings from constants, environment variables or the saved settings)
- **Service assembly**: Assembles the Storage and Media components for S3 in the DI container
- **Plugin bootstrap**: Entry point implementing `PluginInterface` (service registration and compiler passes)
- **Synchronous attachment registration**: Registers the attachment immediately through the REST API after a browser upload
- **Browser-direct upload JS**: Intercepts `wp.Uploader` and automates signed form → S3 POST → attachment registration
- **Malware scan integration**: Checks the scan result tag of GuardDuty Malware Protection for S3 and registers only clean objects as attachments (optional, off by default)

## Architecture

### Layers

```
S3StoragePlugin (thin layer)
├── S3StoragePlugin.php              ← PluginInterface implementation (entry point)
├── Admin/
│   ├── S3StorageSettingsPage        ← Settings page
│   └── S3StorageSettingsController  ← Settings REST API (/wppack/v1/storage/settings)
├── Attachment/
│   ├── AttachmentRegistrar          ← Idempotent attachment registration and deletion (shared by sync and async)
│   ├── RegistrationLock             ← Lock that prevents duplicates from concurrent registration
│   └── RegisterAttachmentController ← Synchronous registration REST API
├── Subscriber/
│   ├── AdminAssetSubscriber         ← Enqueues the admin JS
│   └── PrivateAttachmentAclSubscriber ← Gives the objects of private attachments a private ACL
├── assets/js/
│   └── s3-upload.js                 ← wp.Uploader interceptor
├── Configuration/
│   └── S3StorageConfiguration       ← S3-specific settings, from constants, environment variables or wp_options
├── MalwareScan/
│   ├── MalwareScanConfiguration     ← Malware scan settings (off by default)
│   ├── MalwareScanGuard             ← Judges the scan result tag; quarantines or deletes infected files
│   ├── MalwareScanObjectStoreInterface ← Abstraction for reading tags, moving and deleting
│   ├── S3MalwareScanObjectStore     ← GetObjectTagging / CopyObject / DeleteObject implementation
│   ├── MalwareScanStatus            ← Values of the GuardDutyMalwareScanStatus tag
│   ├── MalwareScanVerdict           ← Whether the object may be published
│   └── InfectedObjectAction         ← What to do with infected files (quarantine / delete)
├── PreSignedUrl/
│   ├── PreSignedUrlGenerator        ← Wrapper of S3StorageAdapter::temporaryUploadForm() (temporaryUploadUrl() for storages other than S3)
│   ├── PreSignedUrlResult           ← Pre-signed URL result VO
│   ├── PreSignedUrlController       ← REST API endpoint (__invoke)
│   └── UploadPolicy                 ← File type and size limits
├── Message/
│   ├── S3ObjectCreatedMessage       ← DTO of an S3 object creation event
│   ├── S3ObjectRemovedMessage       ← DTO of an S3 object removal event
│   ├── GenerateThumbnailsMessage    ← Thumbnail generation message
│   ├── MalwareScanResultMessage     ← DTO of a GuardDuty scan result event
│   └── S3EventNormalizer            ← Parser of S3 Event Notifications and GuardDuty events
├── Handler/
│   ├── S3ObjectCreatedHandler       ← Thin adapter that delegates to AttachmentRegistrar
│   ├── S3ObjectRemovedHandler       ← Deletes the attachment of a removed object
│   ├── MalwareScanResultHandler     ← Registers or quarantines once the scan is done
│   └── GenerateThumbnailsHandler    ← Generates thumbnails
└── DependencyInjection/
    └── S3StoragePluginServiceProvider ← Service assembly

Storage component (provider-agnostic)
├── Adapter\StorageAdapterInterface    ← Storage contract (including temporaryUploadUrl)
├── Adapter\Storage                    ← Facade
├── StreamWrapper\StorageStreamWrapper ← stream_wrapper_register
└── StreamWrapper\StatCache            ← url_stat cache

Media component (WordPress integration)
├── Storage\Subscriber\UploadDirSubscriber      ← upload_dir filter
├── Storage\Subscriber\AttachmentSubscriber     ← Attachment hooks
├── Storage\Subscriber\ImageEditorSubscriber    ← Plugs in StorageImageEditor
├── Storage\Subscriber\SideloadSubscriber       ← Moves sideloaded files to the storage
├── Storage\Subscriber\PrivacyExportSubscriber  ← Saves personal data exports to the storage
├── Storage\Subscriber\PrivateAttachmentSubscriber ← Signed URLs for private attachments
├── Storage\ImageEditor\StorageImageEditor      ← Image editor that supports stream wrappers
├── Storage\StorageConfiguration                ← Storage settings VO
└── Storage\UrlResolver                         ← URL resolution
```

### Upload flow

#### Browser-direct upload (synchronous)

```
Browser (s3-upload.js)
  → REST API (PreSignedUrlController) → gets a signed POST form
  → Direct POST to S3 (S3 checks the policy)
  → REST API (RegisterAttachmentController) → registers the attachment synchronously
      (with the malware scan on: 202 until the scan is done → retry)
  → wp_prepare_attachment_for_js() response → media modal is updated
```

`s3-upload.js` wraps `wp.Uploader.prototype.init` and intercepts the standard WordPress upload flow. The upload chain runs in this order:

1. `getPresignedUrl()` — gets a signed POST form (a PUT URL for storages other than S3)
2. `putToS3()` — POSTs directly to S3 with XMLHttpRequest (`multipart/form-data`, with progress events)
3. `registerAttachment()` — registers the attachment synchronously through the REST API. While the answer is `202 Accepted` (waiting for the scan), it retries every `retry_after` seconds (for up to 5 minutes)
4. `completeUpload()` — fires the `FileUploaded` event of plupload
5. `startNextFile()` — processes the next file in the queue

#### Registration via S3 events

```
S3 Event Notification
  → Amazon SQS → your consumer (Lambda, etc.)
  → S3EventNormalizer::normalize() → MessageBus::dispatch()
  → S3ObjectCreatedHandler → AttachmentRegistrar.register()
    → Detects resized images (skipped)
    → Checks that the site exists (keys of missing sites are skipped)
    → Multisite support (switch_to_blog)
    → Detects an existing attachment (idempotent)
    → wp_insert_attachment()
    → Dispatches GenerateThumbnailsMessage

GenerateThumbnailsHandler
  → get_attached_file() → through the stream wrapper
  → Generates thumbnails with StorageImageEditor
  → wp_update_attachment_metadata()
```

This plugin does not include anything that reads from SQS. `SqsEventHandler` of `wppack/sqs-messenger` handles only messages in the format sent by `SqsTransport`; it cannot process an S3 notification as it is. In a consumer such as a Lambda function, load WordPress, turn the notification into messages with `S3EventNormalizer`, and dispatch them:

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

    // The eventName of an S3 notification looks like "ObjectCreated:Put". S3EventNormalizer expects the "s3:" prefix
    foreach ($event['Records'] ?? [] as $i => $s3Record) {
        $event['Records'][$i]['eventName'] = 's3:' . preg_replace('/^s3:/', '', $s3Record['eventName']);
    }

    foreach ($normalizer->normalize($event) as $message) {
        $bus->dispatch($message);
    }
}
```

> [!NOTE]
> `S3EventNormalizer` turns only records whose `eventName` starts with `s3:ObjectCreated:` or `s3:ObjectRemoved:` into messages. The `eventName` in the notifications S3 sends has no `s3:`, so records are ignored unless you add it as in the example above.

When you pass on an object removal notification (`ObjectRemoved`), `S3ObjectRemovedHandler` deletes the matching attachment without going through the trash. If you do not want attachments to be deleted, send only creation notifications to SQS.

Set the uploads path (for example `wp-content/uploads/`) as the prefix of the S3 notification. Otherwise, notifications for other keys are registered as attachments too.

The `MessageBus` this plugin registers is synchronous. `GenerateThumbnailsMessage` is also handled within the process that dispatched it, so for a browser-direct upload the thumbnails are generated within the request to the registration API. If another `MessageBusInterface` is already registered in the container, that one is used.

When the malware scan is enabled, `S3ObjectCreatedHandler` checks the scan result tag and does not register the object if it has not been scanned yet. The object is registered by the scan result event (`MalwareScanResultHandler`) or by a retry from the browser (see [Malware scan](#malware-scan-guardduty-malware-protection-for-s3)).

If an S3 Event Notification arrives after a browser-direct upload, the duplicate detection of `AttachmentRegistrar` (a lookup of the `_wp_attached_file` meta) skips it idempotently.

### File access flow

```
WordPress core / plugins
    │
    ├─ get_attached_file($id)
    │     → Media: AttachmentSubscriber
    │     → s3://bucket/2024/01/photo.jpg
    │
    ├─ file_exists() / file_get_contents() / fopen()
    │     → Storage: StorageStreamWrapper (s3:// protocol, the root name is the bucket name)
    │     → Storage: S3StorageAdapter (adds the uploads path)
    │     → Amazon S3 (key: uploads/2024/01/photo.jpg)
    │
    └─ wp_get_attachment_url($id)
          → Media: AttachmentSubscriber
          → https://cdn.example.com/uploads/2024/01/photo.jpg
```

## Dependencies

| Package | Purpose |
|-----------|------|
| wppack/storage | Storage abstraction (`StorageAdapterInterface`, `temporaryUploadUrl`, `StorageStreamWrapper`) |
| wppack/s3-storage | S3 adapter (`S3StorageAdapter`) |
| wppack/media | WordPress media integration (subscribers, `StorageImageEditor`) |
| wppack/hook | WordPress hook integration |
| wppack/messenger | Message bus and handlers |
| wppack/kernel | Plugin bootstrap (`PluginInterface`, `Kernel`) |
| wppack/role | Authorization (`#[IsGranted]`) |
| wppack/nonce | CSRF token management (creates the REST API nonce) |
| wppack/rest | REST URL generation (`RestUrlGenerator`) |
| wppack/asset | Asset management (`AssetManager`) |
| wppack/admin | Settings page |
| wppack/event-dispatcher | Registers subscribers declared with `#[AsEventListener]` |
| wppack/logger | Logging |
| wppack/site | Identifies and switches multisite sites |
| wppack/transient | Cache of signed URLs |
| wppack/dependency-injection, wppack/dsn, wppack/http-foundation, wppack/mime, wppack/post-type | Common foundation |
| async-aws/s3 | S3 API |

To choose Azure Blob Storage or Google Cloud Storage on the settings page, you need `wppack/azure-storage` or `wppack/gcs-storage` respectively.

## Namespace

```
WPPack\Plugin\S3StoragePlugin\
```

## Main classes

### S3StoragePlugin

Implementation of `PluginInterface`. As the entry point of the plugin, it registers the services and provides the compiler passes.

```php
namespace WPPack\Plugin\S3StoragePlugin;

final class S3StoragePlugin extends AbstractPlugin
{
    public function __construct(string $pluginFile);
    public function register(ContainerBuilder $builder): void;
    public function getCompilerPasses(): array;  // RegisterMessageHandlersPass, RegisterHookSubscribersPass, RegisterRestControllersPass, RegisterEventListenersPass
    public function boot(Container $container): void;
}
```

When the storage is configured, `boot()` registers the `s3://` stream wrapper and gets the EventDispatcher. The Media subscribers and `AdminAssetSubscriber` are declared with `#[AsEventListener]`, and are added to their hooks when the EventDispatcher is created. While no storage is configured, these services are not registered.

### Attachment registration

#### AttachmentRegistrar

The core logic that idempotently registers an S3 object as a WordPress attachment. It is used by both the synchronous path (REST API) and the asynchronous one (S3 events).

```php
namespace WPPack\Plugin\S3StoragePlugin\Attachment;

final readonly class AttachmentRegistrar
{
    public function __construct(
        private MessageBusInterface $bus,
        private string $prefix,
        private BlogSwitcherInterface $blogSwitcher,
        private AttachmentManagerInterface $attachment,
        ?MimeTypesInterface $mimeTypes = null,
        private ?LoggerInterface $logger = null,
        private BlogContextInterface $blogContext = new BlogContext(),
        private RegistrationLock $lock = new RegistrationLock(),
        private SiteRepositoryInterface $sites = new SiteRepository(),
    ) {}

    public function register(string $key, ?int $userId = null): ?int;
    public function unregister(string $key): ?int;
    public function isResizedImage(string $key): bool;
    public function parseBlogId(string $key): int;
    public function isOfCurrentSite(string $key): bool;
}
```

**Flow of `register()`:**

1. Skips resized images with `isResizedImage()`
2. Parses the multisite blog ID with `parseBlogId()`; if that site does not exist, logs a warning and skips
3. Switches the blog context with `switch_to_blog()` (on multisite)
4. Takes the `RegistrationLock`, then looks up the `_wp_attached_file` meta with `findExistingAttachment()` → skips idempotently if an attachment exists
5. Guesses the MIME type and registers with `wp_insert_attachment()`
6. Dispatches `GenerateThumbnailsMessage` to the message bus, only when the attachment is new
7. Returns to the original context with `restore_current_blog()` (in a `finally` block)

**Skipping resized images:** S3 Event Notifications also fire when thumbnails are generated, so `isResizedImage()` detects resized images (derived files) and skips them. No new attachment is created for a file name that matches one of these patterns:

| Pattern | Example | Description |
|---------|------|------|
| `-{width}x{height}` | `photo-100x200.jpg` | WordPress thumbnail |
| `-scaled` | `photo-scaled.jpg` | WordPress big image scaling |
| `-rotated` | `photo-rotated.png` | Image rotation |
| `-e{timestamp}` (10 digits or more) | `photo-e1234567890.jpg` | Timestamp of an image edit |

#### RegisterAttachmentController

REST API that synchronously registers the attachment after a browser-direct upload.

```php
namespace WPPack\Plugin\S3StoragePlugin\Attachment;

#[RestRoute(route: '/s3/register-attachment', methods: HttpMethod::POST, namespace: 'wppack/v1')]
#[IsGranted('upload_files')]
final class RegisterAttachmentController extends AbstractRestController
{
    public function __construct(
        private readonly AttachmentRegistrar $registrar,
        private readonly StorageAdapterInterface $adapter,
        private readonly AttachmentManagerInterface $attachment,
        private readonly ?MalwareScanGuard $guard = null,
    ) {}

    /**
     * POST /wp-json/wppack/v1/s3/register-attachment
     *
     * Request: { "key": "2024/01/abc123def-photo.jpg" }
     * Response: in the wp_prepare_attachment_for_js() format (201 Created)
     *
     * Errors:
     *   400 — key is missing, is not a valid key (an empty, "." or ".." segment, etc.), or is a resized image
     *   403 — key is an upload of another site (sites/{id}/ differs from the current site)
     *   404 — the file does not exist on S3
     *   500 — registering the attachment failed
     *
     * With the malware scan enabled:
     *   202 — waiting for the scan { "status": "pending", "key": ..., "retry_after": 2 } (with a Retry-After header)
     *   422 — a threat was found { "status": "infected" } (already quarantined or deleted)
     *   422 — could not be scanned { "status": "unscannable" } (UNSUPPORTED / ACCESS_DENIED / FAILED)
     */
    public function __invoke(Request $request): JsonResponse;
}
```

### Pre-signed URL

#### PreSignedUrlGenerator

Decides the key to upload to (`{year}/{month}/{16-character random value}-{sanitized file name}`; the year and month are in UTC, and on a subsite the key starts with `sites/{blog_id}/`) and generates the means for the browser to upload.

- With `S3StorageAdapter`: generates a signed POST form with `temporaryUploadForm()` (`method: POST`). The policy requires the exact key, the exact `Content-Type`, and a `content-length-range` of exactly the declared size; S3 checks it on upload.
- With other adapters: falls back to a PUT URL from `temporaryUploadUrl()` (`method: PUT`).

A pre-signed PUT URL signs only the `host` header, so S3 does not check the Content-Type or size of what is uploaded. The POST policy is used so that S3 itself enforces the limits of `UploadPolicy`.

```php
namespace WPPack\Plugin\S3StoragePlugin\PreSignedUrl;

final readonly class PreSignedUrlGenerator
{
    public function __construct(
        private StorageAdapterInterface $storage,
        private ?StorageLocator $locator = null,
    ) {}

    public function generate(
        string $filename,
        string $contentType,
        int $contentLength,
        int $expiresIn = 3600,
    ): PreSignedUrlResult;
}
```

#### PreSignedUrlController

REST API endpoint. Issues a pre-signed URL to users who have the `upload_files` capability.

```php
namespace WPPack\Plugin\S3StoragePlugin\PreSignedUrl;

#[RestRoute(route: '/s3/presigned-url', methods: HttpMethod::POST, namespace: 'wppack/v1')]
#[IsGranted('upload_files')]
final class PreSignedUrlController extends AbstractRestController
{
    /**
     * POST /wp-json/wppack/v1/s3/presigned-url
     *
     * Request: { "filename": "photo.jpg", "content_type": "image/jpeg", "content_length": 1048576 }
     * Response: {
     *   "url": "https://my-bucket.s3.ap-northeast-1.amazonaws.com/",
     *   "key": "2024/01/a1b2c3d4e5f6a7b8-photo.jpg",
     *   "expires_in": 3600,
     *   "method": "POST",
     *   "content_type": "image/jpeg",
     *   "fields": { "key": "wp-content/uploads/2024/01/...", "Content-Type": "image/jpeg",
     *               "x-amz-algorithm": "AWS4-HMAC-SHA256", "x-amz-credential": "...",
     *               "x-amz-date": "...", "Policy": "...", "X-Amz-Signature": "..." }
     * }
     *
     * The extension of filename must be one the current user may upload
     * (wp_check_filetype()); otherwise 400. The content_type in the response
     * is the type WordPress gives the extension, not the one the browser
     * sent, and S3 stores the file with it.
     */
    public function __invoke(Request $request): JsonResponse;
}
```

#### UploadPolicy

Policy that limits file types and sizes. It follows the file types WordPress allows. The maximum size is 100 MB, and there is no setting to change it.

```php
namespace WPPack\Plugin\S3StoragePlugin\PreSignedUrl;

final readonly class UploadPolicy
{
    public function isAllowedType(string $contentType): bool;
    public function isAllowedSize(int $contentLength): bool;
    public function getMaxFileSize(): int;
    /** @return list<string> */
    public function getAllowedMimeTypes(): array;
}
```

### S3 event handling

#### S3ObjectCreatedHandler

Thin adapter that handles S3 object creation events and delegates to `AttachmentRegistrar`.

```php
namespace WPPack\Plugin\S3StoragePlugin\Handler;

#[AsMessageHandler]
final readonly class S3ObjectCreatedHandler
{
    public function __construct(
        private AttachmentRegistrar $registrar,
        private S3StorageConfiguration $config,
        private ?MalwareScanGuard $guard = null,
        private ?LoggerInterface $logger = null,
    ) {}

    public function __invoke(S3ObjectCreatedMessage $message): void;
}
```

It ignores events from any bucket other than the configured one. With the malware scan enabled, it registers only objects judged clean.

#### S3ObjectRemovedHandler

Handles S3 object removal events and permanently deletes the matching attachment (without the trash) through `AttachmentRegistrar::unregister()`. It ignores events from any bucket other than the configured one, and resized images.

#### GenerateThumbnailsHandler

Generates the thumbnail images. The file is downloaded from S3 through `get_attached_file()` and the stream wrapper, resized with `StorageImageEditor`, and written back to S3 through the stream wrapper.

```php
namespace WPPack\Plugin\S3StoragePlugin\Handler;

#[AsMessageHandler]
final readonly class GenerateThumbnailsHandler
{
    public function __construct(
        private BlogSwitcherInterface $blogSwitcher,
        private AttachmentManagerInterface $attachment,
        private ?LoggerInterface $logger = null,
    ) {}

    public function __invoke(GenerateThumbnailsMessage $message): void;
}
```

#### MalwareScanResultHandler

Handles GuardDuty scan result events (`MalwareScanResultMessage`). It does not trust the scan result in the event: `MalwareScanGuard` reads the tag of the object again and judges from it. A clean object is registered with `AttachmentRegistrar`; an object with a threat is quarantined or deleted, depending on the settings. Events are ignored when the scan is disabled or when they come from another bucket.

#### S3EventNormalizer

Parses S3 Event Notification JSON into `S3ObjectCreatedMessage` / `S3ObjectRemovedMessage`, and GuardDuty events from EventBridge (`source: aws.guardduty`, `detail-type: GuardDuty Malware Protection Object Scan Result`) into `MalwareScanResultMessage`.

```php
namespace WPPack\Plugin\S3StoragePlugin\Message;

final readonly class S3EventNormalizer
{
    /** @return list<S3ObjectCreatedMessage|S3ObjectRemovedMessage|MalwareScanResultMessage> */
    public function normalize(array $event): array;
}
```

### Admin assets

#### AdminAssetSubscriber

Enqueues `s3-upload.js` in the admin and injects the settings the frontend needs. The script is enqueued only when the `media-upload` or `media-views` script is loaded.

Since WordPress 7.2, in Chromium-based browsers that are cross-origin isolated over HTTPS (or on localhost), `media-frame-upload.js` takes over the uploads of the media library grid and the media modal, and sends them through the client-side media processing pipeline (REST `/wp/v2/media` → `/sideload` → `/finalize`). That pipeline sends the file through PHP, bypassing the browser-direct upload and its POST policy. On the `wp_enqueue_media` action (which fires right after `wp_enqueue_media()` enqueues `media-frame-upload`), `keepMediaFramesOnDirectUpload()` dequeues this script and returns the media frame uploads to `wp.Uploader`. The client-side processing of the block editor itself and the "Add New Media File" screen are left alone (they keep saving to S3 through the server).

```php
namespace WPPack\Plugin\S3StoragePlugin\Subscriber;

final readonly class AdminAssetSubscriber
{
    public function __construct(
        private string $pluginUrl,
        private UploadPolicy $policy,
        private AssetManager $asset,
        private NonceManager $nonce,
        private RestUrlGenerator $restUrl,
    ) {}

    #[AsEventListener(event: 'wp_enqueue_media')]
    public function keepMediaFramesOnDirectUpload(): void;

    #[AsEventListener(event: 'admin_enqueue_scripts')]
    public function enqueueScripts(): void;
}
```

It injects the following settings object with `wp_add_inline_script`:

```javascript
var wppS3Upload = {
    presignedUrl: "/wp-json/wppack/v1/s3/presigned-url",
    registerUrl: "/wp-json/wppack/v1/s3/register-attachment",
    nonce: "...",
    maxFileSize: 104857600,
    allowedTypes: ["image/jpeg", "image/png", ...]
};
```

#### s3-upload.js

Wraps `wp.Uploader.prototype.init` and turns the standard WordPress upload flow into direct uploads to S3.

**Main functions:**

| Function | Role |
|------|------|
| `getPresignedUrl(nativeFile)` | Fetches where to upload (for S3, the URL and fields of a POST form) |
| `putToS3(up, file, nativeFile, presigned)` | Sends the file to S3 with XMLHttpRequest (a FormData POST for S3, PUT otherwise; with progress tracking) |
| `registerAttachment(key, startedAt)` | Registers the attachment synchronously through the REST API (retries for up to 5 minutes on a 202 while scanning) |
| `completeUpload(up, file, attachment)` | Fires the `FileUploaded` event of plupload and moves on to the next file |
| `triggerError(up, file, message)` | Fires the `Error` event of plupload |
| `startNextFile(up)` | Processes the next file in the queue, or fires `UploadComplete` |

### Multisite support

AttachmentRegistrar detects a multisite environment automatically:

1. Checks whether the part of the key after the uploads path starts with `sites/{blog_id}/`
2. Switches the blog context with `switch_to_blog()`
3. Registers the file as an attachment of that blog
4. Switches back with `restore_current_blog()` (guaranteed by a `finally` block)

```
uploads/2024/01/photo.jpg         → blog_id: 1 (main site)
uploads/sites/2/2024/01/photo.jpg → blog_id: 2
sites/3/2024/01/photo.jpg         → blog_id: 3 (key relative to the uploads path)
```

As WordPress does, a browser-direct upload on a subsite goes under `sites/{blog_id}/` (the `key` of the pre-signed URL is `sites/2/2024/01/...`). The registration API accepts only keys in the uploads of the current site. A key of another site gets a 403.

### S3StorageConfiguration

Settings of the storage connection. They are read from a DSN string or wp_options, and can be converted to `StorageConfiguration` (Media component).

```php
namespace WPPack\Plugin\S3StoragePlugin\Configuration;

final readonly class S3StorageConfiguration
{
    public const OPTION_NAME = 'wppack_storage';

    public static function fromEnvironmentOrOptions(): self;
    public static function hasConfiguration(): bool;
    public static function saved(): array;
    public static function parseDsn(string $dsn): array;
    public function toStorageConfiguration(): StorageConfiguration;
}
```

**Precedence of the settings:**

1. The `STORAGE_DSN` constant or environment variable (highest)
2. The DSN of the primary storage saved on the settings page (option `wppack_storage`; a network option on multisite)

**DSN format:**

```
s3://accessKey:secretKey@bucket?region=ap-northeast-1
```

- `accessKey:secretKey` — AWS credentials (optional; an IAM role or similar is used when omitted)
- `bucket` — S3 bucket name
- `region` — AWS region (`us-east-1` when omitted)
- `endpoint` — URL of a custom endpoint (optional; for S3-compatible storages such as MinIO or Cloudflare R2)

URL-encode the access key and the secret key if they contain characters such as `/` or `+`.

## Configuration

### Settings UI

You can configure the plugin from Settings → Storage (`/wp-admin/options-general.php?page=wppack-storage`).

- **Storages**: S3, Azure Blob Storage, Google Cloud Storage, Local Filesystem (Azure and Google Cloud are shown only when their package is installed)
- **Primary storage**: The storage used for WordPress media uploads. S3 is the only storage this plugin can upload to, so always choose an S3 storage
- **Uploads path**: Key prefix of the files (default: `wp-content/uploads`)
- **CDN URL**: CDN base URL used in the public URLs of files (per storage; the uploads path follows this URL)
- **Malware scan**: Whether publication depends on the GuardDuty scan result, what to do with infected files, and the quarantine prefix

A storage set by a constant or environment variable is shown read-only and cannot be edited in the UI. The CDN URL works only for a storage saved on the settings page. With `STORAGE_DSN`, there is no constant or DSN option for a CDN URL, and the public URLs are those of S3.

On multisite, there is one set of settings for the whole network (a network option), because the uploads of every site are kept in the same storage. The settings page is in the network admin (Settings → Storage), and changing the settings requires the `manage_network_options` capability. Administrators of a single site cannot change them. Settings saved per site by an earlier version are not read; save them again in the network admin.

### Environment variables / constants

```bash
# Storage DSN (constant or environment variable)
STORAGE_DSN=s3://AKIAIOSFODNN7EXAMPLE:wJalrXUtnFEMI@my-bucket?region=ap-northeast-1

# Uploads path (optional; only effective when STORAGE_DSN is set by a constant or environment variable)
WPPACK_STORAGE_UPLOADS_PATH=wp-content/uploads
```

When the environment variable is set, it takes precedence over the settings saved on the settings page. If you use an IAM role, you can omit the AWS credentials from the DSN:

```bash
STORAGE_DSN=s3://my-bucket?region=ap-northeast-1
```

### Migrating existing media

Activating the plugin does not move the existing files on your server to S3. An S3 key is the uploads path plus the path relative to the `uploads` directory, so copy the files before you configure the plugin, for example with the AWS CLI:

```bash
aws s3 sync wp-content/uploads s3://my-bucket/wp-content/uploads
```

The Media component has a `MigrateCommand` (`media:migrate-storage`), but this plugin does not register it.

## Malware scan (GuardDuty Malware Protection for S3)

[Amazon GuardDuty Malware Protection for S3](https://docs.aws.amazon.com/guardduty/latest/ug/gdu-malware-protection-s3.html) scans objects newly placed in a protected bucket and writes the result to the object tag `GuardDutyMalwareScanStatus`. The value is one of `NO_THREATS_FOUND` / `THREATS_FOUND` / `UNSUPPORTED` / `ACCESS_DENIED` / `FAILED`. The scan result is also sent as an EventBridge event (`GuardDuty Malware Protection Object Scan Result`).

When you enable the malware scan in this plugin, an object uploaded directly from the browser is not registered as an attachment until it is tagged `NO_THREATS_FOUND`. The scan is off by default.

### Verdict

`MalwareScanGuard` reads the tag of the object (`GetObjectTagging`) and judges as follows. The tag is the only basis for the verdict; a scan result event is used only as a trigger to check again.

| Tag | Verdict (`MalwareScanVerdict`) | Action |
|------|---------------------------|------|
| None | `pending` | Not registered. The REST API answers `202` and the browser retries |
| `NO_THREATS_FOUND` | `clean` | Registered |
| `THREATS_FOUND` | `infected` | Quarantined (moved) or deleted, depending on the settings; the answer is `422` |
| `UNSUPPORTED` / `ACCESS_DENIED` / `FAILED` (including unknown values) | `unscannable` | Not registered; the object is kept and a warning is logged. The answer is `422` |
| The object does not exist | `missing` | `404` |

Quarantining moves the object to `{quarantine prefix}{original key}` (for example `quarantine/wp-content/uploads/2026/12/...`) with `CopyObject`, then deletes the original. The tags are copied along. The quarantine prefix must be outside the uploads path; the settings page checks this when saving. If a constant or environment variable points it inside the uploads path, a quarantined file would still be served, so it is deleted instead. When a recheck from the browser and a scan result event try to quarantine the same file at the same time, the result of the one that moved it first is used, and the later one also returns `infected` rather than an error.

### Registration paths

```
Browser → S3 (POST) ─┬─ RegisterAttachmentController
                     │     → MalwareScanGuard: pending → 202 (retry) / clean → register / infected → quarantine or delete
                     │
                     ├─ S3 Event Notification → S3ObjectCreatedHandler
                     │     → MalwareScanGuard: does nothing unless clean (usually still pending)
                     │
                     └─ GuardDuty → EventBridge → SQS → MalwareScanResultHandler
                           → MalwareScanGuard: clean → register / infected → quarantine or delete
```

`AttachmentRegistrar` is idempotent on every path, so there is one attachment even when the same object is processed several times. If the browser is closed before the scan finishes, the object is registered through the scan result event.

### Settings

| Item | wp_options (`wppack_storage.malwareScan`) | Constant / environment variable | Default |
|------|-----------------------------------------|----------------|-----------|
| Enable | `enabled` | `WPPACK_STORAGE_MALWARE_SCAN` (`true` / `false`) | `false` |
| Infected files | `infectedAction` | `WPPACK_STORAGE_MALWARE_SCAN_INFECTED_ACTION` (`quarantine` / `delete`) | `quarantine` |
| Quarantine prefix | `quarantinePrefix` | `WPPACK_STORAGE_MALWARE_SCAN_QUARANTINE_PREFIX` | `quarantine/` |

An item set by a constant or environment variable is read-only on the settings page.

### Preparation on AWS

1. Create a GuardDuty Malware Protection plan for the bucket, with **tagging enabled**. If you limit the protected prefixes, include the uploads path.
2. To register from scan result events, send the GuardDuty events to an SQS queue with an EventBridge rule, and dispatch them to the `MessageBus` from a consumer.

   ```json
   {
       "source": ["aws.guardduty"],
       "detail-type": ["GuardDuty Malware Protection Object Scan Result"]
   }
   ```

   Passing the body of the SQS message (the EventBridge event) to `S3EventNormalizer::normalize()` gives a `MalwareScanResultMessage`. The consumer is written in the same way as the example in [Registration via S3 events](#registration-via-s3-events).
3. The IAM role of WordPress needs `s3:GetObjectTagging` in addition to its existing permissions. If you use the quarantine, it also needs `s3:GetObject` / `s3:GetObjectTagging` / `s3:DeleteObject` on the source and `s3:PutObject` / `s3:PutObjectTagging` on the quarantine destination.

### Not serving unscanned or infected objects

The plugin does not register an object that has not passed the scan as an attachment, so WordPress never outputs its URL. It cannot, however, prevent someone from fetching the object from the bucket or CloudFront by its key. Deny access to objects that are not clean with tag-based access control, as AWS recommends.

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

The GuardDuty role must read the objects to scan them, and the WordPress role must read them to quarantine them (`CopyObject`), so both are exempt from the denial.

### Limitations

- The verdict applies to browser-direct uploads and S3 events. Files written by a standard WordPress upload (through PHP, or sideloaded) or by thumbnail generation are scanned by GuardDuty, but registration does not wait for the result. The bucket policy above stops them from being served.
- `UNSUPPORTED` files (not scannable because of the encryption type or the size limit) and `FAILED` files are not registered and stay in the bucket. An administrator should check them as needed.
- An untagged object whose scan has not started cannot be told apart from an object in a bucket GuardDuty does not protect. If you enable the scan without a protection plan, every upload stays `pending`.

## S3 CORS configuration

Direct uploads from the browser to S3 (a POST form; PUT for storages other than S3) require a CORS configuration on the S3 bucket:

```json
[
    {
        "AllowedOrigins": ["https://example.com"],
        "AllowedMethods": ["POST", "PUT"],
        "AllowedHeaders": ["Content-Type"],
        "MaxAgeSeconds": 3600
    }
]
```

> **Note**: Set `AllowedOrigins` to the origin of your WordPress site. `"*"` is not recommended for security reasons.

Example with the AWS CLI:

```bash
aws s3api put-bucket-cors --bucket my-wordpress-media --cors-configuration file://cors.json
```

## Usage examples

### Browser-direct upload (JavaScript)

`s3-upload.js` intercepts the WordPress upload flow automatically, so you normally do not need to implement anything. If you need a custom implementation:

```javascript
// 1. Get a pre-signed URL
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

const { url, key, method, fields, content_type } = await response.json();

// 2. Upload directly to S3 (send every field, and the file last as "file")
if (method === 'POST') {
    const form = new FormData();
    Object.entries(fields).forEach(([name, value]) => form.append(name, value));
    form.append('file', file);
    await fetch(url, { method: 'POST', body: form });
} else {
    await fetch(url, { method: 'PUT', headers: { 'Content-Type': content_type }, body: file });
}

// 3. Register the attachment synchronously
const regResponse = await fetch('/wp-json/wppack/v1/s3/register-attachment', {
    method: 'POST',
    headers: {
        'Content-Type': 'application/json',
        'X-WP-Nonce': wpApiSettings.nonce,
    },
    body: JSON.stringify({ key }),
});

const attachment = await regResponse.json();
// A 202 means waiting for the malware scan. Send the same request again after retry_after seconds
// attachment is in the wp_prepare_attachment_for_js() format
// { id, title, filename, url, type, subtype, width, height, ... }
```

### Uploading from PHP

```php
use WPPack\Component\Storage\Adapter\StorageAdapterInterface;

$adapter = $container->get(StorageAdapterInterface::class);
// The root of the adapter is the uploads path: the S3 key is uploads/2024/01/document.pdf
$adapter->write(
    path: '2024/01/document.pdf',
    contents: file_get_contents($localPath),
    metadata: ['Content-Type' => 'application/pdf'],
);
```

### Resolving CDN URLs

```php
use WPPack\Component\Media\Storage\UrlResolver;

$resolver = $container->get(UrlResolver::class);

// Returns a CDN URL if a CDN URL is set on the settings page
// Otherwise returns the direct S3 URL
// The key is relative to the uploads path. The adapter puts the uploads path in the URL
$url = $resolver->resolve('2024/01/photo.jpg');
// => https://cdn.example.com/uploads/2024/01/photo.jpg
```

## Tests

The integration test of the browser-direct upload and the malware scan (`tests/Integration/DirectUploadEmulatorTest.php`) runs against [AWS Emulator](https://github.com/aws/aws-emulator). It is skipped when the environment variables of the emulator are not set.

```bash
bin/test-services up
eval "$(bin/test-services env)"
vendor/bin/phpunit src/Plugin/S3StoragePlugin/tests
```

The tests go through the actual flow: issue a form with `PreSignedUrlController` → POST it to the emulator with an HTTP client → register with `RegisterAttachmentController`, then check the object and the attachment. They also check that the emulator rejects policy violations (size too large or too small, Content-Type, key). The emulator can create a GuardDuty Malware Protection plan, and scans and tags the objects in a protected bucket (the EICAR test file gets `THREATS_FOUND`). For an unprotected bucket, the tests write the tag to reproduce a scan result. The emulator does not verify signatures (`--auth off`), so the correctness of the signature is checked by unit tests. It also does not deliver from EventBridge to SQS, so the scan result event path is checked by calling the handler directly.

## Related documentation

- [Storage component](../ja/components/storage/README.md) (Japanese)
- [StorageStreamWrapper](../ja/components/storage/stream-wrapper.md) (Japanese)
- [S3Storage Bridge](../ja/components/storage/s3-storage.md) (Japanese)
- [Media Storage integration](../ja/components/media/storage.md) (Japanese)
