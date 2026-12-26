# Routing named hook attributes

English | [日本語](../../ja/components/hook/routing.md)

Attributes for the hooks of rewrite rules, request parsing and template selection. The namespaces are `WPPack\Component\Hook\Attribute\Routing\Action` and `WPPack\Component\Hook\Attribute\Routing\Filter`. For usage, see [Hook](README.md).

## Actions

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[ParseRequestAction]` | `parse_request` | Run after the request is parsed |
| `#[TemplateRedirectAction]` | `template_redirect` | Run before the template is selected |

## Filters

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[RewriteRulesArrayFilter]` | `rewrite_rules_array` | Change all rewrite rules |
| `#[RootRewriteRulesFilter]` | `root_rewrite_rules` | Change the rewrite rules of the site root |
| `#[PostRewriteRulesFilter]` | `post_rewrite_rules` | Change the rewrite rules of posts |
| `#[PageRewriteRulesFilter]` | `page_rewrite_rules` | Change the rewrite rules of pages |
| `#[QueryVarsFilter]` | `query_vars` | Change the allowed query variables |
| `#[RequestFilter]` | `request` | Change the parsed query variables |
| `#[TemplateIncludeFilter]` | `template_include` | Change the path of the template to load |

## Notes

You can use them together with the controllers of the [Routing component](../routing/README.md).
