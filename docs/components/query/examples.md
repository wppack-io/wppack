# Examples

English | [日本語](../../ja/components/query/examples.md)

Examples of classes that use an injected `QueryFactory`.

## Blog posts

```php
use WPPack\Component\Query\Enum\Order;
use WPPack\Component\Query\QueryFactory;
use WPPack\Component\Query\Result\PostQueryResult;

final class BlogService
{
    public function __construct(
        private readonly QueryFactory $query,
    ) {}

    // Recent posts
    public function getRecentPosts(int $limit = 10): PostQueryResult
    {
        return $this->query->posts('post')
            ->where('p.status = :status')
            ->setParameter('status', 'publish')
            ->orderBy('date', Order::Desc)
            ->setMaxResults($limit)
            ->get();
    }

    // Featured posts in a category
    public function getFeaturedPosts(string $category, int $limit = 5): PostQueryResult
    {
        return $this->query->posts('post')
            ->where('p.status = :status')
            ->andWhere('m.featured = :featured')
            ->andWhere('t.category:slug IN :categories')
            ->setParameter('status', 'publish')
            ->setParameter('featured', true)
            ->setParameter('categories', [$category])
            ->orderBy('date', Order::Desc)
            ->setMaxResults($limit)
            ->get();
    }

    // Posts of an author
    public function getAuthorPosts(int $authorId, int $limit = 20): PostQueryResult
    {
        return $this->query->posts('post')
            ->where('p.status = :status')
            ->andWhere('p.author = :author')
            ->setParameter('status', 'publish')
            ->setParameter('author', $authorId)
            ->orderBy('date', Order::Desc)
            ->setMaxResults($limit)
            ->get();
    }

    // Search by keyword
    public function searchPosts(string $searchTerm, int $limit = 15): PostQueryResult
    {
        return $this->query->posts('post')
            ->where('p.status = :status')
            ->setParameter('status', 'publish')
            ->search($searchTerm)
            ->setMaxResults($limit)
            ->get();
    }
}
```

## Products with optional filters

```php
use WPPack\Component\Query\Condition\ConditionGroup;
use WPPack\Component\Query\QueryFactory;
use WPPack\Component\Query\Result\PostQueryResult;

final class ProductService
{
    public function __construct(
        private readonly QueryFactory $query,
    ) {}

    // Adds only the filters that are given
    public function getProducts(array $filters = []): PostQueryResult
    {
        $builder = $this->query->posts('product')
            ->where('p.status = :status')
            ->andWhere('m.status = :meta_status')
            ->setParameter('status', 'publish')
            ->setParameter('meta_status', 'active');

        if (isset($filters['min_price'])) {
            $builder->andWhere('m.price:numeric >= :min_price')
                ->setParameter('min_price', $filters['min_price']);
        }

        if (isset($filters['max_price'])) {
            $builder->andWhere('m.price:numeric <= :max_price')
                ->setParameter('max_price', $filters['max_price']);
        }

        if (!empty($filters['categories'])) {
            $builder->andWhere('t.product_category:slug IN :categories')
                ->setParameter('categories', $filters['categories']);
        }

        if ($filters['in_stock_only'] ?? false) {
            $builder->andWhere('m.stock_quantity:numeric > :min_stock')
                ->setParameter('min_stock', 0);
        }

        return $builder
            ->orderBy($filters['sort_by'] ?? 'date', $filters['order'] ?? 'DESC')
            ->setMaxResults($filters['limit'] ?? 24)
            ->get();
    }

    // Products that are featured or on sale
    public function getHighlightedProducts(): PostQueryResult
    {
        return $this->query->posts('product')
            ->where('p.status = :status')
            ->andWhere('m.status = :meta_status')
            ->andWhere(function (ConditionGroup $group): void {
                $group->orWhere('m.featured = :featured')
                      ->orWhere('m.on_sale = :on_sale');
            })
            ->setParameter('status', 'publish')
            ->setParameter('meta_status', 'active')
            ->setParameter('featured', true)
            ->setParameter('on_sale', true)
            ->setMaxResults(24)
            ->get();
    }
}
```

## Authors with published posts

```php
use WPPack\Component\Query\QueryFactory;
use WPPack\Component\Query\Result\UserQueryResult;

final class UserService
{
    public function __construct(
        private readonly QueryFactory $query,
    ) {}

    public function getActiveAuthors(int $limit = 10): UserQueryResult
    {
        return $this->query->users()
            ->where('u.role IN :roles')
            ->setParameter('roles', ['author', 'editor', 'administrator'])
            ->hasPublishedPosts()
            ->orderBy('display_name')
            ->setMaxResults($limit)
            ->get();
    }
}
```

## Categories with the most posts

```php
use WPPack\Component\Query\Enum\Order;
use WPPack\Component\Query\QueryFactory;
use WPPack\Component\Query\Result\TermQueryResult;

final class CategoryService
{
    public function __construct(
        private readonly QueryFactory $query,
    ) {}

    public function getPopularCategories(int $limit = 10): TermQueryResult
    {
        return $this->query->terms('category')
            ->hideEmpty()
            ->orderBy('count', Order::Desc)
            ->setMaxResults($limit)
            ->get();
    }
}
```
