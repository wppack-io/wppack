# Logging in with passkeys

English | [日本語](../../../ja/components/security/passkey/README.md)

Lets users log in to WordPress with passkeys (WebAuthn), which use a fingerprint, face recognition, the screen lock, a security key and so on. It provides a REST API to register, use and manage passkeys.

```mermaid
sequenceDiagram
    actor U as User
    participant B as Browser
    participant W as WordPress

    B->>W: Ask to log in
    W->>B: Return a challenge
    B->>U: Ask for the fingerprint, for example
    U->>B: Confirm
    B->>W: Send the signature
    W->>W: Verify it with the registered public key
    W->>B: Logged in
```

## Where to start

| Goal | Page |
|---|---|
| Set it up on a settings screen, without code | [Passkey Login plugin](../../../plugins/passkey-login-plugin.md) |
| Build it into a plugin of your own | [Build in the REST API](#build-in-the-rest-api) on this page |
| Look up settings, the REST API and security measures | [Reference](reference.md) |

The plugin includes the button on the login page, the management on the profile screen and the creation of the table. In a plugin of your own, you implement them.

## Installation

```bash
composer require wppack/passkey-security
```

## Build in the REST API

This assumes that [the container of Security has been created](../README.md#1-create-the-container).

> [!IMPORTANT]
> Passkeys need HTTPS. Only `localhost` also works with HTTP.

### 1. Create the table

Create the table that stores the passkeys, `wppack_passkey_credentials`, for example when your plugin is activated. On a multisite, the network shares one table.

```php
use WPPack\Component\Database\DatabaseManager;

require_once ABSPATH . 'wp-admin/includes/upgrade.php';

$db = new DatabaseManager();
$table = $db->basePrefix() . 'wppack_passkey_credentials';
$charsetCollate = $db->charsetCollate();

dbDelta("CREATE TABLE {$table} (
    id bigint(20) NOT NULL AUTO_INCREMENT,
    user_id bigint(20) NOT NULL,
    credential_id varchar(1024) NOT NULL,
    public_key text NOT NULL,
    counter bigint(20) NOT NULL DEFAULT 0,
    transports varchar(255) DEFAULT '[]',
    device_name varchar(255) DEFAULT '',
    aaguid char(36) DEFAULT '',
    backup_eligible tinyint(1) DEFAULT 0,
    created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_used_at datetime DEFAULT NULL,
    PRIMARY KEY  (id),
    UNIQUE KEY credential_id (credential_id(191)),
    KEY user_id (user_id)
) {$charsetCollate};");
```

### 2. Register the REST API

```php
use Psr\Log\NullLogger;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Rest\RestRegistry;
use WPPack\Component\Security\AuthenticationSession;
use WPPack\Component\Security\Bridge\Passkey\Ceremony\CeremonyManager;
use WPPack\Component\Security\Bridge\Passkey\Configuration\PasskeyConfiguration;
use WPPack\Component\Security\Bridge\Passkey\Controller\AuthenticationController;
use WPPack\Component\Security\Bridge\Passkey\Controller\CredentialController;
use WPPack\Component\Security\Bridge\Passkey\Controller\RegistrationController;
use WPPack\Component\Security\Bridge\Passkey\Storage\DatabaseCredentialRepository;
use WPPack\Component\Site\BlogContext;
use WPPack\Component\Transient\TransientManager;

$config = new PasskeyConfiguration(userVerification: 'required');
$repository = new DatabaseCredentialRepository(new DatabaseManager());
$session = $container->get(AuthenticationSession::class);
$blogContext = new BlogContext();
$ceremony = new CeremonyManager($config, $repository, new TransientManager(), $blogContext);
$logger = new NullLogger();

$rest = new RestRegistry($container->get(Request::class));
$rest->register(new AuthenticationController($ceremony, $repository, $config, $session, $logger, $blogContext));
$rest->register(new RegistrationController($ceremony, $repository, $config, $session, $logger, $blogContext));
$rest->register(new CredentialController($repository, $session));
```

Run this before `rest_api_init`, in `plugins_loaded` for example. A PSR-3 logger as `$logger` records why a request failed.

### 3. Call it from the browser

A login button. It gets a challenge from `options`, and sends the result of the WebAuthn API of the browser to `verify`.

```js
// Script of the login page
const api = '/wp-json/wppack/v1/passkey';
const post = ( path, body = {} ) =>
	fetch( api + path, {
		method: 'POST',
		headers: { 'Content-Type': 'application/json' },
		body: JSON.stringify( body ),
	} ).then( ( response ) => response.json() );

document.querySelector( '#passkey-login' ).addEventListener( 'click', async () => {
	const { challengeKey, ...options } = await post( '/authenticate/options' );

	// Asks the user for the fingerprint, for example
	const credential = await navigator.credentials.get( {
		publicKey: PublicKeyCredential.parseRequestOptionsFromJSON( options ),
	} );

	const result = await post( '/authenticate/verify', { ...credential.toJSON(), challengeKey } );
	if ( result.success ) {
		window.location.href = '/wp-admin/'; // The URL to show after the login
	}
} );
```

Registration works the same way: pass the result of `/register/options` to `PublicKeyCredential.parseCreationOptionsFromJSON()` and `navigator.credentials.create()`, and send the result to `/register/verify`. The API to register and manage passkeys needs a logged-in user, so send the value of `wp_create_nonce('wp_rest')` in the `X-WP-Nonce` header.
