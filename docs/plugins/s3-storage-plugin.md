# S3StoragePlugin

WordPress のメディアストレージを Amazon S3 に置き換えるプラグイン。署名付き POST フォームによるブラウザ直接アップロードと、SQS 経由の非同期 attachment 登録を提供する。Amazon GuardDuty Malware Protection for S3 でスキャンし、クリーンなファイルだけをアップロードパスへ移すこともできる。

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
- **マルウェアスキャン連携**: ブラウザ直接アップロードをアップロードパスの外（ステージング用プレフィックス）に置き、GuardDuty Malware Protection for S3 のスキャン結果タグがクリーンなものだけをアップロードパスへ移して登録（オプション、デフォルト無効）

## アーキテクチャ

### レイヤー構成

```
S3StoragePlugin（薄いレイヤー）
├── S3StoragePlugin.php              ← PluginInterface 実装（エントリポイント）
├── Attachment/
│   ├── AttachmentRegistrar          ← 冪等な attachment 登録（同期・非同期共用）
│   ├── RegistrationLock             ← 登録の排他（オプションテーブルの行によるロック）
│   └── RegisterAttachmentController ← 同期登録 REST API
├── Subscriber/
│   └── AdminAssetSubscriber         ← 管理画面 JS エンキュー
├── assets/js/
│   └── s3-upload.js                 ← wp.Uploader インターセプター
├── Configuration/
│   └── S3StorageConfiguration       ← S3 固有設定、環境変数から生成
├── MalwareScan/
│   ├── MalwareScanConfiguration     ← マルウェアスキャン設定（デフォルト無効）、ステージング用プレフィックスの検証
│   ├── MalwareScanConfigurationException ← 設定不備によるアップロード停止
│   ├── MalwareScanGuard             ← スキャン結果タグの判定、ステージングからの昇格、感染ファイルの隔離・削除
│   ├── MalwareScanObjectStoreInterface ← タグ読み取り・移動・削除の抽象
│   ├── S3MalwareScanObjectStore     ← GetObjectTagging / CopyObject（タグごと）/ DeleteObject 実装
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
│   ├── S3ObjectCreatedHandler       ← AttachmentRegistrar に委譲する薄いアダプタ（スキャン有効時は登録しない）
│   ├── MalwareScanResultHandler     ← スキャン完了後の昇格・登録・隔離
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
      （マルウェアスキャン有効時はステージング用プレフィックスの下へ）
  → REST API (RegisterAttachmentController) → 同期 attachment 登録
      （マルウェアスキャン有効時はスキャン完了まで 202 → 再試行、クリーンならアップロードパスへ移して登録）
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

マルウェアスキャンが有効な場合、`S3ObjectCreatedHandler` は何も登録しません。ブラウザ直接アップロードはステージング用プレフィックスに置かれ、スキャン結果イベント（`MalwareScanResultHandler`）またはブラウザの再試行がアップロードパスへ移して登録します（[マルウェアスキャン](#マルウェアスキャンguardduty-malware-protection-for-s3) を参照）。

ブラウザ直接アップロード後に S3 Event Notification が到達した場合、`AttachmentRegistrar` の重複検出（`_wp_attached_file` メタ検索）により冪等にスキップされます。検索と挿入は `RegistrationLock` の中で行うため、同時に登録しても attachment は 1 件です。

### ファイルアクセスフロー

```
WordPress コア / プラグイン
    │
    ├─ get_attached_file($id)
    │     → Media: AttachmentSubscriber
    │     → s3://bucket/uploads/2024/01/photo.jpg
    │
    ├─ file_exists() / file_get_contents() / fopen()
    │     → Storage: StorageStreamWrapper (s3:// プロトコル)
    │     → Storage: S3StorageAdapter
    │     → Amazon S3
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
    public function getCompilerPasses(): array;  // RegisterHookSubscribersPass, RegisterRestControllersPass
}
```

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
        private readonly ?LoggerInterface $logger = null,
    ) {}

    /**
     * POST /wp-json/wppack/v1/s3/register-attachment
     *
     * Request: { "key": "2024/01/abc123def-photo.jpg" }（アップロードパスからの相対パス）
     *          { "key": "malware-scan-staging/wp-content/uploads/2024/01/abc123def-photo.jpg" }（スキャン有効時のステージングのキー）
     * Response: wp_prepare_attachment_for_js() 形式（201 Created）
     *
     * Errors:
     *   400 — key パラメータ未指定、不正なキー（空・`.`・`..` のセグメントなど）、アップロードパスのファイルでないステージングのキー
     *   404 — S3 上にファイルが存在しない
     *   500 — attachment 登録失敗
     *
     * マルウェアスキャン有効時:
     *   202 — スキャン待ち { "status": "pending", "key": ..., "retry_after": 2 }（Retry-After ヘッダー付き）
     *   422 — 脅威を検出 { "status": "infected" }（隔離または削除済み）
     *   422 — スキャン不能 { "status": "unscannable" }（UNSUPPORTED / ACCESS_DENIED / FAILED）
     *   503 — マルウェアスキャンの設定不備（ステージング用プレフィックスがアップロードパスの内側など）
     *
     * ステージングのキーは、クリーンならアップロードパスへ移し、最終キーで登録する（201）
     */
    public function __invoke(Request $request): JsonResponse;
}
```

