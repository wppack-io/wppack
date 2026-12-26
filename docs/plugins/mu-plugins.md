# Must-use plugins

English | [日本語](../ja/plugins/mu-plugins.md)

Must-use plugins for running WordPress on AWS Lambda or in a subdirectory. They have no settings and only act in the environment they are for.

| Goal | Package | Active when |
|---|---|---|
| [Run WordPress on AWS Lambda](#lambda) | `wppack/lambda-plugin` | The environment variable `LAMBDA_TASK_ROOT` exists (set by Lambda) |
| [Correct the URLs of a multisite with WordPress in `/wp`](#multisiteurlfixer) | `wppack/multisite-url-fixer-plugin` | It is a multisite and `ABSPATH` ends with `/wp` |
| [Use the themes bundled with WordPress](#themedirectory) | `wppack/theme-directory-plugin` | `WP_DEFAULT_THEME` is not defined |

## Installation

PHP 8.2 or later and WordPress 7.2 or later are required.

```bash
composer require wppack/lambda-plugin
```

The package type is `wordpress-muplugin`. With [composer/installers](https://github.com/composer/installers), `installer-paths` puts the packages in the `mu-plugins` directory.

```json
{
    "extra": {
        "installer-paths": {
            "web/wp-content/mu-plugins/{$name}/": ["type:wordpress-muplugin"]
        }
    }
}
```

WordPress only loads the PHP files directly in `mu-plugins`. Load a plugin in a subdirectory from a file there. In [Bedrock](https://roots.io/bedrock/), the bundled autoloader loads it.

```php
<?php
// web/wp-content/mu-plugins/load.php

require_once __DIR__ . '/lambda-plugin/wppack-lambda.php';
```

## Lambda

- Generates permalinks such as "Post name" without `index.php` in the URL (`got_url_rewrite` filter).
- Removes these tests, which do not apply to Lambda, from Site Health:

| Test | Subject |
|---|---|
| `available_updates_disk_space` | Free disk space for updates |
| `update_temp_backup_writable` | Writing to the temporary backup directory of updates |
| `background_updates` | Background updates |

## MultisiteUrlFixer

In a multisite with WordPress in `/wp`, the URLs of CSS, JavaScript, the admin and so on may lack `/wp`. This plugin corrects them with the following filters.

| Filter | Correction | Subdomain network |
|---|---|---|
| `style_loader_src`, `script_loader_src` | Moves the URLs of files in `wp-admin` and `wp-includes` under `/wp` | Unchanged |
| `includes_url` | Moves `wp-includes` URLs under `/wp` | Unchanged |
| `admin_url` | Moves the URLs of static files in `wp-admin`, such as CSS and images, under `/wp` | Unchanged |
| `network_site_url` | Adds `/wp` | Corrected |
| `option_home` | Removes `/wp` from the end | Corrected |
| `option_siteurl` | Adds `/wp` to the end. Unchanged on the subsites of a subdirectory network | Corrected |

For example, on the subsite `/blog` of a subdirectory network, `/blog/wp-includes/js/jquery/jquery.js` becomes `/wp/wp-includes/js/jquery/jquery.js`.

## ThemeDirectory

When `WP_CONTENT_DIR` has been changed, the themes bundled with WordPress, such as Twenty Twenty-Five, are missing from the list of themes. This plugin registers `wp-content/themes` in `ABSPATH` as a theme directory.
