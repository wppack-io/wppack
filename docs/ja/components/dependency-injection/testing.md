# テスト

[English](../../../components/dependency-injection/testing.md) | 日本語

## サービスの単体テスト

コンテナを使用せず、依存関係をモックに置き換えます。

```php
use MyPlugin\PostRepository;
use MyPlugin\PostService;
use PHPUnit\Framework\TestCase;

final class PostServiceTest extends TestCase
{
    public function testCreatesPost(): void
    {
        $repository = $this->createMock(PostRepository::class);
        $repository->expects(self::once())
            ->method('save')
            ->willReturn(true);

        $service = new PostService($repository);

        self::assertTrue($service->create(['post_title' => 'Test']));
    }
}
```

## コンテナを使用した統合テスト

実際のコンテナを作成し、サービスが生成されることを確認します。

```php
use MyPlugin\PostRepository;
use MyPlugin\PostService;
use PHPUnit\Framework\TestCase;
use WPPack\Component\DependencyInjection\ContainerBuilder;

final class AppIntegrationTest extends TestCase
{
    public function testServiceWiring(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(PostRepository::class);
        $builder->register(PostService::class)->autowire();

        $container = $builder->compile();

        self::assertInstanceOf(PostService::class, $container->get(PostService::class));
    }
}
```

## コンパイラーパスのテスト

[タグとコンパイラーパス](compiler-passes.md#タグを付けたサービスを収集する)の例をテストします。

```php
use PHPUnit\Framework\TestCase;
use WPPack\Component\DependencyInjection\ContainerBuilder;

final class RegisterNotificationChannelsPassTest extends TestCase
{
    public function testCollectsTaggedChannels(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(EmailNotification::class)->addTag('notification.channel');
        $builder->register(SlackNotification::class)->addTag('notification.channel');
        $builder->register(NotificationManager::class);

        $builder->addCompilerPass(new RegisterNotificationChannelsPass());
        $container = $builder->compile();

        self::assertCount(2, $container->get(NotificationManager::class)->getChannels());
    }
}
```
