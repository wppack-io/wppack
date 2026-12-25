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

```mermaid
%%{init: {"flowchart": {"wrappingWidth": 700}}}%%
flowchart TB
    c7["<b>7. Admin</b><br/>Admin, Setting, DashboardWidget, SiteHealth"]
    c6["<b>6. Presentation</b><br/>Templating (+Twig), Asset, Theme, Widget, Translation, Escaper, Sanitizer, Mime"]
    c5["<b>5. HTTP</b><br/>HttpFoundation, HttpClient, Routing, Rest, Ajax, Shortcode"]
    c4["<b>4. Identity & Security</b><br/>User, Role, Security (+SAML/OAuth/Passkey), Nonce, Scim, Site"]
    c3["<b>3. Content</b><br/>PostType, Taxonomy, Comment, Media, NavigationMenu, Block, Feed, OEmbed"]
    c2["<b>2. Data</b><br/>Database (+bridges), Option, Transient, Cache (+bridges), Storage (+bridges), Query, DatabaseExport, Dsn, Env"]
    subgraph c1["<b>1. Substrate</b>"]
        direction TB
        c1a["<b>1a Runtime</b><br/>Kernel, Handler, DI, Events, Hook, Plugin, Console, Filesystem"]
        c1b["<b>1b Observability</b><br/>Logger (+Monolog), Debug, Stopwatch, Monitoring (+CloudWatch/Cloudflare)"]
        c1c["<b>1c Async & Delivery</b><br/>Messenger (+SQS), Scheduler (+EventBridge), Mailer (+SES/Azure/SendGrid)"]
    end
    c8["<b>8. Utility</b><br/>Serializer, OptionsResolver, Wpress<br/>(used freely from any category)"]
    c7 --- c6 --- c5 --- c4 --- c3 --- c2 --- c1
    c1 ~~~ c8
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
