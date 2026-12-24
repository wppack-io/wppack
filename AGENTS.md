# AGENTS.md

Guidance for coding agents working in this repository. It covers only what
the other documents do not:

| Topic | Document |
|---|---|
| Code style, tests, commits, documentation, adding packages | [coding-standards.md](coding-standards.md) |
| Issues and pull requests | [CONTRIBUTING.md](CONTRIBUTING.md) |
| Component internals, CI matrix, DSN rules, settings pages | [maintainer-notes.md](docs/ja/architecture/maintainer-notes.md) (Japanese) |

These rules take precedence over an agent's defaults. If you apply a rule that
is not written here or in the documents above, ask whether to add it.

## Non-negotiables

1. **Before every commit**, the tests of the touched components pass,
   `vendor/bin/phpstan analyse` (level 8) reports `[OK] No errors`, and
   `php-cs-fixer` finds nothing. Do not lower the level. Explain every new
   ignore or baseline entry in the commit message.
2. **Push only on explicit instruction**, in batches: the CI matrix is heavy.
   When the change crosses components, the full suite passes first, on a
   single site and on a multisite.
3. **`1.x` is the only long-lived branch.** Pull requests target it. Do not
   create `main` or `master`.
4. **Never skip hooks or signing** (`--no-verify`, `--no-gpg-sign`). Fix what
   makes the hook fail.
5. **No secrets in git.** Read them from the environment, Secrets Manager or
   the options. Refuse a change that would commit one.
6. **Ask before destructive operations**: `git push --force`,
   `git reset --hard`, `rm -rf`, `DROP TABLE`, or removing a PHPStan ignore
   that hides a bug. A commit on origin counts as published.
7. **Report the actual state.** Work with failing tests or PHPStan errors is
   not complete: say what is done and what blocks the rest.

## Project

WPPack is a monorepo of PHP component libraries and plugins for WordPress.
Nothing is released yet, so backward compatibility is not a constraint.

- **Cloud first**: Lambda, Cloud Functions, Fargate and Aurora Serverless are
  the primary targets; local fallbacks (synchronous Messenger, WP-Cron, APCu)
  come second. Code is stateless, reconnects by itself and starts quickly
  ([infrastructure.md](docs/architecture/infrastructure.md)).
- **Bridges**: core interfaces do not know a provider. Provider code is in
  `wppack/{provider}-{component}`. AWS comes first, then Azure and GCP.
- **Interfaces in bridges** are allowed for a concept that exists only there:
  a provider's client (`AzureBlobClientInterface`), its orchestration
  (`ScheduleGroupResolverInterface`), or its own plug-in point
  (`ProviderInterface` of OAuth). What several bridges implement belongs in
  the core component.
- **Dependencies** are declared in each package's `composer.json` and must
  stay acyclic. The 8 categories of the catalogue only help readers: a
  Substrate component may depend on HTTP or Data.

| What | Where |
|---|---|
| Components and bridges | `src/Component/{Name}/`, listed in [docs/components/README.md](docs/components/README.md) |
| Plugins | `src/Plugin/{Name}/`, listed in [docs/plugins/README.md](docs/plugins/README.md) |
| Directory layout | [docs/architecture/monorepo.md](docs/architecture/monorepo.md) |
| Named hook attributes | Only in the Hook component ([conventions](docs/components/hook/named-hook-conventions.md)) |

## Working on a task

1. Read the surrounding code, the component's README and the matching section
   of the documents above.
2. Follow an existing pattern: `DatabaseManager` for services,
   `Cache/Bridge/Redis` for bridges, `Security/Authentication/Token` for value
   objects.
3. For more than about 20 lines, or across components, state the plan in one
   or two sentences first.
