# Site

[English](../../../components/site/README.md) | 日本語

WordPress のマルチサイトを扱うコンポーネントです。状態の確認、サイトの切り替え、サイトの検索を行います。シングルサイトでも同じコードを使用できます。

## 目的別の案内

| 目的 | ページ |
|---|---|
| 別のサイトで処理を実行する | このページの[最初の処理を別のサイトで実行する](#最初の処理を別のサイトで実行する)、[サイトを切り替える](#サイトを切り替える) |
| 現在のサイトやマルチサイトの状態を確認する | このページの[マルチサイトの状態を確認する](#マルチサイトの状態を確認する) |
| サイトを検索する、サイトメタを操作する | このページの[サイトを検索する](#サイトを検索する) |
| DI コンテナで使用する、テストでモックに置き換える | このページの[依存関係として注入する](#依存関係として注入する) |
| メソッド、シングルサイトでの動作を調べる | [リファレンス](reference.md) |

## インストール

```bash
composer require wppack/site
```

## 最初の処理を別のサイトで実行する

ブログ ID 2 のサイトの名前を取得する例です。コールバックの実行後に、元のサイトに自動的に戻ります。

```php
use WPPack\Component\Site\BlogSwitcher;

$switcher = new BlogSwitcher();

$name = $switcher->runInBlog(2, static fn() => get_option('blogname'));
```

コールバックで例外がスローされた場合も、元のサイトに戻ります。

## サイトを切り替える

| | `runInBlog()` | `runInBlogIfNeeded()` |
|---|---|---|
| 現在のサイトが対象のサイトと同じ場合 | 切り替える | 切り替えない |
| 現在のサイトが対象のサイトと異なる場合 | 切り替える | 切り替える |
| 用途 | 常にサイトを切り替えて実行する | 不要な切り替えを避ける |

`runInBlogIfNeeded()` は、非同期のメッセージ処理のように、対象のサイトが実行時に決まる場合に適しています。

```php
$name = $switcher->runInBlogIfNeeded(2, static fn() => get_option('blogname'));
```

処理をコールバックにまとめられない場合は、`switchToBlog()` と `restoreCurrentBlog()` を使用します。

```php
$switcher->switchToBlog(2);
try {
    $name = get_option('blogname');
    $url = get_option('siteurl');
} finally {
    $switcher->restoreCurrentBlog();
}
```

> [!WARNING]
> `restoreCurrentBlog()` は、必ず `finally` で呼び出してください。元のサイトに戻さないと、以降の処理が切り替え先のサイトで実行されます。コールバックにまとめられる場合は、`runInBlog()` または `runInBlogIfNeeded()` を推奨します。

## マルチサイトの状態を確認する

```php
use WPPack\Component\Site\BlogContext;

$context = new BlogContext();

$context->getCurrentBlogId();    // 現在のブログ ID
$context->getMainSiteId();       // メインサイトのブログ ID
$context->isMultisite();         // マルチサイトかどうか
$context->isMainSite();          // 現在のサイトがメインサイトかどうか
$context->isSubdomainInstall();  // サブドメイン型のマルチサイトかどうか
$context->isSwitched();          // 別のサイトに切り替えているかどうか
```

## サイトを検索する

```php
use WPPack\Component\Site\SiteRepository;

$repository = new SiteRepository();

// 一覧（list<WP_Site>）
$sites = $repository->findAll();                                  // 最大 100 件
$sites = $repository->findAll(['number' => 0]);                   // 件数の上限なし
$sites = $repository->findAll(['public' => 1, 'number' => 10]);

// 1 件（WP_Site|null）
$site = $repository->find(2);
$site = $repository->findByUrl('example.com', '/blog/');
$site = $repository->findBySlug('myblog');

// すべてのサイトのドメイン（重複なし）
$domains = $repository->getAllDomains();  // ['example.com', 'sub.example.com']

// サイトメタ
$repository->addMeta($blogId, 'custom_key', 'value');
$value = $repository->getMeta($blogId, 'custom_key', single: true);
$repository->updateMeta($blogId, 'custom_key', 'new_value');
$repository->deleteMeta($blogId, 'custom_key');
```

`findAll()` の引数は `get_sites()` と同じです。`WP_Site` だけを返すため、`'count' => true` や `'fields' => 'ids'` を指定すると空の配列になります。

## 依存関係として注入する

クラスでは、`BlogContextInterface`、`BlogSwitcherInterface`、`SiteRepositoryInterface` を型宣言に使用します。

### DI コンテナを使用しない場合

コンストラクタの引数にデフォルト値を指定します。

```php
use WPPack\Component\Site\BlogContext;
use WPPack\Component\Site\BlogContextInterface;

final readonly class SiteStamp
{
    public function __construct(
        private BlogContextInterface $blogContext = new BlogContext(),
    ) {}

    public function blogId(): int
    {
        return $this->blogContext->getCurrentBlogId();
    }
}
```

テストでは、モックを渡します。

```php
$context = $this->createMock(BlogContextInterface::class);
$context->method('getCurrentBlogId')->willReturn(3);

$stamp = new SiteStamp($context);
```

### DI コンテナを使用する場合

プラグインのように DI コンテナが常に使用できる場合は、インターフェースを必須の引数にします。このコンポーネントにサービスプロバイダーはないため、使用するインターフェースをコンテナに登録してください。

```php
use WPPack\Component\DependencyInjection\Reference;
use WPPack\Component\Site\BlogContext;
use WPPack\Component\Site\BlogContextInterface;
use WPPack\Component\Site\BlogSwitcher;
use WPPack\Component\Site\BlogSwitcherInterface;
use WPPack\Component\Site\SiteRepository;
use WPPack\Component\Site\SiteRepositoryInterface;

$builder->register(BlogContextInterface::class, BlogContext::class);
$builder->register(BlogSwitcherInterface::class, BlogSwitcher::class)
    ->addArgument(new Reference(BlogContextInterface::class));
$builder->register(SiteRepositoryInterface::class, SiteRepository::class);
```
