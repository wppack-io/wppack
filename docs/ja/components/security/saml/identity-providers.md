# SAML の IdP の設定

[English](../../../../components/security/saml/identity-providers.md) | 日本語

IdP と WordPress の間で交換する情報と、IdP ごとの設定です。例では、サイトの URL を `https://example.com` とします。

| 渡す側 | 情報 | 設定する場所 |
|---|---|---|
| WordPress → IdP | エンティティ ID、ACS URL | IdP の管理画面 |
| IdP → WordPress | エンティティ ID、SSO URL、証明書 | `IdpSettings` |

## メタデータで設定する

SAML のメタデータ（XML）を使用すると、値を個別に入力せずに設定できます。

### IdP メタデータの取り込み

```php
use WPPack\Component\Security\Bridge\SAML\Configuration\IdpMetadataParser;

$parser = new IdpMetadataParser();

// XML 文字列から
$idpSettings = $parser->parseXml($xmlString);

// ファイルから
$idpSettings = $parser->parseFile('/path/to/idp-metadata.xml');

// リモート URL から（IdP のメタデータエンドポイント）
$idpSettings = $parser->parseRemoteUrl('https://idp.example.com/metadata');
```

結果は `IdpSettings` として返されます。取得や解析に失敗した場合、または必須の要素がない場合は、`InvalidArgumentException` がスローされます。

| メタデータ要素 | マッピング先 |
|---------------|-------------|
| `entityID` | `IdpSettings::$entityId` |
| `SingleSignOnService[Redirect] Location` | `IdpSettings::$ssoUrl`（HTTP-Redirect がなければ先頭の要素） |
| `SingleLogoutService[Redirect] Location` | `IdpSettings::$sloUrl`（HTTP-Redirect がなければ先頭の要素、要素がなければ `null`） |
| `KeyDescriptor[signing] X509Certificate` | `IdpSettings::$x509Cert`（`signing` がなければ先頭の `KeyDescriptor`） |

署名用の証明書が複数ある場合は、最初の証明書だけが使用されます。

### SP メタデータの出力

IdP がメタデータの URL に対応している場合は、[`/saml/metadata` のルート](README.md#3-ルートを登録する)の URL を登録します。ファイルで登録する場合は、次のように書き出します。

```php
use WPPack\Component\Security\Bridge\SAML\Configuration\SpMetadataExporter;

$exporter = new SpMetadataExporter($configuration);

// XML 文字列として取得
$xml = $exporter->toXml();

// ファイルに書き出し
$exporter->exportToFile('/path/to/sp-metadata.xml');
```

書き込みに失敗した場合は、`RuntimeException` がスローされます。

## Okta

| Okta の設定 | 値 |
|---|---|
| Single sign-on URL | `https://example.com/saml/acs` |
| Audience URI (SP Entity ID) | `https://example.com` |
| Name ID format | EmailAddress |

```php
$idpSettings = new IdpSettings(
    entityId: 'http://www.okta.com/exk...',
    ssoUrl: 'https://your-org.okta.com/app/your-app/exk.../sso/saml',
    sloUrl: 'https://your-org.okta.com/app/your-app/exk.../slo/saml',
    x509Cert: '...',  // Okta 管理画面 > SAML Signing Certificates
);

$spSettings = new SpSettings(
    entityId: 'https://example.com',
    acsUrl: 'https://example.com/saml/acs',
);
```

## Microsoft Entra ID

| Azure Portal の設定 | 値 |
|---|---|
| Identifier (Entity ID) | `https://example.com` |
| Reply URL (Assertion Consumer Service URL) | `https://example.com/saml/acs` |
| Sign on URL | [ログインのリンク](README.md#4-ログインのリンクを表示する)の URL |

```php
$idpSettings = new IdpSettings(
    entityId: 'https://sts.windows.net/{tenant-id}/',
    ssoUrl: 'https://login.microsoftonline.com/{tenant-id}/saml2',
    sloUrl: 'https://login.microsoftonline.com/{tenant-id}/saml2',
    x509Cert: '...',  // Azure Portal > Enterprise Applications > SAML Signing Certificate
);

$spSettings = new SpSettings(
    entityId: 'https://example.com',
    acsUrl: 'https://example.com/saml/acs',
);
```

## Google Workspace

| Google 管理コンソールの設定 | 値 |
|---|---|
| ACS URL | `https://example.com/saml/acs` |
| Entity ID | `https://example.com` |
| Name ID | Basic Information > Primary email |

```php
$idpSettings = new IdpSettings(
    entityId: 'https://accounts.google.com/o/saml2?idpid=...',
    ssoUrl: 'https://accounts.google.com/o/saml2/idp?idpid=...',
    sloUrl: null,  // Google Workspace は SLO 未サポート
    x509Cert: '...',  // Google Admin > Apps > SAML apps > Certificate
);

$spSettings = new SpSettings(
    entityId: 'https://example.com',
    acsUrl: 'https://example.com/saml/acs',
);
```
