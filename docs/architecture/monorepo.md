# Monorepo Structure

English | [日本語](../ja/architecture/monorepo.md)

## Overview

WPPack is managed as a monorepo. Each package is split with splitsh-lite and published as an individual read-only repository. Development happens in the monorepo, and users install individual packages with Composer.

## Directory Layout

```
wppack/
├── src/
│   ├── Component/
│   │   ├── Messenger/
│   │   │   ├── composer.json
│   │   │   ├── src/
│   │   │   ├── tests/
│   │   │   └── Bridge/            # implementations per external service or library
│   │   │       └── Sqs/           # a separate package (wppack/sqs-messenger)
│   │   │           ├── composer.json
│   │   │           ├── src/
│   │   │           └── tests/
│   │   ├── Scheduler/
│   │   │   ├── composer.json
│   │   │   └── src/
│   │   ├── Hook/
│   │   │   ├── composer.json
│   │   │   └── src/
│   │   └── ...
│   ├── Plugin/                    # WordPress plugins
│   │   ├── AmazonMailerPlugin/
│   │   │   ├── composer.json
│   │   │   ├── wppack-amazon-mailer.php   # main plugin file
│   │   │   ├── src/
│   │   │   └── tests/
│   │   ├── S3StoragePlugin/
│   │   └── ...
│   └── MuPlugin/                  # must-use plugins
│       ├── Lambda/
│       ├── MultisiteUrlFixer/
│       └── ThemeDirectory/
├── tests/                         # shared bootstrap and test support
│                                  # (the tests themselves are in each package's tests/)
├── docs/                          # English documentation
│   ├── README.md
│   ├── architecture/
│   ├── components/README.md       # component catalogue (individual pages are Japanese only)
│   ├── guides/
│   ├── plugins/
│   └── ja/                        # Japanese documentation
│       ├── README.md
│       ├── architecture/
│       ├── components/            # details of every component
│       ├── guides/
│       ├── plugins/
│       └── wordpress/             # WordPress core specifications (Japanese only)
├── bin/                           # scripts for test services and updating translations
├── docker/                        # Dockerfiles and settings for test services
├── web/                           # WordPress for local development
├── composer.json                  # root composer.json
├── package.json                   # build of the admin scripts (npm workspaces)
├── .github/
│   └── workflows/
│       ├── ci.yml                 # PHPStan, code style, tests
│       └── verify-lockfile.yml    # verifies actions.lock
└── ...
```

English and Japanese documents share the same relative path (`docs/plugins/x.md` and `docs/ja/plugins/x.md`).

## Split Publishing with splitsh-lite

### How It Works

splitsh-lite is a tool that publishes specific directories of a monorepo as independent Git repositories. It is faster than Git's `filter-branch`.

```
Monorepo (wppack-io/wppack)
  ├── src/Component/Messenger/  →  wppack/messenger
  ├── src/Component/Scheduler/  →  wppack/scheduler
  ├── src/Component/Messenger/Bridge/Sqs/  →  wppack/sqs-messenger
  ├── src/Plugin/S3StoragePlugin/  →  wppack/s3-storage-plugin
  └── ...
```

The split repositories are read-only. Send pull requests to the monorepo ([wppack-io/wppack](https://github.com/wppack-io/wppack)).

> [!NOTE]
> This repository does not yet contain a workflow that automates the split (`.github/workflows/` holds `ci.yml` and `verify-lockfile.yml`).

## Composer Configuration

### Root composer.json

The root `composer.json` gathers the autoload rules of all packages and the development dependencies (excerpt below). Its `replace` section prevents packages from being installed twice during development in the monorepo.

```json
{
    "name": "wppack/wppack",
    "type": "library",
    "require": {
        "php": "^8.2"
    },
    "autoload": {
        "psr-4": {
            "WPPack\\Component\\Messenger\\": "src/Component/Messenger/src/",
            "WPPack\\Component\\Scheduler\\": "src/Component/Scheduler/src/",
            "WPPack\\Plugin\\S3StoragePlugin\\": "src/Plugin/S3StoragePlugin/src/"
        }
    },
    "replace": {
        "wppack/messenger": "self.version",
        "wppack/scheduler": "self.version",
        "wppack/s3-storage-plugin": "self.version"
    }
}
```

### The Role of the replace Section

`replace` tells Composer that the root provides these packages. As a result:

- `composer require wppack/messenger` is unnecessary inside the monorepo
- Dependencies between packages (e.g. `scheduler` → `messenger`) are resolved by the root autoload
- The sources in the monorepo are used directly during development

### composer.json of Each Package

The `composer.json` of each package is what users consume after the split.

```json
{
    "name": "wppack/messenger",
    "type": "library",
    "require": {
        "php": "^8.2",
        "psr/log": "^3.0",
        "wppack/serializer": "^1.0",
        "wppack/site": "^1.0"
    },
    "autoload": {
        "psr-4": {
            "WPPack\\Component\\Messenger\\": "src/"
        }
    }
}
```

## Dependency Rules Between Packages

1. **No cycles**: mutual and circular dependencies are forbidden
2. **Categories are not layers**: a package may depend on another category where it makes sense semantically ([Dependency Rules](./overview.md#dependency-rules))
3. **Explicit dependencies**: list every dependency in `require` of `composer.json`
4. **Minimal dependencies**: depend only on the packages you really need

```mermaid
flowchart TB
    n1["wppack/eventbridge-scheduler"]
    n2["wppack/scheduler"]
    n1 -->|"requires"| n2
    n3["wppack/messenger"]
    n2 -->|"requires"| n3
```

## Development Flow

### Branch Strategy

`1.x` is the only long-lived branch. Create a working branch from `1.x` and target `1.x` with your pull request.

### Development Steps

```
1. Create a working branch from 1.x
2. Develop and test in the monorepo
3. Open a PR; CI runs the tests and static analysis
4. Merge into 1.x
```

### Tests

```bash
# Run the tests of all packages
vendor/bin/phpunit

# Static analysis (level 8)
vendor/bin/phpstan analyse

# Code style check
vendor/bin/php-cs-fixer fix --dry-run --diff
```

### Releases

No stable version has been released yet. The release steps are:

1. Create a signed tag in the form `vX.Y.Z` on the `1.x` branch (e.g. `v1.0.0`). New features raise the minor version; fix-only releases raise the patch version
2. Apply the same tag to each package repository
3. Packagist detects the new version automatically

Published tags are never moved or deleted. If a release is wrong, publish a newer version.
