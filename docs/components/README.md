# Component Catalogue

English | [日本語](../ja/components/README.md)

All WPPack component packages. Each one installs independently with `composer require`.

The package links below lead to the English README of each package. The detailed reference for each component is currently available [in Japanese](../ja/components/README.md) only.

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
| [Handler](../../src/Component/Handler/README.md) | `wppack/handler` | Modern PHP request handler for WordPress with intelligent routing and multi-platform support |
| [Hook](../../src/Component/Hook/README.md) | `wppack/hook` | Attribute-based WordPress hook management |
| [DependencyInjection](../../src/Component/DependencyInjection/README.md) | `wppack/dependency-injection` | Dependency Injection component for WordPress |
| [EventDispatcher](../../src/Component/EventDispatcher/README.md) | `wppack/event-dispatcher` | PSR-14 event dispatcher backed by WordPress hooks |
| [Kernel](../../src/Component/Kernel/README.md) | `wppack/kernel` | Application bootstrap kernel for WordPress |
| [Plugin](../../src/Component/Plugin/README.md) | `wppack/plugin` | Plugin development framework for WordPress |
| [Console](../../src/Component/Console/README.md) | `wppack/console` | WP-CLI command framework with type-safe input/output |
| [Filesystem](../../src/Component/Filesystem/README.md) | `wppack/filesystem` | File operations for WordPress |

### 1b. Observability

| Component | Package | Description |
|-----------|---------|-------------|
| [Logger](../../src/Component/Logger/README.md) | `wppack/logger` | PSR-3 logging for WordPress |
| [MonologLogger](../../src/Component/Logger/Bridge/Monolog/README.md) | `wppack/monolog-logger` | Monolog bridge for WPPack Logger |
| [Debug](../../src/Component/Debug/README.md) | `wppack/debug` | Web debug toolbar and error handler for WordPress |
| [Stopwatch](../../src/Component/Stopwatch/README.md) | `wppack/stopwatch` | Stopwatch component for measuring code execution time |
| [Monitoring](../../src/Component/Monitoring/README.md) | `wppack/monitoring` | Infrastructure monitoring abstraction for WordPress |
| [CloudWatchMonitoring](../../src/Component/Monitoring/Bridge/CloudWatch/README.md) | `wppack/cloudwatch-monitoring` | AWS CloudWatch bridge for WPPack Monitoring |
| [CloudflareMonitoring](../../src/Component/Monitoring/Bridge/Cloudflare/README.md) | `wppack/cloudflare-monitoring` | Cloudflare Analytics bridge for WPPack Monitoring |

### 1c. Async & Delivery (replaces WP-Cron and wp_mail)

| Component | Package | Description |
|-----------|---------|-------------|
| [Messenger](../../src/Component/Messenger/README.md) | `wppack/messenger` | Transport-agnostic messaging bus for WordPress |
| [SqsMessenger](../../src/Component/Messenger/Bridge/Sqs/README.md) | `wppack/sqs-messenger` | Amazon SQS transport for WPPack Messenger |
| [Scheduler](../../src/Component/Scheduler/README.md) | `wppack/scheduler` | Task scheduler with recurring and one-time message support for WordPress |
| [EventBridgeScheduler](../../src/Component/Scheduler/Bridge/EventBridge/README.md) | `wppack/eventbridge-scheduler` | Amazon EventBridge Scheduler backend for WPPack Scheduler |
| [Mailer](../../src/Component/Mailer/README.md) | `wppack/mailer` | Email abstraction with TransportInterface for WordPress |
| [AmazonMailer](../../src/Component/Mailer/Bridge/Amazon/README.md) | `wppack/amazon-mailer` | Amazon SES transport for WPPack Mailer |
| [AzureMailer](../../src/Component/Mailer/Bridge/Azure/README.md) | `wppack/azure-mailer` | Azure Communication Services Email transport for WPPack Mailer |
| [SendGridMailer](../../src/Component/Mailer/Bridge/SendGrid/README.md) | `wppack/sendgrid-mailer` | SendGrid transport for WPPack Mailer |

## 2. Data

Type-safe wrappers for the data stores WordPress uses: `$wpdb`, `wp_options`, the Transients API, the object cache, and uploaded files.

