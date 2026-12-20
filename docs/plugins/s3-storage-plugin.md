# S3StoragePlugin

WordPress のメディアストレージを Amazon S3 に置き換えるプラグイン。署名付き POST フォームによるブラウザ直接アップロードと、SQS 経由の非同期 attachment 登録を提供する。Amazon GuardDuty Malware Protection for S3 のスキャン結果を公開の条件にすることもできる。

## 概要

S3StoragePlugin は S3 固有の機能を提供する薄いレイヤーです。汎用的な機能は下位コンポーネントに分離されています:

| 機能 | 責務の所在 |
|------|-----------|
| Stream Wrapper (`s3://` プロトコル) | [Storage コンポーネント](../components/storage/stream-wrapper.md) `StorageStreamWrapper` |
| WordPress フック統合（upload_dir, attachment URL 等） | [Media コンポーネント](../components/media/storage.md) Subscriber 群 |
| S3 アダプタ | [S3Storage Bridge](../components/storage/s3-storage.md) `S3StorageAdapter` |
| Pre-signed URL 生成 (`temporaryUploadUrl`) | [Storage コンポーネント](../components/storage/README.md) `StorageAdapterInterface` |
| Pre-signed URL REST API / ポリシー | S3StoragePlugin |
| S3 イベント処理 | S3StoragePlugin |
| S3 固有の設定 | S3StoragePlugin |
| プラグインブートストラップ | S3StoragePlugin (`PluginInterface`) |
| Attachment 同期登録 REST API | S3StoragePlugin (`RegisterAttachmentController`) |
| ブラウザ直接 S3 アップロード JS | S3StoragePlugin (`s3-upload.js` + `AdminAssetSubscriber`) |

S3StoragePlugin が担うのは以下の S3 固有機能のみです:

- **Pre-signed URL REST API**: Storage コンポーネントの `temporaryUploadUrl()` を利用し、REST エンドポイントとアップロードポリシーを提供
- **S3 イベント処理**: S3 イベント → SQS → Lambda での非同期 attachment 登録
- **S3 固有設定**: `S3StorageConfiguration`（環境変数から S3 接続設定を生成）
- **サービス組み立て**: DI コンテナで Storage / Media コンポーネントを S3 向けに組み立て
- **プラグインブートストラップ**: `PluginInterface` 実装によるエントリポイント（サービス登録・コンパイラパス提供）
- **Attachment 同期登録**: ブラウザアップロード後の REST API 経由での即時 attachment 登録
- **ブラウザ直接アップロード JS**: `wp.Uploader` をインターセプトし、署名付きフォーム → S3 POST → attachment 登録を自動化
- **マルウェアスキャン連携**: GuardDuty Malware Protection for S3 のスキャン結果タグを確認し、クリーンなオブジェクトだけを attachment として登録（オプション、デフォルト無効）

## アーキテクチャ

### レイヤー構成

