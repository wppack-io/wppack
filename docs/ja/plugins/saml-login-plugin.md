# SamlLoginPlugin

[English](../../plugins/saml-login-plugin.md) | 日本語

Okta、Microsoft Entra ID、Google Workspace、Keycloak などの IdP のアカウントで、WordPress に SAML 2.0 でログインできるようにするプラグインです。ログイン画面にボタンを追加するか、ログイン画面を IdP に置き換えます。

```mermaid
sequenceDiagram
    actor B as ブラウザ
    participant W as WordPress
    participant I as IdP

    B->>W: ログイン画面のボタンを選択
    W->>B: IdP へリダイレクト
    B->>I: ログイン
    I->>B: 署名付きの Response を返す
    B->>W: /saml/acs へ POST
    W->>B: ログインして元のページへ戻る
```

| 目的 | ページ |
|---|---|
| IdP と接続する | [セットアップ](#セットアップ) |
| 設定項目を調べる | [設定項目](#設定項目) |
| 既存ユーザーを IdP のアカウントに紐付ける | [既存ユーザーの紐付け](#既存ユーザーの紐付け) |
| ユーザーを自動で作成する | [ユーザーの自動作成](#ユーザーの自動作成) |
| パスワードでのログインを無効にする | [SSO 専用モード](#sso-専用モード) |
| IdP からもログアウトする | [シングルログアウト](#シングルログアウト) |
| ロールを割り当てる | [RoleProvisioningPlugin](role-provisioning-plugin.md) |

## セットアップ

PHP 8.2 以降と WordPress 7.2 以降が必要です。本番環境では HTTPS を使用してください。

```bash
composer require wppack/saml-login-plugin
```

### 1. IdP に WordPress を登録する

IdP の管理画面で SAML アプリケーションを作成し、次の値を登録します。マルチサイトでは、メインサイトの URL を使用します。

| 項目 | 値 |
|---|---|
| ACS URL | `https://example.com/saml/acs` |
| エンティティ ID | `https://example.com`（`home_url()` の値） |
| SP メタデータ | `https://example.com/saml/metadata`。設定画面の **SP メタデータをダウンロード**でも取得できる |

SP メタデータは、手順 2 の設定後に取得できます。Okta、Microsoft Entra ID、Google Workspace で登録する場所は、[IdP の設定](../components/security/saml/identity-providers.md)を参照してください。Keycloak では、次のように登録します。

1. **Clients** で、種類が SAML のクライアントを作成します。
2. **Client ID** に `home_url()` の値を指定します。
3. **Valid Redirect URIs** に `https://example.com/saml/acs` を指定します。
4. **IDP Initiated SSO URL Name** に任意の名前を指定します。

### 2. IdP の情報を設定する

プラグインを有効化し、**設定 > SAML ログイン**で、IdP のエンティティ ID、SSO URL、X.509 証明書を保存します。定数または環境変数でも設定できます。

```php
// wp-config.php
define('SAML_IDP_ENTITY_ID', 'http://www.okta.com/exk...');
define('SAML_IDP_SSO_URL', 'https://your-org.okta.com/app/.../sso/saml');
define('SAML_IDP_X509_CERT_FILE', '/etc/saml/idp-cert.pem');
```

| IdP | `SAML_IDP_ENTITY_ID` | `SAML_IDP_SSO_URL` | `SAML_IDP_SLO_URL` |
|---|---|---|---|
| Okta | `http://www.okta.com/exk...` | `https://your-org.okta.com/app/.../sso/saml` | — |
| Microsoft Entra ID | `https://sts.windows.net/{tenant-id}/` | `https://login.microsoftonline.com/{tenant-id}/saml2` | SSO URL と同じ |
| Google Workspace | `https://accounts.google.com/o/saml2?idpid=...` | `https://accounts.google.com/o/saml2/idp?idpid=...` | — |
| Keycloak | `https://keycloak.example.com/realms/master` | `https://keycloak.example.com/realms/master/protocol/saml` | SSO URL と同じ |

IdP のメタデータ（XML）は、設定画面では取り込めません。コードで値を読み取る場合は、[`IdpMetadataParser`](../components/security/saml/identity-providers.md#idp-メタデータの取り込み) を使用します。

### 3. ユーザーを決定する方法を設定する

既定の設定では、ユーザーの自動作成も、既存ユーザーへの紐付けも行いません。[既存ユーザーの紐付け](#既存ユーザーの紐付け)と[ユーザーの自動作成](#ユーザーの自動作成)を参照して設定してください。

## 設定項目

優先順位は、定数、環境変数、管理画面の設定、デフォルトの順です。定数または環境変数で設定した項目は、管理画面では変更できません。

| 管理画面の項目 | 定数・環境変数 | デフォルト | 内容 |
|---|---|---|---|
| エンティティ ID（IdP） | `SAML_IDP_ENTITY_ID` | （必須） | IdP のエンティティ ID |
| SSO URL | `SAML_IDP_SSO_URL` | （必須） | IdP の SSO の URL |
| X.509 証明書 | `SAML_IDP_X509_CERT` | （必須） | IdP の[証明書](#証明書) |
| — | `SAML_IDP_X509_CERT_FILE` | — | 証明書のファイルのパス |
| シングルログアウト URL | `SAML_IDP_SLO_URL` | — | IdP の[シングルログアウト](#シングルログアウト)の URL |
| エンティティ ID（SP） | `SAML_SP_ENTITY_ID` | `home_url()` | WordPress のエンティティ ID。マルチサイトでは、メインサイトの URL がデフォルトになる |
| メタデータパス | `SAML_METADATA_PATH` | `/saml/metadata` | SP メタデータのパス |
| ACS パス | `SAML_ACS_PATH` | `/saml/acs` | Response を受信するパス |
| SLO パス | `SAML_SLO_PATH` | `/saml/slo` | シングルログアウトのパス |
| NameID フォーマット | `SAML_SP_NAMEID_FORMAT` | `unspecified` | [NameID の形式](#nameid-の形式) |
| 署名付きアサーションを要求 | `SAML_WANT_ASSERTIONS_SIGNED` | `true` | SP メタデータで、Assertion の署名を IdP に要求する。Response または Assertion の署名は、この値にかかわらず必須 |
| ユーザーの自動作成 | `SAML_AUTO_PROVISION` | `false` | [ユーザーの自動作成](#ユーザーの自動作成) |
| 既存ユーザーとの連携 | `SAML_LINK_EXISTING_USERS` | `never` | [既存ユーザーの紐付け](#既存ユーザーの紐付け)（`never`、`email`） |
| メール属性 | `SAML_EMAIL_ATTRIBUTE` | `email` | メールアドレスの属性名 |
| 名属性 | `SAML_FIRST_NAME_ATTRIBUTE` | `firstName` | 名の属性名 |
| 姓属性 | `SAML_LAST_NAME_ATTRIBUTE` | `lastName` | 姓の属性名 |
| 表示名属性 | `SAML_DISPLAY_NAME_ATTRIBUTE` | `displayName` | 表示名の属性名 |
| SSO 専用モード | `SAML_SSO_ONLY` | `false` | [ログイン画面を IdP に置き換える](#sso-専用モード) |

### 証明書

本番環境では、`SAML_IDP_X509_CERT_FILE` でファイルのパスを指定することを推奨します。環境変数に証明書を直接設定する場合は、シークレット管理サービスを使用してください。

- PEM 形式と、その Base64 の本体だけの形式に対応しています。
- 環境変数では、改行を `\n` と記述できます。
- ファイルに複数の証明書がある場合は、最初の証明書を使用します。
- `SAML_IDP_X509_CERT` または管理画面の証明書がある場合は、`SAML_IDP_X509_CERT_FILE` を使用しません。

### NameID の形式

次の短縮名、または完全な URN を指定します。

| 短縮名 | URN |
|---|---|
| `emailAddress` | `urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress` |
| `persistent` | `urn:oasis:names:tc:SAML:2.0:nameid-format:persistent` |
| `transient` | `urn:oasis:names:tc:SAML:2.0:nameid-format:transient` |
| `unspecified` | `urn:oasis:names:tc:SAML:1.1:nameid-format:unspecified` |

### 属性名

IdP の属性名がデフォルトと異なる場合に変更します。Microsoft Entra ID の例です。

```php
define('SAML_EMAIL_ATTRIBUTE', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/emailaddress');
define('SAML_FIRST_NAME_ATTRIBUTE', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/givenname');
define('SAML_LAST_NAME_ATTRIBUTE', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/surname');
define('SAML_DISPLAY_NAME_ATTRIBUTE', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/name');
```

### マルチサイト

設定画面はネットワーク管理画面にあり、すべてのサイトで同じ設定を使用します。変更には `manage_options` 権限に加えて `manage_network_options` 権限が必要です。サイトの管理者が別の IdP を設定し、ネットワークのほかのユーザーとしてログインすることを防止するためです。

IdP に登録するのは、メインサイトの URL だけです。別のドメインのサブサイトから開始したログインでは、メインサイトが Response を[サブサイトへ転送](../components/security/saml/reference.md#マルチサイト)します。

## 既存ユーザーの紐付け

最初のログイン時に、IdP の利用者の識別子（NameID）を WordPress のユーザーに保存します。以降は、NameID でユーザーを決定します。

メールアドレスが一致する既存ユーザーに紐付けるかどうかを、**既存ユーザーとの連携**（`SAML_LINK_EXISTING_USERS`）で設定します。

| 値 | 動作 |
|---|---|
| `never`（デフォルト） | 紐付けない。メールアドレスまたはログイン名が既存ユーザーと一致する場合、ログインは失敗する。ユーザーは[プロフィール画面](#プロフィール画面で紐付ける)で紐付ける |
| `email` | メールアドレスが一致すれば紐付ける。ログイン名の一致では紐付けない |

`email` は、IdP がメールアドレスとユーザー名を管理している場合にだけ指定してください。SAML には、メールアドレスが確認済みかどうかを示す属性がありません。

別の NameID が保存されているユーザーには紐付けません。

### SCIM で作成したユーザー

[ScimPlugin](scim-plugin.md) で作成したユーザーは、ログイン名（SCIM の `userName`）が NameID と一致すれば、`never` でも紐付けます。どちらも IdP の管理者が決定する値であるためです。メールアドレスだけの一致では紐付けません。

### プロフィール画面で紐付ける

ログイン中のユーザーは、プロフィール画面の**シングルサインオン**で、**連携する**または**連携を解除**を選択します。

- **連携する**を選択すると IdP へ移動し、認証後に、ログイン中のユーザーへ NameID を保存します。サイトが HTTPS であることと、同じブラウザで完了することが必要です。
- ほかのユーザーに紐付いているアカウントを指定した場合と、すでに別のアカウントが紐付いている場合は、エラーを表示します。
- SSO 専用モードでは、紐付けがログイン手段になるため、**連携を解除**は表示されません。

## ユーザーの自動作成

**ユーザーの自動作成**（`SAML_AUTO_PROVISION`）を有効にすると、IdP で認証した利用者に該当するユーザーがいない場合に作成します。

ロールは、ログインを処理するサイトの「新規ユーザーのデフォルト権限グループ」です。属性に応じて割り当てる場合は、[RoleProvisioningPlugin](role-provisioning-plugin.md) を使用します。

メールアドレス、名、姓、表示名は、作成時と、既存ユーザーのログインのたびに IdP の値で更新します。ほかの属性をユーザーメタに保存する場合は、[`SamlUserAttributesMappedEvent` のリスナー](../components/security/saml/users.md#保存前に変更する)を作成し、独自のプラグインの `register()` でサービスとして登録します。リスナーで追加した値はサニタイズされないため、リスナーでサニタイズしてください。

```php
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\Security\Bridge\SAML\Event\SamlUserAttributesMappedEvent;

final class CustomSamlMapper
{
    #[AsEventListener]
    public function __invoke(SamlUserAttributesMappedEvent $event): void
    {
        $attributes = $event->getAttributes();
        $meta = $event->getUserMeta();

        // 複数の属性を結合して保存する
        $department = $attributes['department'][0] ?? '';
        $organization = $attributes['organization'][0] ?? '';
        if ($department !== '' && $organization !== '') {
            $meta['org_department'] = sanitize_text_field($organization . ' / ' . $department);
            $event->setUserMeta($meta);
        }
    }
}
```

## SSO 専用モード

**SSO 専用モード**（`SAML_SSO_ONLY`）を有効にすると、`wp-login.php` を開いたときに IdP へ移動します。パスワードでのログインは、`wp-login.php` への直接の送信、XML-RPC、ほかのプラグインのログインフォームを含めて無効になります。アプリケーションパスワード（REST API と XML-RPC）は使用できます。

> [!WARNING]
> **既存ユーザーとの連携**が `never` の場合、紐付いていない既存ユーザーはログインできなくなり、プロフィール画面で紐付けることもできません。有効にする前に、ユーザーに紐付けを依頼するか、IdP がメールアドレスとユーザー名を管理している場合は `email` に変更してください。SCIM で作成したユーザーも、NameID とログイン名が異なる場合は同じです。

IdP の障害などでログインできない場合は、`wp-config.php` に次の行を追加すると、パスワードでログインできます。管理画面の設定より優先されます。復旧後に削除してください。

```php
define('SAML_SSO_ONLY', false);
```

## シングルログアウト

`SAML_IDP_SLO_URL` を設定すると、SAML でログインしたユーザーが WordPress からログアウトしたときに、IdP からもログアウトします。設定しない場合は、WordPress からだけログアウトします。

IdP でログアウトしたときは、IdP が `/saml/slo` に送信した要求の署名を検証し、WordPress からもログアウトします。IdP に、`https://example.com/saml/slo` をシングルログアウトの URL として登録してください。

## 内部構成

SAML の処理は [saml-security](../components/security/saml/README.md) が行い、プラグインは設定画面、ログインフォームのボタン、プロフィール画面の紐付け、ルートの登録を提供します。

| パス | メソッド | 内容 |
|---|---|---|
| `/saml/metadata` | GET | SP メタデータ |
| `/saml/acs` | POST | Response の受信 |
| `/saml/slo` | GET | シングルログアウト |
| `/wp-login.php?action=saml_login` | GET | ログインの開始。ログイン画面のボタンのリンク先 |
| `/wp-json/wppack/v1/saml-login/settings` | GET、POST | 設定の取得と保存 |
| `/wp-json/wppack/v1/saml-login/metadata` | GET | SP メタデータのダウンロード |

設定は、ネットワークオプション `wppack_saml_login`（シングルサイトでは `wp_options`）に保存します。

IdP のアプリ一覧から開始したログインでは、受け取った Response を使用せず、[WordPress からログインを開始し直します](../components/security/saml/README.md#idp-のアプリ一覧からログインする)。

## 関連ドキュメント

- [IdP の設定](../components/security/saml/identity-providers.md)
- [SAML のユーザー](../components/security/saml/users.md): ユーザーの決定方法、属性の保存
- [SAML リファレンス](../components/security/saml/reference.md): 認証の流れ、イベントとフック、セキュリティ対策
