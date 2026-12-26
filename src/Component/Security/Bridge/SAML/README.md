# SamlSecurity

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=saml_security)](https://codecov.io/github/wppack-io/wppack)

SAML 2.0 SP authentication for WPPack Security. Wraps `litesaml/lightsaml` to integrate SSO with an external IdP (Okta, Azure AD, Google Workspace, etc.).

## Installation

```bash
composer require wppack/saml-security
```

## Configuration

```php
use WPPack\Component\Security\Bridge\SAML\Configuration\IdpSettings;
use WPPack\Component\Security\Bridge\SAML\Configuration\SpSettings;
use WPPack\Component\Security\Bridge\SAML\Configuration\SamlConfiguration;

$idpSettings = new IdpSettings(
    entityId: 'https://idp.example.com/metadata',
    ssoUrl: 'https://idp.example.com/sso',
    sloUrl: 'https://idp.example.com/slo',
    x509Cert: 'MIIC...', // PEM, or its Base64 body
);

$spSettings = new SpSettings(
    entityId: 'https://example.com',
    acsUrl: 'https://example.com/saml/acs',
    sloUrl: 'https://example.com/saml/slo',
);

$configuration = new SamlConfiguration($idpSettings, $spSettings);
```

## Usage

For a ready-made setup with a settings screen, install `wppack/saml-login-plugin`.

### SP-Initiated SSO

```php
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Security\AuthenticationSession;
use WPPack\Component\Security\Bridge\SAML\Factory\SamlAuthFactory;
use WPPack\Component\Security\Bridge\SAML\SamlEntryPoint;
use WPPack\Component\Security\Bridge\SAML\Session\SamlMessageStore;

$factory = new SamlAuthFactory($configuration);
$messageStore = new SamlMessageStore();

$entryPoint = new SamlEntryPoint(
    authFactory: $factory,
    authSession: new AuthenticationSession(),
    request: Request::createFromGlobals(),
    messageStore: $messageStore,
);

// Redirect to IdP (does not return)
$entryPoint->start(returnTo: admin_url());
```

### Assertion Consumer Service (ACS)

```php
use WPPack\Component\Security\Bridge\SAML\SamlAuthenticator;
use WPPack\Component\Site\BlogContext;

$authenticator = new SamlAuthenticator(
    authFactory: $factory,
    userResolver: $userResolver, // see User Resolution
    dispatcher: $eventDispatcher,
    blogContext: new BlogContext(),
    messageStore: $messageStore,
    acsPath: '/saml/acs',
    entryPoint: $entryPoint, // restarts IdP-initiated logins as SP-initiated ones
);
```

Add it to `AuthenticationManager`, and assign `SamlAcsController` to the ACS route.

### SP Metadata

```php
use WPPack\Component\Security\Bridge\SAML\Configuration\SpMetadataExporter;
use WPPack\Component\Security\Bridge\SAML\SamlMetadataController;

$exporter = new SpMetadataExporter($configuration);

// As HTTP response (Content-Type: application/xml)
$controller = new SamlMetadataController($exporter);
$response = $controller();

// As XML string
$xml = $exporter->toXml();

// Export to file
$exporter->exportToFile('/path/to/sp-metadata.xml');
```

### IdP Metadata Import

```php
use WPPack\Component\Security\Bridge\SAML\Configuration\IdpMetadataParser;

$parser = new IdpMetadataParser();

// From XML string
$idpSettings = $parser->parseXml($xmlString);

// From file
$idpSettings = $parser->parseFile('/path/to/idp-metadata.xml');

// From remote URL
$idpSettings = $parser->parseRemoteUrl('https://idp.example.com/metadata');
```

### Single Logout

```php
use WPPack\Component\Security\Bridge\SAML\SamlLogoutHandler;

$logoutHandler = new SamlLogoutHandler($factory, redirectAfterLogout: home_url());
$logoutHandler->initiateLogout($nameId, $sessionIndex);
```

## User Resolution (JIT Provisioning)

```php
use WPPack\Component\Sanitizer\Sanitizer;
use WPPack\Component\Security\Bridge\SAML\UserResolution\SamlUserResolver;
use WPPack\Component\User\UserRepository;

$userResolver = new SamlUserResolver(
    userRepository: new UserRepository(),
    sanitizer: new Sanitizer(),
    autoProvision: true,
    emailAttribute: 'email',
    firstNameAttribute: 'firstName',
    lastNameAttribute: 'lastName',
);
```

Roles are not mapped from SAML attributes. Use `wppack/role-provisioning-plugin`, or set the role in a listener of `SamlUserAttributesMappedEvent`.

## Multisite Support

Pass a `CrossSiteRedirector` as the `crossSiteRedirector` argument of `SamlAuthenticator` to share one ACS URL across the sites of a network:

```php
use WPPack\Component\Security\Bridge\SAML\Multisite\CrossSiteRedirector;

$redirector = new CrossSiteRedirector(
    allowedHosts: ['site-a.example.com', 'site-b.example.com'],
);
```

## Dependencies

- `wppack/security` ^1.0
- `litesaml/lightsaml` ^4.0
- `robrichards/xmlseclibs` ^5.0.3

## Documentation

See [docs/components/security/saml/README.md](../../../../../docs/components/security/saml/README.md) for full documentation.

## Resources

- [Issues](https://github.com/wppack-io/wppack/issues)
- [Pull Requests](https://github.com/wppack-io/wppack/pulls)

Developed in the main repository [wppack-io/wppack](https://github.com/wppack-io/wppack).