```
S3StoragePlugin（薄いレイヤー）
├── S3StoragePlugin.php              ← PluginInterface 実装（エントリポイント）
├── Attachment/
│   ├── AttachmentRegistrar          ← 冪等な attachment 登録（同期・非同期共用）
│   └── RegisterAttachmentController ← 同期登録 REST API
├── Subscriber/
│   └── AdminAssetSubscriber         ← 管理画面 JS エンキュー
├── assets/js/
│   └── s3-upload.js                 ← wp.Uploader インターセプター
├── Configuration/
│   └── S3StorageConfiguration       ← S3 固有設定、環境変数から生成
├── MalwareScan/
│   ├── MalwareScanConfiguration     ← マルウェアスキャン設定（デフォルト無効）
│   ├── MalwareScanGuard             ← スキャン結果タグの判定、感染ファイルの隔離・削除
│   ├── MalwareScanObjectStoreInterface ← タグ読み取り・移動・削除の抽象
│   ├── S3MalwareScanObjectStore     ← GetObjectTagging / CopyObject / DeleteObject 実装
│   ├── MalwareScanStatus            ← GuardDutyMalwareScanStatus タグの値
│   ├── MalwareScanVerdict           ← 公開可否の判定結果
│   └── InfectedObjectAction         ← 感染ファイルの扱い（quarantine / delete）
├── PreSignedUrl/
│   ├── PreSignedUrlGenerator        ← S3StorageAdapter::temporaryUploadForm()（S3 以外は temporaryUploadUrl()）のラッパー
│   ├── PreSignedUrlResult           ← Pre-signed URL 結果 VO
│   ├── PreSignedUrlController       ← REST API エンドポイント（__invoke）
│   └── UploadPolicy                 ← ファイルタイプ・サイズ制限
├── Message/
│   ├── S3ObjectCreatedMessage       ← S3 イベント DTO
│   ├── GenerateThumbnailsMessage    ← サムネイル生成メッセージ
│   ├── MalwareScanResultMessage     ← GuardDuty スキャン結果イベント DTO
│   └── S3EventNormalizer            ← S3 Event Notification / GuardDuty イベントのパーサー
├── Handler/
│   ├── S3ObjectCreatedHandler       ← AttachmentRegistrar に委譲する薄いアダプタ
│   ├── MalwareScanResultHandler     ← スキャン完了後の登録・隔離
│   └── GenerateThumbnailsHandler    ← サムネイル非同期生成
└── DependencyInjection/
    └── S3StoragePluginServiceProvider ← サービス組み立て

Storage コンポーネント（プロバイダ非依存）
├── Adapter\StorageAdapterInterface    ← ストレージコントラクト（temporaryUploadUrl 含む）
├── Adapter\Storage                    ← ファサード
├── StreamWrapper\StorageStreamWrapper ← stream_wrapper_register
└── StreamWrapper\StatCache            ← url_stat キャッシュ

Media コンポーネント（WordPress 統合）
├── Storage\Subscriber\UploadDirSubscriber      ← upload_dir フィルタ
├── Storage\Subscriber\AttachmentSubscriber     ← attachment 関連フック
├── Storage\Subscriber\ImageEditorSubscriber    ← StorageImageEditor 差し込み
├── Storage\ImageEditor\StorageImageEditor      ← stream wrapper 対応画像エディタ
├── Storage\Command\MigrateCommand              ← 移行コマンド
├── Storage\StorageConfiguration                ← ストレージ設定 VO
└── Storage\UrlResolver                         ← URL 解決
```

### アップロードフロー

#### ブラウザ直接アップロード（同期）

```
Browser (s3-upload.js)
  → REST API (PreSignedUrlController) → 署名付き POST フォーム取得
  → Direct POST to S3（S3 がポリシーを検証）
  → REST API (RegisterAttachmentController) → 同期 attachment 登録
      （マルウェアスキャン有効時はスキャン完了まで 202 → 再試行）
  → wp_prepare_attachment_for_js() レスポンス → メディアモーダル更新
```

`s3-upload.js` は `wp.Uploader.prototype.init` をラップし、WordPress 標準のアップロードフローをインターセプトします。アップロードチェーンは以下の順序で実行されます:

1. `getPresignedUrl()` — 署名付き POST フォーム（S3 以外のストレージでは PUT URL）を取得
2. `putToS3()` — XMLHttpRequest で S3 に直接 POST（`multipart/form-data`、プログレスイベント付き）
3. `registerAttachment()` — REST API で attachment を同期登録。`202 Accepted`（スキャン待ち）の間は `retry_after` 秒ごとに再試行（最大 5 分）
4. `completeUpload()` — plupload の `FileUploaded` イベントを発火
5. `startNextFile()` — キュー内の次のファイルを処理

#### S3 イベント経由の非同期登録

```
S3 Event Notification
  → Amazon SQS
  → WPPack\Component\Messenger
  → S3ObjectCreatedHandler → AttachmentRegistrar.register()
    → リサイズ画像の判定（スキップ）
    → マルチサイト対応 (switch_to_blog)
    → 既存 attachment の重複検出（冪等）
    → wp_insert_attachment()
    → GenerateThumbnailsMessage をディスパッチ

GenerateThumbnailsHandler
  → get_attached_file() → stream wrapper 経由
  → StorageImageEditor でサムネイル生成
  → wp_update_attachment_metadata()
```

