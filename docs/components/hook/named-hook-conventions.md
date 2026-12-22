# Named hook conventions

English | [日本語](../../ja/components/hook/named-hook-conventions.md)

Named hook attributes provide WordPress hooks as type-safe classes instead of hook names written as strings. This page defines the conventions for the named hooks of each component.

## Central management in the Hook component

**The Hook component manages** all named hook attributes. Lifecycle hooks and domain-specific hooks are both in the namespace of the Hook component, in one subdirectory per component.

### Lifecycle hooks (directly in Hook)

- `InitAction` (`init`)
- `AdminInitAction` (`admin_init`)
- `PluginsLoadedAction` (`plugins_loaded`)
- `AfterSetupThemeAction` (`after_setup_theme`)
- `WpLoadedAction` (`wp_loaded`)

The component also provides the generic base classes `Action` / `Filter`.

### Domain-specific hooks (one subdirectory per component)

Domain-specific WordPress hooks are in per-component subdirectories of the Hook component:

- **PostType** → `SavePostAction`, `DeletePostAction`, `TransitionPostStatusAction`
- **Admin** → `AdminMenuAction`, `AdminEnqueueScriptsAction`, `AdminNoticesAction`, and others
- **Theme** → `WpEnqueueScriptsAction`, `WpHeadAction`, `WpFooterAction`, `BodyClassFilter`, and others
- **Templating** → `TheContentFilter`, `TheTitleFilter`
- **Query** → `PreGetPostsAction`, `PostsWhereFilter`, `PostsJoinFilter`, and others
- **REST** → `RestApiInitAction` and others
- **Widget** → `WidgetsInitAction` and others
- **Media** → `UploadMimesFilter` and others
- **Mailer** → `WpMailFilter` and others
- **Ajax** → `WpAjaxAction`, `WpAjaxNoprivAction`

## Namespace and directory conventions

### Namespace

```
WPPack\Component\Hook\Attribute\{Name}\Action\{HookName}Action
WPPack\Component\Hook\Attribute\{Name}\Filter\{HookName}Filter
```

For lifecycle hooks (directly in Hook):

```
WPPack\Component\Hook\Attribute\Action\{HookName}Action
```

### Directory structure

```
src/Component/Hook/
├── src/
│   ├── Attribute/
│   │   ├── Action.php              # Generic base class
│   │   ├── Filter.php              # Generic base class
│   │   ├── Action/                 # Lifecycle hooks (directly in Hook)
│   │   │   ├── InitAction.php
│   │   │   └── ...
│   │   ├── {Name}/                 # Per-component subdirectory
│   │   │   ├── Action/
│   │   │   │   └── {HookName}Action.php
│   │   │   └── Filter/
│   │   │       └── {HookName}Filter.php
│   │   ├── PostType/
│   │   │   └── Action/
│   │   │       └── SavePostAction.php
│   │   ├── Admin/
│   │   │   ├── Action/
│   │   │   └── Filter/
│   │   └── ...
│   └── ...
└── ...
```

### Naming rules

- Actions: `{HookName}Action` (for example `SavePostAction`, `AdminMenuAction`)
- Filters: `{HookName}Filter` (for example `PostsWhereFilter`, `BodyClassFilter`)
- Convert the hook name to PascalCase (`save_post` → `SavePost`, `admin_menu` → `AdminMenu`)

## Class templates

### Basic action

```php
<?php

declare(strict_types=1);

namespace WPPack\Component\Hook\Attribute\PostType\Action;

use WPPack\Component\Hook\Attribute\Action;

#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class SavePostAction extends Action
{
    public function __construct(
        public readonly ?string $postType = null,
        int $priority = 10,
    ) {
        parent::__construct(
            $this->postType !== null ? "save_post_{$this->postType}" : 'save_post',
            $priority,
        );
    }
}
```

### Basic filter

```php
<?php

declare(strict_types=1);

namespace WPPack\Component\Hook\Attribute\Query\Filter;

use WPPack\Component\Hook\Attribute\Filter;

#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class PostsWhereFilter extends Filter
{
    public function __construct(int $priority = 10)
    {
        parent::__construct('posts_where', $priority);
    }
}
```

### Example of a dynamic hook name

Dynamic hook names (the WordPress `{$hook}_{$suffix}` pattern) use a constructor parameter:

```php
// Example: all post types
#[SavePostAction]
public function onSavePost(int $postId): void { /* ... */ }

// Example: a specific post type
#[SavePostAction(postType: 'product')]
public function onSaveProduct(int $postId): void { /* ... */ }
```

## Auto-discovery mechanism

Named hook attributes are discovered through `ReflectionAttribute::IS_INSTANCEOF`.

```php
// HookDiscovery finds subclasses of Hook (the base class of Action / Filter) on public methods
$attributes = $method->getAttributes(
    Hook::class,
    \ReflectionAttribute::IS_INSTANCEOF,
);
```

