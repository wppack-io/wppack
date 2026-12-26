# アトリビュート一覧

[English](../../architecture/attributes.md) | 日本語

WPPack のコンポーネントが提供する PHP アトリビュートの一覧です。使用方法は、各コンポーネントのページを参照してください。

パラメータの `?` は、省略できることを示します。「複数」が「可」のアトリビュートは、同じ対象に繰り返し指定できます。

## 目的別の案内

| 目的 | 一覧 |
|---|---|
| クラスをサービス、リスナー、ページなどとして登録する | [クラスの登録](#クラスの登録) |
| 設定値やサービスを注入する | [値の注入](#値の注入) |
| WordPress のフックを処理する | [フック](#フック) |
| 権限を確認する、ログインユーザーを受け取る | [認可](#認可) |
| REST API、URL、Ajax の処理を定義する | [ルーティング](#ルーティング) |

## クラスの登録

| アトリビュート | パラメータ | コンポーネント | 複数 | 説明 |
|---|---|---|---|---|
| `#[AsAlias]` | `id: string` | DependencyInjection | 可 | インターフェースに実装を対応付ける |
| `#[Exclude]` | なし | DependencyInjection | — | ディレクトリのスキャンからクラスを除外する |
| `#[AsHookSubscriber]` | なし | Hook | — | フックのサブスクライバー |
| `#[AsEventListener]` | `event?: string`, `method?: string`, `priority?: int = 10`, `acceptedArgs?: int = PHP_INT_MAX` | EventDispatcher | 可 | イベントリスナー。クラスまたはメソッドに指定する |
| `#[AsMessageHandler]` | `handles?: string`, `method?: string`, `priority?: int = 0` | Messenger | 可 | メッセージハンドラー。クラスまたはメソッドに指定する。`handles` を省略すると引数の型、クラスで `method` を省略すると `__invoke()` を使用する。`priority` の大きい順に実行する |
| `#[AsSchedule]` | `name?: string = 'default'` | Scheduler | — | 予定のプロバイダー。自動的に収集する処理は、まだない |
| `#[AsHealthCheck]` | `id: string`, `label: string`, `category: string`, `async?: bool = false` | SiteHealth | — | サイトヘルスの検査 |
| `#[AsDebugInfo]` | `section: string`, `label: string`, `description?: string`, `showCount?: bool = false`, `private?: bool = false` | SiteHealth | — | サイトヘルスのデバッグ情報 |
| `#[AsDashboardWidget]` | `id: string`, `label: string`, `context?: string = 'normal'`, `priority?: string = 'core'` | DashboardWidget | — | ダッシュボードウィジェット（`wp_add_dashboard_widget()`） |
| `#[AsShortcode]` | `name: string`, `description?: string = ''` | Shortcode | — | ショートコード（`add_shortcode()`） |
| `#[AsCommand]` | `name: string`, `description?: string = ''`, `usage?: string = ''` | Console | — | WP-CLI のコマンド（`WP_CLI::add_command()`）。引数とオプションは、`AbstractCommand::configure()` で定義する |
| `#[AsAdminPage]` | `slug: string`, `label: string`, `menuLabel?: string = ''`, `parent?: string`, `icon?: string`, `position?: int`, `scope?: AdminScope = AdminScope::Site`, `textDomain?: string` | Admin | — | 管理画面のページ（`add_menu_page()` / `add_submenu_page()`） |
| `#[AsSettingsPage]` | `slug: string`, `label: string`, `menuLabel?: string = ''`, `optionName?: string = ''`, `optionGroup?: string = ''`, `parent?: string = 'options-general.php'`, `icon?: string`, `position?: int`, `scope?: AdminScope = AdminScope::Site` | Setting | — | 設定ページ（`add_submenu_page()`。`parent: null` の場合は `add_menu_page()`） |
| `#[AsWidget]` | `id: string`, `label: string`, `description?: string = ''` | Widget | — | ウィジェット（`register_widget()`） |
| `#[AsFeed]` | `slug: string`, `label?: string = ''` | Feed | — | フィード（`add_feed()`） |
| `#[AsDataCollector]` | `name: string`, `priority?: int = 0` | Debug | — | デバッグ情報のコレクター |
| `#[AsPanelRenderer]` | `name: string`, `priority?: int = 0` | Debug | — | デバッグパネルのレンダラー |
| `#[AsRole]` | `name: string`, `label: string`, `capabilities?: array = []` | Role | — | ロール。`RoleManager::add()` に渡し、`RoleManager::synchronize()` で WordPress に反映する |
| `#[AsAuthenticator]` | `priority?: int = 0` | Security | — | 認証の処理（Authenticator） |
| `#[AsVoter]` | `priority?: int = 0` | Security | — | 認可の判定（Voter） |

`AdminScope`（`WPPack\Component\Admin\Attribute\AdminScope`）は、ページを登録する管理画面を指定します。

| 値 | 登録先 |
|---|---|
| `Site` | サイトの管理画面 |
| `Network` | ネットワーク管理画面 |
| `Auto` | プラグインがネットワーク有効化されている場合はネットワーク管理画面、それ以外はサイトの管理画面 |

## 値の注入

コンストラクタの引数に指定します。

| アトリビュート | パラメータ | コンポーネント | 注入する値 |
|---|---|---|---|
| `#[Autowire]` | `env?: string`, `param?: string`, `service?: string`, `option?: string`, `constant?: string` | DependencyInjection | 環境変数、パラメータ、サービス、オプション、定数のいずれか |
| `#[Env]` | `name: string` | DependencyInjection | 環境変数（`#[Autowire(env:)]` と同じ） |
| `#[Option]` | `name: string` | DependencyInjection | WordPress のオプション（`#[Autowire(option:)]` と同じ） |
| `#[Constant]` | `name: string` | DependencyInjection | PHP の定数（`#[Autowire(constant:)]` と同じ） |
| `#[LoggerChannel]` | `channel: string` | Logger | 指定したチャンネルのロガー |

## フック

Hook コンポーネントのアトリビュートです。どちらも、同じメソッドに繰り返し指定できます。

| アトリビュート | パラメータ | WordPress の関数 |
|---|---|---|
| `#[Action]` | `hook: string`, `priority?: int = 10` | `add_action()` |
| `#[Filter]` | `hook: string`, `priority?: int = 10` | `add_filter()` |

`#[InitAction]` のように、特定のフックに対応するアトリビュートは、`WPPack\Component\Hook\Attribute\` 名前空間にあります。パラメータに `priority?: int = 10` を持ちます。一覧は[分野別のアトリビュート](../components/hook/README.md#分野別のアトリビュート)を参照してください。

## テーブルとテキストドメイン

| アトリビュート | パラメータ | コンポーネント | 説明 |
|---|---|---|---|
| `#[Table]` | `name: string` | Database | 独自テーブルの定義。テーブルの作成には使用されない（[テーブルの作成](../components/database/schema.md)） |
| `#[TextDomain]` | `domain: string`, `path?: string = 'languages'` | Kernel | プラグインの翻訳を読み込む（`load_plugin_textdomain()`）。プラグインのクラスに、複数指定できる |

## 認可

| アトリビュート | パラメータ | コンポーネント | 説明 |
|---|---|---|---|
| `#[IsGranted]` | `attribute: string`, `subject?: mixed`, `message?: string = 'Access Denied.'`, `statusCode?: int = 403` | Role | 権限を確認する。クラスまたはメソッドに指定する。複数指定した場合は、すべてを満たす必要がある |
| `#[CurrentUser]` | なし | Security | コントローラーの引数に、ログインユーザー（`WP_User`）を注入する。Ajax、Rest と、`CurrentUserValueResolver` を使用するコンポーネントで有効 |

`#[IsGranted]` は、`AuthorizationCheckerInterface`（Security コンポーネント）が設定されている場合はその判定を使用し、設定されていない場合は `current_user_can()` で確認します。確認の時点は、コンポーネントによって異なります。

| コンポーネント | 確認の方法 |
|---|---|
| Admin / Setting | 最初の 1 つの権限を WordPress のメニューの登録に渡し、WordPress が確認する。省略した場合は `manage_options` |
| Ajax / Routing | ハンドラーの実行前に確認する |
| Rest | `permission_callback` で確認する |
| DashboardWidget | 登録時に確認し、権限がない場合は登録しない |

## ルーティング

| アトリビュート | パラメータ | コンポーネント | 複数 | WordPress の機能 |
|---|---|---|---|---|
| `#[RestRoute]` | `route?: string = ''`, `methods?: HttpMethod\|string\|array = []`, `namespace?: string`, `name?: string = ''`, `requirements?: array = []` | Rest | 可 | `register_rest_route()` |
| `#[Param]` | `description?: string`, `enum?: array`, `minimum?: int`, `maximum?: int`, `minLength?: int`, `maxLength?: int`, `pattern?: string`, `format?: string`, `items?: string`, `validate?: string`, `sanitize?: string` | Rest | — | 引数のスキーマと検証 |
| `#[Permission]` | `callback?: string`, `public?: bool = false` | Rest | — | `permission_callback` |
| `#[Route]` | `path: string`, `name?: string = ''`, `requirements?: array = []`, `vars?: array = []`, `position?: RoutePosition = RoutePosition::Top`, `methods?: array = []` | Routing | — | `add_rewrite_rule()` |
| `#[RewriteTag]` | `tag: string`, `regex: string` | Routing | 可 | `add_rewrite_tag()` |
| `#[Ajax]` | `action: string`, `access?: Access = Access::Public`, `checkReferer?: string`, `priority?: int = 10` | Ajax | 可 | `wp_ajax_{action}` / `wp_ajax_nopriv_{action}` |

- `#[Param]` はメソッドの引数、`#[Ajax]` はメソッドに指定します。そのほかは、クラスまたはメソッドに指定します。
- `#[Permission]` には、`callback` または `public: true` のどちらかが必要です。
- `#[Permission]` と `#[IsGranted]` のどちらもない REST API のルートは、誰でも呼び出せます。
- `Access` は、`Public`（すべての訪問者）、`Authenticated`（ログインユーザーのみ）、`Guest`（ログインしていない訪問者のみ）から選択します。