マルウェアスキャンが有効な場合、`S3ObjectCreatedHandler` はスキャン結果タグを確認し、まだスキャンされていなければ登録しません。登録はスキャン結果イベント（`MalwareScanResultHandler`）またはブラウザの再試行で行われます（[マルウェアスキャン](#マルウェアスキャンguardduty-malware-protection-for-s3) を参照）。

ブラウザ直接アップロード後に S3 Event Notification が到達した場合、`AttachmentRegistrar` の重複検出（`_wp_attached_file` メタ検索）により冪等にスキップされます。

### ファイルアクセスフロー

```
WordPress コア / プラグイン
    │
    ├─ get_attached_file($id)
    │     → Media: AttachmentSubscriber
    │     → s3://bucket/2024/01/photo.jpg
    │
    ├─ file_exists() / file_get_contents() / fopen()
    │     → Storage: StorageStreamWrapper (s3:// プロトコル、ルート名はバケット名)
    │     → Storage: S3StorageAdapter（アップロードパスを付ける）
    │     → Amazon S3（キー: uploads/2024/01/photo.jpg）
    │
    └─ wp_get_attachment_url($id)
          → Media: AttachmentSubscriber
          → https://cdn.example.com/uploads/2024/01/photo.jpg
```

## 依存パッケージ

| パッケージ | 用途 |
|-----------|------|
| wppack/storage | ストレージ抽象化（`StorageAdapterInterface`, `temporaryUploadUrl`, `StorageStreamWrapper`） |
| wppack/s3-storage | S3 アダプタ（`S3StorageAdapter`） |
| wppack/media | WordPress メディア統合（Subscriber 群, `StorageImageEditor`） |
| wppack/hook | WordPress フック統合 |
| wppack/messenger | メッセージバス・ハンドラ基盤（SQS 経由の非同期処理） |
| wppack/kernel | プラグインブートストラップ（`PluginInterface`, `Kernel`） |
| wppack/role | 認可（`#[IsGranted]`） |
| wppack/nonce | CSRF トークン管理（REST API nonce 生成） |
| wppack/rest | REST URL 生成（`RestUrlGenerator`） |
| wppack/asset | アセット管理（`AssetManager`） |
| async-aws/s3 | S3 API（S3StorageAdapter 経由で使用） |

## 名前空間

```
WPPack\Plugin\S3StoragePlugin\
```

## 主要クラス

### S3StoragePlugin

`PluginInterface` 実装。プラグインのエントリポイントとして、サービス登録とコンパイラパス提供を行う。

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

設定済みのとき、`boot()` は `s3://` のストリームラッパーを登録し、EventDispatcher を取得します。Media の Subscriber 群と `AdminAssetSubscriber` は `#[AsEventListener]` で宣言されており、EventDispatcher の生成時にフックへ登録されます。ストレージが未設定なら、これらのサービスは登録されません。

### Attachment 登録

#### AttachmentRegistrar

S3 オブジェクトを WordPress の attachment として冪等に登録するコアロジック。同期（REST API 経由）・非同期（S3 イベント経由）の両方から使用される。

```php
namespace WPPack\Plugin\S3StoragePlugin\Attachment;

final readonly class AttachmentRegistrar
{
    public function __construct(
        private MessageBusInterface $bus,
        private string $prefix,
        private BlogSwitcherInterface $blogSwitcher,
        private AttachmentManager $attachment,
        ?MimeTypesInterface $mimeTypes = null,
        private ?LoggerInterface $logger = null,
    ) {}

    public function register(string $key, ?int $userId = null): ?int;
    public function isResizedImage(string $key): bool;
    public function parseBlogId(string $key): int;
}
```

**`register()` のフロー:**

1. `isResizedImage()` でリサイズ画像をスキップ
2. `parseBlogId()` でマルチサイトのブログ ID を解析
3. `switch_to_blog()` でブログコンテキストを切り替え（マルチサイト時）
4. `findExistingAttachment()` で `_wp_attached_file` メタ検索 → 既存 attachment があれば冪等にスキップ
5. MIME タイプを推定し、`wp_insert_attachment()` で登録
6. `GenerateThumbnailsMessage` をメッセージバスにディスパッチ
7. `restore_current_blog()` で元のコンテキストに復帰（`finally` ブロック）

**リサイズ画像のスキップ:** S3 Event Notification はサムネイル生成時にも発火するため、`isResizedImage()` でリサイズ画像（派生ファイル）を検出してスキップします。以下のパターンにマッチする場合、新しい attachment は作成されません:

| パターン | 例 | 説明 |
|---------|------|------|
| `-{width}x{height}` | `photo-100x200.jpg` | WordPress サムネイル |
| `-scaled` | `photo-scaled.jpg` | WordPress の大画像スケーリング |
| `-rotated` | `photo-rotated.png` | 画像回転 |
| `-e{timestamp}` | `photo-e1234567890.jpg` | 画像編集のタイムスタンプ |

#### RegisterAttachmentController

ブラウザ直接アップロード後の同期 attachment 登録 REST API。

```php
namespace WPPack\Plugin\S3StoragePlugin\Attachment;

#[RestRoute(route: '/s3/register-attachment', methods: HttpMethod::POST, namespace: 'wppack/v1')]
#[IsGranted('upload_files')]
final class RegisterAttachmentController extends AbstractRestController
{
    public function __construct(
        private readonly AttachmentRegistrar $registrar,
        private readonly StorageAdapterInterface $adapter,
        private readonly AttachmentManager $attachment,
        private readonly ?MalwareScanGuard $guard = null,
    ) {}

    /**
     * POST /wp-json/wppack/v1/s3/register-attachment
     *
     * Request: { "key": "2024/01/abc123def-photo.jpg" }
     * Response: wp_prepare_attachment_for_js() 形式（201 Created）
     *
     * Errors:
     *   400 — key パラメータ未指定
     *   403 — key がほかのサイトのアップロード（sites/{id}/ がいまのサイトと違う）
     *   404 — S3 上にファイルが存在しない
     *   500 — attachment 登録失敗
     *
     * マルウェアスキャン有効時:
     *   202 — スキャン待ち { "status": "pending", "key": ..., "retry_after": 2 }（Retry-After ヘッダー付き）
     *   422 — 脅威を検出 { "status": "infected" }（隔離または削除済み）
     *   422 — スキャン不能 { "status": "unscannable" }（UNSUPPORTED / ACCESS_DENIED / FAILED）
     */
    public function __invoke(Request $request): JsonResponse;
}
```

### Pre-signed URL

#### PreSignedUrlGenerator

アップロード先のキー（`{年}/{月}/{16 桁のランダム値}-{サニタイズしたファイル名}`）を決め、ブラウザ用のアップロード手段を生成する。

- `S3StorageAdapter` の場合: `temporaryUploadForm()` で署名付き POST フォームを生成する（`method: POST`）。ポリシーはキーの完全一致、`Content-Type` の完全一致、`content-length-range`（申告されたサイズちょうど）を条件にし、S3 がアップロード時に検証する。
- その他のアダプタ: `temporaryUploadUrl()` の PUT URL にフォールバックする（`method: PUT`）。

PUT のプリサイン URL は `host` ヘッダーしか署名しないため、S3 はアップロード内容の Content-Type やサイズを検証しません。`UploadPolicy` の制限を S3 側で強制するために POST ポリシーを使います。

```php
namespace WPPack\Plugin\S3StoragePlugin\PreSignedUrl;

final class PreSignedUrlGenerator
{
    public function __construct(
        private readonly StorageAdapterInterface $storage,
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

REST API エンドポイント。認証済みユーザーに Pre-signed URL を発行する。

```php
namespace WPPack\Plugin\S3StoragePlugin\PreSignedUrl;

final class PreSignedUrlController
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
     * (wp_check_filetype()); otherwise 400. content_type is the type
     * WordPress gives the extension, not the one the browser sent, and S3
     * stores the file with it.
     */
    public function __invoke(Request $request): JsonResponse;
}
```

#### UploadPolicy

ファイルタイプ・サイズの制限ポリシー。WordPress の許可ファイルタイプと連動する。

```php
namespace WPPack\Plugin\S3StoragePlugin\PreSignedUrl;