### Pre-signed URL

#### PreSignedUrlGenerator

アップロード先のキー（`{年}/{月}/{16 桁のランダム値}-{サニタイズしたファイル名}`）を決め、ブラウザ用のアップロード手段を生成する。マルウェアスキャンが有効な場合は、キーをステージング用プレフィックスの下（`{ステージング用プレフィックス}{アップロードパス}/{年}/{月}/...`）にし、`S3StorageAdapter::withPrefix('')` でそのフルキーのフォームを発行する。設定が不正な場合や、キーを固定できない S3 以外のストレージの場合は `MalwareScanConfigurationException` を投げる（コントローラーは `503`）。

- `S3StorageAdapter` の場合: `temporaryUploadForm()` で署名付き POST フォームを生成する（`method: POST`）。ポリシーはキーの完全一致、`Content-Type` の完全一致、`content-length-range`（申告されたサイズちょうど）を条件にし、S3 がアップロード時に検証する。
- その他のアダプタ: `temporaryUploadUrl()` の PUT URL にフォールバックする（`method: PUT`）。

PUT のプリサイン URL は `host` ヘッダーしか署名しないため、S3 はアップロード内容の Content-Type やサイズを検証しません。`UploadPolicy` の制限を S3 側で強制するために POST ポリシーを使います。

