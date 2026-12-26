# Security

[English](../../../components/security/README.md) | 日本語

ログイン（認証）と権限の確認（認可）を扱うコンポーネントです。たとえば、投稿を編集できるユーザーだけに処理を許可する、API キーで REST API を利用できるようにする、Google や社内の IdP でログインできるようにする、といった要件に対応します。

- **認可**: ケイパビリティ、ロール、独自の条件を、同じメソッドで確認します。
- **認証**: 独自のログイン方式をクラスとして定義し、WordPress のログイン処理に追加します。
- **SSO とパスキー**: OAuth 2.0 / OpenID Connect、SAML 2.0、パスキーに、追加のパッケージで対応します。

## 目的別の案内

| 目的 | ページ |
|---|---|
| ユーザーの権限を確認する | このページの[最初の権限チェックを追加する](#最初の権限チェックを追加する) |
| 独自の条件で許可・拒否を判定する、マルチサイトで確認する | [認可](authorization.md) |
| 独自のログインフォームや API の認証を追加する | [認証](authentication.md) |
| Google、Microsoft Entra ID、GitHub などでログインする | [OAuth / OpenID Connect](oauth/README.md) |
| Okta などの SAML 対応 IdP でログインする | [SAML](saml/README.md) |
| パスキー（指紋、顔、セキュリティキー）でログインする | [パスキー](passkey/README.md) |
| 処理の順序、クラス、フック、セキュリティ対策を調べる | [リファレンス](reference.md) |

## インストール

```bash
composer require wppack/security wppack/dependency-injection
```

## 最初の権限チェックを追加する

### 1. コンテナを作成する

サービスは DI コンテナで組み立てます。次のコードを、プラグインの読み込み時に実行します。

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\EventDispatcher\DependencyInjection\EventDispatcherServiceProvider;
use WPPack\Component\EventDispatcher\DependencyInjection\RegisterEventListenersPass;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Security\Authentication\AuthenticationManager;
use WPPack\Component\Security\DependencyInjection\RegisterAuthenticatorsPass;
use WPPack\Component\Security\DependencyInjection\RegisterVotersPass;
use WPPack\Component\Security\DependencyInjection\SecurityServiceProvider;
use WPPack\Component\Security\Security;

$builder = new ContainerBuilder();
$builder->register(Request::class)
    ->setFactory([Request::class, 'createFromGlobals']);

$builder->addServiceProvider(new EventDispatcherServiceProvider());
$builder->addServiceProvider(new SecurityServiceProvider());

$builder->addCompilerPass(new RegisterAuthenticatorsPass());
$builder->addCompilerPass(new RegisterVotersPass());
$builder->addCompilerPass(new RegisterEventListenersPass());

$container = $builder->compile();
$container->get(AuthenticationManager::class)->register();

$security = $container->get(Security::class);
```

`AuthenticationManager::register()` は、WordPress の `authenticate` フィルターと `determine_current_user` フィルターに認証処理を登録します。

### 2. 権限を確認する

```php
add_action('admin_post_publish_report', static function () use ($security): void {
    // 権限がない場合は AccessDeniedException がスローされる
    $security->denyAccessUnlessGranted('publish_posts');

    // 真偽値で受け取る場合
    if ($security->isGranted('ROLE_ADMINISTRATOR')) {
        // 管理者だけの処理
    }

    $user = $security->getUser(); // \WP_User。ログインしていない場合は null
});
```

WordPress の標準のログインで認証されたユーザーも対象です。ログイン方法を変更する必要はありません。Routing、Rest、Ajax のコントローラーで例外がスローされた場合は、403 のレスポンスになります。

## ログイン方法の選択

| | OAuth / OpenID Connect | SAML | パスキー |
|---|---|---|---|
| 用途 | 外部サービスのアカウント、または OIDC に対応した IdP でのログイン | SAML で運用している社内 IdP でのログイン | パスワードを使用しないログイン |
| 外部の IdP | 必要 | 必要 | 不要 |
| パッケージ | `wppack/oauth-security` | `wppack/saml-security` | `wppack/passkey-security` |
| 設定画面付きのプラグイン | [OAuth Login](../../plugins/oauth-login-plugin.md) | [SAML Login](../../plugins/saml-login-plugin.md) | [Passkey Login](../../plugins/passkey-login-plugin.md) |

既存のサイトにログイン方法を追加する場合は、プラグインを推奨します。パッケージを直接使用するのは、独自のプラグインに組み込む場合です。IdP が OIDC と SAML の両方に対応していて、特別な要件がない場合は、設定項目の少ない OIDC を推奨します。

## 動作条件

- PHP 8.2 以上、WordPress 7.2 以上
- `wppack/event-dispatcher`、`wppack/http-foundation`、`wppack/role`、`wppack/site`、`wppack/user`（自動的にインストールされます）
- `wppack/dependency-injection`（コンテナで組み立てる場合）
