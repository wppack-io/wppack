# Hook

[English](../../../components/hook/README.md) | 日本語

WordPress のフック（アクションとフィルター）を、PHP アトリビュートで登録するコンポーネントです。`add_action()` や `add_filter()` を呼び出す代わりに、処理を実行するメソッドにアトリビュートを付けます。よく使用するフックには専用のアトリビュート（Named Hook アトリビュート）があるため、フック名を文字列で指定する必要はありません。

> [!NOTE]
> 新規の実装では、[EventDispatcher](../event-dispatcher/README.md) コンポーネントの使用を推奨します。Hook コンポーネントは、既存のコードと、Named Hook アトリビュートによるフックの定義に使用できます。

## 目的別の案内

| 目的 | ページ |
|---|---|
| 基本的な使い方を知る | このページの[最初のフックを登録する](#最初のフックを登録する) |
| フックに対応するアトリビュートを探す | このページの[分野別のアトリビュート](#分野別のアトリビュート) |
| DI コンテナのサービスでフックを登録する | このページの[DI コンテナで登録する](#di-コンテナで登録する) |
| 条件を満たす場合だけ処理を実行する | このページの[条件付きの実行](#条件付きの実行) |
| 独自のアトリビュートを作成する、命名規則を確認する | [Named Hook の規約](named-hook-conventions.md) |
| 管理画面、メニュー、プロフィールなどの実装例を参照する | [実装例](examples.md) |
| 登録の流れとクラスを調べる | [リファレンス](reference.md) |

## インストール

```bash
composer require wppack/hook
```

## 最初のフックを登録する

投稿の本文の後にテキストを追加し、テーマのスタイルシートを読み込む例です。

### 1. サブスクライバーを作成する

フックに登録するメソッドを持つクラスを、サブスクライバーと呼びます。public メソッドにアトリビュートを付けます。

```php
use WPPack\Component\Hook\Attribute\Templating\Filter\TheContentFilter;
use WPPack\Component\Hook\Attribute\Theme\Action\WpEnqueueScriptsAction;

final class ThemeSubscriber
{
    #[TheContentFilter(priority: 20)]
    public function appendText(string $content): string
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

### 2. WordPress に登録する

```php
use WPPack\Component\Hook\HookDiscovery;
use WPPack\Component\Hook\HookRegistry;

$registry = new HookRegistry();
$discovery = new HookDiscovery($registry);

$discovery->register(new ThemeSubscriber());

// 検出したすべてのフックを WordPress に登録する
$registry->register();
```

`$registry->register()` の代わりに `$discovery->apply()` を呼び出しても、結果は同じです。

## Named Hook アトリビュート

すべての Named Hook アトリビュートは、省略可能な `priority` 引数（`int`、デフォルトは `10`）を受け取ります。各ページの表では `priority` を省略し、そのほかの引数だけを記載しています。

### ライフサイクル

名前空間は `WPPack\Component\Hook\Attribute\Action` です。

| アトリビュート | WordPress フック |
|---|---|
| `#[PluginsLoadedAction]` | `plugins_loaded` |
| `#[AfterSetupThemeAction]` | `after_setup_theme` |
| `#[InitAction]` | `init` |
| `#[WpLoadedAction]` | `wp_loaded` |
| `#[AdminInitAction]` | `admin_init` |

### 分野別のアトリビュート

| 分野 | 対象のフック |
|---|---|
| [Admin](admin.md) | WordPress の管理画面（メニュー、通知、アセット、一覧のカラム、管理バー） |
| [Ajax](ajax.md) | `admin-ajax.php` のリクエスト |
| [Block](block.md) | ブロックエディター（アセット、カテゴリ、登録、レンダリング） |
| [Comment](comment.md) | コメント（承認、投稿、編集、削除） |
| [DashboardWidget](dashboard-widget.md) | ダッシュボード |
| [Database](database.md) | データベース（クエリ、スキーマの更新） |
| [Escaper](escaper.md) | エスケープ関数の出力 |
| [Feed](feed.md) | フィード（RSS 2.0、RSS 0.92、Atom） |
| [Filesystem](filesystem.md) | ファイルシステムとアップロード先 |
| [HttpClient](http-client.md) | WordPress の HTTP API（リクエスト、レスポンス、SSL の検証） |
| [Mailer](mailer.md) | メール送信（`wp_mail()`） |
| [Media](media.md) | メディア（アップロード、画像の処理、メディアライブラリ、表示） |
| [NavigationMenu](navigation-menu.md) | ナビゲーションメニュー（表示、メニュー項目、メニューの管理） |
| [Nonce](nonce.md) | nonce |
| [OEmbed](oembed.md) | oEmbed（プロバイダー、リクエスト、埋め込みの HTML） |
| [Option](option.md) | オプション（読み取り、保存、サイトオプション） |
| [Plugin](plugin.md) | プラグイン（有効化、読み込み、更新、プラグイン一覧） |
| [PostType](post-type.md) | 投稿（保存、削除、ステータスの変更） |
| [Privacy](privacy.md) | 個人データのエクスポート |
| [Query](query.md) | 投稿のクエリ（`WP_Query`） |
| [Rest](rest.md) | REST API |
| [Role](role.md) | 権限とロール |
| [Routing](routing.md) | リライトルール、リクエストの解析、テンプレートの選択 |
| [Sanitizer](sanitizer.md) | サニタイズ（メタデータ、入力値、ターム名、ログイン名） |
| [Scheduler](scheduler.md) | WP-Cron（イベントの実行、スケジュールの登録と解除） |
| [Security](security.md) | 認証、パスワード、権限 |
| [Setting](setting.md) | 「設定」メニューのページ |
| [Shortcode](shortcode.md) | ショートコード |
| [SiteHealth](site-health.md) | サイトヘルス |
| [Taxonomy](taxonomy.md) | タクソノミーとターム |
| [Templating](templating.md) | 投稿の本文とタイトル |
| [Theme](theme.md) | テーマ（アセット、出力、カスタマイザー、CSS クラス） |
| [Transient](transient.md) | トランジェント（読み取り、保存、サイトトランジェント） |
| [Translation](translation.md) | 翻訳とロケール |
| [User](user.md) | ユーザー（登録、プロフィール、削除、マルチサイト） |
| [Widget](widget.md) | ウィジェットとサイドバー |

### 専用のアトリビュートがないフック

汎用の `#[Action]` と `#[Filter]` にフック名を指定します。

```php
use WPPack\Component\Hook\Attribute\Action;
use WPPack\Component\Hook\Attribute\Filter;

final class GenericSubscriber
{
    #[Action('comment_form_after', priority: 20)]
    public function afterCommentForm(): void
    {
        echo '<p>Comments are reviewed before they are published.</p>';
    }

    #[Filter('comment_text')]
    public function filterCommentText(string $text): string
    {
        return trim($text);
    }
}
```

| 引数 | 型 | デフォルト | 説明 |
|---|---|---|---|
| `hook` | `string` | （必須） | フック名 |
| `priority` | `int` | `10` | 実行の優先度 |

## コールバックの引数

WordPress に登録する引数の数（`accepted_args`）は、メソッドの引数の数から自動的に決まります。必要な引数だけを、先頭から順に宣言できます。

コールバックは `strict_types=1` のコードから呼び出されるため、スカラー型は暗黙に変換されません。引数の型は、WordPress が実際に渡す値に合わせてください。たとえば、`delete_comment` はコメント ID を文字列で渡します。`int $commentId` と宣言すると、`TypeError` がスローされます。

## 優先度と複数のフック

`priority` の値が小さいメソッドから順に実行されます。1 つのメソッドに複数のアトリビュートを付けることもできます。

```php
use WPPack\Component\Hook\Attribute\PostType\Action\DeletePostAction;
use WPPack\Component\Hook\Attribute\PostType\Action\SavePostAction;

final class PostCacheSubscriber
{
    #[SavePostAction(priority: 5)]
    public function recordEditor(int $postId): void
    {
        update_post_meta($postId, '_last_editor', get_current_user_id());
    }

    // 保存時は recordEditor() の後に実行される
    #[SavePostAction(priority: 15)]
    #[DeletePostAction]
    public function clearCache(int $postId): void
    {
        delete_transient("post_data_{$postId}");
    }
}
```

## DI コンテナで登録する

クラスに `#[AsHookSubscriber]` を付けると、`RegisterHookSubscribersPass` がそのサービスをサブスクライバーとして検出します。`wppack/dependency-injection` が必要です。

```php
use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\Hook\Attribute\PostType\Action\SavePostAction;

#[AsHookSubscriber]
final class ContentSubscriber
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

`HookServiceProvider` でサービスを登録し、コンパイラーパスを追加します。

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\Hook\DependencyInjection\HookServiceProvider;
use WPPack\Component\Hook\DependencyInjection\RegisterHookSubscribersPass;
use WPPack\Component\Hook\HookDiscovery;

$builder = new ContainerBuilder();
(new HookServiceProvider())->register($builder);
$builder->addCompilerPass(new RegisterHookSubscribersPass());

$builder->register(PostRepository::class);
$builder->register(ContentSubscriber::class)->autowire();

$container = $builder->compile();

// HookDiscovery の取得時に、すべてのサブスクライバーのフックが WordPress に登録される
$container->get(HookDiscovery::class);
```

- `#[AsHookSubscriber]` の代わりに、サービスに `hook.subscriber` タグ（`RegisterHookSubscribersPass::TAG`）を付けることもできます。
- `HookDiscovery` を取得するまで、フックは登録されません。プラグインでは `boot()` で取得します。
- `HookDiscovery` を取得すると、すべてのサブスクライバーがインスタンス化されます。
- 複数のプラグインが同じコンテナにコンパイラーパスを追加しても、フックは重複して登録されません。

## 条件付きの実行

`ConditionInterface` を実装したアトリビュートをメソッドに付けると、`isSatisfied()` が `true` を返す場合だけメソッドを実行します。条件は、フックの登録時ではなく、発火するたびに評価されます。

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

final class ArticleSubscriber
{
    #[TheContentFilter]
    #[IsSingularCondition]
    public function appendNotice(string $content): string
    {
        return $content . '<p>Additional content</p>';
    }
}
```

- 複数の条件を付けた場合は、すべてを満たす必要があります。条件は、そのメソッドのすべてのフックに適用されます。
- 条件を満たさない場合、フィルターは最初の引数をそのまま返し、アクションは何も実行しません。
- 条件のアトリビュートは同梱されていません。必要なものを作成してください。

## サブスクライバーの配置

プラグインやテーマでは、`src/Hook/Subscriber/` への配置を推奨します。

```
src/
└── Hook/
    └── Subscriber/
        ├── AssetSubscriber.php
        ├── SecuritySubscriber.php
        └── SeoSubscriber.php
```

分野ごとに分ける場合は、`src/Admin/Subscriber/` や `src/Media/Subscriber/` のように、分野名のディレクトリに配置します。詳細は、[プラグイン開発ガイド](../../guides/plugin-development.md)と[テーマ開発ガイド](../../guides/theme-development.md)を参照してください。