As a result:

1. A new named hook attribute is discovered as soon as it extends `Action` or `Filter`
2. The Hook component needs no configuration change
3. Named hooks defined in any package are discovered through `IS_INSTANCEOF`
4. Custom hook attributes for third-party plugins work the same way

## composer.json dependency pattern

All named hook attributes are part of the Hook component, so installing `wppack/hook` gives you both the lifecycle hooks and the domain-specific hooks:

```bash
composer require wppack/hook
```

## Named hooks by component

All named hook attributes have the `priority?: int = 10` parameter (inherited from the Hook base class).

### Hooks that WordPress core does not fire

The following attributes register the hook name shown in the tables, but WordPress 7.2 core does not fire a hook with that name. The callback does not run unless a plugin or theme fires a hook with the same name. Where there is another hook to use, name it with a generic attribute, such as `#[Filter('clean_url')]`.

| Attribute | Corresponding hook in WordPress core |
|-----------|-----------------|
| `#[RestPreInsertBlockFilter]` | `rest_pre_insert_wp_block` (synced patterns) |
| `#[RestPrepareBlockFilter]` | `rest_prepare_wp_block` (synced patterns) |
| `#[PostsSearchColumnsFilter]` | `post_search_columns` |
| `#[PostsCacheResultsFilter]`, `#[UpdatePostMetaCacheFilter]`, `#[UpdatePostTermCacheFilter]` | - (`WP_Query` arguments) |
| `#[WpCronAction]`, `#[PreDoEventFilter]` | - |
| `#[DbprepareFilter]` | - |
| `#[HttpRequestRedirectCountFilter]` | `http_request_redirection_count` |
| `#[HttpLocalRequestFilter]` | - |
| `#[WpMkdirModeFilter]`, `#[WpFilesystemInitAction]` | - |
| `#[EscAttrFilter]` | `attribute_escape` |
| `#[EscUrlFilter]` | `clean_url` |
| `#[EscJsFilter]` | `js_escape` |
| `#[NetworkPluginsLoadedAction]` | - |
| `#[RssChannelAction]` | `rss_head` |
| `#[CommentFeedRssAction]` | `commentsrss2_head`, `commentrss2_item` |
| `#[FeedLinksExtraFilter]` | `feed_links_extra_args` |
| `#[OembedWhitelistFilter]` | `oembed_providers` |
| `#[EmbedHandlersFilter]` | - |
| `#[SiteHealthTestsFilter]` | `site_status_tests` |
| `#[SiteHealthDebugInfoFilter]` | `debug_information` |
| `#[SiteHealthScheduledCheckAction]` | `wp_site_health_scheduled_check` |
| `#[SiteHealthStatusFilter]`, `#[SiteHealthCheckCompleteAction]`, `#[PreSiteHealthCheckFilter]`, `#[SiteHealthCronScheduleFilter]` | - |
| `#[SiteHealthPhpVersionTestFilter]`, `#[SiteHealthSqlServerTestFilter]`, `#[SiteHealthHttpsStatusTestFilter]` | - |
| `#[UpdateUserOptionAction]` | - |
| `#[SettingsErrorsAction]` | - |
| `#[StripShortcodesTagNamesFilter]` | `strip_shortcodes_tagnames` |
| `#[WidgetContentFilter]`, `#[WidgetsPrefetchingFilter]`, `#[WidgetAreaPreviewFilter]` | - |

### Hook component (lifecycle)

Lifecycle hooks in the `Hook\Attribute\Action\` namespace.

| Attribute | Additional parameters | WordPress hook |
|-----------|--------------|-----------------|
| `#[InitAction]` | - | `init` |
| `#[AdminInitAction]` | - | `admin_init` |
| `#[PluginsLoadedAction]` | - | `plugins_loaded` |
| `#[AfterSetupThemeAction]` | - | `after_setup_theme` |
| `#[WpLoadedAction]` | - | `wp_loaded` |

### PostType (`Hook\Attribute\PostType\`)

| Attribute | Additional parameters | WordPress hook |
|-----------|--------------|-----------------|
| `#[SavePostAction]` | `postType?: string` | `save_post` / `save_post_{post_type}` |
| `#[DeletePostAction]` | - | `delete_post` |
| `#[TransitionPostStatusAction]` | - | `transition_post_status` |

### Templating (`Hook\Attribute\Templating\`)

| Attribute | WordPress hook |
|-----------|-----------------|
| `#[TheContentFilter]` | `the_content` |
| `#[TheTitleFilter]` | `the_title` |

### Admin (`Hook\Attribute\Admin\`)

#### Actions

