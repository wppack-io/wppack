# OAuthLoginPlugin

[English](../../plugins/oauth-login-plugin.md) | 日本語

Google、Microsoft Entra ID、GitHub、LINE、Yahoo! JAPAN などのアカウントで、WordPress に OAuth 2.0 / OpenID Connect でログインできるようにするプラグインです。18 種類の IdP と、OpenID Connect に準拠したその他の IdP を同時に使用できます。

```mermaid
sequenceDiagram
    actor B as ブラウザ
    participant W as WordPress
    participant I as IdP

    B->>W: ログイン画面のボタンを選択<br/>/oauth/google/authorize
    W->>B: IdP へリダイレクト
    B->>I: ログイン
    I->>B: 認可コードを返す
    B->>W: /oauth/google/callback
    W->>I: 認可コードをトークンに交換
    I->>W: ID トークン、ユーザー情報
    W->>B: ログインして元のページへ戻る
```

| 目的 | ページ |
|---|---|
| IdP と接続する | [セットアップ](#セットアップ) |
| IdP ごとの設定例を参照する | [IdP ごとの設定](#idp-ごとの設定) |
| 設定項目を調べる | [設定項目](#設定項目) |
| 既存ユーザーを IdP のアカウントに紐付ける | [既存ユーザーの紐付け](#既存ユーザーの紐付け) |
| ユーザーを自動で作成する | [ユーザーの自動作成](#ユーザーの自動作成) |
| パスワードでのログインを無効にする | [SSO 専用モード](#sso-専用モード) |
| ロールを割り当てる | [RoleProvisioningPlugin](role-provisioning-plugin.md) |

## セットアップ

PHP 8.2 以降と WordPress 7.2 以降が必要です。本番環境では HTTPS を使用してください。

```bash
composer require wppack/oauth-login-plugin
```

### 1. IdP にアプリケーションを登録する

IdP の管理画面で OAuth クライアントを作成し、次のコールバック URL を登録します。

```
https://example.com/oauth/{プロバイダー名}/callback
```

プロバイダー名は、手順 2 で指定する名前（例: `google`）です。マルチサイトでは、メインサイトの URL を使用します。

### 2. プロバイダーを追加する

プラグインを有効化し、**設定 > OAuth ログイン**の**プロバイダーを追加**で、タイプ、クライアント ID、クライアントシークレットを入力します。**コールバック URL** に、IdP に登録する URL が表示されます。ログイン画面のボタンは、プロバイダーの並び順で表示されます。

定数 `OAUTH_PROVIDERS` でも設定できます。キーがプロバイダー名です。

```php
// wp-config.php
define('OAUTH_PROVIDERS', [
    'google' => [
        'type'          => 'google',
        'client_id'     => 'your-client-id.apps.googleusercontent.com',
        'client_secret' => 'GOCSPX-...',
    ],
]);
```

環境変数 `OAUTH_PROVIDERS` には、同じ内容を JSON で設定します。`client_secret` は `wp-config.php` に直接記述せず、環境変数やシークレット管理サービス（AWS Secrets Manager など）を使用することを推奨します。

管理画面で追加したプロバイダーと併用できます。同じ名前の場合は `OAUTH_PROVIDERS` を優先します。`OAUTH_PROVIDERS` のプロバイダーは、管理画面では変更できません。

### 3. ユーザーを決定する方法を設定する

既定の設定では、IdP が確認済みとしたメールアドレスが一致する既存ユーザーだけがログインできます。[既存ユーザーの紐付け](#既存ユーザーの紐付け)と[ユーザーの自動作成](#ユーザーの自動作成)を参照して設定してください。

## IdP ごとの設定

`OAUTH_PROVIDERS` の例です。複数の IdP を使用する場合は、1 つの配列に並べて指定します。

```php
define('OAUTH_PROVIDERS', [
    'google' => [
        'type'          => 'google',
        'client_id'     => 'your-client-id.apps.googleusercontent.com',
        'client_secret' => 'GOCSPX-...',
        'hosted_domain' => 'example.com', // Google Workspace のドメインに限定する（任意）
    ],
    'entra-id' => [
        'type'          => 'entra-id',
        'client_id'     => 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx',
        'client_secret' => 'your-client-secret',
        'tenant_id'     => 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx',
    ],
    'github' => [
        'type'          => 'github',
        'client_id'     => 'Iv1.xxxxxxxxxxxx',
        'client_secret' => 'your-client-secret',
    ],
    'keycloak' => [
        'type'          => 'keycloak',
        'client_id'     => 'wordpress',
        'client_secret' => 'your-client-secret',
        'domain'        => 'keycloak.example.com/realms/master',
    ],
    'my-idp' => [
        'type'          => 'oidc', // その他の OpenID Connect 準拠の IdP
        'client_id'     => 'wordpress',
        'client_secret' => 'your-client-secret',
        'discovery_url' => 'https://idp.example.com/.well-known/openid-configuration',
        'label'         => 'My IdP',
    ],
]);
```

| IdP | 登録手順 |
|---|---|
| Google | [Google](../components/security/oauth/providers.md#google)。OAuth 同意画面で、スコープ `openid`、`email`、`profile` を設定する |
| Microsoft Entra ID | [Microsoft Entra ID](../components/security/oauth/providers.md#microsoft-entra-id)。**API のアクセス許可**で、`openid`、`email`、`profile` を追加する |
| GitHub | [GitHub](../components/security/oauth/providers.md#github)。メールアドレスは、プロフィールで公開しているものだけを取得できる |
| Keycloak | 下の手順 |

Keycloak では、次のように登録します。

1. **Clients** の **Create client** で、**Client type** に OpenID Connect を選択します。
2. **Client ID** に任意の値（例: `wordpress`）を指定します。
3. **Valid redirect URIs** にコールバック URL を登録します。
4. **Client authentication** をオンにし、**Credentials** タブでシークレットを取得します。

## 設定項目

### プロバイダーの項目

| 管理画面の項目 | `OAUTH_PROVIDERS` のキー | デフォルト | 内容 |
|---|---|---|---|
| タイプ | `type` | （必須） | [プロバイダーの識別子](../components/security/oauth/providers.md#対応プロバイダー) |
| 名前 | 配列のキー | （必須） | URL に使用する名前。小文字の英数字とハイフンだけを使用できる |
| クライアント ID | `client_id` | （必須） | IdP が発行したクライアント ID |
| クライアントシークレット | `client_secret` | （必須） | IdP が発行したシークレット |
| テナント ID | `tenant_id` | — | `entra-id` で必須。[指定できる値](../components/security/oauth/providers.md#microsoft-entra-id) |
| ドメイン | `domain` | — | `okta`、`auth0`、`onelogin`、`keycloak`、`cognito` で必須。[例](../components/security/oauth/providers.md#oktaauth0oneloginkeycloakcognito) |
| ディスカバリー URL | `discovery_url` | — | `oidc` で必須。Discovery Document の URL |
| ホストドメイン | `hosted_domain` | — | `google` だけ。ログインできる Google Workspace のドメイン |
| スコープ | `scopes` | タイプによる | 要求するスコープ。定数では配列、管理画面では空白区切りで指定する |
| ユーザーの自動作成 | `auto_provision` | `OAUTH_AUTO_PROVISION` の値 | [ユーザーの自動作成](#ユーザーの自動作成) |
| メールアドレスによる既存ユーザーとの連携 | `link_existing_users` | `verified_email` | [既存ユーザーの紐付け](#既存ユーザーの紐付け) |
| ラベル | `label` | プロバイダー名 | ボタンに表示する名前 |
| ボタンスタイル | `button_style` | タイプによる | ボタンの配色（`light`、`dark`、`brand` など）。指定できる値はタイプごとに異なる |

必須の項目がないプロバイダーは使用されません。

スコープのデフォルトは、多くのタイプで `openid`、`email`、`profile` です。次のタイプは異なります。

| タイプ | デフォルトのスコープ |
|---|---|
| `amazon` | `profile` |
| `apple` | `openid`、`email`、`name` |
| `discord` | `identify`、`email` |
| `facebook` | `email`、`public_profile` |
| `github` | `user:email` |

### 全体の項目

優先順位は、定数、環境変数、管理画面の設定、デフォルトの順です。

| 管理画面の項目 | 定数・環境変数 | デフォルト | 内容 |
|---|---|---|---|
| SSO 専用モード | `OAUTH_SSO_ONLY` | `false` | [ログイン画面を IdP に置き換える](#sso-専用モード) |
| ユーザーの自動作成 | `OAUTH_AUTO_PROVISION` | `false` | [ユーザーの自動作成](#ユーザーの自動作成)。プロバイダーごとに変更できる |
| ボタン表示 | `OAUTH_BUTTON_DISPLAY` | `icon-text` | ボタンの形式。`icon-text`（アイコン + テキスト）、`icon-left`（左にアイコン + テキスト）、`icon-only`（アイコンのみ）、`text-only`（テキストのみ） |
| 認可パス | `OAUTH_AUTHORIZE_PATH` | `/oauth/{provider}/authorize` | ログインを開始するパス |
| コールバックパス | `OAUTH_CALLBACK_PATH` | `/oauth/{provider}/callback` | IdP からの応答を受信するパス |
| 検証パス | `OAUTH_VERIFY_PATH` | `/oauth/{provider}/verify` | マルチサイトで、メインサイトからログインを引き継ぐパス |

### マルチサイト

設定画面はネットワーク管理画面にあり、すべてのサイトで同じ設定を使用します。変更には `manage_options` 権限に加えて `manage_network_options` 権限が必要です。サイトの管理者が別の IdP を設定し、ネットワークのほかのユーザーとしてログインすることを防止するためです。

IdP に登録するのは、メインサイトのコールバック URL だけです。サブサイトから開始したログインは、メインサイトがコールバックを処理し、[サブサイトへ引き継ぎ](../components/security/oauth/reference.md#マルチサイト)ます。

## 既存ユーザーの紐付け

最初のログイン時に、IdP がアカウントごとに発行する識別子（サブジェクト ID）を WordPress のユーザーに保存します。以降は、サブジェクト ID でユーザーを決定します。

メールアドレスが一致する既存ユーザーに紐付ける条件を、プロバイダーごとの**メールアドレスによる既存ユーザーとの連携**（`link_existing_users`）で設定します。

| 値 | 動作 |
|---|---|
| `verified_email`（デフォルト） | IdP が `email_verified: true` を返した場合だけ紐付ける |
| `email` | メールアドレスが一致すれば紐付ける。IdP がメールアドレスを確認している場合にだけ使用する |
| `never` | 紐付けない。ユーザーは[プロフィール画面](#プロフィール画面で紐付ける)で紐付ける |

- ログイン名の一致では紐付けません。
- 同じプロバイダーの別のアカウントが紐付いているユーザーには紐付けません。
- GitHub など、`email_verified` を返さない IdP では、`verified_email` で紐付けは行われません。プロフィール画面で紐付けてください。
- SCIM で作成したユーザーも、同じ条件で紐付けます。OAuth のサブジェクト ID は SCIM の `userName` と異なる値のため、[SAML](saml-login-plugin.md#scim-で作成したユーザー) のような特別な扱いはありません。

### プロフィール画面で紐付ける

ログイン中のユーザーは、プロフィール画面の**連携アカウント**で、プロバイダーごとに**連携する**または**連携を解除**を選択します。

- **連携する**を選択すると IdP へ移動し、認証後に、ログイン中のユーザーへサブジェクト ID を保存します。サイトが HTTPS であることが必要です。
- ほかのユーザーに紐付いているアカウントを指定した場合と、同じプロバイダーの別のアカウントが紐付いている場合は、エラーを表示します。
- SSO 専用モードでは、紐付けがログイン手段になるため、**連携を解除**は表示されません。

## ユーザーの自動作成

**ユーザーの自動作成**（`OAUTH_AUTO_PROVISION`、プロバイダーごとの `auto_provision`）を有効にすると、IdP で認証した利用者に該当するユーザーがいない場合に作成します。

ロールは、ログインを処理するサイト（マルチサイトではメインサイト）の「新規ユーザーのデフォルト権限グループ」です。クレームに応じて割り当てる場合は、[RoleProvisioningPlugin](role-provisioning-plugin.md) を使用します。

| クレーム | WordPress の項目 | 更新する時点 |
|---|---|---|
| `email` | `user_email` | 作成時だけ |
| `name` | `display_name` | 作成時と、ログインのたび |
| `given_name` | `first_name` | 作成時と、ログインのたび |
| `family_name` | `last_name` | 作成時と、ログインのたび |

## SSO 専用モード

**SSO 専用モード**（`OAUTH_SSO_ONLY`）を有効にすると、`wp-login.php` を IdP でのログインに置き換えます。プロバイダーが 1 つの場合は IdP へ直接移動し、複数の場合はプロバイダーのボタンだけを表示します。

パスワードでのログインは、`wp-login.php` への直接の送信、XML-RPC、ほかのプラグインのログインフォームを含めて無効になります。アプリケーションパスワード（REST API と XML-RPC）は使用できます。

> [!WARNING]
> IdP のアカウントに紐付いていない既存ユーザーは、ログイン時に紐付かない場合、ログインできなくなり、プロフィール画面で紐付けることもできません。
>
> Entra ID は `email_verified` を送信しないため、デフォルトの `verified_email` では紐付きません。`tenant_id` に組織のテナント ID を指定し、メールアドレスをテナントの管理者が管理している場合は、`email` を指定してください。`common` など複数のテナントを許可する設定で `email` を指定すると、ほかのテナントの利用者が任意のメールアドレスでログインできます。

IdP の障害などでログインできない場合は、`wp-config.php` に次の行を追加すると、パスワードでログインできます。管理画面の設定より優先されます。復旧後に削除してください。

```php
define('OAUTH_SSO_ONLY', false);
```

## 内部構成

OAuth の処理は [oauth-security](../components/security/oauth/README.md) が行い、プラグインは設定画面、ログインフォームのボタン、プロフィール画面の紐付け、ルートの登録を提供します。

| パス | メソッド | 内容 |
|---|---|---|
| `/oauth/{provider}/authorize` | GET | ログインの開始。IdP へリダイレクトする |
| `/oauth/{provider}/callback` | GET、POST | IdP からの応答の受信。POST は Apple で使用する |
| `/oauth/{provider}/verify` | POST | マルチサイトで、メインサイトからのログインの引き継ぎ |
| `/wp-json/wppack/v1/oauth-login/settings` | GET、POST | 設定の取得と保存 |

設定は、ネットワークオプション `wppack_oauth_login`（シングルサイトでは `wp_options`）に保存します。

## 関連ドキュメント

- [OAuth プロバイダー](../components/security/oauth/providers.md): 対応プロバイダー、登録手順
- [OAuth のユーザー](../components/security/oauth/users.md): ユーザーの決定方法、保存される情報
- [OAuth リファレンス](../components/security/oauth/reference.md): 認証の流れ、イベントとフック、セキュリティ対策
