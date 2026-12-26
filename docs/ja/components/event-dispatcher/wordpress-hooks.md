# WordPress のフック

[English](../../../components/event-dispatcher/wordpress-hooks.md) | 日本語

イベント名の代わりにフック名を指定すると、WordPress のアクションとフィルターを処理できます。リスナーは、フック名と引数を持つ `WordPressEvent` を受け取ります。登録の方法は、ほかのイベントの[リスナー](listeners.md)と同じです。

## アクションを処理する

フックの引数は `$event->args`、フック名は `$event->hookName` で取得します。

```php
use WPPack\Component\EventDispatcher\EventDispatcher;
use WPPack\Component\EventDispatcher\WordPressEvent;

$dispatcher = new EventDispatcher();

$dispatcher->addListener('init', function (WordPressEvent $event): void {
    register_post_type('product', [
        'public' => true,
        'label'  => 'Products',
    ]);
});

$dispatcher->addListener('save_post', function (WordPressEvent $event): void {
    [$postId, $post, $update] = $event->args;

    if ($post->post_type === 'product' && $update) {
        delete_transient("product_cache_{$postId}");
    }
});
```

## フィルターの値を変更する

`$event->filterValue` に代入した値が、フィルターの戻り値になります。初期値は、フィルター対象の値（`$event->args[0]`）です。

```php
$dispatcher->addListener('the_content', function (WordPressEvent $event): void {
    $event->filterValue .= '<p class="disclaimer">※ 個人の感想です</p>';
});

$dispatcher->addListener('body_class', function (WordPressEvent $event): void {
    $event->filterValue[] = 'custom-theme';

    if (is_front_page()) {
        $event->filterValue[] = 'is-front';
    }
});
```

## アトリビュートで登録する

`#[AsEventListener]` の `event` にフック名を指定します。

```php
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\EventDispatcher\WordPressEvent;

final class ContentEnhancer
{
    public function __construct(
        private readonly AdManager $adManager,
    ) {}

    #[AsEventListener(event: 'the_content', priority: 20)]
    public function insertAds(WordPressEvent $event): void
    {
        if (is_single()) {
            $event->filterValue = $this->adManager->inject($event->filterValue);
        }
    }

    #[AsEventListener(event: 'wp_head')]
    public function addMetaTags(WordPressEvent $event): void
    {
        echo '<meta name="generator" content="MyPlugin 1.0">';
    }
}
```

## 引数に名前でアクセスする

頻繁に使用するフックには、`WordPressEvent` のサブクラスを定義します。`HOOK_NAME` にフック名を、`$argMap` に引数の名前と位置を指定すると、getter で引数を取得できます。

```php
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\EventDispatcher\WordPressEvent;

final class SavePostEvent extends WordPressEvent
{
    public const HOOK_NAME = 'save_post';

    protected array $argMap = [
        'postId' => 0,
        'post'   => 1,
        'update' => 2,
    ];
}

final class PostCacheInvalidator
{
    #[AsEventListener(event: SavePostEvent::class)]
    public function invalidateCache(SavePostEvent $event): void
    {
        $postId = $event->getPostId(); // int
        $post = $event->getPost();     // \WP_Post
        $update = $event->getUpdate(); // bool

        if ($update && $post->post_status === 'publish') {
            wp_cache_delete("post_{$postId}", 'my_plugin');
        }
    }
}
```

`$argMap` にない名前の getter、または渡されなかった引数の getter を呼び出すと、`BadMethodCallException` がスローされます。

`addListener()` では、イベント名にサブクラスを指定するか、フック名とともに `eventClass` を指定します。

```php
$dispatcher->addListener(SavePostEvent::class, $listener);
$dispatcher->addListener('save_post', $listener, eventClass: SavePostEvent::class);
```

`eventClass` に `WordPressEvent` またはそのサブクラス以外を指定すると、`InvalidArgumentException` がスローされます。

## Named Hook アトリビュートとの使い分け

| 方法 | 用途 |
|---|---|
| [Hook コンポーネント](../hook/README.md)の Named Hook アトリビュート（`#[InitAction]` など） | WordPress のフックを直接処理する。メソッドは、フックの引数をそのまま受け取る |
| EventDispatcher と `WordPressEvent` | フィルターの値を変更する、テストを容易にする |
| EventDispatcher と独自のイベント | WordPress のフックに依存しないアプリケーションの処理 |

```php
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\EventDispatcher\WordPressEvent;
use WPPack\Component\Hook\Attribute\Action\InitAction;

final class ProductFeature
{
    // フックを直接処理する
    #[InitAction]
    public function registerPostTypes(): void
    {
        register_post_type('product', ['public' => true]);
    }

    // フィルターの値を変更する
    #[AsEventListener(event: 'the_content', priority: 20)]
    public function enhanceContent(WordPressEvent $event): void
    {
        if (get_post_type() === 'product') {
            $event->filterValue = $this->renderProductDetails() . $event->filterValue;
        }
    }

    private function renderProductDetails(): string { /* ... */ }
}
```
