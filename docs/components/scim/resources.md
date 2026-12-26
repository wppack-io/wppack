# Users and groups

English | [日本語](../../ja/components/scim/resources.md)

Describes the SCIM API for users and groups and what it does in WordPress. For the setup, see [Scim](README.md).

## Users

| Operation | Method | Endpoint | Description |
|---|---|---|---|
| List | GET | `/scim/v2/Users` | Supports [filters](filters.md) and pagination |
| Get | GET | `/scim/v2/Users/{id}` | Gets one user |
| Create | POST | `/scim/v2/Users` | Creates a user. `userName` and `emails` are required |
| Replace | PUT | `/scim/v2/Users/{id}` | Updates the attributes that were sent |
| Partial update | PATCH | `/scim/v2/Users/{id}` | Applies [PATCH](patch.md) operations |
| Delete | DELETE | `/scim/v2/Users/{id}` | Deactivates the user. Deletes the user if [`allowUserDeletion`](README.md#changing-the-behavior) is `true` |

- A POST or PUT with an `externalId` that another user has returns 409.
- `active` accepts the strings `"True"` and `"False"` as well as a boolean.
- For where the attributes are saved, see [Attributes](attributes.md).

### Deactivating users

On `active: false`, or on DELETE while `allowUserDeletion` is `false`, the following happens.

| Action | Single site | Multisite | Purpose |
|---|---|---|---|
| Set the user meta `_wppack_scim_active` to `0` | Yes | Yes | Saves the state in SCIM |
| Refuse logins | Yes | Yes | Prevents logins with a password, application password, SSO or passkey |
| Destroy the sessions | Yes | Yes | Ends the sessions of a logged-in user |
| Remove the roles | Current site | All sites the user belongs to | Revokes the capabilities |
| Set `deleted` in the `wp_users` table to `1` | No | Yes | Reflects the state in WordPress as well |

Reactivating the user with `active: true` assigns the role in `defaultRole` on sites where the user has no role.

### Linking with SAML logins

Users created by SCIM have the user meta `_wppack_provisioned` with the value `'1'`. If the NameID of a SAML login equals the login name of the user (`userName`), the login is linked to this user, even if the settings do not link existing users ([SAML](../security/saml/users.md#users-created-by-scim)).

## Groups

A SCIM group corresponds to a WordPress role.

| SCIM attribute | WordPress | Description |
|---|---|---|
| `id` | Identifier of the role | Example: `editor`. On creation, `displayName` converted with `sanitize_key()` ("Shop Manager" → `shopmanager`) |
| `displayName` | Display name of the role | Example: "Editor" |
| `members` | Members of the group | `value` is the user ID |

| Operation | Method | Endpoint | Description |
|---|---|---|---|
| List | GET | `/scim/v2/Groups` | Lists the roles. Supports [filters](filters.md#group-filters) and pagination |
| Get | GET | `/scim/v2/Groups/{id}` | Gets one role |
| Create | POST | `/scim/v2/Groups` | Creates a role |
| Replace | PUT | `/scim/v2/Groups/{id}` | Updates the display name of the role and replaces the members |
| Partial update | PATCH | `/scim/v2/Groups/{id}` | Updates the display name, adds and removes members |
| Delete | DELETE | `/scim/v2/Groups/{id}` | Deletes the role |

- A created role has no capabilities.
- To remove all members, `remove` `members` with PATCH, or send an empty array for `members` with PUT or a PATCH `replace`.

### Where membership is stored

Membership is saved as `'1'` in the user meta `_wppack_scim_group_{identifier of the role}`. Adding or removing members **does not change the WordPress roles of the users**.

Membership is included in `groups` of the SCIM user response.

## Behavior on a multisite

This is the behavior after the [multisite setup](README.md#using-it-on-a-multisite).

| Target | Behavior |
|---|---|
| Creating, updating and deleting roles | Applied to all sites |
| Membership | User meta is shared by the network, so it can be read on all sites |
| Searching for users | Covers the whole network, including users who do not belong to the site that received the request |
| Deleting users | Removes the account from the network. The login name and email address can be used again |
| Deactivating users | See [Deactivating users](#deactivating-users) |

The [SCIM plugin](../../plugins/scim-plugin.md) registers the endpoints on the main site only. On subsites, it only refuses the logins of deactivated users.
