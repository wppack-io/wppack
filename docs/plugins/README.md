# Plugin packages

English | [日本語](../ja/plugins/README.md)

Packages that integrate the components as WordPress plugins. Each plugin depends on its component packages and provides the integration with the WordPress admin, the REST API and hooks.

## Packages

| Package | Description | Main dependencies |
|-----------|------|---------|
| [wppack/eventbridge-scheduler-plugin](./eventbridge-scheduler-plugin.md) | EventBridge-based scheduler (**not implemented yet**; package definition only) | wppack/scheduler, wppack/messenger |
| [wppack/s3-storage-plugin](./s3-storage-plugin.md) | S3-based media storage | wppack/s3-storage, wppack/messenger, wppack/media |
| [wppack/amazon-mailer-plugin](./amazon-mailer-plugin.md) | Mail delivery through Amazon SES | wppack/amazon-mailer, wppack/hook |
| [wppack/debug-plugin](./debug-plugin.md) | Debug toolbar | wppack/debug, wppack/hook |
| [wppack/redis-cache-plugin](./redis-cache-plugin.md) | Redis object cache | wppack/cache, wppack/redis-cache |
| [wppack/saml-login-plugin](./saml-login-plugin.md) | SAML 2.0 SSO login | wppack/saml-security, wppack/security |
| [wppack/scim-plugin](./scim-plugin.md) | SCIM 2.0 provisioning | wppack/scim, wppack/security |
| [wppack/oauth-login-plugin](./oauth-login-plugin.md) | OAuth 2.0 / OpenID Connect SSO login | wppack/oauth-security, wppack/security |
| [wppack/passkey-login-plugin](./passkey-login-plugin.md) | Passwordless login with WebAuthn/passkeys | wppack/passkey-security, wppack/security |
| [wppack/monitoring-plugin](./monitoring-plugin.md) | Infrastructure monitoring dashboard | wppack/monitoring (wppack/cloudwatch-monitoring for CloudWatch) |
| [wppack/role-provisioning-plugin](./role-provisioning-plugin.md) | Rule-based role assignment and site membership | wppack/admin, wppack/rest, wppack/role, wppack/site |

## Common patterns

### Namespace

Every plugin package uses the `WPPack\Plugin\{Name}\` namespace:

```
WPPack\Plugin\SamlLoginPlugin\
WPPack\Plugin\S3StoragePlugin\
WPPack\Plugin\AmazonMailerPlugin\
```

### Plugin structure

The plugins share a structure. Directories a plugin does not need are left out:

```
src/Plugin/{Name}/
├── wppack-{slug}.php      # Bootstrap (Kernel::registerPlugin())
├── composer.json          # Package definition
├── README.md              # Package README (English)
├── src/
│   ├── {Name}.php             # Plugin class (AbstractPlugin)
│   ├── Admin/                 # Settings page and its REST API
│   ├── Configuration/         # Settings value objects
│   ├── DependencyInjection/   # Service registration
│   ├── Handler/               # Message handlers
│   └── Message/               # Message definitions
├── routes/                # JavaScript of the settings page
├── build/                 # Built JavaScript / CSS
├── languages/             # Translations
└── tests/
```

### AWS dependencies

Some plugins use AWS services. The plugin or its component depends on the `async-aws/*` packages:

- `async-aws/sqs` - Amazon SQS (required by `wppack/sqs-messenger`)
- `async-aws/s3` - Amazon S3 (required by `wppack/s3-storage-plugin` and `wppack/s3-storage`)
- `async-aws/ses` - Amazon SES (required by `wppack/amazon-mailer`)
- `async-aws/cloud-watch` - Amazon CloudWatch (required by `wppack/cloudwatch-monitoring`)

### Environment variables (common)

```bash
# AWS credentials (shared by the plugins that use AWS; no keys are needed where an IAM role is used)
AWS_ACCESS_KEY_ID=your-access-key
AWS_SECRET_ACCESS_KEY=your-secret-key
AWS_REGION=ap-northeast-1
```
