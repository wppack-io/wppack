# Routing named hook attributes

English | [日本語](../../ja/components/hook/routing.md)

> Recommended location for subscribers that use named hooks: `src/Routing/Subscriber/`

For low-level hook operations. You can use them together with a Controller.

**Actions（2）:**

| Attribute | WordPress hook |
|--------------|----------------|
| `ParseRequestAction` | `parse_request` |
| `TemplateRedirectAction` | `template_redirect` |

**Filters（7）:**

| Attribute | WordPress hook |
|--------------|----------------|
| `RewriteRulesArrayFilter` | `rewrite_rules_array` |
| `RootRewriteRulesFilter` | `root_rewrite_rules` |
| `PostRewriteRulesFilter` | `post_rewrite_rules` |
| `PageRewriteRulesFilter` | `page_rewrite_rules` |
| `QueryVarsFilter` | `query_vars` |
| `RequestFilter` | `request` |
| `TemplateIncludeFilter` | `template_include` |
