# OAuthLoginPlugin

[English](../../plugins/oauth-login-plugin.md) | 日本語

OAuth 2.0 / OpenID Connect マルチプロバイダー認証を WordPress に統合するプラグイン。`wppack/oauth-security` コンポーネントを利用し、定数または管理画面による設定・DI コンテナ統合・ルーティングを提供する。

## 概要

OAuthLoginPlugin は `wppack/oauth-security` の OAuth/OIDC 認証機能を WordPress プラグインとして使えるようにするパッケージです:

- **マルチプロバイダー対応**: Google、Microsoft Entra ID、GitHub、LINE、Yahoo! JAPAN など 18 種類の IdP と、汎用の OpenID Connect（`oidc`）を同時に利用可能
- **SSO 統合**: wp-login.php に OAuth ログインボタンを追加、または完全置き換え
- **設定**: `wp-config.php` の `define()` または管理画面で設定（環境変数は読みません）
- **JIT プロビジョニング**: ID トークン / UserInfo から WordPress ユーザーを自動作成
- **アカウントの紐付け**: 既存ユーザーを、ログイン時またはプロフィール画面で OAuth アカウントに紐付け
- **PKCE 対応**: Authorization Code Flow with PKCE（GitHub と Facebook を除く）

## アーキテクチャ

### パッケージ構成

```
wppack/security            ← 認証基盤（AuthenticationManager, AuthenticatorInterface）
    ^
wppack/oauth-security      ← OAuth 2.0 / OIDC 実装（OAuthAuthenticator, OAuthEntryPoint, ...）
    ^
wppack/oauth-login-plugin  ← WordPress 統合（DI, ルーティング, 設定）
```

### レイヤー構成

```
src/Plugin/OAuthLoginPlugin/
├── wppack-oauth-login.php                        ← Bootstrap（Kernel::registerPlugin）
├── src/
│   ├── OAuthLoginPlugin.php                      ← PluginInterface 実装
│   ├── OAuthLoginForm.php                        ← ログインフォーム（ボタン描画）
│   ├── OAuthAccountLinks.php                     ← プロフィール画面の紐付け・解除
│   ├── Admin/
│   │   ├── OAuthLoginSettingsPage.php            ← 設定ページ
│   │   └── OAuthLoginSettingsController.php      ← 設定 REST API
│   ├── Configuration/
│   │   ├── OAuthLoginConfiguration.php           ← 設定 VO（定数 / オプション）
│   │   └── ProviderConfiguration.php             ← プロバイダー別設定 VO
│   └── DependencyInjection/
│       └── OAuthLoginPluginServiceProvider.php   ← サービス登録
└── tests/
```

エンドポイントのコントローラー（`OAuthAuthorizeController`、`OAuthCallbackController`、`OAuthVerifyController`）は `wppack/oauth-security` にあります。

### 認証フロー

#### SP-Initiated OAuth（Authorization Code Flow with PKCE）

```
┌─ ブラウザ ─────────────────────────────────────────────────┐
│                                                            │
│  1. /wp-login.php にアクセス                                │
│     → OAuthLoginForm が OAuth ログインボタンを表示           │
│     （SSO-only + 単一プロバイダーの場合は直接リダイレクト）    │
│                                                            │
│  2. "Login with Google" ボタンをクリック                     │
│     → /oauth/google/authorize                              │
│     → OAuthAuthorizeController                             │
│     → OAuthEntryPoint が state + PKCE code_verifier を生成  │
│     → IdP の Authorization Endpoint にリダイレクト           │
│                                                            │
│  3. IdP で認証（ユーザー名/パスワード、MFA 等）              │
│                                                            │
│  4. IdP が /oauth/google/callback に認可コードを返却         │
│     → OAuthCallbackController                              │
│     → AuthenticationManager → OAuthAuthenticator            │
│     → TokenExchanger で認可コードをトークンに交換            │
│     → ID トークン検証 / UserInfo 取得                       │
│     → OAuthUserResolver でユーザー解決                      │
│     → セッション確立、リダイレクト                           │
│                                                            │
└────────────────────────────────────────────────────────────┘
```