| Component | Package | Description |
|-----------|---------|-------------|
| [Database](../../src/Component/Database/README.md) | `wppack/database` | Database abstraction for WordPress |
| [SqliteDatabase](../../src/Component/Database/Bridge/Sqlite/README.md) | `wppack/sqlite-database` | SQLite database driver for WPPack |
| [PostgreSQLDatabase](../../src/Component/Database/Bridge/PostgreSQL/README.md) | `wppack/postgresql-database` | PostgreSQL database driver for WPPack |
| [MySQLDataApiDatabase](../../src/Component/Database/Bridge/MySQLDataApi/README.md) | `wppack/mysql-data-api-database` | Aurora MySQL Data API database driver for WPPack |
| [PostgreSQLDataApiDatabase](../../src/Component/Database/Bridge/PostgreSQLDataApi/README.md) | `wppack/postgresql-data-api-database` | Aurora PostgreSQL Data API database driver for WPPack |
| [AuroraDSQLDatabase](../../src/Component/Database/Bridge/AuroraDSQL/README.md) | `wppack/aurora-dsql-database` | Aurora DSQL database driver for WPPack |
| [Dsn](../../src/Component/Dsn/README.md) | `wppack/dsn` | Data Source Name (DSN) parser |
| [DatabaseExport](../../src/Component/DatabaseExport/README.md) | `wppack/database-export` | Database export for WordPress |
| [Query](../../src/Component/Query/README.md) | `wppack/query` | Query builder for WordPress |
| [Option](../../src/Component/Option/README.md) | `wppack/option` | WordPress options wrapper |
| [Transient](../../src/Component/Transient/README.md) | `wppack/transient` | WordPress transients wrapper |
| [Cache](../../src/Component/Cache/README.md) | `wppack/cache` | WordPress Object Cache API wrapper |
| [RedisCache](../../src/Component/Cache/Bridge/Redis/README.md) | `wppack/redis-cache` | Redis adapter for WPPack Cache Object Cache drop-in |
| [ElastiCacheAuth](../../src/Component/Cache/Bridge/ElastiCacheAuth/README.md) | `wppack/elasticache-auth` | AWS ElastiCache IAM authentication for WPPack Cache |
| [DynamoDbCache](../../src/Component/Cache/Bridge/DynamoDb/README.md) | `wppack/dynamodb-cache` | AWS DynamoDB cache adapter for WPPack Cache |
| [MemcachedCache](../../src/Component/Cache/Bridge/Memcached/README.md) | `wppack/memcached-cache` | Memcached cache adapter for WPPack Cache |
| [ApcuCache](../../src/Component/Cache/Bridge/Apcu/README.md) | `wppack/apcu-cache` | APCu cache adapter for WPPack Cache |
| [Storage](../../src/Component/Storage/README.md) | `wppack/storage` | Object storage abstraction for WordPress |
| [S3Storage](../../src/Component/Storage/Bridge/S3/README.md) | `wppack/s3-storage` | Amazon S3 adapter for WPPack Storage |
| [AzureStorage](../../src/Component/Storage/Bridge/Azure/README.md) | `wppack/azure-storage` | Azure Blob Storage adapter for WPPack Storage |
| [GcsStorage](../../src/Component/Storage/Bridge/Gcs/README.md) | `wppack/gcs-storage` | Google Cloud Storage adapter for WPPack Storage |

## 3. Content

WordPress content types: posts, taxonomies, comments, media, menus, blocks, and feeds.

| Component | Package | Description |
|-----------|---------|-------------|
| [PostType](../../src/Component/PostType/README.md) | `wppack/post-type` | Custom post type management for WordPress |
| [Taxonomy](../../src/Component/Taxonomy/README.md) | `wppack/taxonomy` | Taxonomy management for WordPress |
| [Comment](../../src/Component/Comment/README.md) | `wppack/comment` | Comment system for WordPress |
| [Media](../../src/Component/Media/README.md) | `wppack/media` | Media library and attachment management for WordPress |
| [NavigationMenu](../../src/Component/NavigationMenu/README.md) | `wppack/navigation-menu` | Menu management for WordPress |
| [Block](../../src/Component/Block/README.md) | `wppack/block` | Gutenberg block framework for WordPress |
| [Feed](../../src/Component/Feed/README.md) | `wppack/feed` | RSS/Atom feed for WordPress |
| [OEmbed](../../src/Component/OEmbed/README.md) | `wppack/oembed` | oEmbed for WordPress |

## 4. Identity & Security

Who can touch what, and where: users, capabilities, authentication providers, CSRF protection, and multisite boundaries.

