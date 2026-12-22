# PasskeySecurity

English | [日本語](../../ja/components/security/passkey-security.md)

WebAuthn/Passkey authentication bridge

## Overview

| Item | Value |
|------|-----|
| Package | `wppack/passkey-security` |
| Namespace | `WPPack\Component\Security\Bridge\Passkey\` |
| Layer | Abstraction (Bridge) |
| Main dependencies | `wppack/security`, `web-auth/webauthn-lib ^5.3` |

A Bridge package that integrates passwordless authentication with WebAuthn/passkeys into the WPPack Security component. It provides an implementation of the WebAuthn protocol based on `web-auth/webauthn-lib` and an abstraction for credential storage.

## Installation

```bash
composer require wppack/passkey-security
```

## Core classes

### CeremonyManager

Manages the WebAuthn registration (attestation) and authentication (assertion) ceremonies. It creates, stores and consumes the challenges, which it keeps temporarily with `TransientManager`.

```php
use WPPack\Component\Security\Bridge\Passkey\Ceremony\CeremonyManager;

$ceremonyManager = new CeremonyManager(
    config: $config,               // PasskeyConfiguration
    repository: $repository,       // CredentialRepositoryInterface
    transients: $transientManager,
    blogContext: $blogContext,     // makes the main site the default RP ID on a multisite (optional)
);

// Create registration options (for a logged-in user)
['options' => $options, 'challengeKey' => $challengeKey] = $ceremonyManager->createRegistrationOptions($user);

// Create authentication options (for the login page)
['options' => $options, 'challengeKey' => $challengeKey] = $ceremonyManager->createAuthenticationOptions();

// Consume the challenge (during verification). It works once; null when it cannot be used
$data = $ceremonyManager->consumeChallenge($challengeKey);

// Ceremony steps for verification (only a localhost RP ID accepts an http origin)
$factory = $ceremonyManager->createCeremonyStepManagerFactory($rpId);
```

Main settings (all except the challenge TTL can be changed with `PasskeyConfiguration`):

- **Resident key**: `required` (only discoverable credentials are allowed)
- **Algorithms**: ES256 (-7), RS256 (-257)
- **Challenge TTL**: 300 seconds (fixed)
- **Attestation**: `none`

### CredentialRepositoryInterface

The persistence interface for passkey credentials. `DatabaseCredentialRepository` is provided as the default implementation.

```php
interface CredentialRepositoryInterface
{
    /** @return list<PasskeyCredential> */
    public function findByUserId(int $userId): array;
    public function findByCredentialId(string $credentialId): ?PasskeyCredential;
    public function save(PasskeyCredential $credential): void;
    public function updateCounter(int $id, int $newCounter): void;
    public function updateLastUsed(int $id): void;
    public function updateDeviceName(int $id, string $name): void;
    public function delete(int $id): void;

    /** @return list<PasskeyCredential> */
    public function findAll(): array;
}
```

`DatabaseCredentialRepository` uses the `wppack_passkey_credentials` table (with the base prefix; on a multisite it is shared by the network). The Bridge does not create this table. The [Passkey Login plugin](../../plugins/passkey-login-plugin.md) creates it with a migration.

### AaguidResolver

A utility class that derives the device name of an authenticator from its AAGUID. It knows the major authenticators, such as Apple iCloud Passkey, Google Password Manager, Windows Hello, YubiKey, 1Password and Bitwarden.

```php
use WPPack\Component\Security\Bridge\Passkey\Storage\AaguidResolver;

$name = AaguidResolver::resolve('fbfc3007-154e-4ecc-8c0b-6e020557d7bd');
// => 'iCloud Passkey'