```php
namespace WPPack\Plugin\S3StoragePlugin\PreSignedUrl;

final class PreSignedUrlGenerator
{
    public function __construct(
        private readonly StorageAdapterInterface $storage,
        private readonly ?MalwareScanGuard $guard = null,
    ) {}

    /** @throws MalwareScanConfigurationException */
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
     *          （スキャン有効時は "malware-scan-staging/wp-content/uploads/2024/01/a1b2c3d4e5f6a7b8-photo.jpg"）
     *   "expires_in": 3600,
     *   "method": "POST",
     *   "fields": { "key": "wp-content/uploads/2024/01/...", "Content-Type": "image/jpeg",
     *               "x-amz-algorithm": "AWS4-HMAC-SHA256", "x-amz-credential": "...",
     *               "x-amz-date": "...", "Policy": "...", "X-Amz-Signature": "..." }
     * }
     *
     * Errors: 400 — パラメータ不正・ポリシー違反 / 503 — マルウェアスキャンの設定不備（エラーログを出す）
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

S3 オブジェクト作成イベントを処理し、`AttachmentRegistrar` に委譲する薄いアダプタ。別バケットのイベントは無視する。マルウェアスキャンが有効な間は何も登録しない（ステージングのオブジェクトはまだスキャンされておらず、昇格したコピーは昇格した側が登録するため）。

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

GuardDuty のスキャン結果イベント（`MalwareScanResultMessage`）を処理する。イベント中のスキャン結果は信用せず、`MalwareScanGuard` がオブジェクトのタグを読み直して判定する。ステージングのキーはクリーンならアップロードパスへ移して最終キーで登録し、アップロードパスのキーはクリーンならそのまま登録する。脅威があれば設定に従って隔離または削除する。スキャンが無効な場合、別バケットのイベント、どちらのプレフィックスにもないキー（隔離先など）は無視し、設定不備のときはエラーログを出して何もしない。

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

#[AsHookSubscriber]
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

    #[AdminEnqueueScriptsAction]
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

1. S3 キーのパスから `/sites/{blog_id}/` パターンを解析
2. `switch_to_blog()` でブログコンテキストを切り替え
3. 該当ブログの attachment として登録
4. `restore_current_blog()` で元に戻す（`finally` ブロックで保証）

```
uploads/2024/01/photo.jpg         → blog_id: 1（メインサイト）
uploads/sites/2/2024/01/photo.jpg → blog_id: 2
uploads/sites/3/2024/01/photo.jpg → blog_id: 3
```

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

- **マルウェアスキャン**: GuardDuty のスキャン結果を公開の条件にするか、ステージング用プレフィックス、感染ファイルの扱い、隔離先プレフィックス。設定が不正なとき（定数や環境変数によるものを含む）はエラーを表示

定数/環境変数で設定されたストレージは読み取り専用として表示され、UI から編集できません。

### 環境変数 / 定数

```bash
# ストレージ DSN（定数または環境変数）
STORAGE_DSN=s3://AKIAIOSFODNN7EXAMPLE:wJalrXUtnFEMI@my-bucket?region=ap-northeast-1

# アップロードパス（オプション）
WPPACK_STORAGE_UPLOADS_PATH=wp-content/uploads
```

環境変数が設定されている場合、wp_options の設定より優先されます。AWS 認証情報は IAM ロールを使用する場合は DSN から省略できます:

```bash
STORAGE_DSN=s3://my-bucket?region=ap-northeast-1
```

## マルウェアスキャン（GuardDuty Malware Protection for S3）

[Amazon GuardDuty Malware Protection for S3](https://docs.aws.amazon.com/guardduty/latest/ug/gdu-malware-protection-s3.html) は、保護対象のバケット（またはプレフィックス）に新しく置かれたオブジェクトをスキャンし、結果をオブジェクトタグ `GuardDutyMalwareScanStatus` に書き込みます。値は `NO_THREATS_FOUND` / `THREATS_FOUND` / `UNSUPPORTED` / `ACCESS_DENIED` / `FAILED` のいずれかです。スキャン結果は EventBridge のイベント（`GuardDuty Malware Protection Object Scan Result`）としても送られます。

このプラグインでマルウェアスキャンを有効にすると、ブラウザ直接アップロードのファイルはまずアップロードパスの外にあるステージング用プレフィックスに置かれ、`NO_THREATS_FOUND` のタグが付いてからアップロードパスへ移されます。スキャン前のファイルや感染ファイルがアップロードパスに置かれることはありません。デフォルトは無効です。無効のときは従来どおり、最終的なキーへ直接アップロードします。

### 流れ

```
Browser ── PreSignedUrlController
             POST ポリシーのキーを {ステージング用プレフィックス}{アップロードパス}/{年}/{月}/{名前} に固定
        ── S3 へ POST（ステージング用プレフィックスの下へ）
                │
                └─ GuardDuty がスキャンしてタグを付ける
        ── RegisterAttachmentController（ブラウザが再試行）─┐
GuardDuty → EventBridge → SQS → MalwareScanResultHandler ─┴─ MalwareScanGuard::promote()
             タグなし           → 202（ステージングに残す）
             NO_THREATS_FOUND  → CopyObject（タグ・メタデータごと）で最終キーへ → ステージングのオブジェクトを削除 → 最終キーで attachment 登録
             THREATS_FOUND     → ステージングのオブジェクトを隔離（移動）または削除 → 422
             UNSUPPORTED など  → ステージングに残して警告ログ → 422