#### マルチサイトのクロスサイト認証

```
┌─ マルチサイト環境 ────────────────────────────────────────────────┐
│                                                                  │
│  1. サブサイト（blog2.example.com）でログインボタンをクリック      │
│     → /oauth/google/authorize → IdP にリダイレクト                │
│                                                                  │
│  2. IdP が メインサイト の /oauth/google/callback にコールバック   │
│     （redirect_uri は常にメインサイトの URL で構築）               │
│                                                                  │
│  3. メインサイトでトークン交換・ユーザー解決                      │
│     → CrossSiteRedirector がワンタイムトークンを生成              │
│     → サブサイトの /oauth/google/verify に POST リダイレクト      │
│                                                                  │
│  4. サブサイトの OAuthVerifyController がトークンを検証           │
│     → セッション確立、元のページにリダイレクト                    │
│                                                                  │
└──────────────────────────────────────────────────────────────────┘
```

## 依存パッケージ

| パッケージ | 用途 |
|-----------|------|
| wppack/oauth-security | OAuth 2.0 / OIDC 認証（OAuthAuthenticator, OAuthEntryPoint, TokenExchanger） |
| wppack/security | 認証基盤（AuthenticationManager, AuthenticatorInterface, AuthenticationSession） |
| wppack/event-dispatcher | イベントシステム |
| wppack/dependency-injection | DI コンテナ |
| wppack/kernel | プラグインブートストラップ（PluginInterface） |

## 名前空間

```
WPPack\Plugin\OAuthLoginPlugin\
```

## 設定

### OAUTH_PROVIDERS

`wp-config.php` で `OAUTH_PROVIDERS` 定数に配列を定義します。キーがプロバイダー名（URL パスに使用）、値がプロバイダー設定です。管理画面で追加したプロバイダーと併用でき、同じ名前のものは定数が優先されます。必須の項目が欠けているプロバイダーは使われません。

プロバイダー名は小文字英数字とハイフンのみ使用可能です（`/^[a-z0-9\-]+$/`）。

#### Google

```php
define('OAUTH_PROVIDERS', [
    'google' => [
        'type'          => 'google',
        'client_id'     => 'your-client-id.apps.googleusercontent.com',
        'client_secret' => 'GOCSPX-...',
        'hosted_domain' => 'example.com',  // オプション: Google Workspace ドメインに制限
        'label'         => 'Google',       // オプション: ボタン表示名
    ],
]);
```

#### Microsoft Entra ID

```php
define('OAUTH_PROVIDERS', [
    'entra-id' => [
        'type'          => 'entra-id',
        'client_id'     => 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx',
        'client_secret' => 'your-client-secret',
        'tenant_id'     => 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx', // 必須
        'label'         => 'Entra ID',
    ],
]);
```

#### GitHub

```php
define('OAUTH_PROVIDERS', [
    'github' => [
        'type'          => 'github',
        'client_id'     => 'Iv1.xxxxxxxxxxxx',
        'client_secret' => 'your-client-secret',
        'scopes'        => ['user:email'],  // デフォルト: ['user:email']
        'label'         => 'GitHub',
    ],
]);
```

#### Generic OIDC

```php
define('OAUTH_PROVIDERS', [
    'keycloak' => [
        'type'          => 'oidc',
        'client_id'     => 'wordpress',
        'client_secret' => 'your-client-secret',
        'discovery_url' => 'https://keycloak.example.com/realms/master/.well-known/openid-configuration',
        'label'         => 'Keycloak',
    ],
]);
```

#### 複数プロバイダーの同時利用

