# Passkey reference

English | [日本語](../../../ja/components/security/passkey/reference.md)

The settings, the REST API and the classes. For the setup, see [Logging in with passkeys](README.md).

## PasskeyConfiguration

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

## REST API

The routes start with `/wp-json/wppack/v1/passkey`.

| Method | Route | Login | Description |
|---|---|---|---|
| POST | `/authenticate/options` | No | Returns the authentication options and a `challengeKey` |
| POST | `/authenticate/verify` | No | Verifies the signature and logs the user in |
| POST | `/register/options` | Yes | Returns the registration options and a `challengeKey` |
| POST | `/register/verify` | Yes | Verifies the registration and saves the passkey (201). Without `deviceName`, the name comes from the type of authenticator |
| GET | `/credentials` | Yes | Lists the user's own passkeys |
| PUT | `/credentials/{id}` | Yes | Changes `deviceName` of the user's own passkey |
| DELETE | `/credentials/{id}` | Yes | Deletes the user's own passkey |

`verify` takes the result of the WebAuthn API of the browser (binary values in Base64URL) and the `challengeKey`. A `challengeKey` works once, within 300 seconds.

## Security measures

| Item | Behavior |
|---|---|
| Reuse of a challenge | One verification invalidates it. Of requests that arrive at the same time, only one is accepted |
| Origin | Only HTTPS is accepted. HTTP is accepted as well when the RP ID is `localhost` or `*.localhost` |
| Registration | Only the user who asked for the challenge can complete it. The limit is checked again right before saving |
| Refused logins | A user refused by the spam check of a multisite or the `wppack_security_check_login` filter gets a 403 |

### With the Two Factor plugin

A passkey verified with a PIN or biometrics is two factors by itself, so the second step of the Two Factor plugin is skipped. Without that verification, the login of a user who uses Two Factor is refused (403). Set `userVerification: 'required'` when you use both.

## Classes

| Class | Role |
|---|---|
| `CeremonyManager` | Manages the options and challenges of registrations and logins |
| `AuthenticationController`, `RegistrationController`, `CredentialController` | REST API |
| `DatabaseCredentialRepository` | Stores the passkeys in the database |
| `PasskeyCredential` | A stored passkey |
| `AaguidResolver` | Gets a name such as `iCloud Passkey` from the identifier of an authenticator (AAGUID) |

### CeremonyManager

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

### CredentialRepositoryInterface

Implement this to store passkeys somewhere other than the database.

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

### PasskeyCredential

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
