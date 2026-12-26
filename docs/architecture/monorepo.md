# Monorepo Structure

English | [日本語](../ja/architecture/monorepo.md)

All WPPack packages are developed in one repository ([wppack-io/wppack](https://github.com/wppack-io/wppack)). splitsh-lite splits each package into a read-only repository for publishing, and users install the packages separately with Composer.

## Directory structure

```
wppack/
├── src/
│   ├── Component/
│   │   ├── Messenger/
│   │   │   ├── composer.json
│   │   │   ├── src/
│   │   │   ├── tests/
│   │   │   └── Bridge/            # Implementations per external service or library
│   │   │       └── Sqs/           # A package of its own (wppack/sqs-messenger)
│   │   │           ├── composer.json
│   │   │           ├── src/
│   │   │           └── tests/
│   │   └── ...
│   ├── Plugin/                    # WordPress plugins
│   │   ├── AmazonMailerPlugin/
│   │   │   ├── composer.json
│   │   │   ├── wppack-amazon-mailer.php   # Main file of the plugin
│   │   │   ├── src/
│   │   │   └── tests/
│   │   └── ...
│   └── MuPlugin/                  # Must-use plugins
├── tests/                         # Shared bootstrap and test support (the tests are in tests/ of each package)
├── docs/                          # English documentation
│   ├── architecture/
│   ├── components/
│   ├── guides/
│   ├── plugins/
│   └── ja/                        # Japanese documentation (some parts, such as wordpress/, are Japanese only)
├── bin/                           # Scripts for test services, parallel tests and translation updates
├── docker/                        # Dockerfiles and settings of the test services
├── web/                           # WordPress for local development
├── composer.json                  # Root composer.json
├── package.json                   # Builds the admin scripts (npm workspaces)
├── .github/
│   ├── dependabot.yml             # Dependency updates
│   └── workflows/
│       ├── ci.yml                 # PHPStan, code style and tests
│       └── verify-lockfile.yml    # Verifies actions.lock
└── ...
```

English and Japanese pages have the same relative path, such as `docs/plugins/x.md` and `docs/ja/plugins/x.md`.

## Composer configuration

### Root composer.json

It defines the autoloading of all packages and the development dependencies (excerpt).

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

`replace` tells Composer that the root provides these packages. You do not install the packages of the repository separately, and dependencies between them, such as `wppack/scheduler` on `wppack/messenger`, resolve to the source in the repository.

### composer.json of a package

This configuration applies when users install the published package (excerpt).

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

Dependencies between packages follow the [dependency rules](overview.md#dependency-rules).

## Development flow

`1.x` is the only long-lived branch. Send pull requests to this repository, not to the split repositories.

1. Create a branch from `1.x`
2. Implement and test the change
3. Open a pull request against `1.x`. CI runs the static analysis, code style check and tests
4. Merge into `1.x`

```bash
vendor/bin/phpunit                              # Tests of all packages
vendor/bin/phpstan analyse                      # Static analysis (level 8)
vendor/bin/php-cs-fixer fix --dry-run --diff    # Code style
```

See [Testing](testing.md) for details on the tests.

## Splitting and releasing

splitsh-lite splits directories of the monorepo into Git repositories of their own.

| Directory | Package |
|---|---|
| `src/Component/Messenger/` | `wppack/messenger` |
| `src/Component/Messenger/Bridge/Sqs/` | `wppack/sqs-messenger` |
| `src/Plugin/S3StoragePlugin/` | `wppack/s3-storage-plugin` |

There is no workflow yet that splits and publishes automatically, and no stable version has been released yet. The steps for a release are as follows.

1. Create a signed tag in the form `vX.Y.Z`, such as `v1.0.0`, on the `1.x` branch. Raise the minor version for new features and the patch version for fixes only
2. Create the same tag in the repository of each package
3. Packagist detects the new version automatically

Published tags are never changed or deleted. If something is wrong, release a newer version.
