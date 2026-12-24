# Coding Standards

Canonical reference for how code in this repository is structured, styled, and
committed. Applies to every component, bridge, and plugin under `src/`.

## PHP Version and Language Features

- PHP 8.2 or higher
- `declare(strict_types=1)` at the top of every PHP file
- PHP 8.2+ idioms: constructor property promotion, `readonly`, `enum`, `match`,
  named arguments

## Code Style

- Follow PER Coding Style (successor to PSR-12) — `php-cs-fixer` enforces it
- One class per file, PSR-4 autoloading
- Do **not** follow WordPress Coding Standards

## `final` Keyword Policy

Default is **no** `final`. Add `final` only when extension makes no sense.

| Class type | `final` | Reason |
|---|---|---|
| Value objects / DTOs | `final readonly` | Immutable, no subclassing needed |
| Configuration classes | `final readonly` | Immutable |
| All others | No | Preserve testability and extensibility |

## `#[\SensitiveParameter]` Usage

Apply to parameters that receive **secrets**: passwords, API keys, access
keys, encryption keys, authentication tokens (JWT, IAM tokens, etc.). This
replaces the parameter value with `SensitiveParameterValue` in exception
stack traces, preventing leakage to logs and screens.

```php
public function __construct(
    #[\SensitiveParameter]
    private readonly ?string $password,
) {}
```

Do **not** apply to:

- Public information (`$clientId`, `$issuer`, JWKS public keys)
- CSRF nonces
- Object types (only type names appear in stack traces)
- Entire DSN strings (scheme / host would be hidden — protect just the
  `$password` parameter)
- Entire `$options` arrays (harms debugging — wrap the individual secret
  parameters)

## `function_exists()` Guards

WordPress is always loaded in WPPack's runtime. Guards for WordPress **core**
functions are unnecessary. Guards ARE needed for:

- Multisite-only functions: `get_sites`, `switch_to_blog`, etc.
- PHP extensions: `apcu_enabled`, `bzcompress`, `finfo_open`, etc.
- `wp-admin` functions requiring `require_once`: `dbDelta`, `wp_delete_user`

## Wrapping WordPress Functions

WordPress global functions should **not** be called directly from application
code. Wrap them in a dedicated class and inject via DI. This enables type-safe
usage, testability, and a single point of change.

### Naming

- **No suffix (plain noun)** — thin wrapper / façade over a small set of
  related functions: `AuthenticationSession`, `TokenStorage`, `PasswordHasher`
- **`*Manager` suffix** — orchestrates multiple sub-components or manages CRUD
  lifecycle of a resource: `AuthenticationManager`, `AccessDecisionManager`,
  `SamlSessionManager`

### Example

```php
// Good — wrapped in a class, injected via DI
final class AuthenticationSession
{
    public function login(int $userId, bool $remember = false, bool $secure = false): void
    {
        wp_clear_auth_cookie();
        wp_set_auth_cookie($userId, $remember, $secure);
    }

    public function logout(): void { wp_logout(); }
    public function getCurrentUserId(): int { return get_current_user_id(); }
}

// Bad — calling WordPress functions directly in application code
private function establishAuthSession(TokenInterface $token): void
{
    wp_clear_auth_cookie();
    wp_set_auth_cookie($token->getUser()->ID, false, is_ssl());
}
```

### Check existing WPPack components first

Before adding a new wrapper, check if an existing component already covers
what you need:

| WordPress function | WPPack component method |
|---|---|
| `wp_logout()`, `wp_set_auth_cookie()`, `get_current_user_id()` | `AuthenticationSession::logout()` / `login()` / `getCurrentUserId()` |
| `flush_rewrite_rules()`, `add_rewrite_rule()` | `RouteRegistry::flush()` / `addRoute()` |
| `wp_insert_post()`, `get_post()` | `PostType` component |
| `switch_to_blog()`, `restore_current_blog()` | `BlogContext` component |

### Prefer DI over `new`

Always inject dependencies via the constructor. Never use `new ClassName()`
as a default parameter value — it hides the dependency graph.