```

例: アップロードパスが `wp-content/uploads` なら、`malware-scan-staging/wp-content/uploads/2026/12/0123456789abcdef-photo.jpg` へアップロードされ、クリーンなら `wp-content/uploads/2026/12/0123456789abcdef-photo.jpg` へ移されます。最終キーはステージングのキーからプレフィックスを除いたもので、`_wp_attached_file` は `2026/12/0123456789abcdef-photo.jpg` になります。

`presigned-url` のレスポンスの `key` は、スキャン有効時はステージングのキー（バケットのルートからのフルパス）です。クライアントはこの `key` をそのまま `register-attachment` に送ります。`s3-upload.js` は変更なしで動き、登録される attachment は最終キーを指します。

### 判定

`MalwareScanGuard` がオブジェクトのタグ（`GetObjectTagging`）を読み、次のように判定します。タグが唯一の判断材料で、スキャン結果イベントは「もう一度確認する」きっかけとしてだけ使います。

| タグ | 判定（`MalwareScanVerdict`） | 動作 |
|------|---------------------------|------|
| なし | `pending` | ステージングに残す。REST API は `202` を返し、ブラウザが再試行 |
| `NO_THREATS_FOUND` | `clean` | 最終キーへ移して登録する |
| `THREATS_FOUND` | `infected` | 設定に従いステージングのオブジェクトを隔離または削除し、`422` を返す |
| `UNSUPPORTED` / `ACCESS_DENIED` / `FAILED`（未知の値を含む） | `unscannable` | 登録せず、ステージングに残して警告ログを出す。`422` を返す |
| オブジェクトがない | `missing` | `404` |

隔離はオブジェクトを `{隔離先プレフィックス}{最終キー}`（例: `quarantine/wp-content/uploads/2026/12/...`）へ `CopyObject` で移し、元を削除します。タグも一緒にコピーされます。隔離先プレフィックスがアップロードパスの内側にある場合（定数や環境変数で指定した場合）は、隔離しても配信されてしまうため、隔離の代わりに削除します。

### 競合と冪等性

ブラウザの再試行（`RegisterAttachmentController`）とスキャン結果イベント（`MalwareScanResultHandler`）は、同じファイルを同時に移そうとすることがあります。

- `promote()` はコピーしてからステージングのオブジェクトを削除します。そのため、ステージングのオブジェクトがなくなっていれば、最終キーのオブジェクト（または隔離先のオブジェクト）が結果を表します。最終キーにあればそのタグで判定して（通常はコピーされた `NO_THREATS_FOUND`）最終キーを登録し、隔離先にあれば `infected` を返します。タグを読んだ後に相手が先に移した場合（`CopyObject` が `NoSuchKey`）も同じです。両方がコピーした場合も同じ内容で上書きされるだけです。
- `AttachmentRegistrar` は「既存 attachment の検索 → 挿入」を `RegistrationLock` の中で行います。ロックは `WP_Upgrader::create_lock()` と同じく、オプションテーブルへの `INSERT IGNORE`（`option_name` の一意制約）で取ります。同じキーを同時に登録しても attachment は 1 件です。ロックを持ったプロセスが落ちた場合は 60 秒で引き継ぎ、10 秒待っても取れなければ既存の attachment を返します。サムネイル生成メッセージは、挿入した側だけがロックの外で送ります。
- スキャンが有効な間、`S3ObjectCreatedHandler` は何も登録しません。ステージングのオブジェクトはイベントの時点ではまだスキャンされておらず、昇格で作られる最終キーのコピーは昇格した側が（ブラウザ経由ならアップロードしたユーザーを投稿者として）登録するためです。

### register-attachment が受け付けるキー

- スキャン有効時、ステージング用プレフィックスで始まるキーは昇格の対象です。プレフィックスを除いた最終キーがアップロードパスの下にない場合は `400` を返します。ユーザーが任意のキー（例: `malware-scan-staging/wp-config.php`）をアップロードパスへ移させることはできません。
- それ以外のキーはアップロードパスからの相対パスとして扱います（ストレージアダプタがアップロードパスを付けるため、アップロードパスの外は指せません）。隔離先のキーなどを送っても、アップロードパスの下で探すだけです。
- 空のセグメント、`.` / `..` のセグメント、バックスラッシュ、制御文字を含むキーは `400` です。
- 権限チェック（`upload_files`）はこれまでどおりです。

### 設定

| 項目 | wp_options（`wppack_storage.malwareScan`） | 定数 / 環境変数 | デフォルト |
|------|-----------------------------------------|----------------|-----------|
| 有効化 | `enabled` | `WPPACK_STORAGE_MALWARE_SCAN`（`true` / `false`） | `false` |
| ステージング用プレフィックス | `stagingPrefix` | `WPPACK_STORAGE_MALWARE_SCAN_STAGING_PREFIX` | `malware-scan-staging/` |
| 感染ファイルの扱い | `infectedAction` | `WPPACK_STORAGE_MALWARE_SCAN_INFECTED_ACTION`（`quarantine` / `delete`） | `quarantine` |
| 隔離先プレフィックス | `quarantinePrefix` | `WPPACK_STORAGE_MALWARE_SCAN_QUARANTINE_PREFIX` | `quarantine/` |

定数または環境変数で設定した項目は設定画面で読み取り専用になります。プレフィックスはバケットのルートからのパスで、前後のスラッシュは正規化されます。

ステージング用プレフィックスは、スキャンが有効なとき次の条件を満たす必要があります（`MalwareScanConfiguration::validate()`）。

- S3 のキーで安全な文字（英数字と `!_.*'()/-`）だけで構成される
- アップロードパスの外にある（アップロードパスを含んでもいけない。アップロードパスがバケットのルートの場合は外側がないため不可）
- 感染ファイルを隔離する設定のとき、隔離先プレフィックスと重ならない（どちらかがもう一方を含まない）