final class UploadPolicy
{
    public function isAllowedType(string $contentType): bool;
    public function isAllowedSize(int $contentLength): bool;
    public function getMaxFileSize(): int;
    /** @return list<string> */
    public function getAllowedMimeTypes(): array;
}
```

### S3 イベント処理

#### S3ObjectCreatedHandler

S3 オブジェクト作成イベントを処理し、`AttachmentRegistrar` に委譲する薄いアダプタ。

```php
namespace WPPack\Plugin\S3StoragePlugin\Handler;

#[AsMessageHandler]
final readonly class S3ObjectCreatedHandler
{
    public function __construct(
        private AttachmentRegistrar $registrar,
    ) {}

    public function __invoke(S3ObjectCreatedMessage $message): void
    {
        $this->registrar->register($message->key);
    }
}
```

#### GenerateThumbnailsHandler

Lambda 上でサムネイル画像を生成する。`get_attached_file()` → stream wrapper 経由で S3 からダウンロード、`StorageImageEditor` でリサイズ、stream wrapper 経由で S3 に書き戻します。

```php
namespace WPPack\Plugin\S3StoragePlugin\Handler;

#[AsMessageHandler]
final readonly class GenerateThumbnailsHandler
{
    public function __construct(
        private BlogSwitcherInterface $blogSwitcher,
        private AttachmentManager $attachment,
        private ?LoggerInterface $logger = null,
    ) {}

    public function __invoke(GenerateThumbnailsMessage $message): void;
}
```

#### MalwareScanResultHandler

GuardDuty のスキャン結果イベント（`MalwareScanResultMessage`）を処理する。イベント中のスキャン結果は信用せず、`MalwareScanGuard` がオブジェクトのタグを読み直して判定する。クリーンなら `AttachmentRegistrar` で登録し、脅威があれば設定に従って隔離または削除する。スキャンが無効な場合や別バケットのイベントは無視する。

#### S3EventNormalizer

S3 Event Notification JSON を `S3ObjectCreatedMessage` / `S3ObjectRemovedMessage` に、EventBridge の GuardDuty イベント（`source: aws.guardduty`、`detail-type: GuardDuty Malware Protection Object Scan Result`）を `MalwareScanResultMessage` にパースする。

```php
namespace WPPack\Plugin\S3StoragePlugin\Message;

