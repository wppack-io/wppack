# Plugin コンポーネント

[English](../../../components/plugin/README.md) | 日本語

**パッケージ:** `wppack/plugin`
**名前空間:** `WPPack\Component\Plugin\`
**Category:** Substrate (Runtime)

WordPress プラグインライフサイクルに関連するフック（`activated_plugin`、`deactivated_plugin`、`plugin_action_links_{plugin}` など）を Named Hook Attributes でラップするコンポーネントです。

> [!NOTE]
> プラグインのブートストラップ、サービスコンテナ、サービスプロバイダーパターンなどのフレームワーク機能は [Kernel コンポーネント](../kernel/README.md) が提供します。

> [!NOTE]
> `plugins_loaded` フックは Hook コンポーネントの `PluginsLoadedAction` を使用してください。Plugin コンポーネントはプラグイン管理・更新・読み込みに特化した Named Hook を提供します。

## インストール

```bash
composer require wppack/plugin
```

## Hook アトリビュート

アトリビュートのクラスは Hook コンポーネント（`wppack/hook`）の `WPPack\Component\Hook\Attribute\Plugin\Action\` / `Filter\` 名前空間にあります。使用するには `wppack/hook` もインストールしてください。

→ 詳細は [Hook コンポーネント — Plugin](../hook/plugin.md) を参照してください。

## このコンポーネントの使用場面

> [!NOTE]
> プラグインのパス解決（`getPath()` / `getUrl()` / `getBasename()`）は [Kernel コンポーネント](../kernel/README.md) の `AbstractPlugin` が提供します。

**最適な用途：**
- プラグイン管理画面の拡張（アクションリンク、行メタ）を宣言的に行いたい場合
- 他プラグインの有効化/無効化/更新イベントに反応したい場合
- `plugin_action_links`、`plugin_row_meta`、`upgrader_process_complete` などのフックを型安全に扱いたい場合

**代替を検討すべき場合：**
- プラグイン自身の初期化・有効化・無効化 → `PluginInterface`（[Kernel コンポーネント](../kernel/README.md)）を使用

