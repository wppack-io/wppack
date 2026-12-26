# タグとコンパイラーパス

[English](../../../components/dependency-injection/compiler-passes.md) | 日本語

コンパイラーパスは、`compile()` の実行中にサービスの定義を変更する処理です。タグを付けたサービスを収集して、別のサービスに渡す場合などに使用します。

## タグを付けたサービスを収集する

### 1. サービスにタグを付ける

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
        // Slack に送信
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

`ContainerBuilder` で登録する場合は、`addTag()` を使用します。

### 2. コンパイラーパスを作成する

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

### 3. コンパイラーパスを追加する

```php
$builder->addCompilerPass(new RegisterNotificationChannelsPass());
```

プラグインとテーマでは、[`getCompilerPasses()`](wordpress.md#プラグインとテーマで使用する) で返します。

## 既存のサービスの引数を変更する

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

## ほかのコンポーネントのコンパイラーパス

| コンポーネント | クラス | 処理 |
|---|---|---|
| [Mailer](../mailer/configuration.md) | `RegisterTransportFactoriesPass` | `mailer.transport_factory` タグの付いたサービスを `Transport` に注入する |
| [Logger](../logger/README.md) | `RegisterLoggerPass` | `#[LoggerChannel]` を付けた引数に、チャンネル別のロガーを注入する |
