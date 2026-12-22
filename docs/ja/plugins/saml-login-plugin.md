# SamlLoginPlugin

[English](../../plugins/saml-login-plugin.md) | 日本語

SAML 2.0 SSO 認証を WordPress に統合するプラグイン。`wppack/saml-security` コンポーネントを利用し、定数・環境変数・管理画面による設定・DI コンテナ統合・ルーティングを提供する。

## 概要

SamlLoginPlugin は `wppack/saml-security` の SAML 認証機能を WordPress プラグインとして使えるようにするパッケージです:

- **SSO 統合**: wp-login.php に SSO ログインボタンを追加、または IdP ログインに置き換え（`SAML_SSO_ONLY`）
- **設定**: `wp-config.php` の `define()`、環境変数、または管理画面で設定
- **JIT プロビジョニング**: SAML 属性から WordPress ユーザーを自動作成
- **アカウントの紐付け**: 既存ユーザーを、ログイン時またはプロフィール画面で SAML アカウントに紐付け
- **SP メタデータ**: `/saml/metadata` で SP メタデータ XML を自動公開
- **SLO 対応**: Single Logout（IdP-Initiated / SP-Initiated）

## アーキテクチャ

### パッケージ構成

```
wppack/security          ← 認証基盤（AuthenticationManager, AuthenticatorInterface）
    ↑
wppack/saml-security     ← SAML 2.0 実装（SamlAuthenticator, SamlEntryPoint, ...）
    ↑
wppack/saml-login-plugin ← WordPress 統合（DI, ルーティング, 設定）
```

### レイヤー構成

```
src/Plugin/SamlLoginPlugin/
├── wppack-saml-login.php                        ← Bootstrap（Kernel::registerPlugin）
├── src/
│   ├── SamlLoginPlugin.php                      ← PluginInterface 実装
│   ├── SamlLoginForm.php                        ← ログインフォーム（ボタン、SSO のみのリダイレクト）
│   ├── SamlAccountLinks.php                     ← プロフィール画面の紐付け・解除
│   ├── Admin/
│   │   ├── SamlLoginSettingsPage.php            ← 設定ページ
│   │   └── SamlLoginSettingsController.php      ← 設定 REST API
│   ├── Configuration/
│   │   └── SamlLoginConfiguration.php           ← 設定 VO（定数 / オプション / 環境変数）
│   └── DependencyInjection/
│       └── SamlLoginPluginServiceProvider.php   ← サービス登録
└── tests/
```

エンドポイントのコントローラー（`SamlMetadataController`、`SamlAcsController`、`SamlSloController`）は `wppack/saml-security` にあります。

### 認証フロー

#### SP-Initiated SSO

```
┌─ ブラウザ ─────────────────────────────────────┐
│                                                │
│  1. /wp-login.php にアクセス                    │
│     → ログインボタン（SSO のみなら自動）で       │
│       SamlEntryPoint が IdP SSO URL へ送る      │
│                                                │
│  2. IdP で認証（ユーザー名/パスワード入力）      │
│                                                │
│  3. IdP が /saml/acs に SAMLResponse を POST    │
│     → SamlAcsController                        │
│     → AuthenticationManager                    │
│     → SamlAuthenticator::authenticate()        │
│     → SamlUserResolver::resolveUser()          │
│     → セッション確立、リダイレクト               │
│                                                │
└────────────────────────────────────────────────┘
```

#### IdP-Initiated SSO

```
┌─ ブラウザ ─────────────────────────────────────┐
│                                                │
│  1. IdP ポータルから WordPress アプリをクリック   │
│                                                │
│  2. IdP が /saml/acs に SAMLResponse を POST    │
│     → この Response ではログインさせず、       │
│       SP-Initiated SSO を始め直す              │
│                                                │
└────────────────────────────────────────────────┘
```

#### Single Logout (SLO)