### Scope

- **Wrap** functions used across multiple classes or that affect external
  state (auth cookies, sessions, user switching, rewrite rules)
- **Do not wrap** functions called only inside a single, self-contained
  utility (e.g. `home_url()` in a URL builder) or inside hooks registered
  before the DI container boots

## Hook vs EventDispatcher

Prefer **EventDispatcher** (`#[AsEventListener]`) for new code. The Hook
component (`wppack/hook`) is kept for backward compatibility only.

EventDispatcher uses WordPress's `$wp_filter` as its backend, so WordPress
hooks (actions / filters) can also be handled in a type-safe manner via
`WordPressEvent` / extended event classes.

| Case | Recommendation |
|---|---|
| Hooks before DI container boot (`plugins_loaded`, etc.) | Direct `add_action()` / `add_filter()` |
| WordPress hooks after `init` | **EventDispatcher** (`WordPressEvent` / `#[AsEventListener]`) |
| Application-specific domain events | **EventDispatcher** |
| Loose coupling between components | **EventDispatcher** |

## WordPress Version Compatibility

When a hook or function is renamed between WordPress releases, detect the
version with `version_compare(get_bloginfo('version'), '...')` and select
one path — **not both**, to avoid double-firing.

```php
// old_hook → new_hook in WP 7.3 (hypothetical rename)
$useNewHook = version_compare(get_bloginfo('version'), '7.3', '>=');
add_action($useNewHook ? 'new_hook' : 'old_hook', [$this, 'onEvent'], 10, 3);
```

Remove the branch once the minimum supported WordPress version passes
the rename.

- Do not register both old and new hooks simultaneously (causes double-firing)
- Do not continue using deprecated hooks / functions (causes deprecation
  warnings)
- Document the supported version range in comments
  (e.g. `// WP 7.3+: ... / WP < 7.3: ...`)

## Namespaces and Directory Layout

```
WPPack\Component\{Name}\  – Components  → src/Component/{Name}/
WPPack\Plugin\{Name}\     – Plugins     → src/Plugin/{Name}/
```

All packages are managed by the monorepo root `composer.json` and published
as individual repositories via `splitsh-lite`.

## Component Documentation Layout

- `src/Component/{Name}/README.md` — concise package overview only: a
  one-paragraph description, install command, one or two minimal usage
  snippets, and a pointer to the full docs. Keep under ~60 lines.
- `docs/components/{name}.md` (or `docs/components/{name}/`), with the
  Japanese version at the same path under `docs/ja/components/` —
  authoritative reference: scope, grammar / API detail, corner cases,
  integration examples, design notes.

The package README is the first thing a user sees on Packagist. Keep it
scannable. Everything that someone might want to look up twice belongs in
`docs/`.

## Documentation Languages

- English lives in `docs/`, Japanese in `docs/ja/`, at the same relative path
  (`docs/plugins/x.md` ↔ `docs/ja/plugins/x.md`). No Japanese text outside
  `docs/ja/`.
- `README.md` (Japanese: `docs/ja/introduction.md`), `plugins/`, `guides/`,
  `architecture/` and `components/` exist in both languages. Change both in
  the same commit; each page links to the other under its title.
- **The documentation always describes the current code.** A commit that
  changes something a page describes (API, defaults, options, hooks,
  behaviour, requirements) updates that page, in both languages, in the same
  commit. Pages describe what exists; anything not implemented is marked as
  such.
- Japanese only: `wordpress/`,
  `architecture/maintainer-notes.md` and `project-evaluation.md`. English pages
  that link to them mark the link "(Japanese)".
- Package READMEs (`src/**/README.md`) are English.

## Documentation Style

Applies to everything under `docs/`, in both languages. The pages under
`docs/components/scheduler/` are the model.

**Structure**

- One page, one purpose. Keep the introduction, how-to, troubleshooting and
  reference apart; split a long page into a directory per component
  (`components/{name}/README.md` plus topic pages).
