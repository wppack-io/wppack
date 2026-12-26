# ScimPlugin

[English](../../plugins/scim-plugin.md) | 日本語

Microsoft Entra ID、Okta、OneLogin などの IdP から、WordPress のユーザーとグループを自動的に作成、更新、無効化できるようにするプラグインです。IdP に登録する SCIM 2.0 のエンドポイントを提供します。

```mermaid
flowchart LR
    idp["IdP"] -->|"SCIM 2.0<br/>Bearer トークン"| api["/wp-json/scim/v2/"]
    api -->|"Users"| user["WordPress のユーザー"]
    api -->|"Groups"| role["WordPress のロール"]
```

| 目的 | ページ |
|---|---|
| IdP と接続する | [セットアップ](#セットアップ) |
| 設定項目を調べる | [設定項目](#設定項目) |
| 無効化やグループの動作を確認する | [ユーザーとグループの動作](#ユーザーとグループの動作) |
| SSO と組み合わせる | [SSO との併用](#sso-との併用) |
| 独自の属性をユーザーメタに保存する | [独自の属性の保存](#独自の属性の保存) |

## セットアップ

PHP 8.2 以降と WordPress 7.2 以降が必要です。Bearer トークンを保護するため、本番環境では HTTPS を使用してください。パーマリンクは「基本」以外に設定します。

```bash
composer require wppack/scim-plugin
```

### 1. Bearer トークンを設定する

プラグインを有効化し、**設定 > SCIM** の **Bearer トークン**に、IdP の認証に使用するトークンを保存します。64 文字以上のランダムな文字列を推奨します。

定数または環境変数でも設定できます。シークレット管理サービスから環境変数に設定することを推奨します。

```php
// wp-config.php
define('SCIM_BEARER_TOKEN', 'your-secure-random-token');
```

トークンを設定するまで、SCIM のエンドポイントは登録されません。

### 2. IdP を設定する

IdP の管理画面で、SCIM のベース URL とトークンを設定します。マルチサイトでは、メインサイトの URL を使用します。設定画面の **SCIM エンドポイント**に、各エンドポイントの URL が表示されます。

```
https://example.com/wp-json/scim/v2
```

| IdP | 場所 | URL の項目 | トークンの項目 |
|---|---|---|---|
| Microsoft Entra ID | Azure Portal の **Enterprise applications** で作成したアプリケーションの **Provisioning**（**Automatic** を選択） | **Tenant URL** | **Secret Token** |
| Okta | SCIM 2.0 のアプリの **Provisioning > Integration**（**Authentication Mode** は **HTTP Header**） | **SCIM connector base URL** | **Authorization** |
| OneLogin | SCIM 2.0 のアプリの **Configuration** | **SCIM Base URL** | **SCIM Bearer Token** |

IdP が送信するユーザーには、`userName` と `emails` が必要です。`userName` はログイン名になり、作成後は変更できません。

## 設定項目

優先順位は、定数、環境変数、管理画面の設定、デフォルトの順です。定数または環境変数で設定した項目は、管理画面では変更できません。

| 管理画面の項目 | 定数・環境変数 | デフォルト | 内容 |
|---|---|---|---|
| Bearer トークン | `SCIM_BEARER_TOKEN` | （必須） | IdP の認証に使用するトークン |
| 自動プロビジョニング | `SCIM_AUTO_PROVISION` | `true` | ユーザーの作成を許可する。`false` の場合、作成は 403 で拒否する。更新と無効化は実行できる |
| デフォルトロール | `SCIM_DEFAULT_ROLE` | `subscriber` | 作成時と再有効化時に割り当てるロール |
| グループ管理を許可 | `SCIM_ALLOW_GROUP_MANAGEMENT` | `true` | グループ（ロール）の作成、更新、削除を許可する |
| ユーザー削除を許可 | `SCIM_ALLOW_USER_DELETION` | `false` | DELETE でユーザーを削除する。`false` の場合は無効化する |
| 最大件数 | `SCIM_MAX_RESULTS` | `100` | 一覧で返す件数の上限（1〜1000） |

### マルチサイト

設定画面はネットワーク管理画面にあり、すべてのサイトで同じ設定を使用します。変更には `manage_options` 権限に加えて `manage_network_options` 権限が必要です。サイトの管理者が Bearer トークンを設定し、ネットワーク全体のユーザーを管理することを防止するためです。

## ユーザーとグループの動作

- **無効化**: IdP でユーザーを無効化すると、ログインの拒否、セッションの破棄、ロールの削除を行います。マルチサイトでは、ユーザーが所属するすべてのサイトが対象です。詳細は[ユーザーの無効化](../components/scim/resources.md#ユーザーの無効化)を参照してください。
- **再有効化**: ロールのないサイトで、デフォルトロールを割り当てます。無効化する前のロールには戻りません。
- **グループ**: SCIM のグループは WordPress のロールに対応します。グループにメンバーを追加しても、ユーザーのロールは変わりません。メンバーシップに応じてロールを割り当てる場合は、[`GroupMembershipChangedEvent`](../components/scim/events.md#グループのイベント) のリスナーを作成します。

無効化したユーザーのログインを拒否するのは、プラグインが有効で、Bearer トークンが設定されている間だけです。

### SSO との併用

SCIM で作成したユーザーは、SAML の NameID がログイン名（`userName`）と一致する場合、最初の SAML ログインで[自動的に紐付けられます](saml-login-plugin.md#scim-で作成したユーザー)。

OAuth にはこの動作はありません。[SSO 専用モード](oauth-login-plugin.md#sso-専用モード)を使用する場合は、プロバイダーの `link_existing_users` を確認してください。

### 独自の属性の保存

標準の属性以外をユーザーメタに保存する場合は、独自のプラグインの `register()` で、SCIM の属性とメタキーの対応を設定します。

```php
use WPPack\Component\Scim\Mapping\ScimAttributeMapping;
use WPPack\Component\Scim\Mapping\UserAttributeMapper;

$builder->findDefinition(UserAttributeMapper::class)
    ->setArgument('$customMappings', [
        new ScimAttributeMapping('userType', 'user_type'),
        new ScimAttributeMapping('urn:ietf:params:scim:schemas:extension:enterprise:2.0:User:department', 'department'),
    ]);
```

属性の指定方法と、イベントで値を変換する方法は、[カスタム属性をマッピングする](../components/scim/attributes.md#カスタム属性をマッピングする)を参照してください。

## 内部構成

SCIM の処理は [Scim コンポーネント](../components/scim/README.md)が行い、プラグインは設定画面、Bearer トークンの認証、エンドポイントの登録を提供します。

エンドポイントは、メインサイトだけに登録します。無効化したユーザーのログインは、すべてのサイトで拒否します。

設定は、ネットワークオプション `wppack_scim`（シングルサイトでは `wp_options`）に保存します。設定画面は、REST API の `/wppack/v1/scim/settings`（GET、POST）を使用します。Bearer トークンは `********` に置き換えて返し、`********` のまま保存した場合は、保存済みの値を維持します。

## 関連ドキュメント

- [ユーザーとグループ](../components/scim/resources.md): エンドポイントと動作
- [属性](../components/scim/attributes.md): 属性の保存先
- [Scim リファレンス](../components/scim/reference.md): 認証の流れ、ディスカバリーエンドポイント、セキュリティ対策
