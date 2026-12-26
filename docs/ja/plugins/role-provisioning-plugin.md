# RoleProvisioningPlugin

[English](../../plugins/role-provisioning-plugin.md) | 日本語

ルールに従って、ユーザーにロールを割り当て、マルチサイトのサイトに追加するプラグインです。ユーザーの登録時と、SSO でのログイン時に、メールアドレス、SAML の属性、OAuth のクレームなどを条件にして割り当てます。

```mermaid
flowchart LR
    register["ユーザーの登録"] --> rules{"ルール<br/>（上から順に評価）"}
    login["SSO でのログイン<br/>（ログイン時に同期が有効な場合）"] --> rules
    rules -->|"最初に一致したルール"| role["ロールの割り当て<br/>サイトへの追加"]
    rules -->|"一致なし"| keep["変更しない"]
```

| 目的 | ページ |
|---|---|
| ルールを作成する | [ルール](#ルール) |
| SAML、OAuth の情報を条件に使用する | [SSO の情報を条件にする](#sso-の情報を条件にする) |
| ログインのたびにロールを更新する | [ログイン時の同期](#ログイン時の同期) |
| サイトを指定して割り当てる | [対象のサイト](#対象のサイト) |

## セットアップ

PHP 8.2 以降と WordPress 7.2 以降が必要です。

```bash
composer require wppack/role-provisioning-plugin
```

プラグインを有効化し、**設定 > ロールプロビジョニング**で設定します。定数と環境変数では設定できません。

| 項目 | デフォルト | 内容 |
|---|---|---|
| **有効** | オン | ルールによる割り当てを行う |
| **メインサイトに追加** | オフ | 対象のサイトを指定していないルールを適用したユーザーを、同じロールでメインサイトにも追加する（マルチサイトのみ） |
| **ログイン時に同期** | オフ | SSO でログインしたときに、[ルールを再評価する](#ログイン時の同期) |
| **保護対象ロール** | `administrator` | このロールを持つユーザーのロールは変更しない |
| **ルール** | なし | [割り当てのルール](#ルール) |

マルチサイトでは、ネットワーク管理画面で設定し、すべてのサイトで同じルールを使用します。ルールで任意のサイトのロールを割り当てられるため、変更には `manage_options` 権限に加えて `manage_network_options` 権限が必要です。

設定は、ネットワークオプション `wppack_role_provisioning`（シングルサイトでは `wp_options`）に保存します。

## ルール

ルールは上から順に評価し、最初に一致したルールだけを適用します。1 つのルールに複数の条件がある場合は、すべてを満たす必要があります。どのルールにも一致しない場合、ロールは変更されません。

条件のないルールは保存されません。

次の例は、SAML で作成されたユーザーのうち、メールアドレスが `@company.com` で終わるユーザーを編集者にします。設定画面で入力する内容を、保存される形式で示しています。

```json
{
  "conditions": [
    {"field": "meta._wppack_sso_source", "operator": "equals", "value": "saml"},
    {"field": "user.email", "operator": "ends_with", "value": "@company.com"}
  ],
  "role": "editor",
  "blogIds": null
}
```

### フィールド

| フィールド | 内容 | 例 |
|---|---|---|
| `user.email` | メールアドレス | `user@example.com` |
| `user.login` | ログイン名 | `john.doe` |
| `user.display_name`、`user.nicename`、`user.url` | `WP_User` の同名の値 | `John Doe` |
| `meta.<key>` | ユーザーメタ | `meta._wppack_sso_source` |
| `meta.<key>.<path>` | ユーザーメタの JSON に含まれる値 | `meta._wppack_saml_attributes.groups`（すべての値）、`meta._wppack_saml_attributes.groups.0`（最初の値） |

パスは `.` で区切るため、名前に `.` を含む属性（URL 形式の SAML 属性名など）は指定できません。

### 演算子

| 演算子 | 表示 | 一致する条件 |
|---|---|---|
| `equals` | 一致する | 値と完全に一致する |
| `not_equals` | 一致しない | 値と異なる。リストの場合は、どの値とも一致しない |
| `contains` | 含む | 文字列に値を含む。リストの場合は、いずれかの値と完全に一致する |
| `starts_with` | 前方一致 | 値で始まる |
| `ends_with` | 後方一致 | 値で終わる |
| `matches` | 正規表現 | 正規表現に一致する。区切り文字を含めて指定する（例: `/@example\.com$/`） |
| `exists` | 存在する | 値が空ではない（値の入力は不要） |

SAML の属性のようなリストでは、`not_equals` を除き、いずれかの値が条件を満たせば一致します。

### ロール

ロール名を指定します。`{{meta.<key>.<path>}}` を指定すると、ユーザーメタの値をロール名として使用します。

```json
{
  "conditions": [{"field": "meta._wppack_sso_source", "operator": "equals", "value": "saml"}],
  "role": "{{meta._wppack_saml_attributes.wp_role.0}}",
  "blogIds": null
}
```

この例では、SAML の属性 `wp_role` の値（例: `editor`）がロールになります。SAML の属性は値の配列のため、`.0` で最初の値を指定します。

ロールが存在しない場合は、WordPress の `default_role` オプションのロールを使用します。

### 対象のサイト

マルチサイトでは、**サイト**（`blogIds`）でルールの対象を指定します。

| 値 | 対象 |
|---|---|
| 指定なし（`null`） | 登録またはログインを処理しているサイト。SSO ではメインサイト。別のドメインのサブサイトから開始した SAML ログインでは、そのサブサイト |
| サイトを指定（`[1, 3]`） | 指定したサイトだけ。メンバーでない場合は追加する |

## SSO の情報を条件にする

SSO でログインすると、次のユーザーメタが保存されます。

| ユーザーメタ | 内容 | 保存する時点 |
|---|---|---|
| `_wppack_sso_source` | `saml` または `oauth` | SSO でユーザーを作成したとき |
| `_wppack_saml_attributes` | SAML のすべての属性（JSON） | SAML でのログインのたび |
| `_wppack_sso_provider` | OAuth のプロバイダー名（`OAUTH_PROVIDERS` のキー。例: `google`） | OAuth でのログインのたび |
| `_wppack_oauth_claims_<provider>` | OAuth のすべてのクレーム（JSON） | OAuth でのログインのたび |

SAML の属性 `groups` に `admin` を含むユーザーの条件です。

```json
{"field": "meta._wppack_saml_attributes.groups", "operator": "contains", "value": "admin"}
```

Google でログインしたユーザーの条件です。

```json
{"field": "meta._wppack_sso_provider", "operator": "equals", "value": "google"}
```

## ログイン時の同期

**ログイン時に同期**を有効にすると、SSO でのログイン時に IdP から受け取った属性またはクレームが前回と異なる場合に、ルールを再評価します。

次のユーザーのロールは変更しません。

- **保護対象ロール**を持つユーザー。登録時の割り当てでも対象外
- 管理者がロールを変更したユーザー。前回割り当てたロールをユーザーメタ `_wppack_provisioned_role` に記録し、現在のロールと異なる場合は変更しない
- 記録がないユーザー。プラグインの導入前から存在するユーザーと、どのルールにも一致しなかったユーザーが該当する

対象のサイトを指定したルールでは、保護対象ロールと管理者による変更をサイトごとに確認し、該当するサイトだけを対象外にします。

## 内部構成

| フック | 処理 |
|---|---|
| `user_register`（優先度 20） | 登録時の割り当て |
| `updated_user_meta`（優先度 20） | `_wppack_saml_attributes` または `_wppack_oauth_claims_*` の更新時の同期。**ログイン時に同期**が有効な場合だけ登録する |

設定画面は、REST API の `/wppack/v1/role-provisioning/settings`（GET、POST）を使用します。

## 関連ドキュメント

- [SamlLoginPlugin](saml-login-plugin.md)、[OAuthLoginPlugin](oauth-login-plugin.md): SSO でのログイン
- [Role コンポーネント](../components/role/README.md)
