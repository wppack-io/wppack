# Filesystem reference

English | [日本語](../../ja/components/filesystem/reference.md)

The classes and methods. For how to use them, see [Filesystem](README.md).

## Filesystem

`WPPack\Component\Filesystem\Filesystem`

### Constructor

| Parameter | Type | Description |
|---|---|---|
| `wpFilesystem` | `\WP_Filesystem_Base` | Object that performs the file operations |
| `mimeTypes` | `?MimeTypesInterface` | Object that detects the type for `mimeType()` (`wppack/mime`). `MimeTypes::getDefault()` if omitted |

### Methods

| Method | Returns | Description |
|---|---|---|
| `read(string $path)` | `?string` | Read a file |
| `write(string $path, string $content)` | `bool` | Write a file |
| `append(string $path, string $content)` | `bool` | Append to a file |
| `exists(string $path)` | `bool` | Check existence |
| `isFile(string $path)` | `bool` | Check whether it is a file |
| `isDirectory(string $path)` | `bool` | Check whether it is a directory |
| `delete(string $path)` | `bool` | Delete a file |
| `deleteDirectory(string $path)` | `bool` | Delete a directory recursively |
| `copy(string $source, string $dest)` | `bool` | Copy |
| `move(string $source, string $dest)` | `bool` | Move |
| `mkdir(string $path, bool $recursive = false)` | `bool` | Create a directory |
| `chmod(string $path, int $mode)` | `bool` | Change permissions |
| `size(string $path)` | `?int` | Get the size |
| `lastModified(string $path)` | `?int` | Get the modification time |
| `mimeType(string $path)` | `?string` | Get the MIME type |
| `files(string $directory)` | `list<string>` | List files |
| `directories(string $directory)` | `list<string>` | List directories |
| `listContents(string $directory, bool $recursive = false)` | `list<string>` | List files and directories |

## UploadPath

`WPPack\Component\Filesystem\WordPress\UploadPath`

| Method | Returns | Description |
|---|---|---|
| `getBasePath()` | `string` | Path of the uploads directory |
| `getBaseUrl()` | `string` | URL of the uploads directory |
| `getCurrentPath()` | `string` | Path of the year/month subdirectory |
| `getCurrentUrl()` | `string` | URL of the year/month subdirectory |
| `subdir(string $name)` | `string` | Path of your own subdirectory, created if it does not exist |