final class S3EventNormalizer
{
    /** @return list<S3ObjectCreatedMessage|S3ObjectRemovedMessage|MalwareScanResultMessage> */
    public function normalize(array $event): array;
}
```

### 管理画面アセット

#### AdminAssetSubscriber

管理画面で `s3-upload.js` をエンキューし、フロントエンドに必要な設定を注入する。`media-upload` または `media-views` スクリプトが読み込まれている場合のみエンキューされる。

WordPress 7.2 以降、HTTPS（または localhost）でクロスオリジン分離された Chromium 系ブラウザでは、`media-frame-upload.js` がメディアライブラリのグリッドとメディアモーダルのアップロードを横取りし、クライアントサイドのメディア処理パイプライン（REST `/wp/v2/media` → `/sideload` → `/finalize`）に流す。このパイプラインはファイルを PHP 経由で送るため、ブラウザ直接アップロードとその POST ポリシーを通らない。`keepMediaFramesOnDirectUpload()` は `wp_enqueue_media` アクション（`wp_enqueue_media()` が `media-frame-upload` をエンキューした直後に発火する）でこのスクリプトをデキューし、メディアフレームのアップロードを `wp.Uploader` に戻す。ブロックエディター自身のクライアントサイド処理と「新規メディアファイルを追加」画面には手を入れない（これらは従来どおりサーバー経由で S3 に保存される）。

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

`wp_add_inline_script` で以下の設定オブジェクトを注入します:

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

`wp.Uploader.prototype.init` をラップし、WordPress 標準のアップロードフローを S3 直接アップロードにインターセプトする。

**主要関数:**

| 関数 | 役割 |
|------|------|
| `getPresignedUrl(nativeFile)` | アップロード先（S3 では POST フォームの URL と fields）を fetch で取得 |
| `putToS3(up, file, nativeFile, presigned)` | XMLHttpRequest で S3 に送信（S3 は FormData の POST、それ以外は PUT。プログレストラッキング付き） |
| `registerAttachment(key, startedAt)` | REST API で attachment を同期登録（スキャン中の 202 は最長 5 分まで再試行） |
| `completeUpload(up, file, attachment)` | plupload の `FileUploaded` イベント発火・次ファイル処理 |
| `triggerError(up, file, message)` | plupload の `Error` イベント発火 |
| `startNextFile(up)` | キュー内の次ファイル処理または `UploadComplete` 発火 |

### マルチサイト対応

AttachmentRegistrar はマルチサイト環境を自動検出します:

1. キーのアップロードパスより後ろが `sites/{blog_id}/` で始まるかを見る
2. `switch_to_blog()` でブログコンテキストを切り替え
3. 該当ブログの attachment として登録
4. `restore_current_blog()` で元に戻す（`finally` ブロックで保証）

```
uploads/2024/01/photo.jpg         → blog_id: 1（メインサイト）
uploads/sites/2/2024/01/photo.jpg → blog_id: 2
sites/3/2024/01/photo.jpg         → blog_id: 3（アップロードパスからの相対キー）
```

サブサイトでのブラウザ直接アップロードは、WordPress と同じく `sites/{blog_id}/` の下に置きます（Pre-signed URL の `key` が `sites/2/2024/01/...` になる）。登録 API は、いまのサイトのアップロードのキーだけを受け付けます。ほかのサイトのキーは 403 です。

### S3StorageConfiguration

ストレージ接続の設定。DSN 文字列または wp_options から設定を読み込み、`StorageConfiguration`（Media コンポーネント）に変換可能。

```php
namespace WPPack\Plugin\S3StoragePlugin\Configuration;