```
┌─ IdP-Initiated SLO ───────────────────────────┐
│                                                │
│  1. IdP が /saml/slo に SAMLRequest を GET     │
│     → SamlSloController                        │
│     → receiveLogoutRequest()（Issuer・署名・   │
│       有効期限を検証、失敗は 400）             │
│  2. NameID が現在のユーザーのものならログアウト │
│  3. LogoutResponse を IdP の SLO URL へ返す    │
│     （SLO URL がなければ home_url()）          │
│                                                │
└────────────────────────────────────────────────┘
```

SP-Initiated SLO では、SAML でログインしたユーザーが WordPress からログアウトすると、`SAML_IDP_SLO_URL` へ LogoutRequest を送ります。`SAML_IDP_SLO_URL` がなければ、WordPress からだけログアウトします。

## 依存パッケージ

| パッケージ | 用途 |
|-----------|------|
| wppack/saml-security | SAML 2.0 認証（SamlAuthenticator, SamlEntryPoint, SamlLogoutHandler） |
| wppack/security | 認証基盤（AuthenticationManager, AuthenticatorInterface） |
| wppack/event-dispatcher | イベントシステム（SamlResponseReceivedEvent） |
| wppack/dependency-injection | DI コンテナ |
| wppack/kernel | プラグインブートストラップ（PluginInterface） |

## 名前空間

```
WPPack\Plugin\SamlLoginPlugin\
```

## 設定

### 環境変数

`wp-config.php` で `define()` を使って設定します。環境変数（`$_ENV`, `getenv()`）にも対応。未設定の項目は管理画面（設定 → SAML ログイン）で設定できます。

優先順位: **定数 > オプション（マルチサイトではネットワークオプション） > 環境変数 > デフォルト**

#### 必須

