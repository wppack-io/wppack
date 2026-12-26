# OAuth providers

English | [日本語](../../../ja/components/security/oauth/providers.md)

The supported providers and the settings of each IdP. For how to build them in, see [Build in the login](README.md#build-in-the-login).

## Supported providers

| Provider | Identifier | Class | Protocol | Own setting | Logout at the IdP |
|---|---|---|---|---|---|
| Amazon | `amazon` | `AmazonProvider` | OAuth 2.0 | — | — |
| Apple | `apple` | `AppleProvider` | OIDC | — | — |
| Auth0 | `auth0` | `Auth0Provider` | OIDC | `domain` | Yes |
| Amazon Cognito | `cognito` | `CognitoProvider` | OIDC | `domain` | Yes |
| d Account | `d-account` | `DAccountProvider` | OIDC | — | — |
| Discord | `discord` | `DiscordProvider` | OAuth 2.0 | — | — |
| Facebook | `facebook` | `FacebookProvider` | OAuth 2.0 | — | — |
| GitHub | `github` | `GitHubProvider` | OAuth 2.0 | — | — |
| Google | `google` | `GoogleProvider` | OIDC | `hostedDomain` (optional) | — |
| Keycloak | `keycloak` | `KeycloakProvider` | OIDC | `domain` | Yes |
| LINE | `line` | `LineProvider` | OIDC | — | — |
| Microsoft (personal accounts) | `microsoft` | `MicrosoftProvider` | OIDC | — | Yes |
| Microsoft Entra ID | `entra-id` | `EntraIdProvider` | OIDC | `tenantId` | Yes |
| Okta | `okta` | `OktaProvider` | OIDC | `domain` | Yes |
| OneLogin | `onelogin` | `OneLoginProvider` | OIDC | `domain` | Yes |
| Slack | `slack` | `SlackProvider` | OIDC | — | — |
| Yahoo | `yahoo` | `YahooProvider` | OIDC | — | — |
| Yahoo! JAPAN | `yahoo-japan` | `YahooJapanProvider` | OIDC | — | — |
| Other OIDC-compliant IdPs | `oidc` | `GenericOidcProvider` | OIDC | `discoveryUrl` | Depends on the IdP |

The namespace of the classes is `WPPack\Component\Security\Bridge\OAuth\Provider\`. Every provider takes an `OAuthConfiguration` as its first argument. "Own setting" is an argument of the constructor, except `discoveryUrl`, which belongs to `OAuthConfiguration`.

## Scopes

Without `scopes` in `OAuthConfiguration`, `openid`, `email` and `profile` are requested. The following providers name their scopes differently, so pass `scopes: []`; an empty array selects the default scopes of the provider.

| Provider | Default scopes |
|---|---|
| Amazon | `profile` |
| Apple | `openid`, `email`, `name` |
| Discord | `identify`, `email` |
| Facebook | `email`, `public_profile` |
| GitHub | `read:user`, `user:email` |

## Registering with an IdP

The callback URL in these examples is `https://example.com/oauth/callback`.

### Google

1. Create an OAuth 2.0 client ID under **Credentials** in the Google Cloud Console.
2. Add the callback URL to **Authorized redirect URIs**.

To restrict logins to a Google Workspace organization, set `hostedDomain`; pass an array for several domains. The `hd` claim of the ID token is verified as well, so accounts of other organizations cannot log in.

```php
$provider = new GoogleProvider($configuration, hostedDomain: 'example.com');
```

### Microsoft Entra ID

1. Register a new application under **App registrations** in the Azure Portal.
2. Add the callback URL to **Redirect URI**, with the Web platform.
3. Create a client secret under **Certificates & secrets**.

```php
$provider = new EntraIdProvider($configuration, tenantId: 'your-tenant-id');
```

| `tenantId` | Accounts that can log in |
|---|---|
| A tenant ID (GUID) | Users of that tenant |
| `organizations` | Users of any organization |
| `common` | Users of any organization, and personal Microsoft accounts |
| `consumers` | Personal Microsoft accounts (the same as `MicrosoftProvider`) |

To restrict logins to your own organization, use the tenant ID. Any other value throws an `InvalidArgumentException`.

### GitHub

1. Register a new OAuth App under **Settings > Developer settings > OAuth Apps** on GitHub.
2. Set **Authorization callback URL** to the callback URL.

GitHub issues no ID token, so the user information comes from its API; pass `httpClient` to `OAuthAuthenticator`. It does not tell whether the email address is verified, so with the default settings [no existing user is linked](users.md#linking-to-existing-users).

### Okta, Auth0, OneLogin, Keycloak, Cognito

The endpoint URLs are built from `domain`.

```php
$provider = new OktaProvider($configuration, domain: 'dev-123456.okta.com');
```

| Class | Example domain |
|-------|-----------|
| `OktaProvider` | `dev-123456.okta.com` |
| `Auth0Provider` | `your-tenant.auth0.com` |
| `OneLoginProvider` | `your-company.onelogin.com` |
| `KeycloakProvider` | `keycloak.example.com/realms/myrealm` |
| `CognitoProvider` | `your-domain.auth.us-east-1.amazoncognito.com` |

### Other OIDC-compliant IdPs

Set the URL of the Discovery Document (`.well-known/openid-configuration`).

```php
use WPPack\Component\Security\Bridge\OAuth\Token\OidcDiscovery;

$configuration = new OAuthConfiguration(
    clientId: OIDC_CLIENT_ID,
    clientSecret: OIDC_CLIENT_SECRET,
    redirectUri: home_url('/oauth/callback'),
    discoveryUrl: 'https://idp.example.com/.well-known/openid-configuration',
);

$provider = new GenericOidcProvider(
    $configuration,
    discovery: new OidcDiscovery($httpClient, new TransientManager()),
);
```

The Discovery Document is fetched when it is first needed and cached for 24 hours. If it cannot be fetched, the login fails. For an IdP without Discovery, [set the endpoints](reference.md#oauthconfiguration) in `OAuthConfiguration`.

## Behavior of each provider

| Provider | Behavior |
|---|---|
| Amazon | `user_id` is the identifier of the user |
| Apple | The callback is a POST (`form_post`). The user information comes from the ID token |
| d Account | The JWKS URL is built in; `jwksUri` or a Discovery Document takes precedence |
| Discord | `verified` of the email address tells whether the address is verified |
| Facebook | Uses Graph API v21.0. Does not send the PKCE `code_challenge` |
| GitHub | Does not send the PKCE `code_challenge` |
| LINE | Without an ID token, the user information comes from `/v2/profile` |
| Microsoft, Entra ID | Always show the account selection (`prompt=select_account`) |

## Refreshing the built-in endpoints

Google, Microsoft, Entra ID, Yahoo, Yahoo! JAPAN, d Account, Okta, Auth0, OneLogin, Keycloak and Cognito use built-in endpoints. To use the current values published by the IdP, pass the Discovery Document; it is not fetched automatically.

```php
$provider->setDiscoveryDocument($discovery->discover($provider->getDiscoveryUrl()));
```

For Google, the URL is the constant `GoogleProvider::DISCOVERY_URL`.

## Listing the providers in code

Use `ProviderRegistry` to offer a choice, on a settings screen for example.

```php
use WPPack\Component\Security\Bridge\OAuth\Provider\ProviderDefinition;
use WPPack\Component\Security\Bridge\OAuth\Provider\ProviderRegistry;

// Get the definitions of all providers
$definitions = ProviderRegistry::definitions();

// Definition of one provider
$def = ProviderRegistry::definition('google');
$def->type;           // 'google'
$def->label;          // 'Google'
$def->dropdownLabel;  // 'Google'
$def->oidc;           // true
$def->requiredFields; // []
$def->defaultScopes;  // ['openid', 'email', 'profile']

// Get the provider class
$class = ProviderRegistry::providerClass('google'); // GoogleProvider::class

// List of provider identifiers
$types = ProviderRegistry::types(); // ['amazon', 'apple', ...]
```

For an unknown identifier, `definition()` and `providerClass()` return `null`.

| Property | Type | Description |
|-----------|------|------|
| `type` | `string` | Provider identifier (`google`, `entra-id` and so on) |
| `label` | `string` | Display name (`Google`, `Entra ID` and so on) |
| `dropdownLabel` | `string` | Display name for dropdowns (`Google`, `Microsoft Entra ID` and so on) |
| `oidc` | `bool` | Whether OIDC is supported |
| `requiredFields` | `list<string>` | Additional required fields (`['domain']`, `['tenant_id']` and so on) |
| `optionalFields` | `list<string>` | Additional optional fields (`['hosted_domain']` for Google) |
| `defaultScopes` | `list<string>` | Default scopes (used by the OAuth Login plugin) |
