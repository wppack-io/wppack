# DependencyInjection

[English](../../../components/dependency-injection/README.md) | 日本語

PSR-11 に準拠したサービスコンテナです。クラスを「サービス」として登録すると、コンテナがコンストラクターの型から依存関係を解決し、インスタンスを生成します。クラスの中でグローバル変数や `new` を使用せずに、必要なオブジェクトを受け取れます。

```mermaid
flowchart LR
    register["サービスを登録"] --> builder["ContainerBuilder"]
    builder -->|"compile()"| container["Container<br/>（読み取り専用）"]
    container -->|"get()"| service["サービス"]
```

## 目的別の案内

| 目的 | ページ |
|---|---|
| 基本的な使い方を知る | このページの[最初のコンテナを作成する](#最初のコンテナを作成する) |
| 設定ファイルやディレクトリのスキャンでサービスを登録する | [サービスの登録](services.md) |
| 環境変数、オプション、定数、パラメータを注入する | [値の注入](values.md) |
| プラグインやテーマで使用する、`$wpdb` などを注入する | [WordPress での使用](wordpress.md) |
| ファクトリ、デコレーション、遅延サービスを使用する | [サービスの生成](service-creation.md) |
| 関連するサービスをまとめて処理する、定義を変更する | [タグとコンパイラーパス](compiler-passes.md) |
| コンパイル済みのコンテナをファイルに保存する | [本番環境用のコンパイル](production.md) |
| テストを作成する | [テスト](testing.md) |
| サービスが見つからない原因を調べる | [トラブルシューティング](troubleshooting.md) |
| メソッドとクラスを調べる | [リファレンス](reference.md) |

## インストール

```bash
composer require wppack/dependency-injection
```

## 最初のコンテナを作成する

### 1. クラスを定義する

必要なオブジェクトを、コンストラクターの引数として宣言します。

```php
namespace MyPlugin;

class PostRepository
{
    public function save(array $post): bool
    {
        return wp_insert_post($post) > 0;
    }
}

final class PostService
{
    public function __construct(
        private readonly PostRepository $postRepository,
    ) {}

    public function create(array $post): bool
    {
        return $this->postRepository->save($post);
    }
}
```

### 2. サービスを登録してコンパイルする

```php
use MyPlugin\PostRepository;
use MyPlugin\PostService;
use WPPack\Component\DependencyInjection\ContainerBuilder;

$builder = new ContainerBuilder();

$builder->register(PostRepository::class);
$builder->register(PostService::class)->autowire();

$container = $builder->compile();
```

### 3. サービスを取得する

```php
$container->get(PostService::class)->create(['post_title' => 'Hello']);
```

`compile()` を実行した後は、サービスを登録、変更できません。

## オートワイヤリング

`autowire()` を指定したサービスでは、コンストラクターの型と同じ ID のサービスが自動的に注入されます。インターフェースを型に指定する場合は、[実装のサービスを対応付け](services.md#インターフェースに実装を対応付ける)ます。

```php
final class PostService
{
    public function __construct(
        private readonly PostRepository $postRepository,
        private readonly CacheInterface $cache,
        private readonly LoggerInterface $logger,
    ) {}
}
```

文字列や数値の引数には、[値を注入](values.md)します。
