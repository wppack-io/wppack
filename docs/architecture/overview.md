# Architecture Overview

English | [日本語](../ja/architecture/overview.md)

## Design Philosophy

WPPack is a **component library**. It is not a framework.

- You `composer require` only the packages you need
- Each component works independently, with minimal dependencies
- It is inspired by Symfony's patterns while respecting how WordPress works
- It is designed to coexist with the WordPress hook system and global functions

## Categories — 8 Concern Domains

Components are divided into 8 categories (7 concern domains plus a general-purpose Utility) that follow **the concerns of a WordPress developer**. These are semantic tags, not a layered structure.

```
┌───────────────────────────────────────────────────────────────────────┐
│ 7. Admin                                                              │
│    Admin, Setting, DashboardWidget, SiteHealth                        │
├───────────────────────────────────────────────────────────────────────┤
│ 6. Presentation                                                       │
│    Templating(+Twig), Asset, Theme, Widget, Translation,              │
│    Escaper, Sanitizer, Mime                                           │
├───────────────────────────────────────────────────────────────────────┤
│ 5. HTTP                                                               │
│    HttpFoundation, HttpClient, Routing, Rest, Ajax, Shortcode         │
├───────────────────────────────────────────────────────────────────────┤
│ 4. Identity & Security                                                │
│    User, Role, Security(+SAML/OAuth/Passkey), Nonce, Scim, Site       │
├───────────────────────────────────────────────────────────────────────┤
│ 3. Content                                                            │
│    PostType, Taxonomy, Comment, Media, NavigationMenu,                │
│    Block, Feed, OEmbed                                                │
├───────────────────────────────────────────────────────────────────────┤
│ 2. Data                                                               │
│    Database(+bridges), Option, Transient,                             │
│    Cache(+bridges), Storage(+bridges), Query, DatabaseExport, Dsn     │
├───────────────────────────────────────────────────────────────────────┤
│ 1. Substrate                                                          │
│    1a Runtime      — Kernel, Handler, DI, Events, Hook,               │
│                      Plugin, Console, Filesystem                      │
│    1b Observability — Logger(+Monolog), Debug, Stopwatch,             │
│                      Monitoring(+CloudWatch/Cloudflare)               │
│    1c Async&Delivery — Messenger(+SQS), Scheduler(+EventBridge),      │
│                      Mailer(+SES/Azure/SendGrid)                      │
└───────────────────────────────────────────────────────────────────────┘

           ┌─────────────────────────────────────────────┐
           │ 8. Utility                                  │
           │    Serializer, OptionsResolver, Wpress      │
           └─────────────────────────────────────────────┘
              (used freely from any category)
```

See the [component catalogue](../components/README.md) for the full list.

### 1. Substrate

The foundation of the WordPress runtime. It covers bootstrapping (Kernel / DI / Events / Hook), observability (Logger / Monitoring / Debug / Stopwatch), and replacements for WP-Cron and wp_mail (Messenger / Scheduler / Mailer). Bridges to external services are added only when needed (SQS / EventBridge / SES / CloudWatch...).

### 2. Data

Type-safe wrappers for the data stores WordPress uses: `$wpdb`, `wp_options`, the Transient API, the Object Cache, and the object storage that holds uploads.

### 3. Content

WordPress content types: posts / taxonomies / comments / media / menus / blocks / feeds / oEmbed.

### 4. Identity & Security

Users, permissions, authentication providers, CSRF protection, multisite boundaries, and provisioning. This category handles the boundaries of who can touch what, and where.

### 5. HTTP

HTTP input and output, and dispatch for URLs / REST / Ajax / shortcodes. All of them follow a "key → callback" registration pattern.

### 6. Presentation

Front-end templates, assets, themes, and widgets, plus text processing on output and input (Escaper / Sanitizer / Mime).

### 7. Admin

The wp-admin UI and its dispatch: admin menu registration, the Settings API, dashboard widgets, and Site Health.

### 8. Utility

General-purpose tools that belong to no other category and do not depend on the WordPress domain (Serializer / OptionsResolver / Wpress). Other categories use them freely.

## Plugin Layer

Ready-to-use WordPress plugins that combine several components. See the [plugin list](../plugins/README.md) for details.

| Plugin | Description |
|---|---|
| AmazonMailerPlugin | Email delivery through Amazon SES |
| DebugPlugin | Debug toolbar |
| EventBridgeSchedulerPlugin | Schedule management with EventBridge (not implemented yet; currently only a package definition) |
| MonitoringPlugin | Infrastructure monitoring dashboard |
| OAuthLoginPlugin | OAuth 2.0 / OpenID Connect SSO login |
| PasskeyLoginPlugin | Passwordless login with WebAuthn / Passkey |
| RedisCachePlugin | Redis / Valkey object cache |
| RoleProvisioningPlugin | Rule-based role assignment and blog membership management |
| S3StoragePlugin | S3 media storage |
| SamlLoginPlugin | SAML 2.0 SSO login |
| ScimPlugin | SCIM 2.0 provisioning |

There are also small must-use plugins in `src/MuPlugin/`.

| MU plugin | Package | Description |
|---|---|---|
| Lambda | `wppack/lambda-plugin` | Adjustments for Lambda environments (enables URL rewriting, removes Site Health tests that do not apply) |
| MultisiteUrlFixer | `wppack/multisite-url-fixer-plugin` | Fixes core asset and content URLs on Bedrock-style multisites (WordPress installed in `/wp`) |
| ThemeDirectory | `wppack/theme-directory-plugin` | Registers the `wp-content/themes` directory of WordPress core as a theme directory when `wp-content` lives elsewhere |

## Namespace Rules

### Component

```
WPPack\Component\{Name}\
```

Examples:
- `WPPack\Component\Messenger\MessageBus`
- `WPPack\Component\Scheduler\Message\RecurringMessage`
- `WPPack\Component\Hook\HookRegistry`

### Plugin

```
WPPack\Plugin\{Name}\
```

Examples:
- `WPPack\Plugin\AmazonMailerPlugin\AmazonMailerPlugin`
- `WPPack\Plugin\S3StoragePlugin\S3StoragePlugin`

## Dependency Rules

- Any category may freely depend on **Substrate** and **Utility**
- **Data / Content / Identity & Security / HTTP / Presentation / Admin** sit side by side. They may refer to each other where it makes sense semantically
- **No cycles** — keep the dependency graph a DAG
- **Bridge packages** depend on their parent component. They may also depend on other components the implementation needs (Dsn, Serializer, HttpClient, and so on), or on a bridge of the same parent that holds shared code
- Prefer depending on interfaces, and keep direct dependencies on concrete classes to a minimum
