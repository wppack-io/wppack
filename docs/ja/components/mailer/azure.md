# Azure Communication Services で送信する

[English](../../../components/mailer/azure.md) | 日本語

## 導入する

### 1. Azure を設定する

1. Communication Services のリソースを作成します。
2. Email Communication Services を接続します。
3. 送信元のドメインを検証します。Azure が管理するドメインも使用できます。

### 2. インストールする

```bash
composer require wppack/azure-mailer
```

### 3. 送信方法を設定する

エンドポイントが `https://my-resource.communication.azure.com/` の場合、リソース名は `my-resource` です。アクセスキーは Azure ポータルで取得します。

```php
use WPPack\Component\Mailer\Mailer;

$key = rawurlencode(getenv('AZURE_ACCESS_KEY')); // 記号を含むため変換する

$mailer = new Mailer("azure://my-resource:{$key}@default");
$mailer->boot();
```

以降の `wp_mail()` は Azure で送信されます。

## 対応する項目

| 項目 | 送信 |
|---|---|
| To、Cc、Bcc、Reply-To、件名、HTML とテキストの本文 | ○ |
| 添付ファイル、本文の画像 | ○ |
| From の名前、カスタムヘッダー、優先度 | — |

## DSN のオプション

| オプション | デフォルト | 説明 |
|-----------|-----------|------|
| `api_version` | `2024-07-01-preview` | Azure REST API バージョン |

`azure+api://` は `azure://` と同じ動作です。

## クラス

| クラス | 説明 |
|-------|------|
| `Transport\AzureApiTransport` | 構造化 API トランスポート（`azure://`, `azure+api://`） |
| `Transport\AzureTransportFactory` | DSN ファクトリ |
