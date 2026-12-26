# Handler

English | [日本語](../../ja/components/handler/README.md)

A front controller for WordPress. A single PHP file receives all requests; it validates paths, serves static files and loads WordPress.

```mermaid
flowchart LR
    request["Request"] --> handler["Handler"]
    handler -->|"static file, redirect, error"| response["Sends the response"]
    handler -->|"PHP file, WordPress URL"| path["Returns the file path"] --> wp["The caller requires it"]
```

## Where to start

| Goal | Page |
|---|---|
| Create a front controller | [Creating a front controller](#creating-a-front-controller) on this page |
| Set the web root and the paths to block | [Configuration](#configuration) on this page |
| Use a multisite with subdirectories | [Multisite](#multisite) on this page |
| Run on AWS Lambda | [AWS Lambda](#aws-lambda) on this page |
| Add your own processing, look up the processing order | [Reference](reference.md) |

## Installation

```bash
composer require wppack/handler
```

## Creating a front controller

This example is for WordPress in `web/wp/`. Configure the web server to pass requests to `web/handler.php`.

```php
// web/handler.php
use WPPack\Component\Handler\Configuration;
use WPPack\Component\Handler\Handler;

require dirname(__DIR__) . '/vendor/autoload.php';

$config = new Configuration([
    'web_root' => __DIR__,
    'wordpress_index' => '/wp/index.php',
]);

$result = (new Handler($config))->run();
if ($result !== null) {
    require $result;
}
```

`run()` returns the path of the PHP file to run. Call `require` outside of any function, so that WordPress is loaded in the global scope. If the response has already been sent, or if the server is to serve the file, `run()` returns `null`.

> [!NOTE]
> With the PHP built-in server, serving static files is delegated to the server. In other environments, serve static files directly from the web server or a CDN.

## Logging errors

If an exception is thrown during processing, `run()` sends an error response and returns `null`.

| Exception | Status code |
|---|---|
| `SecurityException` | 403 |
| `FileNotFoundException` | 404 |
| Any other `Exception` | 500 |

For a 500, the error is logged to the PSR-3 logger passed as the second argument of `Handler`.

```php
$handler = new Handler($config, $logger);
```

## Configuration

Pass an array to `Configuration`.

```php
use WPPack\Component\Handler\Configuration;

$config = new Configuration([
    'web_root' => __DIR__,
    'wordpress_index' => '/wp/index.php',
    'index_files' => ['index.php', 'index.html'],
    'security' => [
        'check_symlinks' => true,
        'blocked_patterns' => ['/\.git/', '/\.env/'],
    ],
]);

$config->get('security.check_symlinks'); // Read a value with dot notation
```

| Key | Default | Description |
|---|---|---|
| `web_root` | `getcwd()` | Web root directory |
| `wordpress_index` | `'/index.php'` | WordPress entry point (path from the web root) |
| `wp_directory` | `'/wp'` | WordPress core directory. The built-in processors do not read it |
| `index_files` | `['index.php', 'index.html', 'index.htm']` | Directory index files |
| `multisite` | `false` | URL rewriting for [multisite](#multisite) |
| `lambda` | Detected automatically | [Lambda](#aws-lambda) mode |
| `security.allow_directory_listing` | `false` | List the contents of directories that have no index file |
| `security.check_symlinks` | `true` | Resolve the real path of files when validating them |
| `security.blocked_patterns` | See below | Regular expressions for paths that return a 403 |

These are the default `blocked_patterns`. A value you set replaces the whole list; it is not added to the defaults.

- `/\.git/`, `/\.env/`, `/\.htaccess/`
- `/composer\.(json|lock)/`, `/wp-config\.php/`
- `/readme\.(txt|html|md)/i`

The patterns are matched against the URL-decoded path. `/%2eenv` is blocked like `/.env`.

## Multisite

If `multisite` is `true`, URLs that contain the path of a site are rewritten to the WordPress directory. For example, `/site1/wp-admin/` becomes `/wp/wp-admin/`.

```php
$config = new Configuration(['multisite' => true]);
// Pattern:     #^/[_0-9a-zA-Z-]+(/wp-.*)#
// Replacement: /wp$1
```

If your URLs have a different form, set the pattern and the replacement.

```php
$config = new Configuration([
    'multisite' => [
        'enabled' => true,
        'pattern' => '#^/sites/([^/]+)(/wp-.*)#',
        'replacement' => '/wp$2',
    ],
]);
```

## AWS Lambda

The environment is taken to be Lambda if `$_ENV` contains `AWS_LAMBDA_FUNCTION_NAME`, `LAMBDA_TASK_ROOT` or `_HANDLER`. On Lambda, `run()` starts by creating `/tmp/uploads`, `/tmp/cache` and `/tmp/sessions`.

The detection and the directories can be changed in the configuration. `'lambda' => true` always turns the mode on, and `'lambda' => false` always turns it off.

```php
$config = new Configuration([
    'lambda' => [
        'enabled' => true,
        'directories' => ['/tmp/uploads', '/tmp/cache'],
    ],
]);
```

## Integration with Kernel

If [Kernel](../kernel/README.md) is installed, `run()` calls `Kernel::create($request)` before it returns the file path. Kernel uses this `Request` when it boots and does not run `createFromGlobals()` again.