設定画面では保存時に、定数を含めた保存後の設定で検証し、条件を満たさなければ保存しません。定数や環境変数だけが原因の問題（画面から直せないもの）は保存を止めず、画面にエラーとして表示します（`GET /wppack/v1/storage/settings` の `malwareScanError`）。

定数や環境変数の値が条件を満たさない場合は、安全側に倒して（fail closed）次のように動きます。

- `presigned-url` はアップロードフォームを発行せず `503` を返し、エラーログを出します
- `register-attachment` も `503` を返し、昇格しません。`MalwareScanResultHandler` はエラーログを出して何もしません

既定のプレフィックスへ黙って切り替えると、保護プランやライフサイクルルールが対象にしていないプレフィックスへアップロードされてスキャンされないおそれがあります。スキャンなしでアップロードパスへ直接置くと、スキャンを有効にした意味がなくなります。どちらも避けるため、設定が直るまでブラウザ直接アップロードを止めます。

### AWS 側の準備

1. バケットに GuardDuty の Malware Protection プランを作成し、**タグ付け（Tagging）を有効**にします。保護対象のプレフィックスを絞る場合は、**ステージング用プレフィックスを必ず含めます**。

   ```json
   {
       "protectedResource": {
           "s3Bucket": {
               "bucketName": "my-bucket",
               "objectPrefixes": ["malware-scan-staging/"]
           }
       },
       "actions": { "tagging": { "status": "ENABLED" } }
   }
   ```

   アップロードパスも保護対象に含めると、PHP 経由のアップロードやサムネイルもスキャンされます（下記のバケットポリシーを使う場合は必要）。その場合、昇格で作られるコピーも再スキャンされるため、スキャン量はおよそ倍になります。

2. スキャン結果イベントで昇格・登録するには、EventBridge ルールで GuardDuty のイベントを SQS キューへ送り、Messenger で処理します。

   ```json
   {
       "source": ["aws.guardduty"],
       "detail-type": ["GuardDuty Malware Protection Object Scan Result"]
   }
   ```

   SQS メッセージの本文（EventBridge イベント）を `S3EventNormalizer::normalize()` に渡すと `MalwareScanResultMessage` が得られます。ステージング用プレフィックスにもアップロードパスにもないキー（隔離先など）の結果は無視します。

