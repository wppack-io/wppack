# SAML IdP settings

English | [日本語](../../../ja/components/security/saml/identity-providers.md)

What the IdP and WordPress exchange, and the settings of each IdP. The site in the examples is `https://example.com`.

| From | Information | Where to set it |
|---|---|---|
| WordPress → IdP | Entity ID, ACS URL | The admin console of the IdP |
| IdP → WordPress | Entity ID, SSO URL, certificate | `IdpSettings` |

## Configuring with metadata

With SAML metadata (XML), the values need not be entered one by one.

### Importing IdP metadata

```php
use WPPack\Component\Security\Bridge\SAML\Configuration\IdpMetadataParser;

$parser = new IdpMetadataParser();

// From an XML string
$idpSettings = $parser->parseXml($xmlString);

// From a file
$idpSettings = $parser->parseFile('/path/to/idp-metadata.xml');

// From a remote URL (metadata endpoint of the IdP)
$idpSettings = $parser->parseRemoteUrl('https://idp.example.com/metadata');
```

The result is an `IdpSettings`. An `InvalidArgumentException` is thrown when fetching or parsing fails, or when a required element is missing.

| Metadata element | Mapped to |
|---------------|-------------|
| `entityID` | `IdpSettings::$entityId` |
| `SingleSignOnService[Redirect] Location` | `IdpSettings::$ssoUrl` (the first element when there is none for HTTP-Redirect) |
| `SingleLogoutService[Redirect] Location` | `IdpSettings::$sloUrl` (the first element when there is none for HTTP-Redirect, `null` when there is no element) |
| `KeyDescriptor[signing] X509Certificate` | `IdpSettings::$x509Cert` (the first `KeyDescriptor` when there is no `signing` one) |

When there are several signing certificates, only the first one is used.

### Exporting SP metadata

If the IdP accepts a metadata URL, register the URL of [the `/saml/metadata` route](README.md#3-register-the-routes). To register a file, export it as follows.

```php
use WPPack\Component\Security\Bridge\SAML\Configuration\SpMetadataExporter;

$exporter = new SpMetadataExporter($configuration);

// Get as an XML string
$xml = $exporter->toXml();

// Write to a file
$exporter->exportToFile('/path/to/sp-metadata.xml');
```

If the file cannot be written, a `RuntimeException` is thrown.

## Okta

| Setting in Okta | Value |
|---|---|
| Single sign-on URL | `https://example.com/saml/acs` |
| Audience URI (SP Entity ID) | `https://example.com` |
| Name ID format | EmailAddress |

```php
$idpSettings = new IdpSettings(
    entityId: 'http://www.okta.com/exk...',
    ssoUrl: 'https://your-org.okta.com/app/your-app/exk.../sso/saml',
    sloUrl: 'https://your-org.okta.com/app/your-app/exk.../slo/saml',
    x509Cert: '...',  // Okta admin console > SAML Signing Certificates
);

$spSettings = new SpSettings(
    entityId: 'https://example.com',
    acsUrl: 'https://example.com/saml/acs',
);
```

## Microsoft Entra ID

| Setting in the Azure Portal | Value |
|---|---|
| Identifier (Entity ID) | `https://example.com` |
| Reply URL (Assertion Consumer Service URL) | `https://example.com/saml/acs` |
| Sign on URL | The URL of [the login link](README.md#4-show-the-login-link) |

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

| Setting in Google Admin | Value |
|---|---|
| ACS URL | `https://example.com/saml/acs` |
| Entity ID | `https://example.com` |
| Name ID | Basic Information > Primary email |

```php
$idpSettings = new IdpSettings(
    entityId: 'https://accounts.google.com/o/saml2?idpid=...',
    ssoUrl: 'https://accounts.google.com/o/saml2/idp?idpid=...',
    sloUrl: null,  // Google Workspace does not support SLO
    x509Cert: '...',  // Google Admin > Apps > SAML apps > Certificate
);

$spSettings = new SpSettings(
    entityId: 'https://example.com',
    acsUrl: 'https://example.com/saml/acs',
);
```
