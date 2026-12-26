# Testing

English | [日本語](../../ja/components/dependency-injection/testing.md)

## Unit-testing a service

Replace the dependencies with mocks, without the container.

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

## Integration tests with the container

Create a real container and check that the services can be created.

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

## Testing a compiler pass

This tests the example in [Tags and compiler passes](compiler-passes.md#collecting-tagged-services).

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