3. WordPress の IAM ロール（アップロードフォームに署名するロールでもあります）に、既存の権限に加えて次の権限を与えます。POST フォームによるアップロードは署名したロールの権限で認可されるため、ステージング用プレフィックスへの `s3:PutObject` が必要です。

   ```json
   {
       "Version": "2012-10-17",
       "Statement": [
           {
               "Sid": "StagedUploads",
               "Effect": "Allow",
               "Action": ["s3:PutObject", "s3:GetObject", "s3:GetObjectTagging", "s3:DeleteObject"],
               "Resource": "arn:aws:s3:::my-bucket/malware-scan-staging/*"
           },
           {
               "Sid": "PromoteAndQuarantine",
               "Effect": "Allow",
               "Action": ["s3:PutObject", "s3:PutObjectTagging"],
               "Resource": [
                   "arn:aws:s3:::my-bucket/wp-content/uploads/*",
                   "arn:aws:s3:::my-bucket/quarantine/*"
               ]
           },
           {
               "Sid": "ReadScanResult",
               "Effect": "Allow",
               "Action": ["s3:GetObject", "s3:GetObjectTagging"],
               "Resource": [
                   "arn:aws:s3:::my-bucket/wp-content/uploads/*",
                   "arn:aws:s3:::my-bucket/quarantine/*"
               ]
           }
       ]
   }
   ```

   `CopyObject` はコピー元の `s3:GetObject` / `s3:GetObjectTagging` と、コピー先の `s3:PutObject` / `s3:PutObjectTagging`（タグをコピーするため）を必要とします。隔離を使わない場合は `quarantine/*` を外せます。

4. 放置されたステージングのオブジェクトを消すライフサイクルルールを設定します。ブラウザがスキャン完了前に閉じられ、スキャン結果イベントも設定していない場合や、`UNSUPPORTED` / `FAILED` で残ったファイルは、ステージングに残り続けます。

   ```json
   {
       "Rules": [
           {
               "ID": "expire-malware-scan-staging",
               "Status": "Enabled",
               "Filter": { "Prefix": "malware-scan-staging/" },
               "Expiration": { "Days": 7 }
           }
       ]
   }
   ```

   ```bash
   aws s3api put-bucket-lifecycle-configuration --bucket my-bucket --lifecycle-configuration file://lifecycle.json
   ```

   日数は、スキャンできなかったファイルを管理者が確認するのに必要な期間に合わせます。昇格したファイルはステージングから削除済みなので、このルールの影響を受けません。

5. ステージング用プレフィックスを公開しないでください。CloudFront のオリジンパスやバケットポリシーで公開するのはアップロードパスだけにします。WordPress がステージングの URL を出すことはありませんが、バケット全体を公開していると、キーを知っている人はスキャン前のファイルを取得できます。

### タグベースのバケットポリシー（任意の多層防御）

以前の設計では、スキャン前のファイルもアップロードパスに置かれたため、AWS が推奨するタグベースのアクセス制御でクリーンでないオブジェクトの取得を拒否する必要がありました。現在はブラウザ直接アップロードのファイルがステージングを経由し、`NO_THREATS_FOUND` のタグごとコピーされてからアップロードパスに入るため、このポリシーがなくてもスキャン前や感染ファイルは配信されません。

それでも、次のものに対する多層防御として有効です。

- ステージングを経由しない書き込み: WordPress 標準のアップロード（PHP 経由、サイドロード）、サムネイル生成、他のツールによるアップロード
- 後から脅威が見つかったファイル（保護プランがアップロードパスも対象にしている場合の再スキャン）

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

このポリシーを使う場合は、保護プランの対象にアップロードパスも含めてください。含めないと、PHP 経由のアップロードやサムネイルにタグが付かず、すべて拒否されます。GuardDuty のロールはスキャンのため、WordPress のロールは画像処理や隔離のためにオブジェクトを読む必要があるので、拒否の対象から外しています。

