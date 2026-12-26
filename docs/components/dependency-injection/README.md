# DependencyInjection

English | [日本語](../../ja/components/dependency-injection/README.md)

A PSR-11 service container. When you register classes as "services", the container resolves their dependencies from the constructor types and creates the instances. A class receives the objects it needs, without global variables or `new` in its code.

```mermaid
flowchart LR
    register["Register services"] --> builder["ContainerBuilder"]
    builder -->|"compile()"| container["Container<br/>(read-only)"]
    container -->|"get()"| service["Service"]
```

## Where to start

| Goal | Page |
|---|---|
| Learn the basics | [Create the first container](#create-the-first-container) on this page |
| Register services with a configuration file or a directory scan | [Registering services](services.md) |
| Inject environment variables, options, constants and parameters | [Injecting values](values.md) |
| Use it in a plugin or a theme, inject `$wpdb` and others | [Using it in WordPress](wordpress.md) |
| Use factories, decoration and lazy services | [Creating services](service-creation.md) |
| Process related services together, change definitions | [Tags and compiler passes](compiler-passes.md) |
| Save the compiled container to a file | [Compiling for production](production.md) |
| Write tests | [Testing](testing.md) |
| Find out why a service is not found | [Troubleshooting](troubleshooting.md) |
| Look up methods and classes | [Reference](reference.md) |

## Installation

```bash
composer require wppack/dependency-injection
```

## Create the first container

### 1. Define the classes

Declare the objects a class needs as constructor parameters.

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

### 2. Register the services and compile

```php
use MyPlugin\PostRepository;
use MyPlugin\PostService;
use WPPack\Component\DependencyInjection\ContainerBuilder;

$builder = new ContainerBuilder();

$builder->register(PostRepository::class);
$builder->register(PostService::class)->autowire();

$container = $builder->compile();
```

### 3. Get a service

```php
$container->get(PostService::class)->create(['post_title' => 'Hello']);
```

After `compile()`, you cannot register or change services.

## Autowiring

With `autowire()`, the service whose ID is the type of a constructor parameter is injected automatically. If the type is an interface, [bind it to the service that implements it](services.md#binding-an-interface-to-an-implementation).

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

For string and number parameters, [inject values](values.md).
