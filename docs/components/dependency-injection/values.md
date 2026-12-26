# Injecting values

English | [日本語](../../ja/components/dependency-injection/values.md)

Set the values of parameters that a type alone cannot determine, such as strings and numbers.

| Registered with | How to set the values |
|---|---|
| Directory scan (`ServiceDiscovery`, `load()`) | [Attributes](#setting-values-with-attributes) |
| `ContainerBuilder::register()`, `set()` | [`setArgument()` / `arg()`](#setting-arguments) |

## Setting values with attributes

Put `#[Autowire]` on a constructor parameter.

```php
use WPPack\Component\DependencyInjection\Attribute\Autowire;

final class S3Client
{
    public function __construct(
        #[Autowire(env: 'AWS_REGION')]
        private readonly string $region,

        #[Autowire(param: 'app.debug')]
        private readonly bool $debug,

        #[Autowire(option: 'my_plugin_settings.bucket')]
        private readonly string $bucket,

        #[Autowire(constant: 'MY_PLUGIN_VERSION')]
        private readonly string $version,

        #[Autowire(service: 'logger.s3')]
        private readonly LoggerInterface $logger,
    ) {}
}
```

| Argument | Injected value | Shorthand |
|---|---|---|
| `env` | Environment variable | `#[Env('NAME')]` |
| `option` | WordPress option | `#[Option('NAME')]` |
| `constant` | PHP constant | `#[Constant('NAME')]` |
| `param` | [Parameter](#parameters) of the container | — |
| `service` | Service with the given ID | — |

```php
use WPPack\Component\DependencyInjection\Attribute\Constant;
use WPPack\Component\DependencyInjection\Attribute\Env;
use WPPack\Component\DependencyInjection\Attribute\Option;

final readonly class PluginConfig
{
    public function __construct(
        #[Env('MY_PLUGIN_API_KEY')]
        public string $apiKey = '',

        #[Option('my_plugin_settings.email')]
        public string $email = '',

        #[Constant('MY_PLUGIN_DEBUG')]
        public bool $debug = false,
    ) {}
}
```

> [!NOTE]
> These attributes are processed by `ServiceDiscovery`. The attributes of a class that is registered only with `ContainerBuilder::register()` or `set()` are not processed.

### How values are resolved

The values of environment variables, options and constants are resolved when the directory is scanned.

| Item | Behavior |
|---|---|
| Environment variable | Looked up in `$_ENV`, then with `getenv()` |
| Option | Read with `get_option()`. With dots, as in `my_plugin_settings.email`, the keys inside the option array are followed |
| Type conversion | If the parameter type is `string`, `int`, `float`, `bool` or `array`, the value is converted to it. For `bool`, the strings `''`, `'0'`, `'false'`, `'no'` and `'off'` (case-insensitive) are `false` |
| Missing value | The default value of the parameter is used. Without one, a `RuntimeException` is thrown: when the service is created for environment variables, during the scan for options and constants |
| Value that contains `%` | Injected as is, not read as a parameter reference |

## Setting arguments

Set a value by the name or the position of the parameter.

```php
$builder->register(S3Client::class)
    ->setArgument('$region', '%env(AWS_REGION)%')
    ->setArgument('$debug', '%app.debug%');
```

In a configuration file, use `arg()`.

```php
$services->set(S3Client::class)
    ->arg('$region', '%env(AWS_REGION)%');
```

### Referring to environment variables

`%env(VAR)%` is resolved in `compile()`. If the environment variable is not set, `compile()` throws `EnvNotFoundException` of Symfony.

The environment variable processors of Symfony are also available, as in `%env(int:SMTP_PORT)%`.

## Parameters

Register values that several services use as parameters of the container.

```php
$builder->setParameter('app.debug', true);
$builder->setParameter('app.name', 'My Plugin');

$debug = $builder->getParameter('app.debug');
$exists = $builder->hasParameter('app.name');
```

Refer to them in the arguments of a service as `%parameter_name%`. They are replaced with the actual values in `compile()`.

```php
$builder->register(AppService::class)
    ->setArgument(0, '%app.name%');
```
