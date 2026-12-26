# Plugins

English | [日本語](../ja/plugins/README.md)

Plugins for using the WPPack components from the WordPress admin. Install only those you need.

## Where to start

| Goal | Plugin |
|---|---|
| Log in with accounts of Google, Microsoft Entra ID, GitHub and others | [OAuthLoginPlugin](oauth-login-plugin.md) |
| Log in with a SAML 2.0 IdP | [SamlLoginPlugin](saml-login-plugin.md) |
| Log in with passkeys | [PasskeyLoginPlugin](passkey-login-plugin.md) |
| Manage users and groups from an IdP (SCIM) | [ScimPlugin](scim-plugin.md) |
| Assign roles by rules | [RoleProvisioningPlugin](role-provisioning-plugin.md) |
| Keep media in Amazon S3 | [S3StoragePlugin](s3-storage-plugin.md) |
| Send email with Amazon SES | [AmazonMailerPlugin](amazon-mailer-plugin.md) |
| Run WP-Cron and Action Scheduler with Amazon EventBridge | [EventBridgeSchedulerPlugin](eventbridge-scheduler-plugin.md) |
| Use Redis for the object cache | [RedisCachePlugin](redis-cache-plugin.md) |
| Show metrics of the infrastructure in the admin | [MonitoringPlugin](monitoring-plugin.md) |
| Show a debug toolbar | [DebugPlugin](debug-plugin.md) |

Must-use plugins need neither activation in the admin nor settings. See [Must-use plugins](mu-plugins.md) for the installation.

| Goal | Must-use plugin |
|---|---|
| Run WordPress on AWS Lambda | [Lambda](mu-plugins.md#lambda) |
| Correct the URLs of a multisite with WordPress in `/wp` | [MultisiteUrlFixer](mu-plugins.md#multisiteurlfixer) |
| Use the themes bundled with WordPress | [ThemeDirectory](mu-plugins.md#themedirectory) |

## Installation

Install a plugin with Composer and activate it in the admin. The package name is `wppack/` followed by the file name of its page.

```bash
composer require wppack/s3-storage-plugin
```

Plugins are configured on their settings page, with constants or with environment variables. See each page for what it supports.

## AWS credentials

Plugins that use AWS can share the same credentials. Where an IAM role is used, no keys are needed.

```bash
AWS_ACCESS_KEY_ID=your-access-key
AWS_SECRET_ACCESS_KEY=your-secret-key
AWS_REGION=ap-northeast-1
```

The following packages access the AWS APIs. They are installed with the plugin or its component.

| Package | Service | Used by |
|---|---|---|
| `async-aws/s3` | Amazon S3 | `wppack/s3-storage-plugin`, `wppack/s3-storage` |
| `async-aws/ses` | Amazon SES | `wppack/amazon-mailer` |
| `async-aws/scheduler` | Amazon EventBridge Scheduler | `wppack/eventbridge-scheduler-plugin`, `wppack/eventbridge-scheduler` |
| `async-aws/sqs` | Amazon SQS | `wppack/sqs-messenger` |
| `async-aws/cloud-watch` | Amazon CloudWatch | `wppack/cloudwatch-monitoring` |

## Structure of a plugin

The namespace is `WPPack\Plugin\{Name}\`, and the source is in `src/Plugin/{Name}/`. The plugins share a structure; directories a plugin does not need are left out.

| Path | Content |
|---|---|
| `wppack-{slug}.php` | Main file of the plugin. Registers it with `Kernel::registerPlugin()` |
| `src/{Name}.php` | Plugin class (`AbstractPlugin`) |
| `src/Admin/` | Settings page and its REST API |
| `src/Configuration/` | Value objects of the settings |
| `src/DependencyInjection/` | Registration of services |
| `src/Message/`, `src/Handler/` | Messages and handlers |
| `routes/` | JavaScript of the settings page |
| `build/` | Built JavaScript and CSS |
| `languages/` | Translations |
| `tests/` | Tests |

For how to create a plugin, see the [Kernel component](../components/kernel/README.md).