final readonly class S3StorageConfiguration
{
    public const OPTION_NAME = 'wppack_storage';

    public static function fromEnvironmentOrOptions(): self;
    public static function hasConfiguration(): bool;
    public static function parseDsn(string $dsn): array;
    public function toStorageConfiguration(): StorageConfiguration;
}
```

**設定の優先順位:**

1. `STORAGE_DSN` 定数または環境変数（最優先）
2. `wp_options`（`wppack_storage`）のプライマリストレージ DSN

**DSN 形式:**

```
s3://accessKey:secretKey@bucket?region=ap-northeast-1
```

- `accessKey:secretKey` — AWS 認証情報（省略可。省略時は IAM ロール等を使用）
- `bucket` — S3 バケット名
- `region` — AWS リージョン（省略時は `us-east-1`）
- `endpoint` — カスタムエンドポイントの URL（省略可。MinIO や Cloudflare R2 など S3 互換ストレージ向け）

## 設定

### 設定 UI

Settings → Storage（`/wp-admin/options-general.php?page=wppack-storage`）から GUI で設定できます。

- **マルチプロバイダ対応**: S3, Azure Blob Storage, Google Cloud Storage, Local Filesystem
- **プライマリストレージ**: WordPress メディアアップロードに使用するストレージを選択
- **アップロードパス**: ファイルのキープレフィックス（デフォルト: `wp-content/uploads`）
- **CDN URL**: ファイルの公開 URL に使用する CDN ベース URL

- **マルウェアスキャン**: GuardDuty のスキャン結果を公開の条件にするか、感染ファイルの扱い、隔離先プレフィックス

定数/環境変数で設定されたストレージは読み取り専用として表示され、UI から編集できません。

マルチサイトでは、設定はネットワーク全体で 1 つです（ネットワークオプション）。すべてのサイトのアップロードが同じストレージに置かれるためです。設定画面はネットワーク管理画面（Settings → Storage）に置かれ、変更には `manage_network_options` 権限が必要です。サイトの管理者は変更できません。以前の版でサイトごとに保存した設定は読まれないため、ネットワーク管理画面で保存し直してください。

### 環境変数 / 定数

```bash
# ストレージ DSN（定数または環境変数）
STORAGE_DSN=s3://AKIAIOSFODNN7EXAMPLE:wJalrXUtnFEMI@my-bucket?region=ap-northeast-1

# アップロードパス（オプション）
WPPACK_STORAGE_UPLOADS_PATH=wp-content/uploads
```

環境変数が設定されている場合、設定画面で保存した設定より優先されます。AWS 認証情報は IAM ロールを使用する場合は DSN から省略できます:

```bash
STORAGE_DSN=s3://my-bucket?region=ap-northeast-1
```

## マルウェアスキャン（GuardDuty Malware Protection for S3）

[Amazon GuardDuty Malware Protection for S3](https://docs.aws.amazon.com/guardduty/latest/ug/gdu-malware-protection-s3.html) は、保護対象のバケットに新しく置かれたオブジェクトをスキャンし、結果をオブジェクトタグ `GuardDutyMalwareScanStatus` に書き込みます。値は `NO_THREATS_FOUND` / `THREATS_FOUND` / `UNSUPPORTED` / `ACCESS_DENIED` / `FAILED` のいずれかです。スキャン結果は EventBridge のイベント（`GuardDuty Malware Protection Object Scan Result`）としても送られます。

このプラグインでマルウェアスキャンを有効にすると、ブラウザ直接アップロードされたオブジェクトは `NO_THREATS_FOUND` のタグが付くまで attachment として登録されません。デフォルトは無効です。

### 判定

`MalwareScanGuard` がオブジェクトのタグ（`GetObjectTagging`）を読み、次のように判定します。タグが唯一の判断材料で、スキャン結果イベントは「もう一度確認する」きっかけとしてだけ使います。

| タグ | 判定（`MalwareScanVerdict`） | 動作 |
|------|---------------------------|------|
| なし | `pending` | 登録しない。REST API は `202` を返し、ブラウザが再試行 |
| `NO_THREATS_FOUND` | `clean` | 登録する |
| `THREATS_FOUND` | `infected` | 設定に従い隔離（移動）または削除し、`422` を返す |
| `UNSUPPORTED` / `ACCESS_DENIED` / `FAILED`（未知の値を含む） | `unscannable` | 登録せず、オブジェクトは残して警告ログを出す。`422` を返す |
| オブジェクトがない | `missing` | `404` |

隔離はオブジェクトを `{隔離先プレフィックス}{元のキー}`（例: `quarantine/wp-content/uploads/2026/12/...`）へ `CopyObject` で移し、元を削除します。タグも一緒にコピーされます。隔離先プレフィックスはアップロードパスの外である必要があります。設定画面では保存時に検証します。定数や環境変数でアップロードパスの内側を指定した場合は、隔離しても配信されてしまうため、隔離の代わりに削除します。同じファイルをブラウザの再確認とスキャン結果イベントが同時に隔離しようとした場合は、先に移した側の結果を使い、後の側もエラーにせず `infected` を返します。

### 登録の経路

```
Browser → S3 (POST) ─┬─ RegisterAttachmentController
                     │     → MalwareScanGuard: pending → 202（再試行）/ clean → 登録 / infected → 隔離・削除
                     │
                     ├─ S3 Event Notification → S3ObjectCreatedHandler
                     │     → MalwareScanGuard: clean でなければ何もしない（通常はまだ pending）
                     │
                     └─ GuardDuty → EventBridge → SQS → MalwareScanResultHandler
                           → MalwareScanGuard: clean → 登録 / infected → 隔離・削除
