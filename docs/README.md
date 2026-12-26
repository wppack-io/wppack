# WPPack Documentation

English | [日本語](ja/README.md)

How to use the WPPack components and plugins, how they are designed, and how to develop them. See [introduction.md](ja/introduction.md) (Japanese) for an overview of the project and the reasons to adopt it.

## Where to start

| Goal | Page |
|---|---|
| Look up how to use a feature | [Components](components/README.md) |
| Install a ready-to-use WordPress plugin | [Plugins](plugins/README.md) |
| Build a plugin or theme with WPPack | [Guides](guides/README.md) |
| See the structure of WPPack, the supported clouds and the tests | [Architecture](architecture/README.md) |
| Look up the internals of WordPress | [WordPress core reference](ja/wordpress/README.md) (Japanese) |
| Contribute to WPPack | [CONTRIBUTING.md](../CONTRIBUTING.md), [coding-standards.md](../coding-standards.md) |

## Requirements

- PHP 8.2 or later
- WordPress 7.2 or later
- Composer 2.x

## Installation

Install only the packages that you need.

```bash
# Add one feature to an existing plugin
composer require wppack/option

# Use as the foundation of a plugin
composer require wppack/kernel wppack/dependency-injection wppack/event-dispatcher

# Install a WordPress plugin
composer require wppack/saml-login-plugin
```

## Development setup

```bash
git clone https://github.com/wppack-io/wppack.git
cd wppack
composer install
docker compose up -d --wait   # With Apple container: bin/test-services up
```

These commands check a change. See [Testing](architecture/testing.md) for details on the tests.

```bash
vendor/bin/phpstan analyse                      # Static analysis (level 8)
vendor/bin/php-cs-fixer fix --dry-run --diff    # Code style (PER Coding Style)
vendor/bin/phpunit                              # Tests
```
