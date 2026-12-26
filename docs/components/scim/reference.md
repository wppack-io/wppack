# Scim reference

English | [日本語](../../ja/components/scim/reference.md)

Lists the authentication flow, endpoints, services and security measures. For how to use the component, see [Scim](README.md).

## Authentication flow

```mermaid
sequenceDiagram
    participant I as IdP
    participant A as ScimBearerAuthenticator
    participant V as CapabilityVoter

    I->>A: Request<br/>Authorization: Bearer {token}
    A->>A: supports()<br/>Checks the path and the Authorization header
    A->>A: authenticate()<br/>Compares the token with hash_equals()
    A->>A: createToken()<br/>Creates a ServiceToken<br/>Capability: scim_provision
    A->>V: ServiceToken
    V->>V: Grants access if it has scim_provision
```

`ScimBearerAuthenticator` implements `StatelessAuthenticatorInterface` of the [Security](../security/README.md) component. It verifies the token on every request, on the `determine_current_user` filter. On success it creates a `ServiceToken`, and authorization does not use a WordPress user.

## Discovery endpoints

Like the other endpoints, they require the Bearer token. For the endpoints for users and groups, see [Users and groups](resources.md).

| Endpoint | Description |
|---|---|
| GET `/scim/v2/ServiceProviderConfig` | Supported features (PATCH, filters, authentication schemes) |
| GET `/scim/v2/Schemas` | List of the user and group schemas |
| GET `/scim/v2/Schemas/{id}` | One schema |
| GET `/scim/v2/ResourceTypes` | List of the resource types |
| GET `/scim/v2/ResourceTypes/{id}` | One resource type |

## Services

`ScimServiceProvider` registers these services.

| Namespace | Services | Role |
|---|---|---|
| `Controller` | `UserController`, `GroupController`, `SchemaController`, `ResourceTypeController`, `ServiceProviderConfigController` | REST API endpoints |
| `Repository` | `ScimUserRepository`, `ScimGroupRepository` | Get and save users and roles |
| `Mapping` | `UserAttributeMapper`, `GroupMapper` | Convert between SCIM attributes and WordPress data |
| `Serialization` | `ScimUserSerializer`, `ScimGroupSerializer` | Convert WordPress data to SCIM JSON |
| `Filter` | `FilterParser`, `WpUserQueryAdapter` | Parse filters and convert them to `WP_User_Query` |
| `Patch` | `PatchProcessor` | Applies PATCH operations |
| `Schema` | `ServiceProviderConfig` | Defines the supported features |
| `Authentication` | `ScimUserStatusChecker` | Refuses the logins of deactivated users |

`ScimBearerAuthenticator` is not registered. Register it as described in [Scim](README.md#setting-up-your-first-endpoints).

## Hooks that refuse logins

`ScimUserStatusChecker` refuses the logins of deactivated users on these hooks.

| Hook | Type | Applies to |
|---|---|---|
| `wp_authenticate_user` | Filter | Passwords |
| `wppack_security_check_login` | Filter | SSO, passkeys |
| `wp_authenticate_application_password_errors` | Action | Application passwords |

## Security measures

| Threat | Measure | Where |
|---|---|---|
| Token leaks | `#[\SensitiveParameter]` keeps the token out of stack traces | `ScimBearerAuthenticator`, `ScimConfiguration` of the SCIM plugin |
| Timing attacks | Tokens are compared with `hash_equals()` | `ScimBearerAuthenticator` |
| Unauthorized access | `#[IsGranted('scim_provision')]` and `ServiceToken` decide on access | All controllers |
| XSS, injection | Input is processed with the WordPress sanitization functions | `UserAttributeMapper` |
| Changing `userName` | Returns `mutability` (400) | `UserController`, `PatchProcessor` |
| Malformed filters | Returns `invalidFilter` (400) | `FilterParser` |
| Duplicate or invalid users | Returns `uniqueness` (409) for a login name or email address in use, and `invalidValue` (400) for a value that WordPress refused to save | `ScimUserRepository` |
| Logins of deactivated users | All login methods are refused | `ScimUserStatusChecker` |

## Package dependencies

These packages are installed automatically.

| Package | Purpose |
|---|---|
| `wppack/dependency-injection` | Service registration |
| `wppack/event-dispatcher` | Event dispatching |
| `wppack/http-foundation` | Requests and responses |
| `wppack/rest` | REST API endpoints |
| `wppack/role` | Role operations, `#[IsGranted]` |
| `wppack/sanitizer` | Input sanitization |
| `wppack/security` | Authentication |
| `wppack/site` | Multisite support |
| `wppack/user` | User operations |
