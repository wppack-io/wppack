# Option

[English](../../../components/option/README.md) | 日本語

WordPress のオプションを取得、追加、更新、削除するコンポーネントです。`get_option()` などの関数をクラスのメソッドとして提供するため、DI コンテナから注入できます。

| クラス | 対象 |
|---|---|
| `OptionManager` | 現在のサイトのオプション（`wp_options` テーブル） |
| `SiteOptionManager` | ネットワーク全体のオプション（`wp_sitemeta` テーブル） |

## 目的別の案内

| 目的 | ページ |
|---|---|
| サイトのオプションを操作する | このページの[オプションを操作する](#オプションを操作する) |
| マルチサイトで、ネットワーク全体のオプションを操作する | このページの[ネットワーク全体のオプションを操作する](#ネットワーク全体のオプションを操作する) |
| オプションの読み取りや更新のフックを使用する | [Option Named Hook アトリビュート](../hook/option.md) |

## インストール

```bash
composer require wppack/option
```

## オプションを操作する

```php
use WPPack\Component\Option\OptionManager;

$option = new OptionManager();

// 取得する。存在しない場合は第 2 引数の値を返す
$settings = $option->get('my_plugin_settings', []);

// 追加する。すでに存在する場合は false を返す
$option->add('my_plugin_version', '1.0.0');

// 更新する。存在しない場合は作成する
$option->update('my_plugin_settings', ['debug' => true]);

// 削除する
$option->delete('my_plugin_old_setting');
```

DI コンテナを使用する場合は、コンストラクタで受け取ります。

```php
use WPPack\Component\Option\OptionManager;

final class PluginSettings
{
    public function __construct(
        private readonly OptionManager $option,
    ) {}

    public function isDebug(): bool
    {
        return $this->option->get('my_plugin_settings', [])['debug'] ?? false;
    }
}
```

### メソッド

| メソッド | 説明 | WordPress の関数 |
|---|---|---|
| `get(string $option, mixed $default = false): mixed` | 取得する | `get_option()` |
| `add(string $option, mixed $value = '', ?bool $autoload = null): bool` | 追加する | `add_option()` |
| `update(string $option, mixed $value, ?bool $autoload = null): bool` | 更新する。存在しない場合は作成する | `update_option()` |
| `delete(string $option): bool` | 削除する | `delete_option()` |

### 自動読み込みを指定する

`add()` と `update()` の第 3 引数で、オプションを自動読み込みの対象にするかどうかを指定します。

| 値 | 動作 |
|---|---|
| `true` | 自動読み込みの対象にする |
| `false` | 自動読み込みの対象にしない |
| `null`（デフォルト） | 既存のオプションでは変更しない。新規の場合は WordPress が決定する |

```php
$option->add('my_large_data', $data, false);
$option->update('my_setting', 'value', true);
```

## ネットワーク全体のオプションを操作する

`SiteOptionManager` は、マルチサイトのネットワーク全体で共有するオプションを操作します。シングルサイトでは、通常のオプションを操作します。

```php
use WPPack\Component\Option\SiteOptionManager;

$siteOption = new SiteOptionManager();

$settings = $siteOption->get('network_settings', []);
$siteOption->update('network_settings', ['maintenance' => false]);
$siteOption->delete('network_old_setting');
```

| メソッド | 説明 | WordPress の関数 |
|---|---|---|
| `get(string $option, mixed $default = false): mixed` | 取得する | `get_site_option()` |
| `update(string $option, mixed $value): bool` | 更新する。存在しない場合は作成する | `update_site_option()` |
| `delete(string $option): bool` | 削除する | `delete_site_option()` |

`add()` はありません。存在しないオプションは `update()` で作成されます。