4. Update the documentation in the same commit, in both languages, without
   being asked: the pages in `docs/` and `docs/ja/`, and the package README.
   Follow [§ Documentation Languages](coding-standards.md#documentation-languages)
   and [§ Documentation Style](coding-standards.md#documentation-style), and
   check that links resolve. Names and descriptions of a component match in
   both catalogues, its README and its `composer.json`.
5. A bug found along the way goes into a follow-up task or the commit message.
   Do not widen the change silently.

### When to stop

Stop and ask whether to continue or to start a new session when:

- the rest needs a design decision
- tests or PHPStan show a class of problems that needs a plan
- the context is nearly full, or the same file keeps going back and forth
- the next step is hard to reverse

Say what is done, what is left and why this is a good point to stop, and give
a prompt that starts the next session.

## Commands

The tests load WordPress and need the services. Start them with
`docker compose up -d --wait`, or with Apple container:
`bin/test-services up`, then `eval "$(bin/test-services env)"`.

| Task | Command |
|---|---|
| Tests of a component | `vendor/bin/phpunit src/Component/{Name}/tests/` |
| All tests | `vendor/bin/phpunit`, then `WP_MULTISITE=1 vendor/bin/phpunit` |
| Tests on another database | Set `DATABASE_DSN` ([§ Testing](coding-standards.md#testing)) |
| Static analysis | `vendor/bin/phpstan analyse --no-progress` (CI uses PHP 8.2) |
| Code style | `vendor/bin/php-cs-fixer fix`, with `--dry-run --diff` to check only |
| CI status | `gh run list --workflow=ci.yml --limit=3` |
| Full CI matrix | `gh workflow run ci.yml` |
| Workflow lock file | `gh actions-lock` after any change to `uses:`; commit `.github/workflows/actions.lock` with it |
| JavaScript packages | `npm install --ignore-scripts`, only in the repository root |

PHP versions come from phpenv (`phpenv local 8.2`, up to 8.5).

## Known pitfalls

**CI**

- A green run does not mean that every job passed. Only the `wpdb` jobs can
  fail the run; the SQLite, MySQL and PostgreSQL jobs are
  `continue-on-error`. Check each job: `gh run view <id> --json jobs`.
- CI has no `composer.lock` and installs the newest PHPStan, stubs and
  libraries. Run `composer update` on PHP 8.2 before you look into a failure
  that does not occur locally.

**DSN**

- Never replace a missing host, user or password with a default: a malformed
  DSN would send credentials to localhost. Throw if the host is missing, and
  pass the user and password on as `?string`
  ([details](docs/ja/architecture/maintainer-notes.md#dsn-fallbacks-must-fail-loud)).

**PHPStan with the WordPress stubs**

- `get_users()`, `get_terms()`, `wp_get_object_terms()` and `WP_User->roles`
  return `array<int|string, T>`. Use `array_values()` for a `list<T>`, with an
  `instanceof` filter if the result can hold anything else.
  `WP_Error::get_error_codes()` can hold integers: `array_map('strval', ...)`.
- `is_wp_error()` does not always narrow the type. Use
  `instanceof \WP_Error`.
- Read HTTP responses with `wp_remote_retrieve_*()`, not through array keys.
- `fopen()`, `fread()`, `ftell()`, `filesize()` and `unpack()` can return
  `false`. Check a local variable before assigning it to a property.
- Cast where stubs differ between PHP versions or allow strings:
  `(string) long2ip(...)`, `(int) $mysqli->affected_rows`.
- `method_exists()` also accepts a class name. Check `is_object()` first.
- A null check on a property does not last across method calls. Copy it to a
  local variable, or annotate the guard with `@phpstan-assert`.
- A method with a nullable default needs a conditional return type, as on
  `Dsn::getOption()`: `@phpstan-return ($default is null ? ?string : string)`.

## Releases

Tags are `vX.Y.Z`, annotated and signed (`git tag -s -m`), following semantic
versioning. Packagist picks them up. **A pushed tag is immutable**: never move
or delete it; release a new version instead.

## Maintaining this file

Propose a change when a rule is wrong, out of date or missing. Edit instead of
appending, remove what no longer applies, and keep the file under 200 lines.
Rules for contributors belong in the documents at the top.