```php
define('OAUTH_PROVIDERS', [
    'google' => [
        'type'          => 'google',
        'client_id'     => 'google-client-id',
        'client_secret' => 'google-client-secret',
        'hosted_domain' => 'example.com',
        'label'         => 'Google',
    ],
    'entra-id' => [
        'type'          => 'entra-id',
        'client_id'     => 'entra-client-id',
        'client_secret' => 'entra-client-secret',
        'tenant_id'     => 'your-tenant-id',
        'label'         => 'Entra ID',
    ],
    'github' => [
        'type'          => 'github',
        'client_id'     => 'github-client-id',
        'client_secret' => 'github-client-secret',
        'label'         => 'GitHub',
    ],
]);
```

### プロバイダー設定パラメータ

#### 必須

| パラメータ | 説明 |
|-----------|------|
| `type` | プロバイダー種別（`google`, `entra-id`, `github`, `oidc` 等。下の一覧を参照） |
| `client_id` | OAuth Client ID |
| `client_secret` | OAuth Client Secret |

使える種別は `amazon`, `apple`, `auth0`, `cognito`, `d-account`, `discord`, `entra-id`, `facebook`, `github`, `google`, `keycloak`, `line`, `microsoft`（個人アカウント）, `oidc`, `okta`, `onelogin`, `slack`, `yahoo`, `yahoo-japan` です。

> [!WARNING]
> `d-account` ではログインを完了できません。プロバイダーに JWKS URI がなく、プラグインにも設定する項目がないため、ID トークンを検証できません。

#### オプション

| パラメータ | デフォルト | 説明 |
|-----------|-----------|------|
| `label` | プロバイダー名 | ログインボタンの表示名 |
| `tenant_id` | - | Microsoft Entra ID テナント ID（`entra-id` タイプで必須）。GUID か `common` / `organizations` / `consumers` |
| `hosted_domain` | `null` | Google Workspace ドメイン制限（`google` タイプ用） |
| `discovery_url` | `null` | OIDC Discovery URL（`oidc` タイプで必須） |
| `scopes` | タイプ依存 | OAuth スコープ。多くの種別は `['openid', 'email', 'profile']`、GitHub は `['user:email']`。`OAUTH_PROVIDERS` では配列、設定画面では空白区切りで指定する |
| `auto_provision` | グローバル値 | プロバイダー別の JIT プロビジョニング設定 |
| `link_existing_users` | `verified_email` | ログインで既存ユーザーに結び付ける条件（`verified_email` / `email` / `never`） |
| `domain` | - | プロバイダードメイン（`okta`, `auth0`, `onelogin`, `keycloak`, `cognito` タイプで必須） |
| `button_style` | `null` | ボタンのスタイル（`light`, `dark`, `brand` など。使える値は種別ごとに異なる） |

### グローバル設定

