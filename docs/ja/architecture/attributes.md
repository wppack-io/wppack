# Attribute 一覧

[English](../../architecture/attributes.md) | 日本語

WPPack の全コンポーネントで使用される PHP Attribute の包括的なカタログです。

## 目次

1. [サービス登録 Attributes](#1-サービス登録-attributes)
2. [設定・DI Attributes](#2-設定di-attributes)
3. [Hook Attributes（汎用）](#3-hook-attributes汎用)
4. [Named Hook Attributes（コンポーネント別）](#4-named-hook-attributesコンポーネント別)
5. [データ定義 Attributes](#5-データ定義-attributes)
6. [バリデーション Attributes](#6-バリデーション-attributes)
7. [セキュリティ Attributes](#7-セキュリティ-attributes)
8. [ルーティング Attributes](#8-ルーティング-attributes)
9. [パフォーマンス Attributes](#9-パフォーマンス-attributes)
10. [CLI Attributes](#10-cli-attributes)

## 1. サービス登録 Attributes

コンポーネントやサービスをDIコンテナに登録するための Attribute。

| Attribute | パラメータ | 提供元 | 説明 |
|-----------|-----------|--------|------|
| `#[AsAlias]` | `id: string` | DependencyInjection | インターフェースを実装クラスにバインド（`IS_REPEATABLE`） |
| `#[Exclude]` | _(なし)_ | DependencyInjection | ディレクトリスキャンからクラスを除外 |
| `#[AsHookSubscriber]` | _(なし)_ | Hook | WordPress フック購読クラスとして登録 |
| `#[AsEventListener]` | `event?: string`, `method?: string`, `priority?: int = 10`, `acceptedArgs?: int = PHP_INT_MAX` | EventDispatcher | PSR-14 イベントリスナーとして登録。クラスまたはメソッドに付与可能（`IS_REPEATABLE`）。デフォルトで全引数を受信 |
| `#[AsMessageHandler]` | `bus?: string`, `fromTransport?: string`, `handles?: string`, `method?: string`, `priority?: int = 0` | Messenger | メッセージハンドラーとして登録。クラスまたはメソッドに付与可能（`IS_REPEATABLE`）。現在の DI 登録が参照するのはクラスに付けた `handles` だけで、呼び出すのは常に `__invoke()`。`handles` を省略すると `__invoke()` の引数の型からメッセージクラスを決める |
| `#[AsSchedule]` | `name?: string = 'default'` | Scheduler | スケジュールプロバイダーを示す。現在、この Attribute を自動で収集する処理はない |
| `#[AsHealthCheck]` | `id: string`, `label: string`, `category: string`, `async?: bool = false` | SiteHealth | サイトヘルスチェックとして登録。WordPress Site Health API にマップ |
| `#[AsDebugInfo]` | `section: string`, `label: string`, `description?: string`, `showCount?: bool = false`, `private?: bool = false` | SiteHealth | サイトヘルスのデバッグ情報セクションとして登録 |
| `#[AsDashboardWidget]` | `id: string`, `label: string`, `context?: string = 'normal'`, `priority?: string = 'core'` | DashboardWidget | ダッシュボードウィジェットとして登録。`wp_add_dashboard_widget()` にマップ |
| `#[AsShortcode]` | `name: string`, `description?: string = ''` | Shortcode | ショートコードとして登録。`add_shortcode()` にマップ |
| `#[AsCommand]` | `name: string`, `description?: string = ''`, `usage?: string = ''` | Console | WP-CLI コマンドとして登録。`WP_CLI::add_command()` にマップ |
| `#[AsAdminPage]` | `slug: string`, `label: string`, `menuLabel?: string = ''`, `parent?: string`, `icon?: string`, `position?: int`, `scope?: AdminScope = AdminScope::Site`, `textDomain?: string` | Admin | 管理画面ページとして登録。`add_menu_page()` / `add_submenu_page()` にマップ |
| `#[AsSettingsPage]` | `slug: string`, `label: string`, `menuLabel?: string = ''`, `optionName?: string = ''`, `optionGroup?: string = ''`, `parent?: string = 'options-general.php'`, `icon?: string`, `position?: int`, `scope?: AdminScope = AdminScope::Site` | Setting | 設定ページとして登録。`add_submenu_page()`（`parent: null` のときは `add_menu_page()`）にマップ |
| `#[AsWidget]` | `id: string`, `label: string`, `description?: string = ''` | Widget | ウィジェットとして登録。`register_widget()` にマップ |
| `#[AsFeed]` | `slug: string`, `label?: string = ''` | Feed | カスタムフィードとして登録。`add_feed()` にマップ |
| `#[AsDataCollector]` | `name: string`, `priority?: int = 0` | Debug | デバッグデータコレクターとして登録 |
| `#[AsPanelRenderer]` | `name: string`, `priority?: int = 0` | Debug | デバッグパネルレンダラーとして登録 |
| `#[AsRole]` | `name: string`, `label: string`, `capabilities?: array = []` | Role | カスタムロールを定義。`RoleManager::add()` に渡し、`RoleManager::synchronize()` で WordPress に反映 |
| `#[AsAuthenticator]` | `priority?: int = 0` | Security | 認証プロバイダーとして登録 |
| `#[AsVoter]` | `priority?: int = 0` | Security | 認可ボーターとして登録 |

`AdminScope`（`WPPack\Component\Admin\Attribute\AdminScope`）は管理画面ページを登録する場所を表す enum で、`Site`（サイトの管理画面）、`Network`（ネットワーク管理画面）、`Auto`（プラグインがネットワークで有効化されているかどうかで決める）があります。

## 2. 設定・DI Attributes

設定値の注入やコンフィグレーションクラスの定義に使用。

| Attribute | パラメータ | 提供元 | 説明 | WordPress API |
|-----------|-----------|--------|------|--------------|
| `#[Autowire]` | `env?: string`, `param?: string`, `service?: string`, `option?: string`, `constant?: string` | DependencyInjection | コンストラクタパラメータの自動注入 | - |
| `#[Env]` | `name: string` | DependencyInjection | 環境変数から値を取得（`Autowire(env:)` のショートハンド） | `$_ENV` / `getenv()` |
| `#[Option]` | `name: string` | DependencyInjection | WordPress オプションから値を取得（`Autowire(option:)` のショートハンド） | `get_option()` |
| `#[Constant]` | `name: string` | DependencyInjection | PHP 定数から値を取得（`Autowire(constant:)` のショートハンド） | `defined()` / `constant()` |

## 3. Hook Attributes（汎用）

任意の WordPress フックに対応する汎用 Attribute。

| Attribute | パラメータ | 提供元 | 説明 | WordPress API |
|-----------|-----------|--------|------|--------------|
| `#[Action]` | `hook: string`, `priority?: int = 10` | Hook | 任意のアクションフックを購読（`IS_REPEATABLE`） | `add_action()` |
| `#[Filter]` | `hook: string`, `priority?: int = 10` | Hook | 任意のフィルターフックを購読（`IS_REPEATABLE`） | `add_filter()` |

## 4. Named Hook Attributes（コンポーネント別）

→ 完全な一覧は [Named Hook 連携規約](../components/hook/named-hook-conventions.md) を参照してください。

WordPress のフックに直接対応する名前付き Attribute。全て `priority?: int = 10` パラメータを持ち、`WPPack\Component\Hook\Attribute\` 名前空間に統合されています。

## 5. データ定義 Attributes

WordPress のデータ構造を定義するための Attribute。

### データベース（Database コンポーネント）

| Attribute | パラメータ | WordPress API |
|-----------|-----------|--------------|
| `#[Table]` | `name: string` | `dbDelta()` |

### テキストドメイン（Kernel コンポーネント）

| Attribute | パラメータ | WordPress API |
|-----------|-----------|--------------|
| `#[TextDomain]` | `domain: string`, `path?: string = 'languages'` | `load_plugin_textdomain()` |

`#[TextDomain]` はプラグインクラスに付与（`IS_REPEATABLE`）。Kernel がプラグインの翻訳を読み込む。

### ロガー（Logger コンポーネント）

| Attribute | パラメータ | WordPress API |
|-----------|-----------|--------------|
| `#[LoggerChannel]` | `channel: string` | - |

`#[LoggerChannel]` はコンストラクタの引数に付与し、注入するロガーのチャンネルを指定する。

## 6. バリデーション Attributes

> バリデーション専用の Attribute はありません。REST API の引数の検証には [`#[Param]`](#rest-apirest-コンポーネント) を使います。

## 7. セキュリティ Attributes

認証・認可に使用する Attribute。

| Attribute | パラメータ | 提供元 | 説明 | WordPress API |
|-----------|-----------|--------|------|--------------|
| `#[IsGranted]` | `attribute: string`, `subject?: mixed`, `message?: string = 'Access Denied.'`, `statusCode?: int = 403` | Role | 認可チェック。クラスまたはメソッドに付与可能（`IS_REPEATABLE`）。複数指定で AND（すべて通過が必要） | `current_user_can()` |
| `#[CurrentUser]` | _(なし)_ | Security | コントローラーメソッドの引数に現在のログインユーザー（`WP_User`）を注入（Ajax、Rest、および `CurrentUserValueResolver` を使うコンポーネント） | `wp_get_current_user()` |

`#[IsGranted]` は以下のコンポーネントで使用される capability チェックアトリビュート。`AuthorizationCheckerInterface`（Security コンポーネント）が渡されていればその判定（ボーター）を使い、なければ `current_user_can()` で確認する。コンポーネントごとにチェック方式が異なる:

| コンポーネント | チェック方式 |
|--------------|------------|
| Admin / Setting | `IsGrantedChecker::extractCapability()` で文字列を取り出し `add_menu_page()` に渡す（WordPress が制御）。使うのは最初の 1 つだけ。省略すると `manage_options` |
| Ajax / Routing | ハンドラー実行前に `IsGrantedChecker::check()` でランタイムチェック |
| Rest | `permission_callback` クロージャを生成してチェック（`IsGrantedChecker::isAllGranted()`） |
| DashboardWidget | `register()` 内で `IsGrantedChecker::isAllGranted()` によりチェックし、通らなければ登録しない |

> `#[AsAuthenticator]` と `#[AsVoter]` はサービス登録 Attribute として [Section 1](#1-サービス登録-attributes) に記載しています。

## 8. ルーティング Attributes

URL ルーティングと REST API エンドポイントの定義に使用する Attribute。

### REST API（Rest コンポーネント）

| Attribute | パラメータ | WordPress API |
|-----------|-----------|--------------|
| `#[RestRoute]` | `route?: string = ''`, `methods?: HttpMethod\|string\|array = []`, `namespace?: string`, `name?: string = ''`, `requirements?: array = []` | `register_rest_route()` |
| `#[Param]` | `description?: string`, `enum?: array`, `minimum?: int`, `maximum?: int`, `minLength?: int`, `maxLength?: int`, `pattern?: string`, `format?: string`, `items?: string`, `validate?: string`, `sanitize?: string` | REST API Schema |
| `#[Permission]` | `callback?: string`, `public?: bool = false` | `permission_callback` |

`#[RestRoute]` はクラスまたはメソッドに付与可能（`IS_REPEATABLE`）。`#[Param]` はメソッド引数に付与。`#[Permission]` はクラスまたはメソッドに付与可能で、`callback` または `public: true` のどちらかが必須。`#[Permission]` も `#[IsGranted]` もないルートは誰でも呼び出せる。capability チェックには `#[IsGranted]` を使用する。

### リライトルール（Routing コンポーネント）

| Attribute | パラメータ | WordPress API |
|-----------|-----------|--------------|
| `#[Route]` | `path: string`, `name?: string = ''`, `requirements?: array = []`, `vars?: array = []`, `position?: RoutePosition = RoutePosition::Top`, `methods?: array = []` | `add_rewrite_rule()` |
| `#[RewriteTag]` | `tag: string`, `regex: string` | `add_rewrite_tag()` |

`#[Route]` はクラスまたはメソッドに付与可能。`#[RewriteTag]` はクラス・メソッドに付与可能（`IS_REPEATABLE`）。

### AJAX（Ajax コンポーネント）

Named Hook アトリビュート（`WpAjaxAction`, `WpAjaxNoprivAction`, `CheckAjaxRefererAction`）は [Named Hook 連携規約](../components/hook/named-hook-conventions.md) を参照。

| Attribute | パラメータ | WordPress API |
|-----------|-----------|--------------|
| `#[Ajax]` | `action: string`, `access?: Access = Access::Public`, `checkReferer?: string`, `priority?: int = 10` | `wp_ajax_{action}` / `wp_ajax_nopriv_{action}` |

`#[Ajax]` はメソッドに付与（`IS_REPEATABLE`）。`Access` enum は `Public`（全ユーザー）、`Authenticated`（ログイン済みのみ）、`Guest`（ゲストのみ）を提供。capability チェックには `#[IsGranted]` を使用する。

## 9. パフォーマンス Attributes

> パフォーマンス専用の Attribute はありません。

## 10. CLI Attributes

WP-CLI コマンドの定義に使用する Attribute。

> `#[AsCommand]` はサービス登録 Attribute として [Section 1](#1-サービス登録-attributes) に記載しています。コマンド引数やオプションは Attribute ではなく、`AbstractCommand::configure(InputDefinition $definition)` をオーバーライドして定義します。
