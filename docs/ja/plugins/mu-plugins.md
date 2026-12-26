# MU プラグイン

[English](../../plugins/mu-plugins.md) | 日本語

WordPress を AWS Lambda やサブディレクトリーで実行するための MU プラグイン（must-use plugin）です。設定はなく、条件を満たす環境だけで動作します。

| 目的 | パッケージ | 動作する条件 |
|---|---|---|
| [AWS Lambda で WordPress を実行する](#lambda) | `wppack/lambda-plugin` | 環境変数 `LAMBDA_TASK_ROOT` がある（Lambda が設定する） |
| [`/wp` に配置した WordPress のマルチサイトで URL を修正する](#multisiteurlfixer) | `wppack/multisite-url-fixer-plugin` | マルチサイトで、`ABSPATH` が `/wp` で終わる |
| [WordPress に同梱されたテーマを使用する](#themedirectory) | `wppack/theme-directory-plugin` | `WP_DEFAULT_THEME` が定義されていない |

## インストール

PHP 8.2 以降と WordPress 7.2 以降が必要です。

```bash
composer require wppack/lambda-plugin
```

パッケージの種類は `wordpress-muplugin` です。[composer/installers](https://github.com/composer/installers) を使用する場合は、`installer-paths` で `mu-plugins` ディレクトリに配置します。

```json
{
    "extra": {
        "installer-paths": {
            "web/wp-content/mu-plugins/{$name}/": ["type:wordpress-muplugin"]
        }
    }
}
```

WordPress は、`mu-plugins` の直下にある PHP ファイルだけを読み込みます。サブディレクトリーのプラグインは、直下に作成したファイルから読み込みます。[Bedrock](https://roots.io/bedrock/) では、同梱のオートローダーが読み込みます。

```php
<?php
// web/wp-content/mu-plugins/load.php

require_once __DIR__ . '/lambda-plugin/wppack-lambda.php';
```

## Lambda

- 「投稿名」などのパーマリンクを、`index.php` を含まない URL で生成します（`got_url_rewrite` フィルター）。
- サイトヘルスから、Lambda に該当しない次のテストを除外します。

| テスト | 内容 |
|---|---|
| `available_updates_disk_space` | 更新に使用するディスクの空き容量 |
| `update_temp_backup_writable` | 更新時の一時バックアップ用ディレクトリへの書き込み |
| `background_updates` | バックグラウンド更新 |

## MultisiteUrlFixer

WordPress を `/wp` に配置したマルチサイトでは、CSS、JavaScript、管理画面などの URL に `/wp` が含まれない場合があります。このプラグインは、次のフィルターで URL を修正します。

| フィルター | 修正の内容 | サブドメイン型 |
|---|---|---|
| `style_loader_src`、`script_loader_src` | `wp-admin` と `wp-includes` のファイルの URL を `/wp` 以下にする | 変更しない |
| `includes_url` | `wp-includes` の URL を `/wp` 以下にする | 変更しない |
| `admin_url` | `wp-admin` の CSS や画像などの静的ファイルの URL を `/wp` 以下にする | 変更しない |
| `network_site_url` | `/wp` を追加する | 変更する |
| `option_home` | 末尾の `/wp` を削除する | 変更する |
| `option_siteurl` | 末尾に `/wp` を追加する。サブディレクトリー型のサブサイトでは変更しない | 変更する |

たとえば、サブディレクトリー型のサブサイト `/blog` では、`/blog/wp-includes/js/jquery/jquery.js` を `/wp/wp-includes/js/jquery/jquery.js` に修正します。

## ThemeDirectory

`WP_CONTENT_DIR` を変更した環境では、WordPress に同梱された Twenty Twenty-Five などのテーマが、テーマの一覧に表示されません。このプラグインは、`ABSPATH` の `wp-content/themes` をテーマのディレクトリとして登録します。
