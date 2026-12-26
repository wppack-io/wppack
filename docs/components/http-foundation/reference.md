# HttpFoundation reference

English | [日本語](../../ja/components/http-foundation/reference.md)

The classes and methods. For how to use them, see [HttpFoundation](README.md).

## Request

`WPPack\Component\HttpFoundation\Request`

### Properties

| Property | Type | Contents |
|---|---|---|
| `query` | `ParameterBag` | `$_GET` |
| `post` | `ParameterBag` | `$_POST` |
| `attributes` | `ParameterBag` | Route parameters and so on |
| `cookies` | `ParameterBag` | `$_COOKIE` |
| `files` | `FileBag` | `$_FILES` |
| `server` | `ServerBag` | `$_SERVER` |
| `headers` | `HeaderBag` | HTTP headers |

### Methods

| Method | Returns | Description |
|---|---|---|
| `createFromGlobals()` | `self` | Create from the current request (static) |
| `create(string $uri, string $method = 'GET', array $parameters = [], ...)` | `self` | Create with any content (static) |
| `get(string $key, mixed $default = null)` | `mixed` | Look in `attributes`, `query` and `post`, in that order |
| `getMethod()` | `string` | HTTP method |
| `isMethod(string $method)` | `bool` | Compare the HTTP method |
| `getUri()` | `string` | Value of `REQUEST_URI`, such as `/search?q=foo` |
| `getPathInfo()` | `string` | Path without the query string |
| `getQueryString()` | `?string` | Query string |
| `getScheme()` | `string` | `http` or `https` |
| `getHost()` | `string` | Host name without the port |
| `getPort()` | `int` | Port number |
| `getClientIp()` | `?string` | IP address of the client |
| `getContentType()` | `?string` | `Content-Type` header |
| `getContent()` | `string` | Request body |
| `toArray()` | `array` | Convert the JSON body to an array |
| `getPayload()` | `ParameterBag` | POST parameters, or the JSON body |
| `isAjax()` | `bool` | Whether `X-Requested-With` is `XMLHttpRequest` |
| `isSecure()` | `bool` | Whether it is HTTPS |
| `isJson()` | `bool` | Whether the `Content-Type` is JSON |

## ParameterBag

| Method | Returns | Description |
|---|---|---|
| `all()` | `array` | All values |
| `keys()` | `list<string>` | All keys |
| `has(string $key)` | `bool` | Whether the key exists |
| `set(string $key, mixed $value)` | `void` | Set a value |
| `remove(string $key)` | `void` | Remove a value |
| `get(string $key, mixed $default = null)` | `mixed` | Get a value |
| `getString(string $key, string $default = '')` | `string` | Get as a string |
| `getInt(string $key, int $default = 0)` | `int` | Get as an integer |
| `getBoolean(string $key, bool $default = false)` | `bool` | Get as a boolean |
| `getAlpha(string $key, string $default = '')` | `string` | Get only the letters |
| `getAlnum(string $key, string $default = '')` | `string` | Get only the letters and digits |
| `count()` | `int` | Number of values |

## Classes

| Class | Description |
|---|---|
| `Request` | HTTP request |
| `Response` | Base class of the responses |
| `JsonResponse` | JSON response |
| `RedirectResponse` | Redirect |
| `BinaryFileResponse` | File response |
| `ParameterBag` | Collection of parameters |
| `HeaderBag` | Collection of HTTP headers |
| `ServerBag` | Collection of server variables |
| `FileBag` | Collection of uploaded files |
| `File\File` | File (extends `\SplFileInfo`) |
| `File\UploadedFile` | Uploaded file (extends `File`) |
| `File\Exception\FileException` | A file operation failed |
| `File\Exception\FileNotFoundException` | The file does not exist |
| `Exception\HttpException` | Base class of the HTTP exceptions |
| `Exception\ExceptionInterface` | Common interface of the exceptions in this component |
| `ArgumentResolver` | Decides the values to pass to method parameters |
| `ValueResolverInterface` | Interface of the resolvers |
| `RequestValueResolver` | Resolver for parameters of the type `Request` |