$name = AaguidResolver::resolve('unknown-aaguid');
// => 'Passkey'
```

### REST controllers

There are three REST controllers:

| Controller | Namespace | Description |
|--------------|---------|------|
| `AuthenticationController` | `wppack/v1/passkey` | Assertion ceremony (public) |
| `RegistrationController` | `wppack/v1/passkey` | Attestation ceremony (login required) |
| `CredentialController` | `wppack/v1/passkey` | Lists, renames and deletes the logged-in user's own credentials (login required) |

| Method | Route | Description |
|---|---|---|
| POST | `/authenticate/options` | Returns the authentication options and a `challengeKey` |
| POST | `/authenticate/verify` | Verifies the assertion and logs the user in |
| POST | `/register/options` | Returns the registration options and a `challengeKey` |
| POST | `/register/verify` | Verifies the attestation and saves the credential (201). Without `deviceName`, the name is derived from the AAGUID |
| GET | `/credentials` | Lists the credentials |
| PUT | `/credentials/{id}` | Changes `deviceName` |
| DELETE | `/credentials/{id}` | Deletes the credential |

### Security behavior

- **A challenge works once**: `consumeChallenge()` returns the data only to the request that deleted the transient of the challenge itself. Of two requests that arrive at the same time with the same challenge, one gets `Invalid or expired challenge.`
- **http origins**: Only the RP IDs `localhost` and `*.localhost` accept an http origin (browsers treat them as a secure context). Any other RP ID accepts only an https origin
- **Registration**: A registration challenge can be used only by the logged-in user who created it. The limit per user (`maxCredentialsPerUser`) is checked again right before saving
- **Login**: After the passkey has been verified, `AuthenticationSession::checkLogin()` applies the multisite spam check and the `wppack_security_check_login` filter (a refused user gets 403), then the cookies are set and the `wp_login` action runs. A passkey with user verification (PIN or biometrics) is two factors, so the `wp_login` callback of the Two Factor plugin is removed. With a passkey without user verification, a user who uses Two Factor gets 403 (users with two-factor authentication need `userVerification: 'required'`)

## Data model

### PasskeyCredential

The value object of a passkey credential.

```php
final readonly class PasskeyCredential
{
    public function __construct(
        public int $id,
        public int $userId,
        public string $credentialId,     // Base64URL encoded
        public string $publicKey,         // Base64 encoded
        public int $counter,              // signature counter
        public array $transports,         // ['internal', 'hybrid', ...]
        public string $deviceName,        // device name
        public string $aaguid,            // AAGUID (UUID)
        public bool $backupEligible,      // whether it is a synced passkey
        public \DateTimeImmutable $createdAt,
        public ?\DateTimeImmutable $lastUsedAt,
    ) {}
}
```

### PasskeyConfiguration

A value object that defines the settings of the WebAuthn ceremonies.

```php
use WPPack\Component\Security\Bridge\Passkey\Configuration\PasskeyConfiguration;

$config = new PasskeyConfiguration(
    rpName: 'My WordPress Site',
    rpId: 'example.com',
    userVerification: 'preferred',
    timeout: 60000,
    attestation: 'none',
);
```

| Parameter | Type | Default | Description |
|---|---|---|---|
| `rpName` | `string` | `''` | Display name of the RP. The site name when empty |
| `rpId` | `string` | `''` | RP ID. The host of the site URL (of the main site on a multisite) when empty |
| `origin` | `string` | `''` | Not used for verification |
| `timeout` | `int` | `60000` | Ceremony timeout in milliseconds. Not sent when `0` or less |
| `attestation` | `string` | `'none'` | Requested attestation |
| `userVerification` | `string` | `'preferred'` | User verification (`required` / `preferred` / `discouraged`) |
| `residentKey` | `string` | `'required'` | Resident key requirement |
| `algorithms` | `list<int>` | `[-7, -257]` | COSE algorithm IDs |
| `authenticatorAttachment` | `string` | `''` | Type of authenticator (`platform` / `cross-platform`). Not sent when empty |
| `maxCredentialsPerUser` | `int` | `3` | Maximum number of passkeys per user |

## Library dependencies

| Library | Version | Purpose |
|-----------|-----------|------|
| `web-auth/webauthn-lib` | `^5.3` | WebAuthn protocol implementation (attestation/assertion verification, CBOR parsing) |
