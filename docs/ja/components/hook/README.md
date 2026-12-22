# Hook Component

[English](../../../components/hook/README.md) | 日本語

**パッケージ:** `wppack/hook`
**名前空間:** `WPPack\Component\Hook\`
**Category:** Substrate (Runtime)

アトリビュートベースのWordPressフック（アクション/フィルター）管理コンポーネント。PHP 8アトリビュートを使用して、型安全で宣言的なフック登録を実現します。自動ディスカバリ、条件付き実行、一般的なWordPressフック用の名前付きフックアトリビュートを提供します。

> [!NOTE]
> 新規実装では [EventDispatcher](../event-dispatcher/README.md) コンポーネントの使用を推奨します。Hook コンポーネントは、既存コードと Named Hook アトリビュートによるフック定義のために利用できます。

## インストール

```bash
composer require wppack/hook
```

## 基本コンセプト

### Before（従来の WordPress）

```php
add_action('init', 'my_init_function', 10);
add_filter('the_content', 'my_content_filter', 20);
add_action('wp_enqueue_scripts', 'my_enqueue_function');

function my_init_function() {
    register_post_type('custom', [...]);
}

function my_content_filter($content) {
    return $content . '<p>Additional content</p>';
}

function my_enqueue_function() {
    wp_enqueue_style('theme-style', get_stylesheet_uri());
}
```

### After（WPPack）

```php
use WPPack\Component\Hook\Attribute\Action\InitAction;
use WPPack\Component\Hook\Attribute\Templating\Filter\TheContentFilter;
use WPPack\Component\Hook\Attribute\Theme\Action\WpEnqueueScriptsAction;

final class ThemeManager
{
    #[InitAction]
    public function initialize(): void
    {
        register_post_type('custom', [...]);
    }

    #[TheContentFilter(priority: 20)]
    public function enhanceContent(string $content): string
    {
        return $content . '<p>Additional content</p>';
    }

    #[WpEnqueueScriptsAction]
    public function enqueueAssets(): void
    {
        wp_enqueue_style('theme-style', get_stylesheet_uri());
    }
}
```

## アトリビュート

### 汎用アトリビュート

#### `#[Action]`

WordPressアクションフックを登録します。

```php
use WPPack\Component\Hook\Attribute\Action;

#[Action(hook: 'wp_loaded', priority: 20)]
public function onWpLoaded(): void
{
    // ...
}
```

| パラメータ | 型 | デフォルト | 説明 |
|-----------|------|---------|------|
| `hook` | `string` | （必須） | フック名 |
| `priority` | `int` | `10` | 実行優先度 |

#### `#[Filter]`

WordPressフィルターフックを登録します。戻り値が必要です。

```php
use WPPack\Component\Hook\Attribute\Filter;

#[Filter(hook: 'the_title', priority: 10)]
public function filterTitle(string $title, int $postId): string
{
    return strtoupper($title);
}
```

| パラメータ | 型 | デフォルト | 説明 |
|-----------|------|---------|------|
| `hook` | `string` | （必須） | フック名 |
| `priority` | `int` | `10` | 実行優先度 |

### 名前付きフックアトリビュート（Named Hook）

名前付きフックアトリビュートにより、フック名を文字列で指定する必要がなくなり、型安全性とIDEの自動補完を提供します。

すべての Named Hook アトリビュートは Hook コンポーネントに統合されており、コンポーネント別のサブディレクトリに配置されています。各コンポーネントの Named Hook の詳細は以下のドキュメントを参照してください:

