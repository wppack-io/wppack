# WPPack Admin

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=admin)](https://codecov.io/github/wppack-io/wppack)

Administration utilities for WordPress: admin pages defined as classes with the `#[AsAdminPage]` attribute.

## Installation

```bash
composer require wppack/admin
```

## Usage

```php
use WPPack\Component\Admin\AbstractAdminPage;
use WPPack\Component\Admin\AdminPageRegistry;
use WPPack\Component\Admin\Attribute\AsAdminPage;

#[AsAdminPage(slug: 'my-plugin', label: 'My Plugin', icon: 'dashicons-admin-generic')]
final class MyPluginPage extends AbstractAdminPage
{
    public function __invoke(): string
    {
        return '<div class="wrap"><h1>' . esc_html($this->label) . '</h1></div>';
    }
}

(new AdminPageRegistry())->register(new MyPluginPage());
```

## Documentation

See [docs/components/admin/](../../../docs/components/admin/) for full documentation.

## License

MIT
