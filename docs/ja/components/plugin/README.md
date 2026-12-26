# Plugin

[English](../../../components/plugin/README.md) | 日本語

WordPress のプラグイン管理に関連するフック（`activated_plugin`、`deactivated_plugin`、`plugin_action_links_{plugin}` など）を、PHP のアトリビュートで登録するためのコンポーネントです。

アトリビュートのクラスは、Hook コンポーネント（`wppack/hook`）の `WPPack\Component\Hook\Attribute\Plugin\Action\` と `WPPack\Component\Hook\Attribute\Plugin\Filter\` 名前空間にあります。

## 目的別の案内

| 目的 | ページ |
|---|---|
| ほかのプラグインの有効化、無効化に応じて処理を実行する | [Plugin のアクション](../hook/plugin.md#アクション) |
| プラグイン一覧にリンクや情報を追加する | [Plugin のアトリビュート](../hook/plugin.md) |
| プラグインの更新に応じて処理を実行する、更新情報を変更する | [Plugin のアトリビュート](../hook/plugin.md) |
| プラグインの読み込みに応じて処理を実行する | [Plugin のアクション](../hook/plugin.md#アクション) |
| `plugins_loaded` で処理を実行する | [Hook](../hook/README.md) の `PluginsLoadedAction` |
| 独自のプラグインの初期化、有効化、無効化の処理を定義する、パスを取得する | [Kernel](../kernel/README.md) |

## インストール

```bash
composer require wppack/plugin wppack/hook
```
