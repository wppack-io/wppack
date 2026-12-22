# Scim Component

English | [日本語](../../ja/components/scim/README.md)

**Package:** `wppack/scim`
**Namespace:** `WPPack\Component\Scim\`
**Category:** Identity & Security

A component that implements SCIM 2.0 (RFC 7643/7644) provisioning on WordPress. It provides automatic provisioning of users and groups from an IdP such as Azure AD, Okta or OneLogin.

## Installation

```bash
composer require wppack/scim
```

## Basic concepts

### Before (plain WordPress)

```php
// Apply user changes at the IdP by hand
// - An administrator imports a CSV
// - A custom API is implemented
// - Users are deactivated by hand
```

### After (WPPack Scim)

```php
// The IdP calls the SCIM API and provisions automatically
// POST /wp-json/scim/v2/Users → creates a user
// PATCH /wp-json/scim/v2/Users/42 → updates attributes
// DELETE /wp-json/scim/v2/Users/42 → deactivates the user (or deletes, depending on the settings)
// PUT /wp-json/scim/v2/Groups/editor → updates a group
```

### Architecture overview

| Concept | Description |
|---|---|
| Controller | REST API endpoints (Users, Groups, Schemas, ResourceTypes, ServiceProviderConfig) |
| Repository | CRUD operations on WordPress users and roles |
| Mapper | Two-way conversion between SCIM attributes and WordPress data |
| Filter | Parses SCIM filter expressions and converts them to `WP_User_Query` |
| PatchProcessor | Processes RFC 7644 §3.5.2 PATCH operations |
| Serializer | Converts WordPress objects to SCIM JSON |
| Authenticator | Bearer token authentication (`StatelessAuthenticatorInterface`), refuses logins of deactivated users |
| Event | Provisioning lifecycle events |

## Authentication

### Bearer token authentication flow

```
┌─ IdP ──────────────────────────────────────────────┐
│                                                    │
│  1. Request with Authorization: Bearer {token}     │
│                                                    │
│  2. ScimBearerAuthenticator::supports()            │
│     → path /wp-json/scim/v2/* and                  │
│       an Authorization: Bearer header?             │
│                                                    │
│  3. ScimBearerAuthenticator::authenticate()        │
│     → constant-time token comparison with          │
│       hash_equals()                                │
│     → SelfValidatingPassport (service identifier)  │
│                                                    │
│  4. Create a ServiceToken                          │
│     → capabilities: ['scim_provision']             │
│     → no WordPress user (token-based               │
│       authorization)                               │
│                                                    │
│  5. CapabilityVoter                                │
│     → checks the capabilities of the ServiceToken  │
│     → has 'scim_provision' → GRANTED               │
│                                                    │
└────────────────────────────────────────────────────┘
```

`ScimBearerAuthenticator` implements the `StatelessAuthenticatorInterface` of the Security component and runs on every request through the `determine_current_user` filter. On success it creates a `ServiceToken`, for token-based authorization that does not depend on a WordPress user.

```php
use WPPack\Component\Scim\Authentication\ScimBearerAuthenticator;

$authenticator = new ScimBearerAuthenticator(
    bearerToken: $token,               // #[\SensitiveParameter]
    pathPrefix: '/wp-json/scim/v2',    // default
);
```

`pathPrefix` is compared with the path without the directory of the site (`SitePath`), so the default also works for a site in a subdirectory such as `https://example.com/blog`. Set it on sites that change the REST API prefix with the `rest_url_prefix` filter. An empty token throws an `InvalidArgumentException`.

## User provisioning

### CRUD operations

| Operation | HTTP method | Endpoint | Description |
|------|-------------|---------------|------|
| List | GET | `/scim/v2/Users` | Supports filters and pagination |
| Get | GET | `/scim/v2/Users/{id}` | Gets a single user |
| Create | POST | `/scim/v2/Users` | Creates a user. `userName` and `emails` are required |
| Replace | PUT | `/scim/v2/Users/{id}` | Updates the attributes that were sent |
| Partial update | PATCH | `/scim/v2/Users/{id}` | PATCH operations |
| Delete | DELETE | `/scim/v2/Users/{id}` | Deactivates the user. Deletes the user when `allowUserDeletion` is `true` |

Constructor arguments change the behavior of `UserController`:

| Argument | Default | Description |
|---|---|---|
| `maxResults` | `100` | Maximum number of results in a list |
| `baseUrl` | `''` | REST API URL used in `meta.location` and so on of the response (`rest_url()` without the trailing slash) |
| `defaultRole` | `'subscriber'` | Role of created users, and of users reactivated without a role |
| `allowUserDeletion` | `false` | Whether DELETE deletes the user. With `false`, the user is deactivated |
| `autoProvision` | `true` | With `false`, POST is refused with 403 |

`externalId` is unique. Sending an `externalId` that another user has results in 409. `active` accepts a string (`"True"` / `"False"`) as well as a boolean.

### Attribute mapping

`UserAttributeMapper` converts between SCIM attributes and WordPress data in both directions:

| SCIM attribute | WordPress field | Notes |
|-----------|---------------------|------|
| `userName` | `user_login` | Immutable after creation |
| `name.givenName` | `first_name` | |
| `name.familyName` | `last_name` | |
| `displayName` | `display_name` | |
| `nickName` | `nickname` | |
| `profileUrl` | `user_url` | |
| `emails[primary].value` | `user_email` | Uses the primary email address, or the first one when there is none |
| `externalId` | `_wppack_scim_external_id` (meta) | ID at the IdP |
| `active` | `_wppack_scim_active` (meta) | `0`/`1` |
| `locale` | `locale` (meta) | |
| `timezone` | `_wppack_scim_timezone` (meta) | |
| `title` | `_wppack_scim_title` (meta) | |

Attributes omitted from a PUT keep the value saved in WordPress. To clear an optional attribute such as `title`, send an empty string in a PUT, or use `remove` in a PATCH. When `displayName` or `nickName` is cleared, WordPress saves the login name instead. `emails` and `active` cannot be cleared: they keep their value.

All user input is processed with the WordPress sanitization functions (`sanitize_user`, `sanitize_email`, `sanitize_text_field`, `esc_url_raw`).

A user created by SCIM gets the user meta `_wppack_provisioned` (`WPPack\Component\Security\Authentication\ProvisionedUser::META_KEY`) with the value `'1'`. A SAML login whose NameID equals the login name of this user (`userName`) is linked to the user even when the settings do not link existing users ([SAML Security](../security/saml-security.md)).

### Custom attribute mapping

#### Custom mapping definition (ScimAttributeMapping)

Custom mappings apply to user meta only. `ScimAttributeMapping` defines which custom SCIM attribute goes to which WordPress user meta:

```php
use WPPack\Component\Scim\Mapping\ScimAttributeMapping;

// Constructor: ScimAttributeMapping(string $scimPath, string $metaKey)
new ScimAttributeMapping('userType', 'user_type');
```

Inject the custom mappings into `UserAttributeMapper` through DI:

```php
use WPPack\Component\Scim\Mapping\ScimAttributeMapping;
use WPPack\Component\Scim\Mapping\UserAttributeMapper;

$builder->findDefinition(UserAttributeMapper::class)
    ->setArgument('$customMappings', [
        new ScimAttributeMapping('userType', 'user_type'),
        new ScimAttributeMapping('urn:ietf:params:scim:schemas:extension:enterprise:2.0:User:department', 'department'),
    ]);
```

A mapping works in both directions, so the saved meta is also part of the response. When an attribute of a schema extension is returned, that schema is added to `schemas`.

Only attributes with a string value can be mapped. Write a nested attribute with `.` (`name.middleName`), and an attribute of a schema extension with `:` after the schema name.

#### Customizing with events

For cases that custom mappings cannot handle (conditions, combining several attributes and so on), use event listeners.

**ScimUserAttributesMappedEvent** (SCIM → WordPress)

Dispatched after the SCIM attributes have been mapped to WordPress data and before the data is saved. `$data` (arguments of `wp_insert_user` / `wp_update_user`) and `$meta` (user meta) can be changed; `$scimAttributes` is read-only.

**ScimUserSerializedEvent** (WordPress → SCIM)

Dispatched after a WordPress user has been converted to SCIM JSON. `$scimAttributes` (the attributes of the SCIM response) can be changed; `$user` (`WP_User`) is read-only.

```php
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\Scim\Event\ScimUserAttributesMappedEvent;
use WPPack\Component\Scim\Event\ScimUserSerializedEvent;

final class CustomScimAttributeListener
{
    #[AsEventListener(event: ScimUserAttributesMappedEvent::class)]
    public function onAttributesMapped(ScimUserAttributesMappedEvent $event): void
    {
        $scimAttributes = $event->getScimAttributes();
        $meta = $event->getMeta();

        // Write an Enterprise extension attribute to custom meta
        $costCenter = $scimAttributes['urn:ietf:params:scim:schemas:extension:enterprise:2.0:User']['costCenter'] ?? null;
        if ($costCenter !== null) {
            $meta['cost_center'] = sanitize_text_field($costCenter);
            $event->setMeta($meta);
        }
    }

    #[AsEventListener(event: ScimUserSerializedEvent::class)]
    public function onUserSerialized(ScimUserSerializedEvent $event): void
    {
        $user = $event->getUser();
        $scimAttributes = $event->getScimAttributes();

        // Return user meta as an Enterprise extension attribute
        $costCenter = get_user_meta($user->ID, 'cost_center', true);
        if ($costCenter !== '') {
            $scimAttributes['urn:ietf:params:scim:schemas:extension:enterprise:2.0:User']['costCenter'] = $costCenter;
            $event->setScimAttributes($scimAttributes);
        }
    }
}
```

## Group management

A SCIM Group corresponds to a WordPress role:

| SCIM attribute | WordPress | Description |
|-----------|-----------|------|
| `id` | Role name (slug) | e.g. `editor`, `administrator`. On creation, `displayName` converted with `sanitize_key()` ("Shop Manager" → `shopmanager`) |
| `displayName` | Role label | e.g. "Editor", "Administrator" |
| `members` | Users in the role | `value` = user ID |

> **Membership is stored as metadata**
>
> SCIM group membership is stored as user meta, not as a WordPress role assignment (`$user->add_role()`):
>
> - **Storage**: a `_wppack_scim_group_{roleName} = '1'` meta key for each group
> - **Adding a member** — sets the metadata to `'1'` with `updateMeta()`
> - **Removing a member** — deletes the metadata with `deleteMeta()`
> - **SCIM User response** — the `groups` array contains the group membership from the SCIM meta
> - **Role assignment** — changing the membership does not change the WordPress role of the user

### Group CRUD

| Operation | HTTP method | Endpoint | Description |
|------|-------------|---------------|------|
| List | GET | `/scim/v2/Groups` | Lists the roles. `filter` supports `id` and `displayName` (case-insensitive, `eq` / `ne` / `co` / `sw` / `ew` / `pr`, `and` / `or`). Other attributes result in `invalidFilter` (400) |
| Get | GET | `/scim/v2/Groups/{id}` | Gets a single role |
| Create | POST | `/scim/v2/Groups` | Creates a role |
| Replace | PUT | `/scim/v2/Groups/{id}` | Updates the role, replaces the members |
| Partial update | PATCH | `/scim/v2/Groups/{id}` | Adds and removes members |
| Delete | DELETE | `/scim/v2/Groups/{id}` | Deletes the role |

A created role has no capabilities. With `allowGroupManagement` of `GroupController` (default `true`) set to `false`, create, replace, update and delete are refused with 403, and only list and get are allowed. To empty the members of a group, use a PATCH `remove` of `members`, or send an empty array for `members` with PUT or with a PATCH `replace`.

## Filters

SCIM filter expressions (RFC 7644 §3.4.2.2) are parsed and converted to `WP_User_Query` arguments.

### Supported operators

| Operator | Description | Example |
|--------|------|-----|
| `eq` | Equal | `userName eq "john"` |
| `ne` | Not equal | `active ne false` |
| `co` | Contains | `displayName co "Smith"` |
| `sw` | Starts with | `userName sw "j"` |
| `ew` | Ends with | `emails.value ew "@example.com"` |
| `pr` | Present | `externalId pr` |

`gt` / `ge` / `lt` / `le` are parsed, but no attribute supports them, so they result in `invalidFilter` (400).

### Logical operators

```
// AND (higher precedence)
userName eq "john" and active eq true

// OR (lower precedence)
name.familyName eq "Smith" or name.familyName eq "Jones"

// Grouping with parentheses
(name.familyName eq "Smith" or externalId eq "a1b2") and active eq true
```

Users are searched with a single `WP_User_Query`, so combinations are limited:

- `or` works when both sides are attributes in user meta (`name.givenName`, `name.familyName`, `externalId`, `active`). An `or` with `userName`, `displayName` or `emails.value` on either side results in `invalidFilter` (400)
- With `and`, you can use at most one of these: `co` / `sw` / `ew` on `userName`, and `eq` / `co` / `sw` / `ew` on `displayName` or `emails.value`

The user search covers the whole network. On a multisite, users who do not belong to the site that received the request are found as well.

### Attributes supported in filters

| SCIM attribute | Converted to in WP_User_Query |
|-----------|---------------------|
| `userName` | `login` (`eq`), `search` (`user_login` column) |
| `displayName` | `search` (`display_name` column) |
| `name.givenName` | `meta_query` (`first_name`) |
| `name.familyName` | `meta_query` (`last_name`) |
| `emails.value` | `search` (`user_email` column) |
| `externalId` | `meta_query` (`_wppack_scim_external_id`) |
| `active` | `meta_query` (`_wppack_scim_active`) |

Write the attribute names exactly as in the table (they are case-sensitive). Other attributes result in `invalidFilter` (400). Only users who were created by SCIM, or whose `active` was saved by SCIM, have the `active` meta.

## PATCH operations

Three kinds of PATCH operations are supported, following RFC 7644 §3.5.2:

| Operation | Description | Example |
|------|------|-----|
| `add` | Adds an attribute, or merges into the existing values | `{"op": "add", "path": "emails", "value": [...]}` |
| `replace` | Replaces an attribute | `{"op": "replace", "path": "name.givenName", "value": "Jane"}` |
| `remove` | Removes an attribute, or values from a multi-valued attribute | `{"op": "remove", "path": "members", "value": [{"value": "5"}]}` |

Operation names are case-insensitive. `path` is optional for `add` and `replace`; without it, the object in `value` is merged into the resource. In `path`, write a nested attribute with `.`, and an attribute of a schema extension with `:` after the schema name, as in `urn:ietf:params:scim:schemas:extension:enterprise:2.0:User:department`. With the name of a core schema, `urn:ietf:params:scim:schemas:core:2.0:User:displayName` is the same as `displayName`.

A `remove` on an attribute of a user clears the saved value, except for `emails` and `active` (see "Attribute mapping"). A `remove` of the `displayName` of a group results in `invalidValue` (400).

### Value filters

For a multi-valued attribute, a filter in `path` selects the values to change (RFC 7644 §3.5.2).

| Example `path` | Behavior |
|---|---|
| `emails[type eq "work"].value` | Changes only the `value` of the email address whose `type` is `work` |
| `members[value eq "5"]` (`remove`) | Removes only the member with ID 5 |
| `emails[type eq "home"].primary` (`remove`) | Removes only `primary` of the matching values |

When no value matches a `replace` / `add` and the filter is a single `attr eq "value"`, a value with that attribute is added (for example, `emails[type eq "work"].value` when there is no work email address). Otherwise the result is `noTarget` (400). Comparisons are case-insensitive, and boolean values such as `primary eq true` can be compared too.

### Immutable attributes

`userName` and `id` cannot be changed after creation. An attempt to change them with PATCH returns a `MutabilityException` (HTTP 400).

### PATCH request example

```json
{
  "schemas": ["urn:ietf:params:scim:api:messages:2.0:PatchOp"],
  "Operations": [
    {
      "op": "replace",
      "path": "name.givenName",
      "value": "Jane"
    },
    {
      "op": "replace",
      "path": "active",
      "value": false
    }
  ]
}
```

## Event system

EventDispatcher events are dispatched during the provisioning lifecycle:

### User events

| Event | When | Main data |
|---------|----------|-----------|
| `UserProvisionedEvent` | A user was created | `WP_User`, SCIM attributes |
| `UserUpdatedEvent` | A user was updated | `WP_User`, SCIM attributes (the request body for PUT, all attributes after the change for PATCH) |
| `UserDeactivatedEvent` | A user was deactivated (`active: false`, or DELETE when `allowUserDeletion` is `false`) | `WP_User` |
| `UserReactivatedEvent` | A user was reactivated | `WP_User` |
| `UserDeletedEvent` | A user was deleted | userId, userLogin |
| `ScimUserAttributesMappedEvent` | After SCIM→WP mapping (before saving) | SCIM attributes, WP data, WP meta |
| `ScimUserSerializedEvent` | After WP→SCIM mapping | SCIM attributes, WP_User |

### Group events

| Event | When | Main data |
|---------|----------|-----------|
| `GroupProvisionedEvent` | A role was created | roleName, roleLabel |
| `GroupUpdatedEvent` | A role was updated | roleName, SCIM attributes (the request body for PUT, all attributes after the change for PATCH) |
| `GroupDeletedEvent` | A role was deleted | roleName |
| `GroupMembershipChangedEvent` | The members changed | roleName, added[], removed[] |

### Event listener example

```php
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\Scim\Event\UserProvisionedEvent;
use WPPack\Component\Scim\Event\GroupMembershipChangedEvent;

final class ScimAuditListener
{
    #[AsEventListener(event: UserProvisionedEvent::class)]
    public function onUserProvisioned(UserProvisionedEvent $event): void
    {
        $user = $event->getUser();
        $attributes = $event->getScimAttributes();
        // Write an audit log...
    }

    #[AsEventListener(event: GroupMembershipChangedEvent::class)]
    public function onMembershipChanged(GroupMembershipChangedEvent $event): void
    {
        $roleName = $event->getRoleName();
        $added = $event->getAdded();       // list<int>
        $removed = $event->getRemoved();   // list<int>
        // Notify about the membership change...
    }
}
```

## DI integration

### ServiceProvider

```php
use WPPack\Component\Scim\DependencyInjection\ScimServiceProvider;

$builder->addServiceProvider(new ScimServiceProvider());
```

`ScimServiceProvider` registers these services:

- Authentication (`ScimUserStatusChecker`)
- Schema (`ServiceProviderConfig`)
- Mapper (`UserAttributeMapper`, `GroupMapper`)
- Serializer (`ScimUserSerializer`, `ScimGroupSerializer`)
- Filter (`FilterParser`, `WpUserQueryAdapter`)
- Patch (`PatchProcessor`)
- Repository (`ScimUserRepository`, `ScimGroupRepository`)
- Controller (`UserController`, `GroupController`, `SchemaController`, `ResourceTypeController`, `ServiceProviderConfigController`)

Register `EventDispatcherServiceProvider`, `SecurityServiceProvider` (which also registers `UserRepositoryInterface`) and `RestRegistry` separately. `ScimBearerAuthenticator` is not registered, so register it with the `security.authenticator` tag. On a multisite, pass the services of the Site component to the repositories. Without them, role operations and user deactivation affect only the current site:

```php
use WPPack\Component\DependencyInjection\Reference;
use WPPack\Component\Scim\Authentication\ScimBearerAuthenticator;
use WPPack\Component\Scim\Repository\ScimGroupRepository;
use WPPack\Component\Scim\Repository\ScimUserRepository;
use WPPack\Component\Site\BlogSwitcher;
use WPPack\Component\Site\SiteRepository;

$builder->register(ScimBearerAuthenticator::class)
    ->addArgument($token)
    ->addTag('security.authenticator');

$builder->register(BlogSwitcher::class);
$builder->register(SiteRepository::class);

foreach ([ScimUserRepository::class, ScimGroupRepository::class] as $repository) {
    $builder->findDefinition($repository)
        ->setArgument('$blogSwitcher', new Reference(BlogSwitcher::class))
        ->setArgument('$siteRepository', new Reference(SiteRepository::class));
}
```

After compiling the container, call `AuthenticationManager::register()` (see the [Security component](../security/README.md)). The [SCIM plugin](../../plugins/scim-plugin.md) sets all of this up.

### CompilerPass

```php
use WPPack\Component\EventDispatcher\DependencyInjection\RegisterEventListenersPass;
use WPPack\Component\Rest\DependencyInjection\RegisterRestControllersPass;
use WPPack\Component\Security\DependencyInjection\RegisterAuthenticatorsPass;

$builder->addCompilerPass(new RegisterAuthenticatorsPass());
$builder->addCompilerPass(new RegisterEventListenersPass());
$builder->addCompilerPass(new RegisterRestControllersPass());
```

## Discovery endpoints

Discovery endpoints are provided as specified by SCIM 2.0. Like the other endpoints, they require the Bearer token:

| Endpoint | Description |
|--------------|------|
| GET `/scim/v2/ServiceProviderConfig` | Publishes the supported features (Patch, Filter, authentication schemes) |
| GET `/scim/v2/Schemas` | Lists the User/Group schema definitions |
| GET `/scim/v2/Schemas/{id}` | Gets a single schema |
| GET `/scim/v2/ResourceTypes` | Lists the resource type definitions |
| GET `/scim/v2/ResourceTypes/{id}` | Gets a single resource type |

## Multisite support

SCIM handles a multisite as follows:

- **Route registration**: the SCIM plugin registers the REST API endpoints on the main site only. On subsites, only the refusal of logins of deactivated users runs
- **Role definitions**: `create` / `update` / `delete` are propagated to all sites with `forEachSite()`
- **Membership**: the user meta (`_wppack_scim_group_{roleName}`) is shared by the network, so it can be read on all sites
- **User deletion**: a deletion with `allowUserDeletion` set to `true` removes the account from the network (`UserRepository::deleteFromNetwork()`, `wpmu_delete_user()`). Unlike `wp_delete_user()`, which only removes the user from the site, this allows the login name and email address to be used again
- **User deactivation**: several layers of defense

| Layer | Single site | Multisite | Purpose |
|---------|--------|-------|------|
| `_wppack_scim_active = '0'` | ✅ | ✅ | SCIM state |
| `wp_authenticate_user` / `wppack_security_check_login` filters, `wp_authenticate_application_password_errors` action | ✅ | ✅ (all sites) | Blocks logins (password / SSO and passkeys / application passwords) |
| Destroying the sessions | ✅ | ✅ | Ends the sessions of a logged-in user |
| `set_role('')` | Current site | All sites the user belongs to | Removes the role |
| `wp_users.deleted = 1` | — | ✅ | Native WP deactivation (the same column as the deprecated `update_user_status()`) |

## Security considerations

| Threat | Countermeasure | Where |
|------|------|---------|
| Token leaks | `#[\SensitiveParameter]` keeps the token out of stack traces | `ScimBearerAuthenticator`, `ScimConfiguration` of the SCIM plugin |
| Timing attacks | Constant-time comparison with `hash_equals()` | `ScimBearerAuthenticator::authenticate()` |
| Unauthorized access | Token-based authorization with `#[IsGranted('scim_provision')]` + `ServiceToken` | All controllers |
| XSS / injection | Input processed with WordPress sanitization functions | `UserAttributeMapper` |
| Changing userName | `MutabilityException` refuses changes to immutable attributes | `UserController`, `PatchProcessor` |
| Malformed filters | `InvalidFilterException` handles parse failures safely | `FilterParser` |
| Duplicate or invalid users | A login name or email address in use results in `uniqueness` (409), a value WordPress refused to save in `invalidValue` (400). Never a 500 | `ScimUserRepository` |
| Logins of deactivated users | Refuses every login: password, application password, SSO and passkey | `ScimUserStatusChecker` |

## Package dependencies

| Package | Purpose |
|-----------|------|
| wppack/dependency-injection | DI container integration (ScimServiceProvider) |
| wppack/event-dispatcher | Event dispatching |
| wppack/http-foundation | Request/Response abstraction |
| wppack/rest | REST API endpoint definitions (`AbstractRestController`, `#[RestRoute]`) |
| wppack/role | Role and capability management (`#[IsGranted]`) |
| wppack/sanitizer | Input sanitization (UserAttributeMapper, GroupController) |
| wppack/security | Authentication framework (`StatelessAuthenticatorInterface`, `SelfValidatingPassport`) |
| wppack/site | Multisite support |
| wppack/user | User repository (`UserRepositoryInterface`) |