```

いずれの経路も `AttachmentRegistrar` が冪等なので、同じオブジェクトが複数回処理されても attachment は 1 件です。ブラウザがスキャン完了前に閉じられても、スキャン結果イベントの経路で登録されます。

### 設定

| 項目 | wp_options（`wppack_storage.malwareScan`） | 定数 / 環境変数 | デフォルト |
|------|-----------------------------------------|----------------|-----------|
| 有効化 | `enabled` | `WPPACK_STORAGE_MALWARE_SCAN`（`true` / `false`） | `false` |
| 感染ファイルの扱い | `infectedAction` | `WPPACK_STORAGE_MALWARE_SCAN_INFECTED_ACTION`（`quarantine` / `delete`） | `quarantine` |
| 隔離先プレフィックス | `quarantinePrefix` | `WPPACK_STORAGE_MALWARE_SCAN_QUARANTINE_PREFIX` | `quarantine/` |

定数または環境変数で設定した項目は設定画面で読み取り専用になります。

### AWS 側の準備

1. バケットに GuardDuty の Malware Protection プランを作成し、**タグ付け（Tagging）を有効**にします。保護対象のプレフィックスを絞る場合は、アップロードパスを含めます。
2. スキャン結果イベントで登録するには、EventBridge ルールで GuardDuty のイベントを SQS キューへ送り、Messenger で処理します。

   ```json
   {
       "source": ["aws.guardduty"],
       "detail-type": ["GuardDuty Malware Protection Object Scan Result"]
   }
   ```

   SQS メッセージの本文（EventBridge イベント）を `S3EventNormalizer::normalize()` に渡すと `MalwareScanResultMessage` が得られます。
3. WordPress の IAM ロールには、既存の権限に加えて `s3:GetObjectTagging` が必要です。隔離を使う場合は、移動元の `s3:GetObject` / `s3:GetObjectTagging` / `s3:DeleteObject` と、隔離先への `s3:PutObject` / `s3:PutObjectTagging` も必要です。

### スキャン前・感染オブジェクトを配信しない

プラグインはスキャンを通過していないオブジェクトを attachment として登録しないため、WordPress がその URL を出すことはありません。ただし、バケットや CloudFront からキーを直接指定して取得されることは防げません。AWS が推奨するタグベースのアクセス制御で、クリーンでないオブジェクトの取得を拒否してください。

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

GuardDuty のロールはスキャンのためにオブジェクトを読む必要があり、WordPress のロールは隔離（`CopyObject`）のために読む必要があるため、拒否の対象から外しています。

### 制限事項

- 判定の対象はブラウザ直接アップロードと S3 イベントの経路です。WordPress 標準のアップロード（PHP 経由、サイドロード）やサムネイル生成で書き込まれたファイルは、GuardDuty にスキャンされますが登録は待ちません。上記のバケットポリシーで配信は止まります。
- `UNSUPPORTED`（暗号化方式やサイズ上限によるスキャン対象外）や `FAILED` のファイルは登録されず、バケットに残ります。必要に応じて管理者が確認してください。
- スキャン開始前のタグなし状態と、GuardDuty が保護していないバケットとは区別できません。保護プランなしで有効にすると、すべてのアップロードが `pending` のままになります。

## S3 CORS 設定

ブラウザから S3 への直接アップロード（POST フォーム、S3 以外のストレージでは PUT）を行うには、S3 バケットに CORS 設定が必要です:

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

> **注意**: `AllowedOrigins` には WordPress サイトのオリジンを指定してください。`"*"` はセキュリティ上推奨しません。

AWS CLI での設定例:

```bash
aws s3api put-bucket-cors --bucket my-wordpress-media --cors-configuration file://cors.json
```

## 使用例

### ブラウザ直接アップロード（JavaScript）

`s3-upload.js` が自動的に WordPress のアップロードフローをインターセプトするため、通常は手動実装は不要です。カスタム実装が必要な場合:

```javascript
// 1. Pre-signed URL を取得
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