| コンポーネント | ドキュメント |
|--------------|------------|
| Admin | [admin.md](./admin.md) |
| Ajax | [ajax.md](./ajax.md) |
| Block | [block.md](./block.md) |
| Comment | [comment.md](./comment.md) |
| DashboardWidget | [dashboard-widget.md](./dashboard-widget.md) |
| Database | [database.md](./database.md) |
| Escaper | [escaper.md](./escaper.md) |
| Feed | [feed.md](./feed.md) |
| Filesystem | [filesystem.md](./filesystem.md) |
| HttpClient | [http-client.md](./http-client.md) |
| Mailer | [mailer.md](./mailer.md) |
| Media | [media.md](./media.md) |
| NavigationMenu | [navigation-menu.md](./navigation-menu.md) |
| Nonce | [nonce.md](./nonce.md) |
| OEmbed | [oembed.md](./oembed.md) |
| Option | [option.md](./option.md) |
| Plugin | [plugin.md](./plugin.md) |
| PostType | [post-type.md](./post-type.md) |
| Query | [query.md](./query.md) |
| Rest | [rest.md](./rest.md) |
| Role | [role.md](./role.md) |
| Routing | [routing.md](./routing.md) |
| Sanitizer | [sanitizer.md](./sanitizer.md) |
| Scheduler | [scheduler.md](./scheduler.md) |
| Security | [security.md](./security.md) |
| Setting | [setting.md](./setting.md) |
| Shortcode | [shortcode.md](./shortcode.md) |
| SiteHealth | [site-health.md](./site-health.md) |
| Taxonomy | [taxonomy.md](./taxonomy.md) |
| Templating | [templating.md](./templating.md) |
| Theme | [theme.md](./theme.md) |
| Transient | [transient.md](./transient.md) |
| Translation | [translation.md](./translation.md) |
| User | [user.md](./user.md) |
| Widget | [widget.md](./widget.md) |

> 規約の詳細は [Named Hook 連携規約](./named-hook-conventions.md) を参照してください。

Named Hook アトリビュートがないフックには、汎用の `#[Action]` / `#[Filter]` を使います。

#### Hook コンポーネント所有のアクション（ライフサイクル）

```php
use WPPack\Component\Hook\Attribute\Action\InitAction;
use WPPack\Component\Hook\Attribute\Action\AdminInitAction;
use WPPack\Component\Hook\Attribute\Action\PluginsLoadedAction;
use WPPack\Component\Hook\Attribute\Action\AfterSetupThemeAction;
use WPPack\Component\Hook\Attribute\Action\WpLoadedAction;
```

すべてのアクションアトリビュートは共通パラメータ `priority?: int = 10` を持ちます。

| アトリビュート | フック名 | 追加パラメータ |
|--------------|---------|--------------|
| `#[InitAction]` | `init` | — |
| `#[AdminInitAction]` | `admin_init` | — |
| `#[PluginsLoadedAction]` | `plugins_loaded` | — |
| `#[AfterSetupThemeAction]` | `after_setup_theme` | — |
| `#[WpLoadedAction]` | `wp_loaded` | — |

```php
#[InitAction]
public function onInit(): void { /* ... */ }

#[AdminInitAction(priority: 5)]
public function onAdminInit(): void { /* ... */ }

#[PluginsLoadedAction]
public function onPluginsLoaded(): void { /* ... */ }
```

#### ドメイン固有の Named Hook の使用例

ドメイン固有のフックは Hook コンポーネント内のコンポーネント別サブディレクトリに統合されています。`Action` / `Filter` を継承しているため、`IS_INSTANCEOF` により自動検出されます。

```php
use WPPack\Component\Hook\Attribute\PostType\Action\SavePostAction;
use WPPack\Component\Hook\Attribute\Admin\Action\AdminMenuAction;
use WPPack\Component\Hook\Attribute\Theme\Action\WpEnqueueScriptsAction;
use WPPack\Component\Hook\Attribute\Query\Action\PreGetPostsAction;

#[AdminMenuAction]
public function addAdminMenus(): void
{
    add_menu_page('My Plugin', 'My Plugin', 'manage_options', 'my-plugin', [$this, 'render']);
}

#[SavePostAction]
public function onSavePost(int $postId, \WP_Post $post, bool $update): void
{
    if (wp_is_post_autosave($postId) || wp_is_post_revision($postId)) {
        return;
    }
    $this->clearCache($postId);
}

#[PreGetPostsAction]
public function modifyMainQuery(\WP_Query $query): void
{
    if ($query->is_main_query() && !is_admin()) {
        $query->set('posts_per_page', 20);
    }
}

#[WpEnqueueScriptsAction]
public function enqueueAssets(): void
{
    wp_enqueue_style('theme-style', get_stylesheet_uri());
}
```

#### フィルターアトリビュートの使用例