| 変数 | 説明 |
|------|------|
| `SAML_IDP_ENTITY_ID` | IdP Entity ID |
| `SAML_IDP_SSO_URL` | IdP SSO エンドポイント URL |
| `SAML_IDP_X509_CERT` or `SAML_IDP_X509_CERT_FILE` | IdP 証明書（内容 or ファイルパス）。[X.509 証明書の設定](#x509-証明書の設定)を参照 |

#### オプション

| 変数 | デフォルト | 説明 |
|------|-----------|------|
| `SAML_IDP_SLO_URL` | `null` | IdP SLO URL（null = SLO 無効） |
| `SAML_SP_ENTITY_ID` | `home_url()`（マルチサイトではメインサイト） | SP Entity ID |
| `SAML_METADATA_PATH` | `/saml/metadata` | SP メタデータのパス |
| `SAML_ACS_PATH` | `/saml/acs` | ACS のパス |
| `SAML_SLO_PATH` | `/saml/slo` | SLO のパス |
| `SAML_SP_NAMEID_FORMAT` | `unspecified` | NameID フォーマット |
| `SAML_WANT_ASSERTIONS_SIGNED` | `true` | SP メタデータで Assertion の署名を求める（Response か Assertion の署名は常に必須） |
| `SAML_SSO_ONLY` | `false` | `true` の場合、wp-login.php を IdP ログインに置き換え、パスワードでのログインを断る（[既存ユーザーの紐付け](#既存ユーザーの紐付け)を参照） |
| `SAML_AUTO_PROVISION` | `false` | JIT プロビジョニング |
| `SAML_LINK_EXISTING_USERS` | `never` | ログインで既存ユーザーに NameID を結び付ける条件（`never` / `email`） |
| `SAML_EMAIL_ATTRIBUTE` | `email` | メールアドレス属性名 |
| `SAML_FIRST_NAME_ATTRIBUTE` | `firstName` | 名属性名 |
| `SAML_LAST_NAME_ATTRIBUTE` | `lastName` | 姓属性名 |
| `SAML_DISPLAY_NAME_ATTRIBUTE` | `displayName` | 表示名属性名 |

### X.509 証明書の設定

本番環境ではファイルパス指定を推奨:

```php
// ファイルパス（推奨）
define('SAML_IDP_X509_CERT_FILE', '/etc/saml/idp-cert.pem');

// 直接指定
define('SAML_IDP_X509_CERT', 'MIID...');
```

どちらの場合も、PEM（`-----BEGIN CERTIFICATE-----` と `-----END CERTIFICATE-----` の行を含む形式）でも、Base64 の本体だけでも指定できます。環境変数では、改行を `\n` と書けます。複数の証明書が入ったファイルでは、最初の1つを使います。

`SAML_IDP_X509_CERT`（定数・管理画面・環境変数のどれか）が設定されている場合は、`SAML_IDP_X509_CERT_FILE` より優先されます。

### NameID フォーマット

短縮名が使用可能:

| 短縮名 | URN |
|--------|-----|
| `emailAddress` | `urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress` |
| `persistent` | `urn:oasis:names:tc:SAML:2.0:nameid-format:persistent` |
| `transient` | `urn:oasis:names:tc:SAML:2.0:nameid-format:transient` |
| `unspecified` | `urn:oasis:names:tc:SAML:1.1:nameid-format:unspecified` |

完全な URN を直接指定することも可能です。

### マルチサイト

設定はネットワークオプション（`get_site_option` / `update_site_option`）に保存し、すべてのサイトで同じ設定を使います。マルチサイトで設定を変更できるのは `manage_network_options` 権限を持つユーザー（スーパー管理者）だけで、サイトの管理者（`manage_options`）は変更できません。サイトの管理者が自分のサイトに別の IdP を設定し、ネットワークのユーザー（スーパー管理者を含む）としてログインすることを防ぐためです。設定画面は、プラグインをネットワークで有効にしたかサイトごとに有効にしたかに関係なく、ネットワーク管理画面に置きます。シングルサイトでは、これまでどおり `wp_options` に保存し、サイトの管理画面から `manage_options` で変更できます。

ACS・SLO・メタデータの URL は、メインサイトの URL から作ります。IdP にはメインサイトの URL だけを登録します。別ドメインのサブサイトから始めたログインでは、メインサイトの ACS が Response をサブサイトの ACS へ転送します。

## IdP メタデータからの設定

`IdpMetadataParser` を使うと、IdP メタデータ XML から `IdpSettings`（Entity ID、SSO URL、SLO URL、証明書）を読み取れます。詳細は [saml-security のドキュメント](../components/security/saml-security.md#idp-メタデータの取り込み) を参照してください。

> [!NOTE]
> 設定画面には IdP メタデータの取り込みはありません。読み取った値を定数か設定画面で設定します。IdP に渡す SP メタデータは、設定画面の「SP メタデータをダウンロード」か `/saml/metadata` で取得できます。

## IdP 設定ガイド

### Keycloak

```php
// wp-config.php
define('SAML_IDP_ENTITY_ID', 'http://localhost:8081/realms/master');
define('SAML_IDP_SSO_URL', 'http://localhost:8081/realms/master/protocol/saml');
define('SAML_IDP_SLO_URL', 'http://localhost:8081/realms/master/protocol/saml');
define('SAML_IDP_X509_CERT_FILE', '/path/to/keycloak-cert.pem');
define('SAML_AUTO_PROVISION', true);
```

Keycloak 管理コンソールで:
1. Clients → Create → SAML Client
2. Client ID: `home_url()` と同じ値
3. Valid Redirect URIs: `https://your-site.com/saml/acs`
4. IDP Initiated SSO URL Name: 任意の名前

### Okta

```php
define('SAML_IDP_ENTITY_ID', 'http://www.okta.com/exk...');
define('SAML_IDP_SSO_URL', 'https://your-org.okta.com/app/.../sso/saml');
define('SAML_IDP_X509_CERT_FILE', '/path/to/okta-cert.pem');
```

### Azure AD (Entra ID)

```php
define('SAML_IDP_ENTITY_ID', 'https://sts.windows.net/{tenant-id}/');
define('SAML_IDP_SSO_URL', 'https://login.microsoftonline.com/{tenant-id}/saml2');
define('SAML_IDP_SLO_URL', 'https://login.microsoftonline.com/{tenant-id}/saml2');
define('SAML_IDP_X509_CERT_FILE', '/path/to/azure-cert.pem');
```

### Google Workspace

```php
define('SAML_IDP_ENTITY_ID', 'https://accounts.google.com/o/saml2?idpid=...');
define('SAML_IDP_SSO_URL', 'https://accounts.google.com/o/saml2/idp?idpid=...');
define('SAML_IDP_X509_CERT_FILE', '/path/to/google-cert.pem');
```

## ユーザープロビジョニング

### JIT プロビジョニング

`SAML_AUTO_PROVISION=true` を設定すると、IdP で認証済みの未登録ユーザーを自動作成します:

```php
define('SAML_AUTO_PROVISION', true);
```

SAML 属性から以下のユーザー情報が同期されます（新規作成時および既存ユーザーのログイン時）:
- `email` → `user_email`
- `firstName` → `first_name`
- `lastName` → `last_name`
- `displayName` → `display_name`

新規ユーザーのロールは、ログインを処理するサイトの「新規ユーザーのデフォルト権限グループ」です。SAML 属性に応じてロールを割り当てるには、[ロールプロビジョニングプラグイン](./role-provisioning-plugin.md)を使います。

### 既存ユーザーの紐付け

ログインで既存の WordPress ユーザー（NameID 未保存）に結び付けるかは、`SAML_LINK_EXISTING_USERS`（設定画面の「既存ユーザーとの連携」）で決めます。

| 値 | 動作 |
|---|---|
| `never`（既定） | ログインでは結び付けない。IdP から届いたメールアドレスやログイン名が既存ユーザーと一致すると認証エラーになる。ユーザーはログイン後にプロフィールで紐付ける |
| `email` | メールアドレスが一致すれば結び付ける。ログイン名の一致では結び付けない |

`email` は、IdP がメールアドレスとユーザー名を管理していて、既存ユーザーをまとめて SAML に移行する場合にだけ使ってください。SAML にはメールアドレスの確認済みを示す属性がないため、OAuth の `verified_email` に当たる設定はありません。

```php
define('SAML_LINK_EXISTING_USERS', 'email');
```

初回ログインで NameID が保存され、以降は NameID で解決します。別の NameID が保存済みのユーザーは紐付けません。

SCIM（[SCIM プラグイン](./scim-plugin.md)）で作られたユーザーは、NameID がそのログイン名（SCIM の `userName`）と同じなら、`never` でも紐付けます。どちらも IdP の管理者が決める値だからです。メールアドレスが一致するだけでは紐付けません。

> [!WARNING]
> SSO のみのサイト（`SAML_SSO_ONLY`）で `never` にすると、SSO を入れる前からいたユーザーは最初の SSO ログインで断られます。パスワードでもログインできないため、プロフィールから紐付けることもできません。SSO のみにする前にユーザーに紐付けてもらうか、IdP がメールアドレスとユーザー名を管理しているなら `email` にしてください。SCIM で作られたユーザーも、NameID とログイン名が違う構成（NameID がメールアドレスで、`userName` が別の値など）では同じです。

> [!NOTE]
> `SAML_SSO_ONLY` を有効にすると、`wp-login.php` への直接の送信、XML-RPC、ほかのプラグインのログインフォームを含め、ユーザー名とメールアドレスのどちらでもパスワードではログインできません。アプリケーションパスワード（REST API と XML-RPC）は使えます。IdP の障害などで入れなくなったときは、`wp-config.php` に `define('SAML_SSO_ONLY', false);` と書くと、設定画面の値より優先され、パスワードでログインできるようになります。復旧したらこの行を消してください。

### ログイン後の紐付け

ログイン中のユーザーは、プロフィール画面（`profile.php`）の「シングルサインオン」で SAML アカウントを紐付け・解除できます。「連携する」で IdP へ進み、認証後に、ログイン中のユーザーへ NameID を保存します。紐付けは開始したブラウザでだけ完了します。HTTPS のサイトが必要です。その SAML アカウントがほかのユーザーに紐付いている場合や、別の SAML アカウントが紐付いている場合は、プロフィールにエラーを表示します。「連携を解除」は保存した NameID を削除します。紐付けではログインし直しません。SSO のみのサイト（`SAML_SSO_ONLY`）では、紐付けがログイン手段になるため、「連携を解除」を表示しません。

#### 属性名のカスタマイズ

IdP の属性名がデフォルト値と異なる場合、定数または環境変数で変更できます:

```php
// Azure AD (Entra ID) の場合
define('SAML_EMAIL_ATTRIBUTE', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/emailaddress');
define('SAML_FIRST_NAME_ATTRIBUTE', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/givenname');
define('SAML_LAST_NAME_ATTRIBUTE', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/surname');
define('SAML_DISPLAY_NAME_ATTRIBUTE', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/name');
```

### カスタム属性マッピング

デフォルトの属性マッピングに加え、SAML 属性を WordPress ユーザーメタに保存できます。

`SamlUserAttributesMappedEvent` のリスナーで、保存するユーザーデータとユーザーメタを変更します。このイベントは、新規作成時と既存ユーザーのログイン時に発行されます。リスナーのクラスは DI コンテナにサービスとして登録してください。値はサニタイズされずに保存されるので、リスナーでサニタイズします:

```php
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\Security\Bridge\SAML\Event\SamlUserAttributesMappedEvent;

final class CustomSamlMapper
{
    #[AsEventListener]
    public function __invoke(SamlUserAttributesMappedEvent $event): void
    {
        $attrs = $event->getAttributes();
        $meta = $event->getUserMeta();

        // 複数属性を結合してメタに保存
        $dept = $attrs['department'][0] ?? '';
        $org = $attrs['organization'][0] ?? '';
        if ($dept !== '' && $org !== '') {
            $meta['org_department'] = sanitize_text_field($org . ' / ' . $dept);
            $event->setUserMeta($meta);
        }
    }
}
```

詳細は [saml-security のドキュメント](../components/security/saml-security.md#属性マッピングのカスタマイズ) を参照してください。

## セキュリティ考慮事項

- **証明書管理**: 本番では `SAML_IDP_X509_CERT_FILE` でファイルパスを指定。環境変数に証明書を直接格納する場合はシークレット管理サービスを利用
- **レスポンス検証**: Response または Assertion の署名を常に必須とします。Destination・Recipient が ACS URL、Audience が SP の EntityID、Issuer が IdP の EntityID であること、有効期限内であることを検証します
- **リプレイ防止**: 同じ Assertion では 1 回しかログインできません。InResponseTo は、この SP が発行した未使用のリクエスト ID である必要があります（ネットワーク全体で共有するサイトトランジェントに保存）
- **ログイン CSRF 対策**: Response は、そのログインを始めたブラウザでだけ受け付けます（Cookie `wppack_saml_binding`）。HTTPS でないサイトでは Cookie を使えないため結び付けず、この対策は効きません。IdP のアプリ一覧から始めるログイン（IdP 起点）は、届いた Response ではログインさせず、サイトからのログインを始め直します。IdP にログイン済みなら転送が 1 回増えるだけで、そのままログインできます
- **ログインボタン**: 「Login with SSO」ボタンは `wp-login.php?action=saml_login` を指し、押されたときに IdP への要求を作ります
- **既存ユーザーの紐付け**: `SAML_LINK_EXISTING_USERS=never`（デフォルト）。メールアドレスの一致だけで既存アカウントにログインさせません。ユーザーはログイン後にプロフィールで紐付けます
- **SLO**: 署名のない LogoutRequest は拒否します。`SAMLResponse` だけではログアウトしません
- **NameID バインディング**: ユーザーの NameID を `wp_usermeta` に保存し、NameID の変更によるなりすましを防止
- **SensitiveParameter**: 証明書は `#[\SensitiveParameter]` 属性でスタックトレースからの漏洩を防止