| Attribute | WordPress hook |
|-----------|-----------------|
| `#[AdminMenuAction]` | `admin_menu` |
| `#[NetworkAdminMenuAction]` | `network_admin_menu` |
| `#[UserAdminMenuAction]` | `user_admin_menu` |
| `#[CurrentScreenAction]` | `current_screen` |
| `#[AdminEnqueueScriptsAction]` | `admin_enqueue_scripts` |
| `#[AdminPrintStylesAction]` | `admin_print_styles` |
| `#[AdminPrintScriptsAction]` | `admin_print_scripts` |
| `#[AdminNoticesAction]` | `admin_notices` |
| `#[NetworkAdminNoticesAction]` | `network_admin_notices` |
| `#[UserAdminNoticesAction]` | `user_admin_notices` |
| `#[AllAdminNoticesAction]` | `all_admin_notices` |
| `#[AdminHeadAction]` | `admin_head` |
| `#[AdminFooterAction]` | `admin_footer` |
| `#[AdminPrintFooterScriptsAction]` | `admin_print_footer_scripts` |
| `#[ManagePostsCustomColumnAction]` | `manage_posts_custom_column` |
| `#[AdminBarMenuAction]` | `admin_bar_menu` |
| `#[WpBeforeAdminBarRenderAction]` | `wp_before_admin_bar_render` |
| `#[CheckAdminRefererAction]` | `check_admin_referer` |

#### Filters

| Attribute | WordPress hook |
|-----------|-----------------|
| `#[AdminBodyClassFilter]` | `admin_body_class` |
| `#[AdminFooterTextFilter]` | `admin_footer_text` |
| `#[AdminTitleFilter]` | `admin_title` |
| `#[ManagePostsColumnsFilter]` | `manage_posts_columns` |
| `#[ManagePagesColumnsFilter]` | `manage_pages_columns` |
| `#[ManageUsersColumnsFilter]` | `manage_users_columns` |

### Ajax (`Hook\Attribute\Ajax\`)

| Attribute | Additional parameters | WordPress hook |
|-----------|--------------|-----------------|
| `#[WpAjaxAction]` | `action: string` | `wp_ajax_{action}` |
| `#[WpAjaxNoprivAction]` | `action: string` | `wp_ajax_nopriv_{action}` |
| `#[CheckAjaxRefererAction]` | - | `check_ajax_referer` |

### Option (`Hook\Attribute\Option\`)

| Attribute | Additional parameters | WordPress hook |
|-----------|--------------|-----------------|
| `#[PreOptionFilter]` | `name: string` | `pre_option_{option}` |
| `#[OptionFilter]` | `name: string` | `option_{option}` |
| `#[DefaultOptionFilter]` | `name: string` | `default_option_{option}` |
| `#[PreUpdateOptionFilter]` | `name: string` | `pre_update_option_{option}` |
| `#[UpdateOptionAction]` | `name: string` | `update_option_{option}` |
| `#[AddOptionAction]` | `name: string` | `add_option_{option}` |
| `#[DeleteOptionAction]` | `name: string` | `delete_option_{option}` |
| `#[PreSiteOptionFilter]` | `name: string` | `pre_site_option_{option}` |
| `#[SiteOptionFilter]` | `name: string` | `site_option_{option}` |
| `#[UpdateSiteOptionAction]` | `name: string` | `update_site_option_{option}` |

### Transient (`Hook\Attribute\Transient\`)

| Attribute | Additional parameters | WordPress hook |
|-----------|--------------|-----------------|
| `#[PreTransientFilter]` | `name: string` | `pre_transient_{transient}` |
| `#[TransientFilter]` | `name: string` | `transient_{transient}` |
| `#[PreSetTransientFilter]` | `name: string` | `pre_set_transient_{transient}` |
| `#[TransientTimeoutFilter]` | `name: string` | `expiration_of_transient_{transient}` |
| `#[SetTransientAction]` | `name: string` | `set_transient_{transient}` |
| `#[DeletedTransientAction]` | - | `deleted_transient` |
| `#[PreSiteTransientFilter]` | `name: string` | `pre_site_transient_{transient}` |
| `#[SiteTransientFilter]` | `name: string` | `site_transient_{transient}` |
| `#[SetSiteTransientAction]` | `name: string` | `set_site_transient_{transient}` |

### Taxonomy (`Hook\Attribute\Taxonomy\`)

| Attribute | Additional parameters | WordPress hook |
|-----------|--------------|-----------------|
| `#[RegisteredTaxonomyAction]` | - | `registered_taxonomy` |
| `#[CreateTermAction]` | `taxonomy: string` | `create_{taxonomy}` |
| `#[EditTermAction]` | `taxonomy: string` | `edit_{taxonomy}` |
| `#[DeleteTermAction]` | `taxonomy: string` | `delete_{taxonomy}` |
| `#[PreGetTermsAction]` | - | `pre_get_terms` |
| `#[TermsClausesFilter]` | - | `terms_clauses` |
| `#[TermLinkFilter]` | - | `term_link` |
| `#[GetTermsFilter]` | - | `get_terms` |

### Block (`Hook\Attribute\Block\`)

