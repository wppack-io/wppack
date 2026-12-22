# Handler

English | [日本語](../../ja/components/handler/README.md)

A modern PHP request handler. As the front controller for WordPress, it handles request routing, static file serving, and security checks in one place.

## Installation

```bash
composer require wppack/handler
```

## Overview

It provides a simple front controller pattern, like Symfony's `public/index.php`:

```php
// web/index.php
use WPPack\Component\Handler\Handler;

require dirname(__DIR__) . '/vendor/autoload.php';

$result = (new Handler())->run();
if ($result !== null) {
    require $result;
}
```

The `run()` method manages the whole lifecycle:

1. Set up the environment (create the Lambda directories, and so on)
2. Create the Request with `createFromGlobals()` if none is given
3. Process the request through the processor chain
4. For static files and redirects, send the response immediately and return `null`
5. For PHP files, prepare the `$_SERVER` variables
6. If Kernel is available, hand over the Request with `Kernel::create($request)`
7. Return the resolved file path — the caller `require`s it in the global scope

`run()` catches exceptions thrown during processing, sends a response, and returns `null`. A `SecurityException` becomes a 403, a `FileNotFoundException` a 404, and any other `Exception` a 500. For a 500, it logs the error to the PSR-3 logger passed as the second argument of `Handler`:

```php
$handler = new Handler($config, $logger);
```

## Processor chain

Requests are processed in this order:

| Order | Processor | Role |
|------|-----------|------|
| 1 | `SecurityProcessor` | Validates paths and blocks attacks |
| 2 | `MultisiteProcessor` | Rewrites multisite URLs |
| 3 | `TrailingSlashProcessor` | Redirects directories to a URL with a trailing slash |
| 4 | `DirectoryProcessor` | Resolves a directory to its index file |
| 5 | `StaticFileProcessor` | Serves static files (detects the MIME type) |
| 6 | `PhpFileProcessor` | Handles direct requests for PHP files |
| 7 | `WordPressProcessor` | Falls back to the WordPress index.php |

Each processor implements `ProcessorInterface` and returns one of the following:

- `Response` — send the response immediately and stop the chain
- `Request` — pass the modified request to the next processor
- `false` — stop the chain without sending a response (delegate to the server, for example to let the PHP built-in server serve a static file)
- `null` — continue to the next processor with the current request

> [!NOTE]
> `run()` executes before WordPress is loaded, so `StaticFileProcessor` determines the MIME type from the extension, and from the content with `finfo` only for an extension it does not know. Outside the PHP built-in server (where file serving is delegated to the server), serve static files directly from the web server or a CDN.

## Configuration

```php
use WPPack\Component\Handler\Configuration;

$config = new Configuration([
    'web_root'        => __DIR__,
    'wordpress_index' => '/index.php',
    'wp_directory'    => '/wp',
    'index_files'     => ['index.php', 'index.html', 'index.htm'],
    'multisite'       => true,       // Enable with the default pattern
    'lambda'          => true,       // Force Lambda mode
    'security'        => [
        'allow_directory_listing' => false,
        'check_symlinks'         => true,
        'blocked_patterns'       => ['/\.git/', '/\.env/'],
    ],
]);
```

Values are accessible with dot notation: `$config->get('security.check_symlinks')`

| Key | Default | Description |
|------|-----------|------|
| `web_root` | `getcwd()` | Web root directory |
| `wordpress_index` | `'/index.php'` | WordPress entry point (path from the web root) |
| `wp_directory` | `'/wp'` | WordPress core directory. The built-in processors do not read it |
| `index_files` | `['index.php', 'index.html', 'index.htm']` | Directory index files |
| `multisite` | `false` | Multisite URL rewriting |
| `lambda` | Auto-detected | Lambda mode |
| `security.allow_directory_listing` | `false` | List the contents of directories that have no index file |
| `security.check_symlinks` | `true` | Resolve the real path of files when validating them |
| `security.blocked_patterns` | See below | Regular expressions for paths that return a 403 |

The default `blocked_patterns` are `/\.git/`, `/\.env/`, `/\.htaccess/`, `/composer\.(json|lock)/`, `/wp-config\.php/`, and `/readme\.(txt|html|md)/i`. A value you set replaces the whole list; it is not added to the defaults. The patterns are matched against the URL-decoded path, so `/%2eenv` is blocked like `/.env`.

## Multisite

### Simple mode

```php
$config = new Configuration(['multisite' => true]);
// Default pattern:     #^/[_0-9a-zA-Z-]+(/wp-.*)#
// Default replacement: /wp$1
```

### Custom pattern

```php
$config = new Configuration([
    'multisite' => [
        'enabled' => true,
        'pattern' => '#^/sites/([^/]+)(/wp-.*)#',
        'replacement' => '/wp$2',
    ],
]);
```

## Lambda support

The Lambda environment is detected automatically (any of `AWS_LAMBDA_FUNCTION_NAME`, `LAMBDA_TASK_ROOT`, or `_HANDLER` in `$_ENV`). At the start of `run()`, it creates `/tmp/uploads`, `/tmp/cache`, and `/tmp/sessions`.

```php
// Manual control
$config = new Configuration([
    'lambda' => [
        'enabled' => true,
        'directories' => ['/tmp/uploads', '/tmp/cache'],
    ],
]);
```

## Kernel integration

When `wppack/kernel` is installed, Handler calls `Kernel::create($request)` before the WordPress file is `require`d. Kernel reuses this Request in `boot()` and does not run `createFromGlobals()` again.

## Custom processors

```php
use WPPack\Component\Handler\Configuration;
use WPPack\Component\Handler\Handler;
use WPPack\Component\Handler\Processor\ProcessorInterface;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\HttpFoundation\Response;

class MaintenanceProcessor implements ProcessorInterface
{
    public function process(Request $request, Configuration $config): Request|Response|false|null
    {
        if (file_exists($config->get('web_root') . '/.maintenance')) {
            return new Response('Down for maintenance', 503);
        }
        return null;
    }
}

$handler = new Handler($config);
$handler->addProcessor(new MaintenanceProcessor(), priority: 1);
```

`priority` is the insertion position in the chain, starting at 0. `0` is the beginning, and `1` is right after `SecurityProcessor`. With the default of `100`, the processor is added at the end, after `WordPressProcessor`.

## Security

- Prevents directory traversal (`../` and encoded patterns)
- Prevents null byte injection
- Rejects paths outside the web root (a symbolic link placed inside the web root is allowed even if its target is outside)
- Configurable block patterns (`.git`, `.env`, `wp-config.php`, and so on)

Requests that violate these rules get a 403.

## Dependencies

- `wppack/http-foundation` — Request/Response
- `wppack/mime` — MIME type detection
- `psr/log` — logging
- `wppack/kernel` (suggested) — Kernel initialization

## Related documents

- [API reference](../../../src/Component/Handler/docs/API.md)
- [Namespace execution model](../../../src/Component/Handler/docs/NAMESPACE_EXECUTION.md)
- [Testing](../../../src/Component/Handler/docs/TESTING.md)