| Component | Package | Description |
|-----------|---------|-------------|
| [User](../../src/Component/User/README.md) | `wppack/user` | User management for WordPress |
| [Role](../../src/Component/Role/README.md) | `wppack/role` | User role management for WordPress |
| [Security](../../src/Component/Security/README.md) | `wppack/security` | Authentication and authorization framework for WordPress |
| [SamlSecurity](../../src/Component/Security/Bridge/SAML/README.md) | `wppack/saml-security` | SAML 2.0 SP authentication for WPPack Security |
| [OAuthSecurity](../../src/Component/Security/Bridge/OAuth/README.md) | `wppack/oauth-security` | OAuth 2.0 / OpenID Connect authentication for WPPack Security |
| [PasskeySecurity](../../src/Component/Security/Bridge/Passkey/README.md) | `wppack/passkey-security` | WebAuthn/Passkey authentication bridge for WPPack Security |
| [Nonce](../../src/Component/Nonce/README.md) | `wppack/nonce` | CSRF token management for WordPress |
| [Scim](../../src/Component/Scim/README.md) | `wppack/scim` | SCIM 2.0 provisioning for WordPress |
| [Site](../../src/Component/Site/README.md) | `wppack/site` | Multisite management for WordPress (blog switching, context, site queries) |

## 5. HTTP

Primitives for HTTP input and output, and dispatch for URLs, REST, Ajax, and shortcodes. All of them follow the same "key → callback" registration pattern.

| Component | Package | Description |
|-----------|---------|-------------|
| [HttpFoundation](../../src/Component/HttpFoundation/README.md) | `wppack/http-foundation` | HTTP request and response abstraction for WordPress |
| [HttpClient](../../src/Component/HttpClient/README.md) | `wppack/http-client` | PSR-18 HTTP client wrapping WordPress HTTP API |
| [Routing](../../src/Component/Routing/README.md) | `wppack/routing` | URL routing for WordPress |
| [Rest](../../src/Component/Rest/README.md) | `wppack/rest` | REST API framework for WordPress |
| [Ajax](../../src/Component/Ajax/README.md) | `wppack/ajax` | Ajax handler utilities for WordPress |
| [Shortcode](../../src/Component/Shortcode/README.md) | `wppack/shortcode` | Shortcode framework for WordPress |

## 6. Presentation

Templates, assets, themes, and widgets for the front end, plus text processing for input and output.

| Component | Package | Description |
|-----------|---------|-------------|
| [Templating](../../src/Component/Templating/README.md) | `wppack/templating` | Template engine for WordPress |
| [TwigTemplating](../../src/Component/Templating/Bridge/Twig/README.md) | `wppack/twig-templating` | Twig bridge for WPPack Templating |
| [Asset](../../src/Component/Asset/README.md) | `wppack/asset` | Asset management (scripts and styles) for WordPress |
| [Theme](../../src/Component/Theme/README.md) | `wppack/theme` | Theme development framework for WordPress |
| [Widget](../../src/Component/Widget/README.md) | `wppack/widget` | Widget system for WordPress |
| [Translation](../../src/Component/Translation/README.md) | `wppack/translation` | Internationalization for WordPress |
| [Escaper](../../src/Component/Escaper/README.md) | `wppack/escaper` | Output escaping for WordPress |
| [Sanitizer](../../src/Component/Sanitizer/README.md) | `wppack/sanitizer` | Data sanitization for WordPress |
| [Mime](../../src/Component/Mime/README.md) | `wppack/mime` | MIME type detection and extension mapping with WordPress integration |

## 7. Admin

UI and dispatch for wp-admin: menu registration, the Settings API, dashboard widgets, and Site Health.

| Component | Package | Description |
|-----------|---------|-------------|
| [Admin](../../src/Component/Admin/README.md) | `wppack/admin` | Administration utilities for WordPress |
| [Setting](../../src/Component/Setting/README.md) | `wppack/setting` | Settings management for WordPress |
| [DashboardWidget](../../src/Component/DashboardWidget/README.md) | `wppack/dashboard-widget` | Dashboard widget for WordPress |
| [SiteHealth](../../src/Component/SiteHealth/README.md) | `wppack/site-health` | Attribute-based site health checks for WordPress |

## 8. Utility

General-purpose tools that are independent of the WordPress domain and used by the other categories as needed.

| Component | Package | Description |
|-----------|---------|-------------|
| [Serializer](../../src/Component/Serializer/README.md) | `wppack/serializer` | Object serialization with normalizer chain |
| [OptionsResolver](../../src/Component/OptionsResolver/README.md) | `wppack/options-resolver` | WordPress-aware options resolver extending Symfony OptionsResolver |
| [Wpress](../../src/Component/Wpress/README.md) | `wppack/wpress` | All-in-One WP Migration .wpress archive format handling |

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