| Attribute | WordPress hook |
|-----------|-----------------|
| `#[RegisterBlockTypeArgsFilter]` | `register_block_type_args` |
| `#[EnqueueBlockEditorAssetsAction]` | `enqueue_block_editor_assets` |
| `#[EnqueueBlockAssetsAction]` | `enqueue_block_assets` |
| `#[BlockCategoriesAllFilter]` | `block_categories_all` |
| `#[BlockEditorSettingsAllFilter]` | `block_editor_settings_all` |
| `#[RenderBlockFilter]` | `render_block` |
| `#[PreRenderBlockFilter]` | `pre_render_block` |
| `#[RenderBlockDataFilter]` | `render_block_data` |
| `#[BlockTypeMetadataFilter]` | `block_type_metadata` |
| `#[BlockTypeMetadataSettingsFilter]` | `block_type_metadata_settings` |
| `#[RestPreInsertBlockFilter]` | `rest_pre_insert_block` |
| `#[RestPrepareBlockFilter]` | `rest_prepare_block` |

### Widget (`Hook\Attribute\Widget\`)

| Attribute | WordPress hook |
|-----------|-----------------|
| `#[WidgetsInitAction]` | `widgets_init` |
| `#[DynamicSidebarBeforeAction]` | `dynamic_sidebar_before` |
| `#[DynamicSidebarAfterAction]` | `dynamic_sidebar_after` |
| `#[DynamicSidebarParamsFilter]` | `dynamic_sidebar_params` |
| `#[DynamicSidebarHasWidgetsFilter]` | `dynamic_sidebar_has_widgets` |
| `#[WidgetUpdateCallbackFilter]` | `widget_update_callback` |
| `#[WidgetFormCallbackFilter]` | `widget_form_callback` |
| `#[WidgetDisplayCallbackFilter]` | `widget_display_callback` |
| `#[WidgetTitleFilter]` | `widget_title` |
| `#[WidgetTextFilter]` | `widget_text` |
| `#[WidgetContentFilter]` | `widget_content` |
| `#[WidgetsPrefetchingFilter]` | `widgets_prefetching` |
| `#[WidgetAreaPreviewFilter]` | `widget_area_preview` |
| `#[RegisterSidebarFilter]` | `register_sidebar` |

### Query (`Hook\Attribute\Query\`)

| Attribute | WordPress hook |
|-----------|-----------------|
| `#[PreGetPostsAction]` | `pre_get_posts` |
| `#[ParseQueryAction]` | `parse_query` |
| `#[PostsWhereFilter]` | `posts_where` |
| `#[PostsJoinFilter]` | `posts_join` |
| `#[PostsOrderbyFilter]` | `posts_orderby` |
| `#[PostsFieldsFilter]` | `posts_fields` |
| `#[PostsGroupbyFilter]` | `posts_groupby` |
| `#[PostsDistinctFilter]` | `posts_distinct` |
| `#[ThePostsFilter]` | `the_posts` |
| `#[PostsResultsFilter]` | `posts_results` |
| `#[FoundPostsFilter]` | `found_posts` |
| `#[FoundPostsQueryFilter]` | `found_posts_query` |
| `#[PostsRequestFilter]` | `posts_request` |
| `#[PostsClausesFilter]` | `posts_clauses` |
| `#[PostsWherePagedFilter]` | `posts_where_paged` |
| `#[PostsSearchFilter]` | `posts_search` |
| `#[PostsSearchOrderbyFilter]` | `posts_search_orderby` |
| `#[PostsSearchColumnsFilter]` | `posts_search_columns` |
| `#[PostsCacheResultsFilter]` | `posts_cache_results` |
| `#[UpdatePostMetaCacheFilter]` | `update_post_meta_cache` |
| `#[UpdatePostTermCacheFilter]` | `update_post_term_cache` |

### Security (`Hook\Attribute\Security\`)

| Attribute | WordPress hook |
|-----------|-----------------|
| `#[WpLoginAction]` | `wp_login` |
| `#[WpLoginFailedAction]` | `wp_login_failed` |
| `#[AuthenticateFilter]` | `authenticate` |
| `#[WpLogoutAction]` | `wp_logout` |
| `#[DetermineCurrentUserFilter]` | `determine_current_user` |
| `#[PasswordResetAction]` | `password_reset` |
| `#[RetrievePasswordAction]` | `retrieve_password` |
| `#[CheckPasswordFilter]` | `check_password` |
| `#[UserHasCapFilter]` | `user_has_cap` |
| `#[MapMetaCapFilter]` | `map_meta_cap` |

### Nonce (`Hook\Attribute\Nonce\`)

| Attribute | WordPress hook |
|-----------|-----------------|
| `#[NonceUserLoggedOutFilter]` | `nonce_user_logged_out` |
| `#[NonceLifeFilter]` | `nonce_life` |

