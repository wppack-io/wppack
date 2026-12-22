# Attribute Reference

English | [日本語](../ja/architecture/attributes.md)

A comprehensive catalogue of the PHP attributes used across all WPPack components.

## Table of Contents

1. [Service Registration Attributes](#1-service-registration-attributes)
2. [Configuration and DI Attributes](#2-configuration-and-di-attributes)
3. [Hook Attributes (Generic)](#3-hook-attributes-generic)
4. [Named Hook Attributes (by Component)](#4-named-hook-attributes-by-component)
5. [Data Definition Attributes](#5-data-definition-attributes)
6. [Validation Attributes](#6-validation-attributes)
7. [Security Attributes](#7-security-attributes)
8. [Routing Attributes](#8-routing-attributes)
9. [Performance Attributes](#9-performance-attributes)
10. [CLI Attributes](#10-cli-attributes)

## 1. Service Registration Attributes

Attributes that register components and services with the DI container.

| Attribute | Parameters | Provided by | Description |
|-----------|-----------|--------|------|
| `#[AsAlias]` | `id: string` | DependencyInjection | Binds an interface to an implementation class (`IS_REPEATABLE`) |
| `#[Exclude]` | _(none)_ | DependencyInjection | Excludes a class from directory scanning |
| `#[AsHookSubscriber]` | _(none)_ | Hook | Registers a class as a WordPress hook subscriber |
| `#[AsEventListener]` | `event?: string`, `method?: string`, `priority?: int = 10`, `acceptedArgs?: int = PHP_INT_MAX` | EventDispatcher | Registers a PSR-14 event listener. Can be applied to a class or a method (`IS_REPEATABLE`). Receives all arguments by default |
| `#[AsMessageHandler]` | `bus?: string`, `fromTransport?: string`, `handles?: string`, `method?: string`, `priority?: int = 0` | Messenger | Registers a message handler. Can be applied to a class or a method (`IS_REPEATABLE`). The current DI registration reads only `handles` on the class, and always calls `__invoke()`. If `handles` is omitted, the message class is taken from the argument type of `__invoke()` |
| `#[AsSchedule]` | `name?: string = 'default'` | Scheduler | Marks a schedule provider. Nothing collects this attribute automatically at present |
| `#[AsHealthCheck]` | `id: string`, `label: string`, `category: string`, `async?: bool = false` | SiteHealth | Registers a Site Health check. Maps to the WordPress Site Health API |
| `#[AsDebugInfo]` | `section: string`, `label: string`, `description?: string`, `showCount?: bool = false`, `private?: bool = false` | SiteHealth | Registers a Site Health debug information section |
| `#[AsDashboardWidget]` | `id: string`, `label: string`, `context?: string = 'normal'`, `priority?: string = 'core'` | DashboardWidget | Registers a dashboard widget. Maps to `wp_add_dashboard_widget()` |
| `#[AsShortcode]` | `name: string`, `description?: string = ''` | Shortcode | Registers a shortcode. Maps to `add_shortcode()` |
| `#[AsCommand]` | `name: string`, `description?: string = ''`, `usage?: string = ''` | Console | Registers a WP-CLI command. Maps to `WP_CLI::add_command()` |
| `#[AsAdminPage]` | `slug: string`, `label: string`, `menuLabel?: string = ''`, `parent?: string`, `icon?: string`, `position?: int`, `scope?: AdminScope = AdminScope::Site`, `textDomain?: string` | Admin | Registers an admin page. Maps to `add_menu_page()` / `add_submenu_page()` |
| `#[AsSettingsPage]` | `slug: string`, `label: string`, `menuLabel?: string = ''`, `optionName?: string = ''`, `optionGroup?: string = ''`, `parent?: string = 'options-general.php'`, `icon?: string`, `position?: int`, `scope?: AdminScope = AdminScope::Site` | Setting | Registers a settings page. Maps to `add_submenu_page()` (or `add_menu_page()` with `parent: null`) |
| `#[AsWidget]` | `id: string`, `label: string`, `description?: string = ''` | Widget | Registers a widget. Maps to `register_widget()` |
| `#[AsFeed]` | `slug: string`, `label?: string = ''` | Feed | Registers a custom feed. Maps to `add_feed()` |
| `#[AsDataCollector]` | `name: string`, `priority?: int = 0` | Debug | Registers a debug data collector |
| `#[AsPanelRenderer]` | `name: string`, `priority?: int = 0` | Debug | Registers a debug panel renderer |
| `#[AsRole]` | `name: string`, `label: string`, `capabilities?: array = []` | Role | Defines a custom role. Pass the class to `RoleManager::add()` and apply it to WordPress with `RoleManager::synchronize()` |
| `#[AsAuthenticator]` | `priority?: int = 0` | Security | Registers an authentication provider |
| `#[AsVoter]` | `priority?: int = 0` | Security | Registers an authorization voter |

`AdminScope` (`WPPack\Component\Admin\Attribute\AdminScope`) is an enum for where an admin page is registered: `Site` (the site admin), `Network` (the network admin), or `Auto` (depends on whether the plugin is network-activated).

## 2. Configuration and DI Attributes

Used to inject configuration values and define configuration classes.

| Attribute | Parameters | Provided by | Description | WordPress API |
|-----------|-----------|--------|------|--------------|
| `#[Autowire]` | `env?: string`, `param?: string`, `service?: string`, `option?: string`, `constant?: string` | DependencyInjection | Injects a constructor parameter automatically | - |
| `#[Env]` | `name: string` | DependencyInjection | Gets a value from an environment variable (shorthand for `Autowire(env:)`) | `$_ENV` / `getenv()` |
| `#[Option]` | `name: string` | DependencyInjection | Gets a value from a WordPress option (shorthand for `Autowire(option:)`) | `get_option()` |
| `#[Constant]` | `name: string` | DependencyInjection | Gets a value from a PHP constant (shorthand for `Autowire(constant:)`) | `defined()` / `constant()` |

## 3. Hook Attributes (Generic)

Generic attributes that work with any WordPress hook.

| Attribute | Parameters | Provided by | Description | WordPress API |
|-----------|-----------|--------|------|--------------|
| `#[Action]` | `hook: string`, `priority?: int = 10` | Hook | Subscribes to any action hook (`IS_REPEATABLE`) | `add_action()` |
| `#[Filter]` | `hook: string`, `priority?: int = 10` | Hook | Subscribes to any filter hook (`IS_REPEATABLE`) | `add_filter()` |

## 4. Named Hook Attributes (by Component)

→ See [Named Hook Conventions](../ja/components/hook/named-hook-conventions.md) (Japanese) for the complete list.

Named attributes that correspond directly to WordPress hooks. All of them take a `priority?: int = 10` parameter and live in the `WPPack\Component\Hook\Attribute\` namespace.

## 5. Data Definition Attributes

Attributes that define WordPress data structures.

### Database (Database Component)

| Attribute | Parameters | WordPress API |
|-----------|-----------|--------------|
| `#[Table]` | `name: string` | `dbDelta()` |

### Text Domain (Kernel Component)

| Attribute | Parameters | WordPress API |
|-----------|-----------|--------------|
| `#[TextDomain]` | `domain: string`, `path?: string = 'languages'` | `load_plugin_textdomain()` |

Apply `#[TextDomain]` to the plugin class (`IS_REPEATABLE`). The Kernel loads the plugin's translations.

### Logger (Logger Component)

| Attribute | Parameters | WordPress API |
|-----------|-----------|--------------|
| `#[LoggerChannel]` | `channel: string` | - |

Apply `#[LoggerChannel]` to a constructor parameter to choose the channel of the injected logger.

## 6. Validation Attributes

> There are no attributes dedicated to validation. Use [`#[Param]`](#rest-api-rest-component) to validate REST API arguments.

## 7. Security Attributes

Attributes for authentication and authorization.

| Attribute | Parameters | Provided by | Description | WordPress API |
|-----------|-----------|--------|------|--------------|
| `#[IsGranted]` | `attribute: string`, `subject?: mixed`, `message?: string = 'Access Denied.'`, `statusCode?: int = 403` | Role | Authorization check. Can be applied to a class or a method (`IS_REPEATABLE`). Multiple attributes are combined with AND (all must pass) | `current_user_can()` |
| `#[CurrentUser]` | _(none)_ | Security | Injects the current logged-in user (`WP_User`) into a controller method argument (Ajax, Rest, and components that use `CurrentUserValueResolver`) | `wp_get_current_user()` |

`#[IsGranted]` is the capability check attribute used by the components below. If an `AuthorizationCheckerInterface` (Security component) is provided, its decision (voters) is used; otherwise the check is made with `current_user_can()`. How the check is made differs by component:

| Component | How it checks |
|--------------|------------|
| Admin / Setting | Extracts the string with `IsGrantedChecker::extractCapability()` and passes it to `add_menu_page()` (WordPress enforces it). Only the first attribute is used. Defaults to `manage_options` if omitted |
| Ajax / Routing | Runtime check with `IsGrantedChecker::check()` before the handler runs |
| Rest | Generates a `permission_callback` closure that checks (`IsGrantedChecker::isAllGranted()`) |
| DashboardWidget | Checks with `IsGrantedChecker::isAllGranted()` in `register()`, and does not register the widget if it fails |

> `#[AsAuthenticator]` and `#[AsVoter]` are service registration attributes and are listed in [Section 1](#1-service-registration-attributes).

## 8. Routing Attributes

Attributes that define URL routes and REST API endpoints.

### REST API (Rest Component)

| Attribute | Parameters | WordPress API |
|-----------|-----------|--------------|
| `#[RestRoute]` | `route?: string = ''`, `methods?: HttpMethod\|string\|array = []`, `namespace?: string`, `name?: string = ''`, `requirements?: array = []` | `register_rest_route()` |
| `#[Param]` | `description?: string`, `enum?: array`, `minimum?: int`, `maximum?: int`, `minLength?: int`, `maxLength?: int`, `pattern?: string`, `format?: string`, `items?: string`, `validate?: string`, `sanitize?: string` | REST API Schema |
| `#[Permission]` | `callback?: string`, `public?: bool = false` | `permission_callback` |

`#[RestRoute]` can be applied to a class or a method (`IS_REPEATABLE`). `#[Param]` is applied to a method argument. `#[Permission]` can be applied to a class or a method, and requires either `callback` or `public: true`. A route with neither `#[Permission]` nor `#[IsGranted]` can be called by anyone. Use `#[IsGranted]` for capability checks.

### Rewrite Rules (Routing Component)

| Attribute | Parameters | WordPress API |
|-----------|-----------|--------------|
| `#[Route]` | `path: string`, `name?: string = ''`, `requirements?: array = []`, `vars?: array = []`, `position?: RoutePosition = RoutePosition::Top`, `methods?: array = []` | `add_rewrite_rule()` |
| `#[RewriteTag]` | `tag: string`, `regex: string` | `add_rewrite_tag()` |

`#[Route]` can be applied to a class or a method. `#[RewriteTag]` can be applied to a class or a method (`IS_REPEATABLE`).

### AJAX (Ajax Component)

For the named hook attributes (`WpAjaxAction`, `WpAjaxNoprivAction`, `CheckAjaxRefererAction`), see [Named Hook Conventions](../ja/components/hook/named-hook-conventions.md) (Japanese).

| Attribute | Parameters | WordPress API |
|-----------|-----------|--------------|
| `#[Ajax]` | `action: string`, `access?: Access = Access::Public`, `checkReferer?: string`, `priority?: int = 10` | `wp_ajax_{action}` / `wp_ajax_nopriv_{action}` |

`#[Ajax]` is applied to a method (`IS_REPEATABLE`). The `Access` enum provides `Public` (all users), `Authenticated` (logged-in users only), and `Guest` (guests only). Use `#[IsGranted]` for capability checks.

## 9. Performance Attributes

> There are no attributes dedicated to performance.

## 10. CLI Attributes

Attributes that define WP-CLI commands.

> `#[AsCommand]` is a service registration attribute and is listed in [Section 1](#1-service-registration-attributes). Command arguments and options are not defined with attributes; override `AbstractCommand::configure(InputDefinition $definition)` to define them.