```php
use WPPack\Component\Hook\Attribute\Templating\Filter\TheContentFilter;
use WPPack\Component\Hook\Attribute\Theme\Filter\BodyClassFilter;
use WPPack\Component\Hook\Attribute\Query\Filter\PostsWhereFilter;
```

すべてのフィルターアトリビュートは共通パラメータ `priority?: int = 10` を持ちます。

```php
#[TheContentFilter]
public function filterContent(string $content): string
{
    if (!is_singular()) {
        return $content;
    }

    $readingTime = ceil(str_word_count(strip_tags($content)) / 200);
    return "<div class=\"reading-time\">{$readingTime} min read</div>" . $content;
}

#[BodyClassFilter]
public function addBodyClass(array $classes): array
{
    $classes[] = 'my-custom-class';
    return $classes;
}

#[PostsWhereFilter]
public function filterPostsWhere(string $where, \WP_Query $query): string
{
    global $wpdb;

    if ($query->get('featured_only')) {
        $where .= $wpdb->prepare(
            " AND {$wpdb->posts}.ID IN (
                SELECT post_id FROM {$wpdb->postmeta}
                WHERE meta_key = 'featured' AND meta_value = %s
            )",
            '1',
        );
    }
    return $where;
}
```

#### AJAX フックアトリビュート

```php
use WPPack\Component\Hook\Attribute\Ajax\Action\WpAjaxAction;
use WPPack\Component\Hook\Attribute\Ajax\Action\WpAjaxNoprivAction;
```

| アトリビュート | フック名 | パラメータ |
|--------------|---------|----------|
| `#[WpAjaxAction]` | `wp_ajax_{action}` | `action: string`, `priority?: int = 10` |
| `#[WpAjaxNoprivAction]` | `wp_ajax_nopriv_{action}` | `action: string`, `priority?: int = 10` |

```php
use WPPack\Component\Hook\Attribute\Ajax\Action\WpAjaxAction;
use WPPack\Component\Hook\Attribute\Ajax\Action\WpAjaxNoprivAction;
use WPPack\Component\HttpFoundation\Request;

class AjaxHandler
{
    #[WpAjaxAction('load_more_posts')]
    public function handleLoadMore(): void
    {
        check_ajax_referer('load_more_nonce', 'nonce');

        $request = Request::createFromGlobals();
        $page = $request->post->getInt('page', 1);
        $query = new \WP_Query([
            'post_type' => 'post',
            'posts_per_page' => 10,
            'paged' => $page,
        ]);

        $items = [];
        if ($query->have_posts()) {
            while ($query->have_posts()) {
                $query->the_post();
                $items[] = [
                    'title' => get_the_title(),
                    'excerpt' => get_the_excerpt(),
                    'permalink' => get_permalink(),
                ];
            }
        }
        wp_reset_postdata();

        wp_send_json_success([
            'items' => $items,
            'has_more' => $page < $query->max_num_pages,
        ]);
    }

    #[WpAjaxNoprivAction('submit_contact')]
    public function handleContact(): void
    {
        check_ajax_referer('contact_nonce', 'nonce');

        $request = Request::createFromGlobals();

        $name = sanitize_text_field($request->post->getString('name'));
        $email = sanitize_email($request->post->getString('email'));
        $message = sanitize_textarea_field($request->post->getString('message'));

        wp_mail(get_option('admin_email'), 'Contact Form', "{$name}\n{$email}\n\n{$message}");
        wp_send_json_success(['message' => 'Thank you!']);
    }
}
```

`wp_ajax_*` アクションはコールバックに値を渡しません。リクエストはメソッドの引数ではなく `Request::createFromGlobals()` などから取得します。この例の `Request` には `wppack/http-foundation` が必要です。

### コールバックの引数

WordPress に登録する引数の数（`accepted_args`）は、メソッドの引数の数から自動的に決まります。必要な引数だけを先頭から順に宣言できます。

コールバックは `strict_types=1` のコードから呼び出されるため、スカラー型は暗黙に変換されません。引数の型は WordPress が実際に渡す値に合わせてください。たとえば `delete_comment` はコメント ID を文字列で渡すので、`int $commentId` と宣言すると `TypeError` になります。

## 自動ディスカバリ