### Rest (`Hook\Attribute\Rest\`)

| Attribute | WordPress hook |
|-----------|-----------------|
| `#[RestApiInitAction]` | `rest_api_init` |
| `#[RestAuthenticationErrorsFilter]` | `rest_authentication_errors` |
| `#[RestPreparePostFilter]` | `rest_prepare_post` |
| `#[RestPreServeRequestFilter]` | `rest_pre_serve_request` |
| `#[RestPreDispatchFilter]` | `rest_pre_dispatch` |
| `#[RestRequestAfterCallbacksFilter]` | `rest_request_after_callbacks` |

### Routing (`Hook\Attribute\Routing\`)

| Attribute | WordPress hook |
|-----------|-----------------|
| `#[RewriteRulesArrayFilter]` | `rewrite_rules_array` |
| `#[RootRewriteRulesFilter]` | `root_rewrite_rules` |
| `#[PostRewriteRulesFilter]` | `post_rewrite_rules` |
| `#[PageRewriteRulesFilter]` | `page_rewrite_rules` |
| `#[QueryVarsFilter]` | `query_vars` |
| `#[RequestFilter]` | `request` |
| `#[ParseRequestAction]` | `parse_request` |
| `#[TemplateRedirectAction]` | `template_redirect` |
| `#[TemplateIncludeFilter]` | `template_include` |

### Scheduler (`Hook\Attribute\Scheduler\`)

| Attribute | Additional parameters | WordPress hook |
|-----------|--------------|-----------------|
| `#[CronSchedulesFilter]` | - | `cron_schedules` |
| `#[ScheduledEventAction]` | `event: string` | `{event}` |
| `#[PreScheduleEventFilter]` | - | `pre_schedule_event` |
| `#[PreUnscheduleEventFilter]` | - | `pre_unschedule_event` |
| `#[WpCronAction]` | - | `wp_cron` |
| `#[PreDoEventFilter]` | - | `pre_do_event` |
| `#[ScheduleEventFilter]` | - | `schedule_event` |
| `#[GetScheduleFilter]` | - | `get_schedule` |

### Database (`Hook\Attribute\Database\`)

| Attribute | WordPress hook |
|-----------|-----------------|
| `#[QueryFilter]` | `query` |
| `#[DbprepareFilter]` | `dbprepare` |
| `#[WpUpgradeAction]` | `wp_upgrade` |
| `#[DbDeltaQueriesFilter]` | `dbdelta_queries` |
| `#[DbDeltaCreateQueriesFilter]` | `dbdelta_create_queries` |
| `#[DbDeltaInsertQueriesFilter]` | `dbdelta_insert_queries` |

### Mailer (`Hook\Attribute\Mailer\`)

| Attribute | WordPress hook |
|-----------|-----------------|
| `#[WpMailFromFilter]` | `wp_mail_from` |
| `#[WpMailFromNameFilter]` | `wp_mail_from_name` |
| `#[WpMailContentTypeFilter]` | `wp_mail_content_type` |
| `#[WpMailCharsetFilter]` | `wp_mail_charset` |
| `#[WpMailFilter]` | `wp_mail` |
| `#[PreWpMailFilter]` | `pre_wp_mail` |
| `#[WpMailSucceededAction]` | `wp_mail_succeeded` |
| `#[WpMailFailedAction]` | `wp_mail_failed` |
| `#[PhpMailerInitAction]` | `phpmailer_init` |

### HttpClient (`Hook\Attribute\HttpClient\`)

| Attribute | WordPress hook |
|-----------|-----------------|
| `#[PreHttpRequestFilter]` | `pre_http_request` |
| `#[HttpRequestArgsFilter]` | `http_request_args` |
| `#[HttpRequestTimeoutFilter]` | `http_request_timeout` |
| `#[HttpRequestRedirectCountFilter]` | `http_request_redirect_count` |
| `#[HttpResponseFilter]` | `http_response` |
| `#[HttpApiDebugAction]` | `http_api_debug` |
| `#[HttpApiTransportsFilter]` | `http_api_transports` |
| `#[HttpApiCurlFilter]` | `http_api_curl` |
| `#[HttpLocalRequestFilter]` | `http_local_request` |
| `#[HttpRequestHostIsExternalFilter]` | `http_request_host_is_external` |
| `#[HttpsSslVerifyFilter]` | `https_ssl_verify` |
| `#[HttpsLocalSslVerifyFilter]` | `https_local_ssl_verify` |

### Filesystem (`Hook\Attribute\Filesystem\`)