// 2. S3 に直接アップロード（fields をすべて送り、ファイルは最後に "file" として送る）
if (method === 'POST') {
    const form = new FormData();
    Object.entries(fields).forEach(([name, value]) => form.append(name, value));
    form.append('file', file);
    await fetch(url, { method: 'POST', body: form });
} else {
    await fetch(url, { method: 'PUT', headers: { 'Content-Type': content_type }, body: file });
}

// 3. Attachment を同期登録
const regResponse = await fetch('/wp-json/wppack/v1/s3/register-attachment', {
    method: 'POST',
    headers: {
        'Content-Type': 'application/json',
        'X-WP-Nonce': wpApiSettings.nonce,
    },
    body: JSON.stringify({ key }),
});

const attachment = await regResponse.json();
// 202 の場合はマルウェアスキャン待ち。retry_after 秒後に同じリクエストを再送する
// attachment は wp_prepare_attachment_for_js() 形式
// { id, title, filename, url, type, subtype, width, height, ... }
```

### PHP からのアップロード

```php
use WPPack\Component\Storage\Adapter\StorageAdapterInterface;

$adapter = $container->get(StorageAdapterInterface::class);
// アダプタのルートはアップロードパス: S3 のキーは uploads/2024/01/document.pdf
$adapter->write(
    path: '2024/01/document.pdf',
    contents: file_get_contents($localPath),
    metadata: ['Content-Type' => 'application/pdf'],
);
```

### CDN URL の解決

```php
use WPPack\Component\Media\Storage\UrlResolver;

$resolver = $container->get(UrlResolver::class);

// CDN_URL が設定されていれば CDN URL を返す
// 未設定の場合は S3 直接 URL を返す
// キーはアップロードパスからの相対パス。URL にはアダプタがアップロードパスを入れる
$url = $resolver->resolve('2024/01/photo.jpg');
// => https://cdn.example.com/uploads/2024/01/photo.jpg
```

## テスト

ブラウザ直接アップロードとマルウェアスキャンの統合テスト（`tests/Integration/DirectUploadEmulatorTest.php`）は [AWS Emulator](https://github.com/aws/aws-emulator) に対して実行します。エミュレーターの環境変数がない場合はスキップされます。

```bash
bin/test-services up
eval "$(bin/test-services env)"
vendor/bin/phpunit src/Plugin/S3StoragePlugin/tests
```

テストは実際のフローを通します: `PreSignedUrlController` でフォームを発行 → HTTP クライアントでエミュレーターへ POST → `RegisterAttachmentController` で登録し、オブジェクトと attachment を確認します。ポリシー違反（サイズ超過・不足、Content-Type、キー）がエミュレーターに拒否されることも確認します。エミュレーターは GuardDuty Malware Protection プランを作成でき、保護したバケットのオブジェクトをスキャンしてタグを付けます（EICAR テストファイルは `THREATS_FOUND`）。保護していないバケットでは、テストがタグを書き込んでスキャン結果を再現します。エミュレーターは署名を検証しない（`--auth off`）ため、署名の正しさは単体テストで確認しています。また EventBridge から SQS への配送は行われないため、スキャン結果イベントの経路はハンドラーを直接呼び出して確認しています。

## 関連ドキュメント

- [Storage コンポーネント](../components/storage/README.md)
- [StorageStreamWrapper](../components/storage/stream-wrapper.md)
- [S3Storage Bridge](../components/storage/s3-storage.md)
- [Media Storage 連携](../components/media/storage.md)
