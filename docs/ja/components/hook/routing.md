# Routing Named Hook アトリビュート

[English](../../../components/hook/routing.md) | 日本語

リライトルール、リクエストの解析、テンプレートの選択のフックに対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\Routing\Action` と `WPPack\Component\Hook\Attribute\Routing\Filter` です。使い方は [Hook](README.md) を参照してください。

## アクション

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[ParseRequestAction]` | `parse_request` | リクエストの解析後に処理を実行する |
| `#[TemplateRedirectAction]` | `template_redirect` | テンプレートの選択前に処理を実行する |

## フィルター

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[RewriteRulesArrayFilter]` | `rewrite_rules_array` | すべてのリライトルールを変更する |
| `#[RootRewriteRulesFilter]` | `root_rewrite_rules` | サイトのルートのリライトルールを変更する |
| `#[PostRewriteRulesFilter]` | `post_rewrite_rules` | 投稿のリライトルールを変更する |
| `#[PageRewriteRulesFilter]` | `page_rewrite_rules` | 固定ページのリライトルールを変更する |
| `#[QueryVarsFilter]` | `query_vars` | 許可するクエリ変数を変更する |
| `#[RequestFilter]` | `request` | 解析されたクエリ変数を変更する |
| `#[TemplateIncludeFilter]` | `template_include` | 読み込むテンプレートのパスを変更する |

## 使用上の補足

[Routing コンポーネント](../routing/README.md)のコントローラーと併用できます。