| Attribute | WordPress hook |
|-----------|-----------------|
| `#[FilesystemMethodFilter]` | `filesystem_method` |
| `#[FilesystemMethodFileFilter]` | `filesystem_method_file` |
| `#[UploadDirFilter]` | `upload_dir` |
| `#[WpUniqueFilenameFilter]` | `wp_unique_filename` |
| `#[WpHandleSideloadPrefilterFilter]` | `wp_handle_sideload_prefilter` |
| `#[WpMkdirModeFilter]` | `wp_mkdir_mode` |
| `#[WpFilesystemInitAction]` | `wp_filesystem_init` |
| `#[WpDeleteFileFilter]` | `wp_delete_file` |
| `#[FileIsDisplayableImageFilter]` | `file_is_displayable_image` |
| `#[WpUploadBitsFilter]` | `wp_upload_bits` |
| `#[LoadImageToEditPathFilter]` | `load_image_to_edit_path` |
| `#[PreWpUniqueFilenameFileListFilter]` | `pre_wp_unique_filename_file_list` |

### Sanitizer (`Hook\Attribute\Sanitizer\`)

| Attribute | Additional parameters | WordPress hook |
|-----------|--------------|-----------------|
| `#[SanitizePostMetaFilter]` | `metaKey: string` | `sanitize_post_meta_{$meta_key}` |
| `#[SanitizeCommentMetaFilter]` | `metaKey: string` | `sanitize_comment_meta_{$meta_key}` |
| `#[SanitizeTermMetaFilter]` | `metaKey: string` | `sanitize_term_meta_{$meta_key}` |
| `#[SanitizeUserMetaFilter]` | `metaKey: string` | `sanitize_user_meta_{$meta_key}` |
| `#[SanitizeTextFieldFilter]` | - | `sanitize_text_field` |
| `#[SanitizeTitleFilter]` | - | `sanitize_title` |
| `#[SanitizeFileNameFilter]` | - | `sanitize_file_name` |
| `#[SanitizeEmailFilter]` | - | `sanitize_email` |
| `#[SanitizeKeyFilter]` | - | `sanitize_key` |
| `#[PreInsertTermFilter]` | - | `pre_insert_term` |
| `#[PreUserLoginFilter]` | - | `pre_user_login` |

### Escaper (`Hook\Attribute\Escaper\`)

| Attribute | WordPress hook |
|-----------|-----------------|
| `#[EscHtmlFilter]` | `esc_html` |
| `#[EscAttrFilter]` | `esc_attr` |
| `#[EscUrlFilter]` | `esc_url` |
| `#[EscJsFilter]` | `esc_js` |

### Media (`Hook\Attribute\Media\`)

| Attribute | WordPress hook |
|-----------|-----------------|
| `#[DeleteAttachmentAction]` | `delete_attachment` |
| `#[WpHandleUploadFilter]` | `wp_handle_upload` |
| `#[WpHandleUploadPrefilterFilter]` | `wp_handle_upload_prefilter` |
| `#[UploadMimesFilter]` | `upload_mimes` |
| `#[WpGenerateAttachmentMetadataFilter]` | `wp_generate_attachment_metadata` |
| `#[IntermediateSizesAdvancedFilter]` | `intermediate_image_sizes_advanced` |
| `#[WpImageEditorsFilter]` | `wp_image_editors` |
| `#[AjaxQueryAttachmentsArgsFilter]` | `ajax_query_attachments_args` |
| `#[MediaUploadTabsFilter]` | `media_upload_tabs` |
| `#[WpGetAttachmentImageAttributesFilter]` | `wp_get_attachment_image_attributes` |
| `#[GetAttachedFileFilter]` | `get_attached_file` |
| `#[WpGetAttachmentUrlFilter]` | `wp_get_attachment_url` |
| `#[WpGetAttachmentImageSrcFilter]` | `wp_get_attachment_image_src` |
| `#[WpCalculateImageSrcsetFilter]` | `wp_calculate_image_srcset` |
| `#[WpReadImageMetadataFilter]` | `wp_read_image_metadata` |
| `#[WpResourceHintsFilter]` | `wp_resource_hints` |

### Privacy (`Hook\Attribute\Privacy\`)

| Attribute | WordPress hook |
|-----------|-----------------|
| `#[WpPrivacyPersonalDataExportFileAction]` | `wp_privacy_personal_data_export_file` |
| `#[WpPrivacyPersonalDataExportFileCreatedAction]` | `wp_privacy_personal_data_export_file_created` |

### User (`Hook\Attribute\User\`)

| Attribute | WordPress hook |
|-----------|-----------------|
| `#[UserRegisterAction]` | `user_register` |
| `#[RegistrationErrorsFilter]` | `registration_errors` |
| `#[ProfileUpdateAction]` | `profile_update` |
| `#[ShowUserProfileAction]` | `show_user_profile` |
| `#[EditUserProfileAction]` | `edit_user_profile` |
| `#[PersonalOptionsUpdateAction]` | `personal_options_update` |
| `#[EditUserProfileUpdateAction]` | `edit_user_profile_update` |
| `#[DeleteUserAction]` | `delete_user` |
| `#[DeletedUserAction]` | `deleted_user` |
| `#[RemoveUserFromBlogAction]` | `remove_user_from_blog` |