- `README.md` starts with what the component is for, a table of goals with
  links, installation, and a minimal example that works.
- Usage first. Internals, conversion rules and class lists go to a reference
  page. Do not explain the same procedure on two pages; link to it.
- Draw flows and structures with Mermaid. Keep directory trees, SQL examples
  and mapping tables as text or tables.

**Wording**

- Write in the register of technical documentation: precise, neutral and
  impersonal. No conversational phrases, rhetorical questions, metaphors or
  exaggeration.
- Choose the exact term and use the same one for the same thing throughout:
  register / remove a schedule, run, throw, fail, retry.
- State conditions and results: "If X, Y is thrown", not "Y happens sometimes".
- Japanese: です・ます. Prefer the established term to the everyday verb:

  | Avoid | Use |
  |---|---|
  | 消す、やめる | 削除する、解除する、停止する |
  | 動かす、動く | 実行する、動作する |
  | 作る、直す | 作成する、修正する |
  | 使える、使えない | 使用できる・対応している、対応していない |
  | 〜になります（例外） | 〜がスローされます |
  | 落ちる | 異常終了する |
  | 2 回動く | 重複して実行される |
  | 自分のメッセージ | 独自のメッセージ |
  | 〜してみる、迷ったら、ないと | 言い換える（〜する、判断に迷う場合は、〜がない場合） |

- Headings are noun phrases or "〜する"; no spoken forms such as
  "動かないとき".

## Parsing DSN Strings

WPPack uses **`WPPack\Component\Dsn\Dsn`** as the canonical DSN parser.
Anywhere you need to turn a DSN-like string (database / cache / storage /
mailer / messenger / monitoring connection string) into structured fields,
use this class.

```php
use WPPack\Component\Dsn\Dsn;
use WPPack\Component\Dsn\Exception\InvalidDsnException;

try {
    $dsn = Dsn::fromString($dsnString);
} catch (InvalidDsnException) {
    // handle invalid input
}

$dsn->getScheme();
$dsn->getHost();
$dsn->getOption('region');
```

**Do not** use `parse_url($dsn)`, `parse_str(...)`, or ad-hoc regex /
string splitting on DSN values. The canonical parser handles IPv6,
URL-encoded credentials, `scheme:?query` forms, Unix socket paths
(`scheme:///path`), and repeated array parameters uniformly — rolling
your own will drift.

Every package whose `src/` calls the canonical parser must declare the
dependency in its `composer.json`:

```json
"require": {
  "wppack/dsn": "^1.0"
}
```

## Commit Messages