| 定数 | デフォルト | 説明 |
|------|-----------|------|
| `OAUTH_SSO_ONLY` | `false` | `true` の場合、wp-login.php を OAuth ログインに置き換え。単一プロバイダーの場合は直接 IdP にリダイレクト、複数プロバイダーの場合はプロバイダーのボタンだけを表示。パスワードでのログインは断る（[既存ユーザーとの紐付け](#既存ユーザーとの紐付け)を参照） |
| `OAUTH_AUTO_PROVISION` | `false` | JIT ユーザープロビジョニング（プロバイダー別の `auto_provision` でオーバーライド可能） |
| `OAUTH_AUTHORIZE_PATH` | `/oauth/{provider}/authorize` | 認可エンドポイントパス |
| `OAUTH_CALLBACK_PATH` | `/oauth/{provider}/callback` | コールバックエンドポイントパス |
| `OAUTH_VERIFY_PATH` | `/oauth/{provider}/verify` | 検証エンドポイントパス |
| `OAUTH_BUTTON_DISPLAY` | `icon-text` | ログインボタン表示モード（`icon-text`, `icon-left`, `icon-only`, `text-only`） |

優先順位は **定数 > オプション（マルチサイトではネットワークオプション） > デフォルト** です。

## マルチサイト対応

設定はネットワークオプション（`get_site_option` / `update_site_option`）に保存し、すべてのサイトで同じ設定を使います。マルチサイトで設定を変更できるのは `manage_network_options` 権限を持つユーザー（スーパー管理者）だけで、サイトの管理者（`manage_options`）は変更できません。サイトの管理者が自分のサイトに別の IdP を設定し、ネットワークのユーザー（スーパー管理者を含む）としてログインすることを防ぐためです。設定画面は、プラグインをネットワークで有効にしたかサイトごとに有効にしたかに関係なく、ネットワーク管理画面に置きます。シングルサイトでは、これまでどおり `wp_options` に保存し、サイトの管理画面から `manage_options` で変更できます。

マルチサイト環境では、OAuth の `redirect_uri` はメインサイトの URL から構築されます。これは IdP 側に登録する Callback URL を 1 つに統一するためです。

```
redirect_uri = get_home_url(main_site_id, '/oauth/{provider}/callback')
```

### クロスサイトリダイレクト

サブサイトからの認証リクエストは以下のフローで処理されます:

1. サブサイトの `/oauth/{provider}/authorize` で認可リクエストを開始（`return_to` に元の URL を含む）
2. IdP がメインサイトの `/oauth/{provider}/callback` にコールバック
3. `CrossSiteRedirector` がワンタイムトークンをネットワーク共有のサイトトランジェントに保存
4. サブサイトの `/oauth/{provider}/verify` に自動フォーム POST でリダイレクト
5. `OAuthVerifyController` がトークンとサブサイトのバインディング Cookie を検証し、サブサイトでセッションを確立

state もネットワーク共有のサイトトランジェントに保存するため、サブサイトで始めたログインのコールバックをメインサイトで受け取れます。

## ユーザープロビジョニング

### JIT プロビジョニング

`OAUTH_AUTO_PROVISION` を `true` に設定する（またはプロバイダー別に `auto_provision` を設定する）と、IdP で認証済みの未登録ユーザーを自動作成します:

```php
define('OAUTH_AUTO_PROVISION', true);
```

ID トークン / UserInfo から以下のユーザー情報を設定します:
- `email` → `user_email`（作成時だけ）
- `name` → `display_name`
- `given_name` → `first_name`
- `family_name` → `last_name`

`user_email` 以外は、既存ユーザーのログインのたびに同期します。

新規ユーザーのロールは、ログインを処理するサイト（マルチサイトではメインサイト）の「新規ユーザーのデフォルト権限グループ」です。クレームに応じてロールを割り当てるには、[ロールプロビジョニングプラグイン](./role-provisioning-plugin.md)を使います。

### 既存ユーザーとの紐付け

ログインで既存の WordPress ユーザーに結び付けるかは、プロバイダーごとの `link_existing_users` で決めます。設定画面では各プロバイダーの「メールアドレスによる既存ユーザーとの連携」で選びます。

| 値 | 動作 |
|---|---|
| `verified_email`（既定） | プロバイダーが `email_verified: true` でメールアドレスを返し、そのアドレスのユーザーにまだサブジェクト ID がないときだけ結び付ける |
| `email` | メールアドレスが一致すれば結び付ける。IdP 側でメールアドレスを確認しているときだけ使う |
| `never` | ログインでは結び付けない。ユーザーがログイン後にプロフィールで紐付ける |

ログイン名の一致では結び付けません。`email_verified` を返さない GitHub などは、`verified_email` では既存ユーザーと結び付かないので、ログイン後の紐付けを使います。

> [!WARNING]
> SSO のみのサイト（`OAUTH_SSO_ONLY`）では、ログインで結び付かない既存ユーザー（SSO を入れる前からいたユーザーや、SCIM で作られたユーザー）はログインできません。パスワードでもログインできないため、プロフィールから紐付けることもできません。Entra ID は `email_verified` を送らないので、既定の `verified_email` では結び付きません。`tenant_id` に自分のテナント ID（`common` や `organizations` ではなく）を指定し、メールアドレスをテナントの管理者が管理しているなら、`email` にしてください。マルチテナント（`common` など）で `email` にすると、ほかのテナントの利用者が任意のメールアドレスを名乗れます。
>
> SAML と違い、SCIM で作られたユーザーを特別に結び付けることはしません。OAuth のサブジェクト ID は SCIM の `userName` と別の値で、照合に使える IdP 管理の値がないためです。

> [!NOTE]
> `OAUTH_SSO_ONLY` を有効にすると、`wp-login.php` への直接の送信、XML-RPC、ほかのプラグインのログインフォームを含め、ユーザー名とメールアドレスのどちらでもパスワードではログインできません。アプリケーションパスワード（REST API と XML-RPC）は使えます。IdP の障害などで入れなくなったときは、`wp-config.php` に `define('OAUTH_SSO_ONLY', false);` と書くと、設定画面の値より優先され、パスワードでログインできるようになります。復旧したらこの行を消してください。

```php
define('OAUTH_PROVIDERS', [
    'github' => [
        'type'                => 'github',
        'client_id'           => '...',
        'client_secret'       => '...',
        'link_existing_users' => 'never',
    ],
]);
```

### ログイン後の紐付け

ログイン中のユーザーは、プロフィール画面（`profile.php`）の「連携アカウント」で、プロバイダーごとに OAuth アカウントを紐付け・解除できます。「連携する」は nonce 付きで認可エンドポイントへ進み、IdP での認証後に、ログイン中のユーザーへサブジェクト ID を保存します。そのアカウントがほかのユーザーに紐付いている場合や、同じプロバイダーの別アカウントが紐付いている場合は、プロフィールにエラーを表示します。「連携を解除」は保存したサブジェクト ID を削除します。紐付けではログインし直しません。SSO のみのサイト（`OAUTH_SSO_ONLY`）では、紐付けがログイン手段になるため、「連携を解除」を表示しません。

## IdP 設定ガイド

### Google

1. [Google Cloud Console](https://console.cloud.google.com/) → API とサービス → 認証情報
2. OAuth 2.0 クライアント ID を作成
3. 承認済みのリダイレクト URI: `https://your-site.com/oauth/google/callback`
4. OAuth 同意画面でスコープ `email`, `profile`, `openid` を設定

```php
define('OAUTH_PROVIDERS', [
    'google' => [
        'type'          => 'google',
        'client_id'     => 'your-client-id.apps.googleusercontent.com',
        'client_secret' => 'GOCSPX-...',
        'hosted_domain' => 'example.com', // Google Workspace ドメイン制限
    ],
]);
```

### Microsoft Entra ID

1. [Azure Portal](https://portal.azure.com/) → Microsoft Entra ID → アプリの登録 → 新規登録
2. リダイレクト URI: `https://your-site.com/oauth/entra-id/callback`（Web プラットフォーム）
3. 証明書とシークレット → 新しいクライアントシークレットを作成
4. API のアクセス許可 → `openid`, `email`, `profile` を追加

```php
define('OAUTH_PROVIDERS', [
    'entra-id' => [
        'type'          => 'entra-id',
        'client_id'     => 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx',
        'client_secret' => 'your-client-secret',
        'tenant_id'     => 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx',
    ],
]);
```

### GitHub

1. [GitHub Settings](https://github.com/settings/developers) → OAuth Apps → New OAuth App
2. Authorization callback URL: `https://your-site.com/oauth/github/callback`
3. Client ID と Client Secret を取得

```php
define('OAUTH_PROVIDERS', [
    'github' => [
        'type'          => 'github',
        'client_id'     => 'Iv1.xxxxxxxxxxxx',
        'client_secret' => 'your-client-secret',
    ],
]);
```

> [!NOTE]
> GitHub は OAuth 2.0 のみ対応（OpenID Connect 非対応）。ID トークンは発行されず、UserInfo API（`/user`）からユーザー情報を取得します。メールアドレスは、GitHub のプロフィールで公開しているものだけが取れます。

### Keycloak

1. Keycloak 管理コンソール → Clients → Create client
2. Client type: OpenID Connect
3. Client ID: 任意（例: `wordpress`）
4. Valid redirect URIs: `https://your-site.com/oauth/keycloak/callback`
5. Client authentication: On → Credentials タブで Client Secret を取得

```php
define('OAUTH_PROVIDERS', [
    'keycloak' => [
        'type'          => 'keycloak',
        'client_id'     => 'wordpress',
        'client_secret' => 'your-client-secret',
        'domain'        => 'keycloak.example.com/realms/master',
    ],
]);
```

### 管理画面設定

プラグインの設定は管理画面（設定 → OAuth ログイン。マルチサイトではネットワーク管理画面の設定）からも行えます:

- **プロバイダー管理**: GUI でプロバイダーの追加・削除・並び替え
- **ブランドスタイル**: プロバイダーごとにボタンスタイル（ライト/ダーク/ブランド等）を選択
- **ボタン表示モード**: アイコン+テキスト / アイコン左寄せ+テキスト / アイコンのみ / テキストのみ
- **ボタンプレビュー**: 選択したスタイルのリアルタイムプレビュー

定数（`OAUTH_PROVIDERS` 等）で定義されたプロバイダーは管理画面から編集できません（読み取り専用として表示されます）。オプション（マルチサイトではネットワークオプション）で定義されたプロバイダーは GUI から編集可能です。

## セキュリティ考慮事項

- **PKCE（Proof Key for Code Exchange）**: GitHub と Facebook を除くプロバイダーで Authorization Code Flow with PKCE を使用。認可コードの横取り攻撃を防止
- **state パラメータ検証**: CSRF 攻撃を防止するため、state パラメータの生成・検証を実施。state はサイトトランジェントに 10 分間保存され、コールバック時に照合して削除
- **ブラウザバインディング**: ログインを始めたブラウザに `wppack_oauth_binding` Cookie を発行し、コールバックは同じ Cookie を持つブラウザでだけ完了します。他人が始めたログインのコールバック URL を開かされても、そのアカウントでログインしません（ログイン CSRF 対策）。HTTPS でないサイトでは、別のオリジンから POST で戻るログイン（Apple、マルチサイトの別ドメイン）にこの対策は効かず、紐付けもできません
- **HTTPS 強制**: 本番環境では HTTPS を使用すること。OAuth の redirect_uri は IdP 側でも HTTPS を要求するのが一般的
- **`#[\SensitiveParameter]`**: `client_secret` は `#[\SensitiveParameter]` 属性でスタックトレースからの漏洩を防止
- **hostedDomain 検証**: Google プロバイダーで `hosted_domain` を設定すると、指定ドメインのアカウントのみ認証を許可。ID トークンの `hd` クレームをサーバー側で検証
- **ID トークン検証**: OIDC プロバイダーでは JWKS エンドポイントから公開鍵を取得し、ID トークンの署名・issuer・audience・有効期限・nonce を検証
- **シークレット管理**: `client_secret` を `wp-config.php` に直接記述する代わりに、環境変数やシークレット管理サービス（AWS Secrets Manager 等）の利用を推奨

## エンドポイント一覧

| メソッド | パス | 説明 |
|---------|------|------|
| GET | `/oauth/{provider}/authorize` | 認可リクエストを開始。state と PKCE code_verifier を生成し、IdP の Authorization Endpoint にリダイレクト |
| GET, POST | `/oauth/{provider}/callback` | IdP からのコールバック。認可コードをトークンに交換し、ユーザー認証を完了。POST は Apple（`response_mode=form_post`）用 |
| POST | `/oauth/{provider}/verify` | マルチサイトのクロスサイトトークン検証。メインサイトで発行されたワンタイムトークンを検証し、サブサイトでセッションを確立 |

パスはデフォルトで `/oauth/{provider}/...` 形式です。`OAUTH_AUTHORIZE_PATH`, `OAUTH_CALLBACK_PATH`, `OAUTH_VERIFY_PATH` で個別に変更可能です。
