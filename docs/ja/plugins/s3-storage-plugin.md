# S3StoragePlugin

[English](../../plugins/s3-storage-plugin.md) | 日本語

WordPress のメディアを Amazon S3 に保存するプラグインです。管理画面からのアップロードは、サーバーを経由せずにブラウザから S3 へ直接送信します。マルウェアスキャンに合格したファイルだけをメディアライブラリに登録することもできます。

```mermaid
flowchart LR
    browser["ブラウザ"] -->|"1. 署名付きフォームを取得"| wp["WordPress"]
    browser -->|"2. ファイルを送信"| s3[("Amazon S3")]
    browser -->|"3. 添付ファイルとして登録"| wp
    wp -->|"サムネイルを保存"| s3
    s3 --> cdn["S3 または CDN の URL で配信"]
```

| 目的 | ページ |
|---|---|
| メディアを S3 に保存する | [セットアップ](#セットアップ) |
| 設定項目を調べる | [設定項目](#設定項目) |
| 既存のメディアを S3 に移行する | [既存メディアの移行](#既存メディアの移行) |
| S3 に直接配置したファイルをメディアに登録する | [S3 イベント経由の登録](#s3-イベント経由の登録) |
| アップロードされたファイルをスキャンする | [マルウェアスキャン](#マルウェアスキャン) |
| PHP や JavaScript からアップロードする | [コードからの使用](#コードからの使用) |
| REST API、処理の流れを調べる | [リファレンス](s3-storage-plugin/reference.md) |

## セットアップ

PHP 8.2 以降と WordPress 7.2 以降が必要です。

```bash
composer require wppack/s3-storage-plugin
```

### 1. バケットの CORS を設定する

ブラウザから S3 へ直接送信するため、バケットに CORS を設定します。`AllowedOrigins` には、WordPress サイトのオリジンを指定してください。`"*"` は、セキュリティ上推奨しません。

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

AWS CLI では、次のように設定します。

```bash
aws s3api put-bucket-cors --bucket my-bucket --cors-configuration file://cors.json
```

### 2. ストレージを設定する

プラグインを有効化し、**設定 > ストレージ**の**ストレージを追加**で、バケット名とリージョンを入力します。IAM ロールを使用する場合、アクセスキーは不要です。

定数または環境変数でも設定できます。設定画面の設定より優先されます。

```php
// wp-config.php
define('STORAGE_DSN', 's3://my-bucket?region=ap-northeast-1');
```

### 既存メディアの移行

プラグインを設定しても、サーバーにある既存のファイルは S3 に移行されません。設定する前に、AWS CLI などでコピーしてください。S3 のキーは、アップロードパスに、`uploads` ディレクトリからの相対パスを続けた値です。

```bash
aws s3 sync wp-content/uploads s3://my-bucket/wp-content/uploads
```

Media コンポーネントの[移行コマンド](../components/media/storage-migration.md)は、このプラグインでは登録されません。

## 設定項目

| 管理画面の項目 | 定数・環境変数 | デフォルト | 内容 |
|---|---|---|---|
| ストレージ | `STORAGE_DSN` | （必須） | 保存先のバケット。定数と環境変数では [DSN](#dsn) で指定する |
| アップロードパス | `STORAGE_UPLOADS_PATH` | `wp-content/uploads` | バケット内の保存先のパス。定数と環境変数は、`STORAGE_DSN` を指定した場合だけ有効 |
| マルウェアスキャンを必須にする | `STORAGE_MALWARE_SCAN` | `false` | [スキャンに合格したファイルだけを登録する](#マルウェアスキャン) |
| 感染ファイル | `STORAGE_MALWARE_SCAN_INFECTED_ACTION` | `quarantine` | 脅威を検出したファイルの扱い。`quarantine`（隔離先へ移動）、`delete`（削除） |
| 隔離先プレフィックス | `STORAGE_MALWARE_SCAN_QUARANTINE_PREFIX` | `quarantine/` | 隔離先のキーのプレフィックス。バケットのルートからのパスで、アップロードパスの外を指定する |

定数または環境変数で設定した項目は、管理画面では変更できません。

**ストレージ**には複数のストレージを登録し、アップロードに使用する 1 つを**プライマリにする**で選択します。ストレージごとに、次の項目を設定します。

| 項目 | 必須 | 内容 |
|---|---|---|
| Bucket | ○ | バケット名 |
| Region | ○ | リージョン |
| Access Key ID、Secret Access Key | — | アクセスキー。IAM ロールを使用する場合は不要 |
| Endpoint | — | MinIO、Cloudflare R2 などの S3 互換ストレージのエンドポイント |
| CDN URL | — | 公開 URL に使用する CDN の URL。この URL の後にアップロードパスが続く |

`STORAGE_DSN` を使用する場合、CDN URL は指定できません。公開 URL は S3 の URL になります。

### DSN

```
s3://accessKey:secretKey@bucket?region=ap-northeast-1
```

| 部分 | 内容 |
|---|---|
| `accessKey:secretKey` | アクセスキー。省略した場合は IAM ロールなどを使用する。`/` や `+` などの記号は URL エンコードする |
| `bucket` | バケット名 |
| `region` | リージョン（デフォルト: `us-east-1`） |
| `endpoint` | S3 互換ストレージのエンドポイントの URL |

### マルチサイト

すべてのサイトのメディアを同じバケットに保存するため、設定はネットワーク全体で 1 つです。設定画面はネットワーク管理画面にあり、変更には `manage_options` 権限に加えて `manage_network_options` 権限が必要です。

サブサイトのファイルは、WordPress と同じく `sites/{ID}/` に保存されます。

## アップロード

メディアライブラリとメディアモーダルからのアップロードは、ブラウザから S3 へ直接送信します。ファイルのサイズの上限は 100 MB です。アップロードできるファイルの種類は、WordPress の設定に従います。

「新規メディアファイルを追加」画面とブロックエディターからのアップロードは、サーバーを経由して S3 に保存します。

S3 のオブジェクトの読み書きと URL の変換は、[Media コンポーネントのストレージ連携](../components/media/storage.md)が行います。[非公開の添付ファイル](../components/media/storage.md#非公開の添付ファイル)では、署名付き URL を使用し、オブジェクトの ACL を `private` にします。

## S3 イベント経由の登録

AWS CLI などで S3 に直接配置したファイルを、メディアライブラリに登録できます。S3 のイベント通知を SQS に送信し、Lambda などのコンシューマーから WordPress に渡します。

```mermaid
flowchart LR
    s3[("S3")] -->|"イベント通知"| sqs["SQS"]
    sqs --> consumer["コンシューマー<br/>（Lambda など）"]
    consumer --> handler["S3StoragePlugin"]
    handler --> attachment["添付ファイル<br/>サムネイル"]
```

SQS からイベントを受信する処理は、プラグインに含まれません。コンシューマーで WordPress を読み込み、`S3EventNormalizer` でイベントをメッセージに変換して、ディスパッチしてください。`wppack/sqs-messenger` の `SqsEventHandler` は `SqsTransport` が送信したメッセージだけに対応するため、S3 のイベント通知は処理できません。

```php
use WPPack\Component\Kernel\Kernel;
use WPPack\Component\Messenger\MessageBusInterface;
use WPPack\Plugin\S3StoragePlugin\Message\S3EventNormalizer;

// WordPress の読み込み後（init 以降）に実行する。$sqsEvent は Lambda が受信した SQS イベント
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

S3 のイベント通知は、次のように設定します。

- プレフィックスに、アップロードパス（例: `wp-content/uploads/`）を指定します。指定しない場合、ほかのキーのファイルも登録されます。
- 削除の通知（`ObjectRemoved`）を送信すると、該当する添付ファイルを、ゴミ箱を経由せずに削除します。添付ファイルを削除しない場合は、作成の通知（`ObjectCreated`）だけを送信してください。

ブラウザからのアップロードで登録済みのファイルと、サムネイルなどのリサイズ画像は、登録されません。

## マルウェアスキャン

[Amazon GuardDuty Malware Protection for S3](https://docs.aws.amazon.com/guardduty/latest/ug/gdu-malware-protection-s3.html) は、バケットに保存されたオブジェクトをスキャンし、結果をオブジェクトのタグに書き込みます。マルウェアスキャンを有効にすると、ブラウザからアップロードしたファイルは、脅威が検出されなかった場合だけメディアライブラリに登録されます。

```mermaid
flowchart LR
    upload["アップロード"] --> s3[("S3")] --> scan["GuardDuty<br/>スキャン"]
    scan -->|"脅威なし"| register["メディアに登録"]
    scan -->|"脅威あり"| quarantine["隔離または削除"]
    scan -->|"スキャン不能"| keep["登録しない<br/>（バケットに残る）"]
```

### 有効にする

1. バケットに GuardDuty の Malware Protection プランを作成し、**タグ付けを有効**にします。保護の対象のプレフィックスを限定する場合は、アップロードパスを含めます。
2. WordPress の IAM ロールに、次の権限を追加します。
   - `s3:GetObjectTagging`
   - 隔離する場合: アップロードパスの `s3:GetObject`、`s3:GetObjectTagging`、`s3:DeleteObject` と、隔離先の `s3:PutObject`、`s3:PutObjectTagging`
3. [バケットポリシー](#スキャンに合格していないファイルの配信を拒否する)で、スキャンに合格していないファイルの配信を拒否します。
4. 設定画面の**マルウェアスキャンを必須にする**、または `STORAGE_MALWARE_SCAN` を有効にします。

ブラウザは、スキャンが完了するまで最長 5 分間待機します。ブラウザを閉じた場合もスキャンの完了後に登録するには、EventBridge のルールで次のイベントを SQS に送信し、[S3 イベント経由の登録](#s3-イベント経由の登録)と同じコンシューマーで処理します。

```json
{
    "source": ["aws.guardduty"],
    "detail-type": ["GuardDuty Malware Protection Object Scan Result"]
}
```

### スキャンに合格していないファイルの配信を拒否する

登録していないファイルの URL を WordPress が出力することはありませんが、バケットや CloudFront のキーを直接指定した取得は拒否できません。次のバケットポリシーで拒否してください。GuardDuty のロールはスキャンのため、WordPress のロールは隔離のために、対象から除外します。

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

### 制限事項

- スキャンの完了を待って登録するのは、ブラウザからの直接アップロードと、S3 イベント経由の登録だけです。サーバーを経由するアップロードとサムネイルは、スキャンの対象になりますが、完了を待たずに登録します。上のバケットポリシーで配信を拒否できます。
- 暗号化方式やサイズの上限によってスキャンできないファイルと、スキャンに失敗したファイルは、登録されずにバケットに残ります。必要に応じて、管理者が確認してください。
- GuardDuty がバケットを保護していない場合、スキャンの完了を待ち続けるため、アップロードしたファイルは登録されません。

## コードからの使用

### PHP からアップロードする

`StorageAdapterInterface` をコンテナから取得します。パスは、アップロードパスからの相対パスです。

```php
use WPPack\Component\Storage\Adapter\StorageAdapterInterface;

$adapter = $container->get(StorageAdapterInterface::class);

// S3 のキーは wp-content/uploads/2024/01/document.pdf
$adapter->write(
    path: '2024/01/document.pdf',
    contents: file_get_contents($localPath),
    metadata: ['Content-Type' => 'application/pdf'],
);
```

### 公開 URL を取得する

CDN URL を設定している場合は CDN の URL、設定していない場合は S3 の URL を返します。

```php
use WPPack\Component\Media\Storage\UrlResolver;

$resolver = $container->get(UrlResolver::class);

$url = $resolver->resolve('2024/01/photo.jpg');
// => https://cdn.example.com/wp-content/uploads/2024/01/photo.jpg
```

### JavaScript からアップロードする

WordPress のメディアモーダルを使用しない独自の画面では、[REST API](s3-storage-plugin/reference.md#rest-api) を使用します。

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

// 1. 署名付きフォームを取得する
const presigned = await post( 'presigned-url', {
    filename: file.name,
    content_type: file.type,
    content_length: file.size,
} );
const { url, key, fields } = await presigned.json();

// 2. S3 に送信する（すべての fields の後に、ファイルを "file" として追加する）
const form = new FormData();
Object.entries( fields ).forEach( ( [ name, value ] ) => form.append( name, value ) );
form.append( 'file', file );
await fetch( url, { method: 'POST', body: form } );

// 3. 添付ファイルとして登録する
const registered = await post( 'register-attachment', { key } );
const attachment = await registered.json();
// 202 の場合はスキャンの完了待ち。retry_after 秒後に、同じリクエストを再送する
```

## 関連ドキュメント

- [S3StoragePlugin リファレンス](s3-storage-plugin/reference.md): REST API、処理の流れ、マルウェアスキャンの判定
- [Media のストレージ連携](../components/media/storage.md)
- [Amazon S3 アダプター](../components/storage/s3-storage.md)
- [Stream Wrapper](../components/storage/stream-wrapper.md)
