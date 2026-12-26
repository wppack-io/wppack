# Handler reference

English | [日本語](../../ja/components/handler/reference.md)

The flow of `run()` and the processors. For how to use it, see [Handler](README.md).

## Processing flow

```mermaid
flowchart TB
    setup["Set up the environment<br/>(create the Lambda directories and so on)"]
    request["Prepare the Request<br/>(createFromGlobals() if none is given)"]
    chain["Run the processors in order"]
    send["Send the response"]
    server["Set $_SERVER"]
    kernel["Kernel::create($request)<br/>(if wppack/kernel is installed)"]
    path["Return the file path"]
    none["Return null"]
    setup --> request --> chain
    chain -->|"Response"| send --> none
    chain -->|"false"| none
    chain -->|"PHP file"| server --> kernel --> path
```

`run()` runs before WordPress is loaded.

## Processors

Requests are processed in this order.

| Order | Processor | Role |
|---|---|---|
| 1 | `SecurityProcessor` | Validates the path and rejects invalid requests |
| 2 | `MultisiteProcessor` | Rewrites multisite URLs |
| 3 | `TrailingSlashProcessor` | Redirects requests for a directory to the URL with a trailing slash |
| 4 | `DirectoryProcessor` | Resolves a directory to its index file |
| 5 | `StaticFileProcessor` | Serves static files |
| 6 | `PhpFileProcessor` | Handles direct requests for PHP files |
| 7 | `WordPressProcessor` | Uses the `index.php` of WordPress if nothing else matched |

`StaticFileProcessor` determines the MIME type from the extension, and from the content with `finfo` only if the extension is unknown.

### Return values

A processor implements `ProcessorInterface` and returns one of the following.

| Return value | Behavior |
|---|---|
| `Response` | Sends the response and stops |
| `Request` | Passes the modified request to the next processor |
| `false` | Stops without sending a response and delegates to the server (for example, static files with the PHP built-in server) |
| `null` | Continues to the next processor with the current request |

### Adding a processor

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

`priority` is the insertion position, starting at 0. `0` is the beginning, and `1` is right after `SecurityProcessor`. With the default of `100`, the processor is added at the end, after `WordPressProcessor`.

## Path validation

`SecurityProcessor` returns a 403 for the following requests.

- Paths with directory traversal (`../` and its encoded forms)
- Paths with a null byte or a control character
- Files outside the web root. A symbolic link placed inside the web root is allowed even if its target is outside
- Paths that match [`security.blocked_patterns`](README.md#configuration)

## Dependencies

| Package | Use |
|---|---|
| `wppack/http-foundation` | `Request` and `Response` |
| `wppack/mime` | MIME type detection |
| `psr/log` | Error logging |
| `wppack/kernel` (optional) | [Integration with Kernel](README.md#integration-with-kernel) |

## Related documents

- [API reference](../../../src/Component/Handler/docs/API.md)
- [Namespace execution model](../../../src/Component/Handler/docs/NAMESPACE_EXECUTION.md)
- [Testing](../../../src/Component/Handler/docs/TESTING.md)