### Role (`Hook\Attribute\Role\`)

| Attribute | WordPress hook |
|-----------|-----------------|
| `#[UserHasCapFilter]` | `user_has_cap` |
| `#[MapMetaCapFilter]` | `map_meta_cap` |
| `#[SetUserRoleAction]` | `set_user_role` |
| `#[GrantSuperAdminAction]` | `grant_super_admin` |
| `#[RevokeSuperAdminAction]` | `revoke_super_admin` |

### Plugin (`Hook\Attribute\Plugin\`)

| Attribute | Additional parameters | WordPress hook |
|-----------|--------------|-----------------|
| `#[NetworkPluginsLoadedAction]` | - | `network_plugins_loaded` |
| `#[MuPluginsLoadedAction]` | - | `muplugins_loaded` |
| `#[ActivatedPluginAction]` | - | `activated_plugin` |
| `#[DeactivatedPluginAction]` | - | `deactivated_plugin` |
| `#[PluginActionLinksFilter]` | `plugin: string` | `plugin_action_links_{plugin}` |
| `#[PluginRowMetaFilter]` | - | `plugin_row_meta` |
| `#[NetworkPluginActionLinksFilter]` | `plugin: string` | `network_admin_plugin_action_links_{plugin}` |
| `#[UpgraderProcessCompleteAction]` | - | `upgrader_process_complete` |
| `#[PreSetSiteTransientUpdatePluginsFilter]` | - | `pre_set_site_transient_update_plugins` |
| `#[PluginsApiFilter]` | - | `plugins_api` |
| `#[PluginLoadedAction]` | - | `plugin_loaded` |
| `#[AfterPluginRowAction]` | - | `after_plugin_row` |

### Theme (`Hook\Attribute\Theme\`)

| Attribute | WordPress hook |
|-----------|-----------------|
| `#[WpEnqueueScriptsAction]` | `wp_enqueue_scripts` |
| `#[WpPrintStylesAction]` | `wp_print_styles` |
| `#[WpPrintScriptsAction]` | `wp_print_scripts` |
| `#[WpHeadAction]` | `wp_head` |
| `#[WpFooterAction]` | `wp_footer` |
| `#[WpBodyOpenAction]` | `wp_body_open` |
| `#[CustomizeRegisterAction]` | `customize_register` |
| `#[CustomizePreviewInitAction]` | `customize_preview_init` |
| `#[BodyClassFilter]` | `body_class` |
| `#[PostClassFilter]` | `post_class` |
| `#[ScriptLoaderTagFilter]` | `script_loader_tag` |
| `#[StyleLoaderTagFilter]` | `style_loader_tag` |

### NavigationMenu (`Hook\Attribute\NavigationMenu\`)

| Attribute | WordPress hook |
|-----------|-----------------|
| `#[WpNavMenuArgsFilter]` | `wp_nav_menu_args` |
| `#[WpNavMenuItemsFilter]` | `wp_nav_menu_items` |
| `#[WpNavMenuObjectsFilter]` | `wp_nav_menu_objects` |
| `#[PreWpNavMenuFilter]` | `pre_wp_nav_menu` |
| `#[WpNavMenuItemCustomFieldsAction]` | `wp_nav_menu_item_custom_fields` |
| `#[WpUpdateNavMenuItemAction]` | `wp_update_nav_menu_item` |
| `#[NavMenuCssClassFilter]` | `nav_menu_css_class` |
| `#[NavMenuLinkAttributesFilter]` | `nav_menu_link_attributes` |
| `#[NavMenuItemIdFilter]` | `nav_menu_item_id` |
| `#[WpSetupNavMenuItemFilter]` | `wp_setup_nav_menu_item` |
| `#[WpCreateNavMenuAction]` | `wp_create_nav_menu` |
| `#[WpUpdateNavMenuAction]` | `wp_update_nav_menu` |
| `#[WpDeleteNavMenuAction]` | `wp_delete_nav_menu` |

### Feed (`Hook\Attribute\Feed\`)

| Attribute | WordPress hook |
|-----------|-----------------|
| `#[TheContentFeedFilter]` | `the_content_feed` |
| `#[TheExcerptRssFilter]` | `the_excerpt_rss` |
| `#[TheTitleRssFilter]` | `the_title_rss` |
| `#[RssChannelAction]` | `rss_channel` |
| `#[RssItemAction]` | `rss_item` |
| `#[Rss2HeadAction]` | `rss2_head` |
| `#[Rss2ItemAction]` | `rss2_item` |
| `#[AtomHeadAction]` | `atom_head` |
| `#[FeedContentTypeFilter]` | `feed_content_type` |
| `#[FeedLinksExtraFilter]` | `feed_links_extra` |
| `#[CommentFeedRssAction]` | `comment_feed_rss` |
| `#[AtomEntryAction]` | `atom_entry` |
| `#[Rss2NsAction]` | `rss2_ns` |
| `#[BloginfoRssFilter]` | `bloginfo_rss` |
| `#[FeedLinkFilter]` | `feed_link` |
| `#[SelfLinkFilter]` | `self_link` |