### 制限事項

- ステージングを経由するのはブラウザ直接アップロードだけです。WordPress 標準のアップロード（PHP 経由、サイドロード）やサムネイル生成で書き込まれたファイルは、アップロードパスへ直接置かれます。保護プランがアップロードパスも対象にしていればスキャンされ、感染していればスキャン結果イベントで隔離・削除されますが、それまでの間は上記のバケットポリシーがないと配信されます。
- 昇格は 1 回の `CopyObject` で行うため、5 GB を超えるファイルは昇格できません（`UploadPolicy` のデフォルト上限は 100 MB）。
- スキャンを無効にすると、ステージングに残っているファイルは昇格されません。ライフサイクルルールで削除されます。
- `UNSUPPORTED`（暗号化方式やサイズ上限によるスキャン対象外）や `FAILED` のファイルは登録されず、ステージングに残ります。必要に応じて管理者が確認してください。
- スキャン開始前のタグなし状態と、GuardDuty が保護していないプレフィックスとは区別できません。保護プランがステージング用プレフィックスを対象にしていないと、すべてのアップロードが `pending` のままになります。
- スキャン結果イベントの経路が先に登録した場合、attachment の投稿者は設定されません（イベントにはアップロードしたユーザーの情報がないため）。ブラウザの再試行が先に昇格した場合は、アップロードしたユーザーが投稿者になります。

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

const { url, key, method, fields } = await response.json();

// 2. S3 に直接アップロード（fields をすべて送り、ファイルは最後に "file" として送る）
if (method === 'POST') {
    const form = new FormData();
    Object.entries(fields).forEach(([name, value]) => form.append(name, value));
    form.append('file', file);
    await fetch(url, { method: 'POST', body: form });
} else {
    await fetch(url, { method: 'PUT', headers: { 'Content-Type': file.type }, body: file });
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
$adapter->write(
    path: 'uploads/2024/01/document.pdf',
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
$url = $resolver->resolve('uploads/2024/01/photo.jpg');
// => https://cdn.example.com/uploads/2024/01/photo.jpg
```

## テスト

ブラウザ直接アップロードとマルウェアスキャンの統合テスト（`tests/Integration/DirectUploadEmulatorTest.php`）は [AWS Emulator](https://github.com/aws/aws-emulator) に対して実行します。エミュレーターの環境変数がない場合はスキップされます。

```bash
bin/test-services up
eval "$(bin/test-services env)"
vendor/bin/phpunit src/Plugin/S3StoragePlugin/tests
```

テストは実際のフローを通します: `PreSignedUrlController` でフォームを発行 → HTTP クライアントでエミュレーターへ POST → `RegisterAttachmentController` で登録し、オブジェクトと attachment を確認します。ポリシー違反（サイズ超過・不足、Content-Type、キー）がエミュレーターに拒否されることも確認します。ステージングのフォームのキーをアップロードパスへ書き換えた POST も拒否されます。エミュレーターは GuardDuty Malware Protection プラン（ステージング用プレフィックスだけを保護）を作成でき、オブジェクトをスキャンしてタグを付けます（EICAR テストファイルは `THREATS_FOUND`）。クリーンなファイルがタグ・メタデータごとアップロードパスへ移されてステージングから消えること、EICAR が隔離されてアップロードパスに現れないことを確認します。保護していないバケットでは、テストがタグを書き込んでスキャン結果を再現し、スキャン結果ハンドラーとブラウザの再試行が同じファイルを昇格しても attachment が 1 件であることを確認します。エミュレーターは署名を検証しない（`--auth off`）ため、署名の正しさは単体テストで確認しています。また EventBridge から SQS への配送は行われないため、スキャン結果イベントの経路はハンドラーを直接呼び出して確認しています。

## 関連ドキュメント

- [Storage コンポーネント](../components/storage/README.md)
- [StorageStreamWrapper](../components/storage/stream-wrapper.md)
- [S3Storage Bridge](../components/storage/s3-storage.md)
- [Media Storage 連携](../components/media/storage.md)
