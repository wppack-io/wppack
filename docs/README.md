# WPPack Documentation

English | [日本語](./ja/README.md)

This documentation covers the design of WPPack, its component specifications, and operational guides. For a project overview and the reasons to adopt WPPack, see the [README.md](../README.md) at the repository root.

## Documentation Structure

### [architecture/](./architecture/README.md) - Architecture

The design and structure of the whole project: component categories, multi-cloud strategy, serverless support, and monorepo layout. See [architecture/README.md](./architecture/README.md).

### [components/](./components/README.md) - Components

Detailed documentation for each component package, grouped into 8 categories: Substrate / Data / Content / Identity & Security / HTTP / Presentation / Admin / Utility. See [components/README.md](./components/README.md). The page for each component is available in Japanese only.

### [plugins/](./plugins/README.md) - Plugins

Detailed documentation for the WordPress plugin packages. See [plugins/README.md](./plugins/README.md).

### [guides/](./guides/README.md) - Guides

Practical development guides. See [guides/README.md](./guides/README.md).

### [wordpress/](./ja/wordpress/README.md) (Japanese) - WordPress Core Specifications

A reference on WordPress internals. See [wordpress/README.md](./ja/wordpress/README.md) (Japanese).

## Getting Started

### Requirements

- PHP 8.2 or higher
- Composer 2.x
- WordPress 7.2 or higher

### Installation

Install the components you need individually:

```bash
# A single utility (inside an existing plugin)
composer require wppack/option

# A composed stack
composer require wppack/kernel wppack/dependency-injection wppack/event-dispatcher

# A distributable plugin
composer require wppack/saml-login-plugin
```

Usage examples for each component are in its `components/{name}/` documentation or in `src/Component/{Name}/README.md`.

### Setting Up a Development Environment

```bash
git clone https://github.com/wppack-io/wppack.git
cd wppack
composer install
docker compose up -d --wait   # with Apple container: bin/test-services up
```

### CI Commands

```bash
vendor/bin/phpstan analyse                      # static analysis (level: 8)
vendor/bin/php-cs-fixer fix --dry-run --diff    # code style check (PER Coding Style)
vendor/bin/phpunit                              # run the tests
```

Coding conventions, the commit message format, and the checklist for adding a component are in [coding-standards.md](../coding-standards.md). The issue and pull request process is in [CONTRIBUTING.md](../CONTRIBUTING.md).
