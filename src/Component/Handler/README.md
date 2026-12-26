# WPPack Handler

Modern PHP request handler for WordPress with intelligent routing and multi-platform support: static file serving, security checks, and AWS Lambda.

## Installation

```bash
composer require wppack/handler
```

## Quick Start

```php
// web/index.php
use WPPack\Component\Handler\Configuration;
use WPPack\Component\Handler\Handler;

require dirname(__DIR__) . '/vendor/autoload.php';

// The front controller itself is /index.php: name the one of WordPress
$config = new Configuration([
    'web_root' => __DIR__,
    'wordpress_index' => '/wp/index.php',
]);

$result = (new Handler($config))->run();
if ($result !== null) {
    require $result;
}
```

For the PHP built-in server (`php -S`), the router script returns `false` to delegate static files to the server. `run()` returns `null` both then and after it has sent a response of its own (a redirect or an error), so check the status code:

```php
// web/handler.php
use WPPack\Component\Handler\Handler;
use WPPack\Component\Handler\Configuration;

require dirname(__DIR__) . '/vendor/autoload.php';

$config = new Configuration([
    'web_root' => __DIR__,
    'wordpress_index' => '/wp/index.php',
]);

$result = (new Handler($config))->run();
if ($result !== null) {
    require $result;

    return true;
}

return http_response_code() !== 200;
```

## Features

- **Front Controller Pattern** — Single entry point manages the full request lifecycle
- **Intelligent Routing** — Automatic handling of WordPress requests, static files, PHP files, and directories
- **Security First** — Built-in protection against directory traversal, null bytes, and sensitive file access
- **Multisite Support** — URL rewriting for WordPress Multisite subdirectory installations
- **CLI Server Optimized** — Delegates static files to PHP built-in server for direct serving
- **AWS Lambda Ready** — Automatic environment detection and `/tmp` directory setup
- **Kernel Integration** — Optionally initializes WPPack Kernel with the pre-built Request
- **Extensible** — Custom processors can be inserted at any point in the chain
- **PSR-3 Logging** — Error logging via `LoggerInterface`

## Configuration

```php
use WPPack\Component\Handler\Configuration;
use WPPack\Component\Handler\Handler;

$config = new Configuration([
    'web_root'        => __DIR__,
    'multisite'       => true,       // Enable multisite with defaults
    'lambda'          => true,       // Force Lambda mode
    'wordpress_index' => '/index.php',
    'wp_directory'    => '/wp',
]);

$result = (new Handler($config))->run();
if ($result !== null) {
    require $result;
}
```

### Options

| Option | Type | Default | Description |
|--------|------|---------|-------------|
| `web_root` | `string` | `getcwd()` | Web root directory |
| `wordpress_index` | `string` | `'/index.php'` | WordPress entry point |
| `wp_directory` | `string` | `'/wp'` | WordPress core directory (not read by the built-in processors) |
| `index_files` | `string[]` | `['index.php', 'index.html', 'index.htm']` | Directory index files |
| `multisite` | `bool\|array` | `false` | Multisite configuration |
| `lambda` | `bool\|array` | auto-detect | Lambda environment |
| `security.allow_directory_listing` | `bool` | `false` | Allow directory listing |
| `security.check_symlinks` | `bool` | `true` | Resolve the real path of files when validating them. Symlinks inside the web root are followed |
| `security.blocked_patterns` | `string[]` | *(see below)* | Blocked URL regex patterns (replaces the defaults) |

### Default Blocked Patterns

- `/\.git/`, `/\.env/`, `/\.htaccess/`
- `/composer\.(json|lock)/`, `/wp-config\.php/`
- `/readme\.(txt|html|md)/i`

## Processor Chain

Requests are processed through this chain in order:

1. **SecurityProcessor** — Validates paths and blocks attacks
2. **MultisiteProcessor** — Rewrites multisite URLs
3. **TrailingSlashProcessor** — Redirects directories to include trailing slash
4. **DirectoryProcessor** — Resolves directory requests to index files
5. **StaticFileProcessor** — Serves static files, or delegates them to the PHP built-in server
6. **PhpFileProcessor** — Handles direct PHP file requests
7. **WordPressProcessor** — Falls back to WordPress `index.php`

### Custom Processors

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
            return new Response('Site under maintenance', 503);
        }

        return null;
    }
}

$handler = new Handler($config);
$handler->addProcessor(new MaintenanceProcessor(), priority: 1); // Position in the chain, from 0

$result = $handler->run();
if ($result !== null) {
    require $result;
}
```

## Kernel Integration

When `wppack/kernel` is installed, Handler automatically pre-configures the Kernel with the Request before WordPress loads. This allows the Kernel to reuse the same Request instance during boot instead of creating a new one from globals.

```php
// No extra code needed — Handler calls Kernel::create($request) automatically
// when the Kernel class is available.
```

## Resources

- [Documentation](../../../docs/components/handler/)
- [Report Issues](https://github.com/wppack-io/wppack/issues)
