# Component Catalogue

English | [日本語](../ja/components/README.md)

All WPPack component packages. Each one installs independently with `composer require`.

## Installation

```bash
composer require wppack/hook
composer require wppack/messenger
# Install only the packages you need
```

## How components are grouped

Components fall into eight categories by **the concern a WordPress developer has in mind**. The categories are role tags, not layers. There is one dependency rule: **no cycles**. Any category may depend on Substrate; the others may refer to each other where it makes sense.

| # | Category | Role |
|---|----------|------|
| 1 | [Substrate](#1-substrate) | Runtime, observability, asynchronous delivery |
| 2 | [Data](#2-data) | Wrappers for the data stores WordPress uses |
| 3 | [Content](#3-content) | WordPress content types |
| 4 | [Identity & Security](#4-identity--security) | Users, permissions, boundaries, protection |
| 5 | [HTTP](#5-http) | HTTP input and output, routing |
| 6 | [Presentation](#6-presentation) | Front-end UI and templates |
| 7 | [Admin](#7-admin) | Admin UI |
| 8 | [Utility](#8-utility) | General-purpose tools |

## 1. Substrate

The base of the WordPress runtime: bootstrapping (Kernel / DI / Hook / Events), observability (Logger / Monitoring / Debug / Stopwatch), and the asynchronous delivery primitives that replace WP-Cron and `wp_mail()` (Messenger / Scheduler / Mailer). Bridges to external services are optional upgrades.

### 1a. Runtime

| Component | Package | Description |
|-----------|---------|-------------|
| [Handler](./handler/) | `wppack/handler` | Modern PHP request handler for WordPress with intelligent routing and multi-platform support |
| [Hook](./hook/) | `wppack/hook` | Attribute-based WordPress hook management |
| [DependencyInjection](./dependency-injection/) | `wppack/dependency-injection` | Dependency Injection component for WordPress |
| [EventDispatcher](./event-dispatcher/) | `wppack/event-dispatcher` | PSR-14 event dispatcher backed by WordPress hooks |
| [Kernel](./kernel/) | `wppack/kernel` | Application bootstrap kernel for WordPress |
| [Plugin](./plugin/) | `wppack/plugin` | Plugin development framework for WordPress |
| [Console](./console/) | `wppack/console` | WP-CLI command framework with type-safe input/output |
| [Filesystem](./filesystem/) | `wppack/filesystem` | File operations for WordPress |

### 1b. Observability

| Component | Package | Description |
|-----------|---------|-------------|
| [Logger](./logger/) | `wppack/logger` | PSR-3 logging for WordPress |
| [MonologLogger](./logger/monolog-logger.md) | `wppack/monolog-logger` | Monolog bridge for WPPack Logger |
| [Debug](./debug/) | `wppack/debug` | Web debug toolbar and error handler for WordPress |
| [Stopwatch](./stopwatch/) | `wppack/stopwatch` | Stopwatch component for measuring code execution time |
| [Monitoring](./monitoring/) | `wppack/monitoring` | Infrastructure monitoring abstraction for WordPress |
| [CloudWatchMonitoring](./monitoring/cloudwatch-monitoring.md) | `wppack/cloudwatch-monitoring` | AWS CloudWatch bridge for WPPack Monitoring |
| [CloudflareMonitoring](./monitoring/cloudflare-monitoring.md) | `wppack/cloudflare-monitoring` | Cloudflare Analytics bridge for WPPack Monitoring |

### 1c. Async & Delivery (replaces WP-Cron and wp_mail)

| Component | Package | Description |
|-----------|---------|-------------|
| [Messenger](./messenger/) | `wppack/messenger` | Transport-agnostic messaging bus for WordPress |
| [SqsMessenger](./messenger/sqs-messenger.md) | `wppack/sqs-messenger` | Amazon SQS transport for WPPack Messenger |
| [Scheduler](./scheduler/) | `wppack/scheduler` | Task scheduler with recurring and one-time message support for WordPress |
| [EventBridgeScheduler](./scheduler/eventbridge/README.md) | `wppack/eventbridge-scheduler` | Amazon EventBridge Scheduler backend for WPPack Scheduler |
| [Mailer](./mailer/) | `wppack/mailer` | Email abstraction with TransportInterface for WordPress |
| [AmazonMailer](./mailer/amazon-mailer.md) | `wppack/amazon-mailer` | Amazon SES transport for WPPack Mailer |
| [AzureMailer](./mailer/azure-mailer.md) | `wppack/azure-mailer` | Azure Communication Services Email transport for WPPack Mailer |
| [SendGridMailer](./mailer/sendgrid-mailer.md) | `wppack/sendgrid-mailer` | SendGrid transport for WPPack Mailer |

## 2. Data

Type-safe wrappers for the data stores WordPress uses: `$wpdb`, `wp_options`, the Transients API, the object cache, and uploaded files.

| Component | Package | Description |
|-----------|---------|-------------|
| [Database](./database/) | `wppack/database` | Database abstraction for WordPress |
| [SqliteDatabase](./database/engines/sqlite.md) | `wppack/sqlite-database` | SQLite database driver for WPPack |
| [PostgreSQLDatabase](./database/engines/postgresql.md) | `wppack/postgresql-database` | PostgreSQL database driver for WPPack |
| [MySQLDataApiDatabase](./database/engines/data-api.md) | `wppack/mysql-data-api-database` | Aurora MySQL Data API database driver for WPPack |
| [PostgreSQLDataApiDatabase](./database/engines/data-api.md) | `wppack/postgresql-data-api-database` | Aurora PostgreSQL Data API database driver for WPPack |
| [AuroraDSQLDatabase](./database/engines/aurora-dsql.md) | `wppack/aurora-dsql-database` | Aurora DSQL database driver for WPPack |
| [Dsn](./dsn.md) | `wppack/dsn` | Data Source Name (DSN) parser |
| [Env](./env.md) | `wppack/env` | Reader for constants and environment variables |
| [DatabaseExport](./database-export/) | `wppack/database-export` | Database export for WordPress |
| [Query](./query/) | `wppack/query` | Query builder for WordPress |
| [Option](./option/) | `wppack/option` | WordPress options wrapper |
| [Transient](./transient/) | `wppack/transient` | WordPress transients wrapper |
| [Cache](./cache/) | `wppack/cache` | WordPress Object Cache API wrapper |
| [RedisCache](./cache/redis-cache.md) | `wppack/redis-cache` | Redis adapter for WPPack Cache Object Cache drop-in |
| [ElastiCacheAuth](./cache/elasticache-auth.md) | `wppack/elasticache-auth` | AWS ElastiCache IAM authentication for WPPack Cache |
| [DynamoDbCache](./cache/dynamodb-cache.md) | `wppack/dynamodb-cache` | AWS DynamoDB cache adapter for WPPack Cache |
| [MemcachedCache](./cache/memcached-cache.md) | `wppack/memcached-cache` | Memcached cache adapter for WPPack Cache |
| [ApcuCache](./cache/apcu-cache.md) | `wppack/apcu-cache` | APCu cache adapter for WPPack Cache |
| [Storage](./storage/) | `wppack/storage` | Object storage abstraction for WordPress |
| [S3Storage](./storage/s3-storage.md) | `wppack/s3-storage` | Amazon S3 adapter for WPPack Storage |
| [AzureStorage](./storage/azure-storage.md) | `wppack/azure-storage` | Azure Blob Storage adapter for WPPack Storage |
| [GcsStorage](./storage/gcs-storage.md) | `wppack/gcs-storage` | Google Cloud Storage adapter for WPPack Storage |

## 3. Content

WordPress content types: posts, taxonomies, comments, media, menus, blocks, and feeds.

| Component | Package | Description |
|-----------|---------|-------------|
| [PostType](./post-type/) | `wppack/post-type` | Custom post type management for WordPress |
| [Taxonomy](./taxonomy/) | `wppack/taxonomy` | Taxonomy management for WordPress |
| [Comment](./comment.md) | `wppack/comment` | Comment system for WordPress |
| [Media](./media/) | `wppack/media` | Media library and attachment management for WordPress |
| [NavigationMenu](./navigation-menu/) | `wppack/navigation-menu` | Menu management for WordPress |
| [Block](./block.md) | `wppack/block` | Gutenberg block framework for WordPress |
| [Feed](./feed/) | `wppack/feed` | RSS/Atom feed for WordPress |
| [OEmbed](./oembed/) | `wppack/oembed` | oEmbed for WordPress |

## 4. Identity & Security

Who can touch what, and where: users, capabilities, authentication providers, CSRF protection, and multisite boundaries.

| Component | Package | Description |
|-----------|---------|-------------|
| [User](./user/) | `wppack/user` | User management for WordPress |
| [Role](./role/) | `wppack/role` | User role management for WordPress |
| [Security](./security/) | `wppack/security` | Authentication and authorization framework for WordPress |
| [SamlSecurity](./security/saml-security.md) | `wppack/saml-security` | SAML 2.0 SP authentication for WPPack Security |
| [OAuthSecurity](./security/oauth-security.md) | `wppack/oauth-security` | OAuth 2.0 / OpenID Connect authentication for WPPack Security |
| [PasskeySecurity](./security/passkey-security.md) | `wppack/passkey-security` | WebAuthn/Passkey authentication bridge for WPPack Security |
| [Nonce](./nonce/) | `wppack/nonce` | CSRF token management for WordPress |
| [Scim](./scim/) | `wppack/scim` | SCIM 2.0 provisioning for WordPress |
| [Site](./site/) | `wppack/site` | Multisite management for WordPress (blog switching, context, site queries) |

## 5. HTTP

Primitives for HTTP input and output, and dispatch for URLs, REST, Ajax, and shortcodes. All of them follow the same "key → callback" registration pattern.

| Component | Package | Description |
|-----------|---------|-------------|
| [HttpFoundation](./http-foundation/) | `wppack/http-foundation` | HTTP request and response abstraction for WordPress |
| [HttpClient](./http-client/) | `wppack/http-client` | PSR-18 HTTP client wrapping WordPress HTTP API |
| [Routing](./routing/) | `wppack/routing` | URL routing for WordPress |
| [Rest](./rest/) | `wppack/rest` | REST API framework for WordPress |
| [Ajax](./ajax/) | `wppack/ajax` | Ajax handler utilities for WordPress |
| [Shortcode](./shortcode/) | `wppack/shortcode` | Shortcode framework for WordPress |

## 6. Presentation

Templates, assets, themes, and widgets for the front end, plus text processing for input and output.

| Component | Package | Description |
|-----------|---------|-------------|
| [Templating](./templating/) | `wppack/templating` | Template engine for WordPress |
| [TwigTemplating](./templating/twig-templating.md) | `wppack/twig-templating` | Twig bridge for WPPack Templating |
| [Asset](./asset/) | `wppack/asset` | Asset management (scripts and styles) for WordPress |
| [Theme](./theme/) | `wppack/theme` | Theme development framework for WordPress |
| [Widget](./widget/) | `wppack/widget` | Widget system for WordPress |
| [Translation](./translation/) | `wppack/translation` | Internationalization for WordPress |
| [Escaper](./escaper/) | `wppack/escaper` | Output escaping for WordPress |
| [Sanitizer](./sanitizer/) | `wppack/sanitizer` | Data sanitization for WordPress |
| [Mime](./mime/) | `wppack/mime` | MIME type detection and extension mapping with WordPress integration |

## 7. Admin

UI and dispatch for wp-admin: menu registration, the Settings API, dashboard widgets, and Site Health.

| Component | Package | Description |
|-----------|---------|-------------|
| [Admin](./admin/) | `wppack/admin` | Administration utilities for WordPress |
| [Setting](./setting/) | `wppack/setting` | Settings management for WordPress |
| [DashboardWidget](./dashboard-widget/) | `wppack/dashboard-widget` | Dashboard widget for WordPress |
| [SiteHealth](./site-health/) | `wppack/site-health` | Attribute-based site health checks for WordPress |

## 8. Utility

General-purpose tools that are independent of the WordPress domain and used by the other categories as needed.

| Component | Package | Description |
|-----------|---------|-------------|
| [Serializer](./serializer/) | `wppack/serializer` | Object serialization with normalizer chain |
| [OptionsResolver](./options-resolver/) | `wppack/options-resolver` | WordPress-aware options resolver extending Symfony OptionsResolver |
| [Wpress](./wpress/) | `wppack/wpress` | All-in-One WP Migration .wpress archive format handling |

## Namespace

Every component uses the `WPPack\Component\{Name}\` namespace:

```
WPPack\Component\Hook\
WPPack\Component\Messenger\
WPPack\Component\Scheduler\
WPPack\Component\Mailer\
...
```

## Dependency rules

- Any category may depend on **Substrate** and **Utility**.
- **Data / Content / Identity & Security / HTTP / Presentation / Admin** are peers and may refer to each other where it makes sense.
- **No cycles**: the dependency graph stays a DAG.
- A **bridge package** depends on its parent component, and may also depend on others it needs, such as `wppack/dsn` or `wppack/http-client`.
- Prefer depending on interfaces; keep direct dependencies on concrete classes to a minimum.