`HookDiscovery` は渡されたオブジェクトの public メソッドからフックアトリビュートを検出し、`HookRegistry` に追加します。`HookRegistry::register()` を呼ぶと WordPress に登録されます。

```php
use WPPack\Component\Hook\HookDiscovery;
use WPPack\Component\Hook\HookRegistry;

$registry = new HookRegistry();
$discovery = new HookDiscovery($registry);

// フックサブスクライバーを登録
$discovery->register(new ContentHooks());
$discovery->register(new AdminHooks());

// 検出されたすべてのフックをWordPressに登録
$registry->register();
```

最後の `$registry->register()` は `$discovery->apply()` と書いても同じです。

### DIコンテナ連携

```php
use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\Hook\Attribute\PostType\Action\SavePostAction;

#[AsHookSubscriber]
final class ContentHooks
{
    public function __construct(
        private readonly PostRepository $postRepository,
    ) {}

    #[SavePostAction]
    public function onSavePost(int $postId, \WP_Post $post, bool $update): void
    {
        $this->postRepository->invalidateCache($postId);
    }
}
```

`#[AsHookSubscriber]` を付与したクラスのサービスは、`RegisterHookSubscribersPass` が検出します。`HookServiceProvider` でサービスを登録し、コンパイラーパスを追加してください（`wppack/dependency-injection` が必要です）。

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\Hook\DependencyInjection\HookServiceProvider;
use WPPack\Component\Hook\DependencyInjection\RegisterHookSubscribersPass;
use WPPack\Component\Hook\HookDiscovery;

$builder = new ContainerBuilder();
(new HookServiceProvider())->register($builder);
$builder->addCompilerPass(new RegisterHookSubscribersPass());

$builder->register(PostRepository::class);
$builder->register(ContentHooks::class)->autowire();

$container = $builder->compile();

// HookDiscovery の取得時に、すべてのサブスクライバーのフックがWordPressに登録される
$container->get(HookDiscovery::class);
```

- `#[AsHookSubscriber]` の代わりに、サービスに `hook.subscriber` タグ（`RegisterHookSubscribersPass::TAG`）を付けても検出されます。
- `HookDiscovery` を取得するまでフックは登録されません。プラグインでは `boot()` で取得します。
- `HookDiscovery` を取得すると、サブスクライバーもすべてインスタンス化されます。
- 複数のプラグインが同じコンテナにコンパイラーパスを追加しても、フックの登録は1回だけです。

## 条件付き実行

`ConditionInterface` を実装したアトリビュートをメソッドに付けると、`isSatisfied()` が `true` を返すときだけコールバックを実行します。条件はフックの登録時ではなく、発火するたびに評価されます。

```php
use WPPack\Component\Hook\Attribute\Condition\ConditionInterface;
use WPPack\Component\Hook\Attribute\Templating\Filter\TheContentFilter;

#[\Attribute(\Attribute::TARGET_METHOD)]
final class IsSingularCondition implements ConditionInterface
{
    public function isSatisfied(): bool
    {
        return is_singular();
    }
}

final class ArticleHooks
{
    #[TheContentFilter]
    #[IsSingularCondition]
    public function appendNotice(string $content): string
    {
        return $content . '<p>Additional content</p>';
    }
}
```

- 複数の条件を付けた場合は、すべてを満たす必要があります。条件はそのメソッドのすべてのフックアトリビュートに適用されます。
- 条件を満たさない場合、フィルターは最初の引数をそのまま返し、アクションは何もしません。
- 条件アトリビュートの実装は同梱されていません。必要なものを作成してください。

## 単一メソッドへの複数フック適用

同じメソッドに複数のフックを適用できます。

```php
use WPPack\Component\Hook\Attribute\PostType\Action\SavePostAction;
use WPPack\Component\Hook\Attribute\PostType\Action\DeletePostAction;

class CacheManager
{
    #[SavePostAction]
    #[DeletePostAction]
    public function clearPostCache(int $postId): void
    {
        wp_cache_delete($postId, 'posts');
        delete_transient("post_data_{$postId}");
    }
}
```

## カスタムフックアトリビュート

プラグイン用の専用フックアトリビュートを作成できます。

