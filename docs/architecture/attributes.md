# Attributes

English | [日本語](../ja/architecture/attributes.md)

A list of the PHP attributes that the WPPack components provide. See the page of each component for how to use them.

A `?` after a parameter means that it is optional. Attributes marked "Yes" under "Repeatable" can be given more than once on the same target.

## Where to start

| Goal | List |
|---|---|
| Register a class as a service, listener, page and so on | [Registering classes](#registering-classes) |
| Inject configuration values or services | [Injecting values](#injecting-values) |
| Handle WordPress hooks | [Hooks](#hooks) |
| Check permissions, receive the logged-in user | [Authorization](#authorization) |
| Define handlers for the REST API, URLs and Ajax | [Routing](#routing) |

## Registering classes

| Attribute | Parameters | Component | Repeatable | Description |
|---|---|---|---|---|
| `#[AsAlias]` | `id: string` | DependencyInjection | Yes | Binds an interface to an implementation |
| `#[Exclude]` | None | DependencyInjection | — | Excludes a class from the directory scan |
| `#[AsHookSubscriber]` | None | Hook | — | Hook subscriber |
| `#[AsEventListener]` | `event?: string`, `method?: string`, `priority?: int = 10`, `acceptedArgs?: int = PHP_INT_MAX` | EventDispatcher | Yes | Event listener. Goes on a class or method |
| `#[AsMessageHandler]` | `handles?: string`, `method?: string`, `priority?: int = 0` | Messenger | Yes | Message handler. Goes on a class or method. Without `handles`, the parameter type is used. Without `method` on a class, `__invoke()` is used. Higher `priority` runs first |
| `#[AsSchedule]` | `name?: string = 'default'` | Scheduler | — | Schedule provider. Nothing collects it automatically yet |
| `#[AsHealthCheck]` | `id: string`, `label: string`, `category: string`, `async?: bool = false` | SiteHealth | — | Site Health test |
| `#[AsDebugInfo]` | `section: string`, `label: string`, `description?: string`, `showCount?: bool = false`, `private?: bool = false` | SiteHealth | — | Site Health debug information |
| `#[AsDashboardWidget]` | `id: string`, `label: string`, `context?: string = 'normal'`, `priority?: string = 'core'` | DashboardWidget | — | Dashboard widget (`wp_add_dashboard_widget()`) |
| `#[AsShortcode]` | `name: string`, `description?: string = ''` | Shortcode | — | Shortcode (`add_shortcode()`) |
| `#[AsCommand]` | `name: string`, `description?: string = ''`, `usage?: string = ''` | Console | — | WP-CLI command (`WP_CLI::add_command()`). `AbstractCommand::configure()` defines the arguments and options |
| `#[AsAdminPage]` | `slug: string`, `label: string`, `menuLabel?: string = ''`, `parent?: string`, `icon?: string`, `position?: int`, `scope?: AdminScope = AdminScope::Site`, `textDomain?: string` | Admin | — | Admin page (`add_menu_page()` / `add_submenu_page()`) |
| `#[AsSettingsPage]` | `slug: string`, `label: string`, `menuLabel?: string = ''`, `optionName?: string = ''`, `optionGroup?: string = ''`, `parent?: string = 'options-general.php'`, `icon?: string`, `position?: int`, `scope?: AdminScope = AdminScope::Site` | Setting | — | Settings page (`add_submenu_page()`, or `add_menu_page()` with `parent: null`) |
| `#[AsWidget]` | `id: string`, `label: string`, `description?: string = ''` | Widget | — | Widget (`register_widget()`) |
| `#[AsFeed]` | `slug: string`, `label?: string = ''` | Feed | — | Feed (`add_feed()`) |
| `#[AsDataCollector]` | `name: string`, `priority?: int = 0` | Debug | — | Collector of debug data |
| `#[AsPanelRenderer]` | `name: string`, `priority?: int = 0` | Debug | — | Renderer of a debug panel |
| `#[AsRole]` | `name: string`, `label: string`, `capabilities?: array = []` | Role | — | Role. Pass it to `RoleManager::add()`, and `RoleManager::synchronize()` applies it to WordPress |
| `#[AsAuthenticator]` | `priority?: int = 0` | Security | — | Authenticator |
| `#[AsVoter]` | `priority?: int = 0` | Security | — | Voter for authorization |

`AdminScope` (`WPPack\Component\Admin\Attribute\AdminScope`) selects the admin area that the page is registered in.

| Value | Registered in |
|---|---|
| `Site` | The site admin |
| `Network` | The network admin |
| `Auto` | The network admin if the plugin is network-activated, otherwise the site admin |

## Injecting values

These go on constructor parameters.

| Attribute | Parameters | Component | Injected value |
|---|---|---|---|
| `#[Autowire]` | `env?: string`, `param?: string`, `service?: string`, `option?: string`, `constant?: string` | DependencyInjection | An environment variable, parameter, service, option or constant |
| `#[Env]` | `name: string` | DependencyInjection | Environment variable (same as `#[Autowire(env:)]`) |
| `#[Option]` | `name: string` | DependencyInjection | WordPress option (same as `#[Autowire(option:)]`) |
| `#[Constant]` | `name: string` | DependencyInjection | PHP constant (same as `#[Autowire(constant:)]`) |
| `#[LoggerChannel]` | `channel: string` | Logger | Logger of the given channel |

## Hooks

These belong to the Hook component. Both can be repeated on the same method.

| Attribute | Parameters | WordPress function |
|---|---|---|
| `#[Action]` | `hook: string`, `priority?: int = 10` | `add_action()` |
| `#[Filter]` | `hook: string`, `priority?: int = 10` | `add_filter()` |

Attributes for particular hooks, such as `#[InitAction]`, are in the `WPPack\Component\Hook\Attribute\` namespace and take `priority?: int = 10`. See [Attributes by area](../components/hook/README.md#attributes-by-area) for the list.

## Tables and text domains

| Attribute | Parameters | Component | Description |
|---|---|---|---|
| `#[Table]` | `name: string` | Database | Marks the definition of a custom table. It is not used to create the table ([Creating tables](../components/database/schema.md)) |
| `#[TextDomain]` | `domain: string`, `path?: string = 'languages'` | Kernel | Loads the translations of a plugin (`load_plugin_textdomain()`). Goes on the plugin class and can be repeated |

## Authorization

| Attribute | Parameters | Component | Description |
|---|---|---|---|
| `#[IsGranted]` | `attribute: string`, `subject?: mixed`, `message?: string = 'Access Denied.'`, `statusCode?: int = 403` | Role | Checks a permission. Goes on a class or method. If repeated, all of them have to pass |
| `#[CurrentUser]` | None | Security | Injects the logged-in user (`WP_User`) into a controller argument. Works in Ajax, Rest and components that use `CurrentUserValueResolver` |

`#[IsGranted]` uses the decision of `AuthorizationCheckerInterface` (Security component) if one is set, and `current_user_can()` otherwise. When the check happens depends on the component.

| Component | Check |
|---|---|
| Admin / Setting | The first capability is passed to the WordPress menu registration, and WordPress checks it. The default is `manage_options` |
| Ajax / Routing | Checked before the handler runs |
| Rest | Checked in `permission_callback` |
| DashboardWidget | Checked on registration. Without the permission, the widget is not registered |

## Routing

| Attribute | Parameters | Component | Repeatable | WordPress feature |
|---|---|---|---|---|
| `#[RestRoute]` | `route?: string = ''`, `methods?: HttpMethod\|string\|array = []`, `namespace?: string`, `name?: string = ''`, `requirements?: array = []` | Rest | Yes | `register_rest_route()` |
| `#[Param]` | `description?: string`, `enum?: array`, `minimum?: int`, `maximum?: int`, `minLength?: int`, `maxLength?: int`, `pattern?: string`, `format?: string`, `items?: string`, `validate?: string`, `sanitize?: string` | Rest | — | Schema and validation of arguments |
| `#[Permission]` | `callback?: string`, `public?: bool = false` | Rest | — | `permission_callback` |
| `#[Route]` | `path: string`, `name?: string = ''`, `requirements?: array = []`, `vars?: array = []`, `position?: RoutePosition = RoutePosition::Top`, `methods?: array = []` | Routing | — | `add_rewrite_rule()` |
| `#[RewriteTag]` | `tag: string`, `regex: string` | Routing | Yes | `add_rewrite_tag()` |
| `#[Ajax]` | `action: string`, `access?: Access = Access::Public`, `checkReferer?: string`, `priority?: int = 10` | Ajax | Yes | `wp_ajax_{action}` / `wp_ajax_nopriv_{action}` |

- `#[Param]` goes on a method parameter and `#[Ajax]` on a method. The others go on a class or method.
- `#[Permission]` requires either `callback` or `public: true`.
- A REST API route with neither `#[Permission]` nor `#[IsGranted]` can be called by anyone.
- `Access` is one of `Public` (all visitors), `Authenticated` (logged-in users only) and `Guest` (visitors who are not logged in only).
