# ロールプロビジョニングプラグイン

[English](../../plugins/role-provisioning-plugin.md) | 日本語

ルールベースのロール割当・ブログ所属管理プラグイン。

## 概要

ユーザー登録時および SSO ログイン時に、設定されたルールに基づいてロールを自動割当します。SAML 属性、OAuth claims、メールアドレスなど任意の条件で柔軟にロールを制御できます。

## インストール

```bash
composer require wppack/role-provisioning-plugin
```

## 設定

WordPress 管理画面の **設定 > ロールプロビジョニング** から設定します。定数や環境変数では設定できません。

### 基本設定

| 設定 | 説明 |
|------|------|
| 有効 | ロールプロビジョニングルールを有効化 |
| メインサイトに追加 | `blogIds` が `null` のルールを適用したユーザーを、同じロールでメインサイトにも追加（マルチサイト） |
| ログイン時に同期 | SSO ログインで IdP から届いた属性が前回と変わったときに、ルールを再評価 |
| 保護対象ロール | プロビジョニングで変更されないロール（デフォルト: administrator） |

> [!WARNING]
> 現在、設定画面で「保護対象ロール」を変更しても保存されず、保護されるのは `administrator` だけです。

### ログイン時同期の保護

「ログイン時に同期」を有効にした場合、以下の保護が適用されます:

1. **保護対象ロール**: 保護対象ロールを持つユーザーは、ルール再評価の対象外
2. **手動変更の保護**: プロビジョニングでロールが設定されると `_wppack_provisioned_role` メタに記録。管理者が手動でロールを変更した場合（現在のロール ≠ 記録値）、次回ログイン時の再評価はスキップ。記録のないユーザー（プラグインを入れる前からいたユーザーや、どのルールにもマッチしなかったユーザー）もスキップ
3. **初回登録**: `user_register` 時は保護対象ロールのチェックのみ。手動変更の検出は初回登録には適用されない

### ルール構文

ルールは上から順に評価され、最初にマッチしたルールが適用されます。`conditions` はすべて満たす必要があります（AND）。条件のないルールは保存されません。どのルールにもマッチしなければ、ロールは変わりません。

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

### 条件フィールド

| フィールド | 取得元 | 例 |
|-----------|--------|-----|
| `user.email` | WP_User->user_email | `user@example.com` |
| `user.login` | WP_User->user_login | `john.doe` |
| `user.display_name` / `user.nicename` / `user.url` | WP_User の同名の値 | `John Doe` |
| `meta.<key>` | ユーザーメタ値 | `meta._wppack_sso_source` → `saml` |
| `meta.<key>.<path>` | メタ値の JSON ドット記法パス | `meta._wppack_saml_attributes.groups.0` |

パスは `.` で区切るので、名前に `.` を含む属性（URL 形式の SAML 属性名など）は指定できません。

### 演算子

| 演算子 | 説明 |
|--------|------|
| `equals` | 完全一致 |
| `not_equals` | 不一致 |
| `contains` | 文字列に含まれる（配列は対象外。[SAML](#saml) の例を参照） |
| `starts_with` | 前方一致 |
| `ends_with` | 後方一致 |
| `matches` | 正規表現マッチ。区切り文字を含めて書く（例: `/@example\.com$/`） |
| `exists` | 値が存在する（value 不要） |

### 動的ロールテンプレート

`role` に `{{meta.<key>.<path>}}` を指定すると、ユーザーメタの値をそのままロール名として使用します。

```json
{
  "conditions": [{"field": "meta._wppack_sso_source", "operator": "equals", "value": "saml"}],
  "role": "{{meta._wppack_saml_attributes.wp_role.0}}",
  "blogIds": null
}
```

SAML 属性 `wp_role` の値（例: `editor`）がそのまま WordPress ロールになります。SAML 属性は値の配列なので、`.0` で最初の値を指します。無効なロール名の場合は、WordPress の `default_role` オプションのロールにフォールバックします。

### マルチサイト設定

`blogIds` でルールの適用先サイトを制御します。

| 値 | 動作 |
|----|------|
| `null` | 登録やログインを処理しているサイトに適用（SSO ではメインサイト。別ドメインのサブサイトから始めた SAML ログインではそのサイト） |
| `[1, 3]` | 指定サイトのみに適用。メンバーでなければ追加 |

### マルチサイト

ルールは任意のサイトにロールを与えられるため、設定はネットワークオプション（`get_site_option` / `update_site_option`）に保存し、すべてのサイトで同じルールを使います。マルチサイトで設定を変更できるのは `manage_network_options` 権限を持つユーザー（スーパー管理者）だけで、サイトの管理者（`manage_options`）は変更できません。サイトの管理者がほかのサイト（メインサイトを含む）に管理者ロールを与えるルールを作ることを防ぐためです。設定画面は、プラグインをネットワークで有効にしたかサイトごとに有効にしたかに関係なく、ネットワーク管理画面に置きます。シングルサイトでは、これまでどおり `wp_options` に保存し、サイトの管理画面から `manage_options` で変更できます。

## SSO 連携

### SAML

SAML ログイン時、以下のメタが自動保存されます。`_wppack_sso_source` は、SAML ログインで作成されたユーザーにだけ付きます:

| メタキー | 値 |
|---------|-----|
| `_wppack_sso_source` | `saml` |
| `_wppack_saml_attributes` | 全 SAML 属性（JSON） |

ルール例:
```json
{"field": "meta._wppack_saml_attributes", "operator": "contains", "value": "\"admin\""}
```

グループのように複数の値を持つ属性は、JSON 全体を `contains` で調べ、値を `"` で囲んで指定します。ほかの属性に同じ値があってもマッチします。位置が決まっているなら `meta._wppack_saml_attributes.groups.0` と `equals` を使います。

### OAuth

OAuth ログイン時、以下のメタが自動保存されます。`_wppack_sso_source` は、OAuth ログインで作成されたユーザーにだけ付きます:

| メタキー | 値 |
|---------|-----|
| `_wppack_sso_source` | `oauth` |
| `_wppack_sso_provider` | プロバイダー名（`OAUTH_PROVIDERS` のキー。例: `google`） |
| `_wppack_oauth_claims_<provider>` | 全 claims（JSON） |

ルール例:
```json
{"field": "meta._wppack_sso_provider", "operator": "equals", "value": "google"}
```

## フック

| タイミング | フック | 用途 |
|-----------|--------|------|
| 新規ユーザー登録 | `user_register`（優先度 20） | 初回ロール/ブログ設定 |
| SSO ログイン（既存） | `updated_user_meta`（優先度 20） | `_wppack_saml_attributes` / `_wppack_oauth_claims_*` の値が変わったときのロール同期（「ログイン時に同期」が有効なとき） |