```php
use WPPack\Component\Hook\Attribute\Action;

#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class WooCommerceAction extends Action
{
    public function __construct(
        public readonly string $action,
        int $priority = 10,
    ) {
        parent::__construct("woocommerce_{$action}", $priority);
    }
}

// 使用例
class WooCommerceIntegration
{
    #[WooCommerceAction('product_options_general_product_data')]
    public function addCustomProductFields(): void
    {
        woocommerce_wp_text_input([
            'id' => 'custom_field',
            'label' => 'Custom Field',
        ]);
    }
}
```

## フックの優先度と実行順序

```php
use WPPack\Component\Hook\Attribute\PostType\Action\SavePostAction;

class OrderedHooks
{
    #[SavePostAction(priority: 5)]
    public function validatePost(int $postId): void
    {
        // バリデーションのために早い段階で実行
    }

    #[SavePostAction(priority: 15)]
    public function processPost(int $postId): void
    {
        // バリデーション後に実行
    }

    #[SavePostAction(priority: 25)]
    public function notifyServices(int $postId): void
    {
        // 通知のために最後に実行
    }
}
```

## HookRegistry

`HookRegistry` はフック登録の状態を管理し、テストを容易にします。

```php
use WPPack\Component\Hook\HookRegistry;

$registry = new HookRegistry();

// 手動登録
$registry->addAction('init', $callable, priority: 10);
$registry->addFilter('the_content', $callable, priority: 10);

// すべてのフックをWordPressに登録
$registry->register();

// 登録済みフックの確認
$actions = $registry->getActions();
$filters = $registry->getFilters();
$hooks = $registry->all();
```

`register()` は2回目以降の呼び出しでは何もしません。`register()` の後にフックを追加すると `WPPack\Component\Hook\Exception\LogicException` がスローされます。

## 主要クラス

| クラス | 説明 |
|-------|------|
| `Attribute\Action` | アクションフック登録アトリビュート（基底クラス） |
| `Attribute\Filter` | フィルターフック登録アトリビュート（基底クラス） |
| `Attribute\AsHookSubscriber` | フックサブスクライバー自動検出マーカー |
| `Attribute\Action\InitAction` | `init` アクションアトリビュート |
| `Attribute\Action\AdminInitAction` | `admin_init` アクションアトリビュート |
| `Attribute\Action\PluginsLoadedAction` | `plugins_loaded` アクションアトリビュート |
| `Attribute\Action\AfterSetupThemeAction` | `after_setup_theme` アクションアトリビュート |
| `Attribute\Action\WpLoadedAction` | `wp_loaded` アクションアトリビュート |
| `Attribute\Ajax\Action\WpAjaxAction` | `wp_ajax_{action}` アクションアトリビュート |
| `Attribute\Ajax\Action\WpAjaxNoprivAction` | `wp_ajax_nopriv_{action}` アクションアトリビュート |
| `Attribute\{Name}\Action\*` | コンポーネント別ドメイン固有アクションアトリビュート |
| `Attribute\{Name}\Filter\*` | コンポーネント別ドメイン固有フィルターアトリビュート |
| `Attribute\Condition\ConditionInterface` | コールバックの実行条件の契約 |
| `HookRegistry` | フック登録管理 |
| `HookDiscovery` | アトリビュートベースのフック自動ディスカバリ |
| `Hook` | `Action` / `Filter` の抽象基底クラス |
| `HookType` | フックの種別を表す enum（`Action` / `Filter`） |
| `DependencyInjection\HookServiceProvider` | `HookRegistry` と `HookDiscovery` のサービス登録 |
| `DependencyInjection\RegisterHookSubscribersPass` | サブスクライバーを検出するコンパイラーパス |
| `Exception\LogicException` | `register()` 後にフックを追加したときの例外 |

## プラグイン / テーマでの配置

プラグインやテーマでフックサブスクライバーを作成する場合、以下のディレクトリ構成を推奨します。

```
src/
└── Hook/
    └── Subscriber/
        ├── AssetSubscriber.php
        ├── SecuritySubscriber.php
        └── SeoSubscriber.php
```

> 詳細は[プラグイン開発ガイド](../../guides/plugin-development.md)、[テーマ開発ガイド](../../guides/theme-development.md)を参照してください。
