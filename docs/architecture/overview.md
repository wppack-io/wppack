# Architecture Overview

English | [日本語](../ja/architecture/overview.md)

The design principles of WPPack, the component categories, and the rules for namespaces and dependencies.

## Design principles

WPPack is a component library, not a framework.

- Install only the packages that you need with `composer require`
- Each component works on its own, with minimal dependencies
- The design follows Symfony, adapted to how WordPress works
- The components coexist with the hooks and global functions of WordPress

## Component categories

The components are grouped into 8 categories by the concerns of WordPress development. The categories describe meaning. They are not layers.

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
    c8["<b>8. Utility</b><br/>Serializer, OptionsResolver, Wpress"]
    c7 --- c6 --- c5 --- c4 --- c3 --- c2 --- c1
    c1 ~~~ c8
```

| Category | Scope |
|---|---|
| 1. Substrate | The foundation of the WordPress runtime: bootstrapping, logging and monitoring, and replacements for WP-Cron and `wp_mail()` |
| 2. Data | The data stores of WordPress: `$wpdb`, options, the Transient API, the object cache and the storage for uploads |
| 3. Content | WordPress content: posts, taxonomies, comments, media, menus, blocks, feeds and oEmbed |
| 4. Identity & Security | Users, permissions, authentication, CSRF protection, sites in a multisite and provisioning |
| 5. HTTP | HTTP input and output, and handling of URLs, the REST API, Ajax and shortcodes |
| 6. Presentation | Front-end templates, assets, themes and widgets, and text processing for input and output |
| 7. Admin | Admin menus, settings pages, dashboard widgets and Site Health |
| 8. Utility | General-purpose features that are not specific to WordPress |

See [Components](../components/README.md) for what each component does.

## Plugins

These are WordPress plugins that combine several components. See [Plugins](../plugins/README.md) for details.

| Plugin | Description |
|---|---|
| AmazonMailerPlugin | Email delivery with Amazon SES |
| DebugPlugin | Debug toolbar |
| EventBridgeSchedulerPlugin | Runs WP-Cron and Action Scheduler with EventBridge and Lambda |
| MonitoringPlugin | Infrastructure monitoring dashboard |
| OAuthLoginPlugin | Single sign-on with OAuth 2.0 / OpenID Connect |
| PasskeyLoginPlugin | Passwordless login with WebAuthn (passkeys) |
| RedisCachePlugin | Object cache with Redis / Valkey |
| RoleProvisioningPlugin | Rule-based role assignment and site membership |
| S3StoragePlugin | Media storage in S3 |
| SamlLoginPlugin | Single sign-on with SAML 2.0 |
| ScimPlugin | Provisioning with SCIM 2.0 |

The must-use plugins are in `src/MuPlugin/`.

| MU plugin | Package | Description |
|---|---|---|
| Lambda | `wppack/lambda-plugin` | Enables URL rewriting on Lambda and removes Site Health checks that do not apply |
| MultisiteUrlFixer | `wppack/multisite-url-fixer-plugin` | Corrects the URLs of core assets and content on a multisite with WordPress in `/wp` (Bedrock style) |
| ThemeDirectory | `wppack/theme-directory-plugin` | Adds `wp-content/themes` of WordPress itself as a theme directory when `wp-content` is in another place |

## Namespaces

| Type | Namespace | Example |
|---|---|---|
| Component | `WPPack\Component\{Name}\` | `WPPack\Component\Messenger\MessageBus` |
| Plugin | `WPPack\Plugin\{Name}\` | `WPPack\Plugin\S3StoragePlugin\S3StoragePlugin` |

## Dependency rules

- Any category may depend on Substrate and Utility
- The other categories may refer to each other where it makes sense
- Circular dependencies are forbidden
- A Bridge package depends on its parent component. It may also depend on components that it needs (such as Dsn, Serializer or HttpClient) and on a Bridge of the same parent that holds shared code
- Prefer depending on interfaces over concrete classes
- Keep dependencies to a minimum and list them in `require` of the package's `composer.json`