### OEmbed (`Hook\Attribute\OEmbed\`)

| Attribute | WordPress hook |
|-----------|-----------------|
| `#[OembedProvidersFilter]` | `oembed_providers` |
| `#[OembedWhitelistFilter]` | `oembed_whitelist` |
| `#[OembedFetchUrlFilter]` | `oembed_fetch_url` |
| `#[PreOembedResultFilter]` | `pre_oembed_result` |
| `#[OembedTtlFilter]` | `oembed_ttl` |
| `#[OembedResultFilter]` | `oembed_result` |
| `#[EmbedOembedHtmlFilter]` | `embed_oembed_html` |
| `#[OembedDataparseFilter]` | `oembed_dataparse` |
| `#[OembedDiscoveryLinksFilter]` | `oembed_discovery_links` |
| `#[OembedResponseDataFilter]` | `oembed_response_data` |
| `#[EmbedDefaultsFilter]` | `embed_defaults` |
| `#[EmbedHandlersFilter]` | `embed_handlers` |

### SiteHealth (`Hook\Attribute\SiteHealth\`)

| Attribute | WordPress hook |
|-----------|-----------------|
| `#[SiteHealthStatusFilter]` | `site_health_status` |
| `#[SiteHealthTestsFilter]` | `site_health_tests` |
| `#[SiteHealthNavigationTabsFilter]` | `site_health_navigation_tabs` |
| `#[SiteHealthDebugInfoFilter]` | `site_health_debug_info` |
| `#[PreSiteHealthCheckFilter]` | `pre_site_health_check` |
| `#[SiteHealthCheckCompleteAction]` | `site_health_check_complete` |
| `#[SiteHealthPhpVersionTestFilter]` | `site_health_php_version_test` |
| `#[SiteHealthSqlServerTestFilter]` | `site_health_sql_server_test` |
| `#[SiteHealthHttpsStatusTestFilter]` | `site_health_https_status_test` |
| `#[SiteHealthCronScheduleFilter]` | `site_health_cron_schedule` |
| `#[SiteHealthScheduledCheckAction]` | `site_health_scheduled_check` |

### DashboardWidget (`Hook\Attribute\DashboardWidget\`)

| Attribute | Additional parameters | WordPress hook |
|-----------|--------------|-----------------|
| `#[WpDashboardSetupAction]` | - | `wp_dashboard_setup` |
| `#[WpNetworkDashboardSetupAction]` | - | `wp_network_dashboard_setup` |
| `#[UpdateUserOptionAction]` | `option: string` | `update_user_option` |
| `#[ActivityBoxEndAction]` | - | `activity_box_end` |
| `#[DashboardGlanceItemsFilter]` | - | `dashboard_glance_items` |

### Setting (`Hook\Attribute\Setting\`)

| Attribute | Additional parameters | WordPress hook |
|-----------|--------------|-----------------|
| `#[SettingsPageAction]` | `page: string` | `settings_page_{page}` |
| `#[SettingsErrorsAction]` | - | `settings_errors` |

### Comment (`Hook\Attribute\Comment\`)

| Attribute | WordPress hook |
|-----------|-----------------|
| `#[PreCommentApprovedFilter]` | `pre_comment_approved` |
| `#[CommentPostAction]` | `comment_post` |
| `#[EditCommentAction]` | `edit_comment` |
| `#[DeleteCommentAction]` | `delete_comment` |
| `#[TransitionCommentStatusAction]` | `transition_comment_status` |
| `#[WpInsertCommentAction]` | `wp_insert_comment` |

### Shortcode (`Hook\Attribute\Shortcode\`)

| Attribute | Additional parameters | WordPress hook |
|-----------|--------------|-----------------|
| `#[ShortcodeAttsFilter]` | `shortcode: string` | `shortcode_atts_{shortcode}` |
| `#[DoShortcodeTagFilter]` | - | `do_shortcode_tag` |
| `#[PreDoShortcodeTagFilter]` | - | `pre_do_shortcode_tag` |
| `#[NoTexturizeShortcodesFilter]` | - | `no_texturize_shortcodes` |
| `#[StripShortcodesTagNamesFilter]` | - | `strip_shortcodes_tag_names` |

### Translation (`Hook\Attribute\Translation\`)

| Attribute | WordPress hook |
|-----------|-----------------|
| `#[LoadTextdomainAction]` | `load_textdomain` |
| `#[UnloadTextdomainAction]` | `unload_textdomain` |
| `#[GettextFilter]` | `gettext` |
| `#[LocaleFilter]` | `locale` |
| `#[DetermineLocaleFilter]` | `determine_locale` |
