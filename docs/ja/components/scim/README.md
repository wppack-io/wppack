# Scim

[English](../../../components/scim/README.md) | 日本語

Microsoft Entra ID、Okta、OneLogin などの IdP から、WordPress のユーザーとグループを自動的に作成、更新、無効化するコンポーネントです。SCIM 2.0（RFC 7643、RFC 7644）の API を、WordPress の REST API として提供します。

```mermaid
flowchart LR
    idp["IdP"] -->|"SCIM 2.0<br/>Bearer トークン"| api["/wp-json/scim/v2/"]
    api -->|"Users"| user["WordPress のユーザー"]
    api -->|"Groups"| role["WordPress のロール"]
```

設定画面と環境変数で設定する場合は、[SCIM プラグイン](../../plugins/scim-plugin.md)を使用してください。このページの設定は、独自のプラグインに組み込む場合に必要です。

## 目的別の案内

| 目的 | ページ |
|---|---|
| SCIM のエンドポイントを追加する | このページの[最初のエンドポイントを設定する](#最初のエンドポイントを設定する) |
| ユーザーの削除を許可する、作成時のロールを変更する | このページの[動作を変更する](#動作を変更する) |
| ユーザーとグループの API、無効化の動作を調べる | [ユーザーとグループ](resources.md) |
| 属性の保存先を調べる、独自の属性を保存する | [属性](attributes.md) |
| 一覧を条件で絞り込む | [フィルター](filters.md) |
| 属性やメンバーを部分的に更新する | [PATCH](patch.md) |
| 作成や無効化のときに処理を実行する | [イベント](events.md) |
| 認証の流れ、サービス、セキュリティ対策を調べる | [リファレンス](reference.md) |

## インストール

```bash
composer require wppack/scim
```

## 最初のエンドポイントを設定する

### 1. コンテナを作成する

サービスは DI コンテナで組み立てます。`$token` は、IdP に設定する Bearer トークンです。

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\EventDispatcher\DependencyInjection\EventDispatcherServiceProvider;
use WPPack\Component\EventDispatcher\DependencyInjection\RegisterEventListenersPass;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Rest\DependencyInjection\RegisterRestControllersPass;
use WPPack\Component\Rest\DependencyInjection\RestServiceProvider;
use WPPack\Component\Rest\RestRegistry;
use WPPack\Component\Scim\Authentication\ScimBearerAuthenticator;
use WPPack\Component\Scim\DependencyInjection\ScimServiceProvider;
use WPPack\Component\Security\Authentication\AuthenticationManager;
use WPPack\Component\Security\DependencyInjection\RegisterAuthenticatorsPass;
use WPPack\Component\Security\DependencyInjection\RegisterVotersPass;
use WPPack\Component\Security\DependencyInjection\SecurityServiceProvider;

$builder = new ContainerBuilder();
$builder->register(Request::class)
    ->setFactory([Request::class, 'createFromGlobals']);

$builder->addServiceProvider(new EventDispatcherServiceProvider());
$builder->addServiceProvider(new SecurityServiceProvider());
$builder->addServiceProvider(new RestServiceProvider());
$builder->addServiceProvider(new ScimServiceProvider());

$builder->register(ScimBearerAuthenticator::class)
    ->addArgument($token)
    ->addTag('security.authenticator');

$builder->addCompilerPass(new RegisterAuthenticatorsPass());
$builder->addCompilerPass(new RegisterVotersPass());
$builder->addCompilerPass(new RegisterEventListenersPass());
$builder->addCompilerPass(new RegisterRestControllersPass());
```

`RestServiceProvider` は、`SecurityServiceProvider` より後に追加してください。

### 2. WordPress に登録する

```php
$container = $builder->compile();

// Bearer トークンの認証を登録する
$container->get(AuthenticationManager::class)->register();

// エンドポイントを登録する
$container->get(RestRegistry::class);
```

IdP には、SCIM のベース URL として `https://example.com/wp-json/scim/v2` を設定します。

## 動作を変更する

コントローラーの引数で、動作を変更します。

```php
use WPPack\Component\Scim\Controller\UserController;

$builder->findDefinition(UserController::class)
    ->setArgument('$baseUrl', rtrim(rest_url(), '/'))
    ->setArgument('$defaultRole', 'author')
    ->setArgument('$allowUserDeletion', true);
```

| 引数 | デフォルト | コントローラー | 説明 |
|---|---|---|---|
| `maxResults` | `100` | `UserController`、`GroupController` | 一覧で返す件数の上限 |
| `baseUrl` | `''` | すべて | レスポンスの `meta.location` などに使用する REST API の URL（`rest_url()` の末尾のスラッシュを除いたもの） |
| `defaultRole` | `'subscriber'` | `UserController` | 作成したユーザーと、ロールのない状態で再有効化したユーザーに付与するロール |
| `allowUserDeletion` | `false` | `UserController` | `true` の場合は DELETE でユーザーを削除し、`false` の場合は無効化する |
| `autoProvision` | `true` | `UserController` | `false` の場合は、ユーザーの作成を 403 で拒否する |
| `allowGroupManagement` | `true` | `GroupController` | `false` の場合は、グループの作成、置換、更新、削除を 403 で拒否する |

### 認証の対象のパスを変更する

REST API のプレフィックスを `rest_url_prefix` フィルターで変更しているサイトでは、`ScimBearerAuthenticator` の `pathPrefix` を指定します。

```php
use WPPack\Component\Scim\Authentication\ScimBearerAuthenticator;

$authenticator = new ScimBearerAuthenticator(
    bearerToken: $token,
    pathPrefix: '/wp-json/scim/v2', // デフォルト
);
```

`pathPrefix` は、サイトのディレクトリを除いたパスと比較されます。そのため、`https://example.com/blog` のようなサブディレクトリのサイトでも、デフォルトのまま使用できます。空のトークンを渡すと、`InvalidArgumentException` がスローされます。

## マルチサイトで使用する

リポジトリに [Site](../site/README.md) コンポーネントのサービスを渡します。渡さない場合、ロールの操作とユーザーの無効化の対象は、現在のサイトだけになります。

```php
use WPPack\Component\DependencyInjection\Reference;
use WPPack\Component\Scim\Repository\ScimGroupRepository;
use WPPack\Component\Scim\Repository\ScimUserRepository;
use WPPack\Component\Site\BlogSwitcher;
use WPPack\Component\Site\SiteRepository;

$builder->register(BlogSwitcher::class);
$builder->register(SiteRepository::class);

foreach ([ScimUserRepository::class, ScimGroupRepository::class] as $repository) {
    $builder->findDefinition($repository)
        ->setArgument('$blogSwitcher', new Reference(BlogSwitcher::class))
        ->setArgument('$siteRepository', new Reference(SiteRepository::class));
}
```

マルチサイトでの動作は、[ユーザーとグループ](resources.md#マルチサイトでの動作)を参照してください。
