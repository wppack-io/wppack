# wppack/passkey-security

WebAuthn/Passkey authentication bridge for WPPack Security. Implements `AuthenticatorInterface` for passwordless login using FIDO2/WebAuthn passkeys.

## Installation

```bash
composer require wppack/passkey-security
```

## Requirements

- PHP 8.2+
- `wppack/security` ^1.0
- `web-auth/webauthn-lib` ^5.3

For a ready-made login, install `wppack/passkey-login-plugin`. This package does not create the credentials table itself.

## Features

- Passkey registration and authentication via WebAuthn
- Multiple passkeys per user with device name management
- AAGUID-based device identification (iCloud Passkey, Google, YubiKey, etc.)
- Backup eligible (Synced) vs Device-bound classification
- Signature counter validation for clone detection
- Challenge management via WordPress Transient API

## Documentation

See [docs/components/security/passkey-security.md](../../../../../docs/components/security/passkey-security.md) for full documentation.

## License

MIT