Based on [Conventional Commits](https://www.conventionalcommits.org/).

```
<type>(<scope>): <summary>

<body>
```

### Summary line

- **72 characters or fewer** (fits in `git log --oneline`)
- Type prefix + optional scope, imperative mood (`Add`, `Fix`, `Refactor`)

| type | Purpose |
|---|---|
| `feat` | New feature |
| `fix` | Bug fix |
| `refactor` | No behaviour change |
| `docs` | Documentation-only |
| `test` | Test additions / modifications only |
| `chore` | Build, CI, dependency maintenance |

### Body

- Separate from the summary with a blank line
- `-` bullet points
- Explain the **why**, not only the what

### Commit granularity

One commit = one logical unit. If `git revert` on that commit would undo a
meaningful self-contained change, the granularity is right. Combine feature
code with its tests and directly related docs; split unrelated refactors.

### Example

```
feat(Admin,DashboardWidget,Setting): add render() shortcut

- Add render() method to AbstractAdminPage, AbstractDashboardWidget,
  AbstractSettingsPage that delegates to TemplateRendererInterface
- Registry classes accept optional TemplateRendererInterface in the
  constructor and inject via setter during register()
- Setting uses $templateRenderer to avoid collision with $renderer
  (SettingsRenderer)
```

## Static Analysis and Lint

Run these before every commit. CI fails if they do not pass.

```bash
vendor/bin/phpstan analyse                      # level 8 across all components
vendor/bin/php-cs-fixer fix --dry-run --diff    # check only
vendor/bin/php-cs-fixer fix                     # apply fixes
```

## Testing

Tests are PHPUnit-based and run in a real WordPress integration environment
via `wp-phpunit`. `tests/bootstrap.php` always loads WordPress, so Docker
services must be up.

```bash
# Default: MySQL through the WPPack driver
vendor/bin/phpunit

# The plain wpdb, without the drop-in
DATABASE_DSN='wpdb://' vendor/bin/phpunit

# Target a specific database engine
DATABASE_DSN='sqlite:///tmp/wppack-test.db' vendor/bin/phpunit
DATABASE_DSN='mysql://root:password@127.0.0.1:3307/wppack_test' vendor/bin/phpunit
DATABASE_DSN='pgsql://wppack:wppack@127.0.0.1:5433/wppack_test' vendor/bin/phpunit

# Install and run WordPress as a multisite
WP_MULTISITE=1 vendor/bin/phpunit
```

Tests for each component live in `src/Component/{Name}/tests/`.

A test must pass on a single site and on a multisite; CI runs both. Where
the two differ, assert what each does with `is_multisite()`, and skip a
test that only one can run (`markTestSkipped()`). On a multisite:

- `get_option()` is the current site's: settings kept for the network are
  read and written with `get_site_option()` / `update_site_option()`.
- `wp_delete_user()` only removes the user from the site; the account and
  its email stay. Delete test users with
  `UserRepository::deleteFromNetwork()`, or a later test cannot reuse the
  email.
- `switch_to_blog()` does not check that the site exists. Create the site
  a test switches to with `wp_insert_site()`, and delete it afterwards.

### Mocking WordPress Functions

Mock HTTP calls using the `pre_http_request` filter. Do **not** extend
`HttpClient` with anonymous classes — it breaks the clone-based immutability.

```php
protected function setUp(): void
{
    add_filter('pre_http_request', [$this, 'mockHttpResponse'], 10, 3);
}

protected function tearDown(): void
{
    remove_filter('pre_http_request', [$this, 'mockHttpResponse'], 10);
}
```

## Adding a Component

Create `src/Component/{Name}/` with:

- `src/` — source code
- `tests/` — tests
- `composer.json` — package definition
- `README.md` — package README (English)
- `LICENSE` — MIT license
- `.gitignore` — `vendor/`, `composer.lock`, `phpunit.xml`
- `phpunit.xml.dist` — PHPUnit configuration
- `.github/PULL_REQUEST_TEMPLATE.md` — subtree-split PR template

If the package's `src/` calls WordPress functions, constants, or classes
directly, declare the dependency in its `composer.json`:

```json
"require": {
  "wordpress/core-implementation": "^7.2"
}
```

Pure-PHP packages (value objects, SDK adapters, AST translators) do not
need it.

Register the new package in:

- Root `composer.json` — `autoload.psr-4`, `autoload-dev.psr-4`, `replace`
- `codecov.yml` — `individual_components` entry
- `docs/components/README.md` and `docs/ja/components/README.md` — catalogue
  table under the correct category
- `docs/components/{name}/` and `docs/ja/components/{name}/` — component
  documentation

## Adding a Plugin

Create `src/Plugin/{Name}/` with:

- `wppack-{slug}.php` — bootstrap (`Kernel::registerPlugin(...)`)
- `src/`, `tests/`, `composer.json`, `README.md`, `LICENSE`, `.gitignore`
- `.github/` — PR template (copy from an existing plugin)

Symlink into WordPress plugin discovery and commit the symlink:

```bash
cd web/wp-content/plugins && ln -s ../../../src/Plugin/{Name} wppack-{slug}
```

Use a **relative** path.

Register the new plugin in:

- Root `composer.json` — `autoload.psr-4`, `autoload-dev.psr-4`, `replace`
- `codecov.yml`
- `docs/plugins/README.md` and `docs/ja/plugins/README.md`
- `docs/plugins/{slug}.md` and `docs/ja/plugins/{slug}.md` — plugin documentation
