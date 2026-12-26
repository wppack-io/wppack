# Tags and compiler passes

English | [日本語](../../ja/components/dependency-injection/compiler-passes.md)

A compiler pass changes service definitions during `compile()`. Use it, for example, to collect the services with a tag and pass them to another service.

## Collecting tagged services

### 1. Tag the services

```php
final class EmailNotification implements NotificationChannel
{
    public function send(string $to, string $message): bool
    {
        return wp_mail($to, 'Notification', $message);
    }
}

final class SlackNotification implements NotificationChannel
{
    public function send(string $to, string $message): bool
    {
        // Send to Slack
    }
}
```

```php
// config/services.php
use WPPack\Component\DependencyInjection\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $services): void {
    $services->defaults()->autowire()->public();
    $services->load('MyPlugin\\', dirname(__DIR__) . '/src/');

    $services->set(EmailNotification::class)->tag('notification.channel');
    $services->set(SlackNotification::class)->tag('notification.channel');
};
```

When you register services with `ContainerBuilder`, use `addTag()`.

### 2. Create the compiler pass

```php
use WPPack\Component\DependencyInjection\Compiler\CompilerPassInterface;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\Reference;

final class RegisterNotificationChannelsPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $builder): void
    {
        $manager = $builder->findDefinition(NotificationManager::class);

        foreach ($builder->findTaggedServiceIds('notification.channel') as $id => $tags) {
            $manager->addMethodCall('addChannel', [new Reference($id)]);
        }
    }
}
```

### 3. Add the compiler pass

```php
$builder->addCompilerPass(new RegisterNotificationChannelsPass());
```

In plugins and themes, return it from [`getCompilerPasses()`](wordpress.md#using-it-in-plugins-and-themes).

## Changing the arguments of an existing service

```php
use WPPack\Component\DependencyInjection\Compiler\CompilerPassInterface;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\Logger\Handler\ErrorLogHandler;

final class OverrideLogLevelPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $builder): void
    {
        if ($builder->hasDefinition(ErrorLogHandler::class)) {
            $builder->findDefinition(ErrorLogHandler::class)
                ->setArgument('$level', 'debug');
        }
    }
}
```

## Compiler passes of other components

| Component | Class | What it does |
|---|---|---|
| [Mailer](../mailer/configuration.md) | `RegisterTransportFactoriesPass` | Injects the services tagged `mailer.transport_factory` into `Transport` |
| [Logger](../logger/README.md) | `RegisterLoggerPass` | Injects the logger of the channel into parameters with `#[LoggerChannel]` |
