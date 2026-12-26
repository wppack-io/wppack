# S3StoragePlugin リファレンス

[English](../../../plugins/s3-storage-plugin/reference.md) | 日本語

REST API と、アップロード、登録、マルウェアスキャンの処理の説明です。導入の手順は [S3StoragePlugin](../s3-storage-plugin.md) を参照してください。

## 処理の分担

| 機能 | 提供元 |
|---|---|
| `s3://` のパスの読み書き | [Storage コンポーネントの Stream Wrapper](../../components/storage/stream-wrapper.md) |
| S3 への接続、署名付きフォームの生成 | [Amazon S3 アダプター](../../components/storage/s3-storage.md) |
| WordPress のアップロード先と URL の変更 | [Media コンポーネントのストレージ連携](../../components/media/storage.md) |
| 設定画面、ブラウザからの直接アップロード、添付ファイルの登録、S3 イベントの処理、マルウェアスキャン | S3StoragePlugin |

ストレージを設定していない場合、プラグインは設定画面だけを登録します。

## REST API

| メソッド | ルート | 権限 | 内容 |
|---|---|---|---|
| POST | `/wppack/v1/s3/presigned-url` | `upload_files` | [署名付きフォームの発行](#署名付きフォームの発行) |
| POST | `/wppack/v1/s3/register-attachment` | `upload_files` | [添付ファイルの登録](#添付ファイルの登録) |
| GET、POST | `/wppack/v1/storage/settings` | `manage_options`（マルチサイトでは加えて `manage_network_options`） | 設定の取得と保存 |

設定は、ネットワークオプション `wppack_storage`（シングルサイトでは `wp_options`）に保存します。シークレットキーは `********` に置き換えて返します。

### 署名付きフォームの発行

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

- `key` は、`{年}/{月}/{16 桁のランダム値}-{ファイル名}` です。年月は UTC です。サブサイトでは、先頭に `sites/{ID}/` が付きます。
- `content_type` は、ブラウザが送信した値ではなく、WordPress が拡張子から決定した値です。S3 にもこの値で保存されます。
- 現在のユーザーがアップロードできない拡張子と、100 MB を超えるサイズには、400 を返します。
- フォームには、キー、`Content-Type`、サイズの完全一致を条件として含めます。条件に一致しないアップロードは、S3 が拒否します。

`StorageAdapterInterface` のサービスを S3 以外のアダプターに置き換えた場合は、`method` が `PUT` になり、`url` に PUT の署名付き URL を返します。

### 添付ファイルの登録

```json
{ "key": "2024/01/a1b2c3d4e5f6a7b8-photo.jpg" }
```

| ステータス | 内容 |
|---|---|
| 201 | 登録した。レスポンスは `wp_prepare_attachment_for_js()` の形式 |
| 202 | スキャンの完了待ち。`{ "status": "pending", "key": "...", "retry_after": 2 }` と `Retry-After` ヘッダーを返す |
| 400 | `key` がない、キーとして不正（空の階層、`.`、`..` など）、またはリサイズ画像 |
| 403 | ほかのサイトのアップロードのキー |
| 404 | S3 にファイルがない |
| 422 | 脅威を検出した（`"status": "infected"`）、またはスキャンできない（`"status": "unscannable"`） |
| 500 | 登録に失敗した |

## ブラウザからの直接アップロード

```mermaid
sequenceDiagram
    participant B as ブラウザ<br/>(s3-upload.js)
    participant W as WordPress
    participant S as Amazon S3

    B->>W: POST /s3/presigned-url
    W-->>B: 署名付きフォーム
    B->>S: ファイルを POST（S3 が条件を検証）
    B->>W: POST /s3/register-attachment
    Note over B,W: マルウェアスキャンが有効な場合は<br/>スキャンの完了まで 202 → 再試行
    W->>S: サムネイルを保存
    W-->>B: 添付ファイルの情報
    B->>B: メディアモーダルを更新
```

`s3-upload.js` は、`wp.Uploader.prototype.init` をラップし、WordPress のアップロードを S3 への送信に置き換えます。`media-upload` または `media-views` のスクリプトを読み込む管理画面で登録されます。

クロスオリジン分離された Chromium 系のブラウザでは、WordPress の `media-frame-upload.js` が、メディアライブラリとメディアモーダルのアップロードを、サーバーを経由する処理に変更します。プラグインは `wp_enqueue_media` アクションでこのスクリプトを解除し、直接アップロードを維持します。ブロックエディターの処理は変更しません。

## 添付ファイルの登録処理

ブラウザからのアップロードと S3 イベントのどちらも、`AttachmentRegistrar` が登録します。同じファイルが複数回処理されても、添付ファイルは 1 件です。

```mermaid
flowchart TB
    api["POST /s3/register-attachment"] --> resized
    event["S3ObjectCreatedHandler<br/>MalwareScanResultHandler"] --> resized
    subgraph registrar["AttachmentRegistrar::register()"]
        resized{"リサイズ画像"} -->|"いいえ"| site{"キーのサイトが存在する"}
        site -->|"はい"| lock["サイトを切り替え、ロックを取得"]
        lock --> exists{"_wp_attached_file が<br/>一致する添付ファイル"}
        exists -->|"なし"| insert["wp_insert_attachment()"]
    end
    insert -->|"GenerateThumbnailsMessage"| thumbs["GenerateThumbnailsHandler<br/>サムネイルの生成"]
    exists -->|"あり"| done["既存の添付ファイルを使用"]
```

次のファイル名は、WordPress が生成したリサイズ画像として除外します。

| パターン | 例 | 内容 |
|---|---|---|
| `-{幅}x{高さ}` | `photo-100x200.jpg` | サムネイル |
| `-scaled` | `photo-scaled.jpg` | 大きな画像の縮小 |
| `-rotated` | `photo-rotated.png` | 画像の回転 |
| `-e{タイムスタンプ}`（10 桁以上） | `photo-e1234567890.jpg` | 画像の編集 |

登録先のサイトは、キーから決定します。

| キー | サイト |
|---|---|
| `wp-content/uploads/2024/01/photo.jpg` | メインサイト |
| `wp-content/uploads/sites/2/2024/01/photo.jpg` | ID が 2 のサイト |
| `sites/3/2024/01/photo.jpg`（アップロードパスからの相対パス） | ID が 3 のサイト |

### メッセージとハンドラー

| メッセージ | ハンドラー | 処理 |
|---|---|---|
| `S3ObjectCreatedMessage` | `S3ObjectCreatedHandler` | 添付ファイルを登録する。マルウェアスキャンが有効な場合は、合格したオブジェクトだけを登録する |
| `S3ObjectRemovedMessage` | `S3ObjectRemovedHandler` | 該当する添付ファイルを完全に削除する。リサイズ画像は無視する |
| `MalwareScanResultMessage` | `MalwareScanResultHandler` | スキャンの完了後に登録、または隔離する |
| `GenerateThumbnailsMessage` | `GenerateThumbnailsHandler` | サムネイルを生成し、S3 に保存する |

`S3EventNormalizer::normalize()` は、S3 のイベント通知と、EventBridge の GuardDuty のイベントを、上の 3 種類のメッセージに変換します。設定したバケット以外のイベントは無視します。

プラグインが登録する `MessageBus` は同期実行です。`GenerateThumbnailsMessage` も、ディスパッチした処理の中で実行されます。ほかの `MessageBusInterface` がコンテナに登録済みの場合は、それを使用します。

## マルウェアスキャンの判定

`MalwareScanGuard` は、オブジェクトのタグ `GuardDutyMalwareScanStatus` を取得して判定します。スキャン結果のイベントは再確認の契機としてだけ使用し、イベントに含まれる結果は使用しません。

| タグの値 | 判定 | 動作 | 登録の REST API |
|---|---|---|---|
| なし | `pending` | 登録しない | 202 |
| `NO_THREATS_FOUND` | `clean` | 登録する | 201 |
| `THREATS_FOUND` | `infected` | 隔離または削除する | 422 |
| `UNSUPPORTED`、`ACCESS_DENIED`、`FAILED`、その他の値 | `unscannable` | 登録しない。オブジェクトを残し、警告をログに記録する | 422 |
| オブジェクトがない | `missing` | 登録しない | 404 |

隔離では、オブジェクトを `{隔離先プレフィックス}{元のキー}`（例: `quarantine/wp-content/uploads/2026/12/photo.jpg`）に、タグとともに移動します。

隔離先プレフィックスがアップロードパスの内側にある場合、設定画面では保存できません。定数または環境変数で指定した場合は、隔離したファイルが配信されるため、隔離せずに削除します。

登録と隔離は、次の経路で行います。

```mermaid
flowchart LR
    s3[("S3")] --> register["ブラウザからの登録<br/>（202 の間は再試行）"] --> guard{"MalwareScanGuard"}
    s3 --> created["S3 のイベント通知<br/>（通常はスキャンの完了前）"] --> guard
    s3 --> duty["GuardDuty → EventBridge → SQS<br/>（スキャンの完了後）"] --> guard
    guard -->|"clean"| ok["登録"]
    guard -->|"infected"| bad["隔離または削除"]
```

## テスト

直接アップロードとマルウェアスキャンの統合テストは、[AWS Emulator](https://github.com/aws/aws-emulator) を使用します。エミュレーターの環境変数がない場合はスキップされます。

```bash
bin/test-services up
eval "$(bin/test-services env)"
vendor/bin/phpunit src/Plugin/S3StoragePlugin/tests
```

エミュレーターは署名を検証しないため、署名は単体テストで検証します。EventBridge から SQS への配信も行われないため、スキャン結果のイベントは、ハンドラーを直接呼び出してテストします。
