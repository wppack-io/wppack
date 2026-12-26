# OAuth プロバイダー

[English](../../../../components/security/oauth/providers.md) | 日本語

対応プロバイダーの一覧と、IdP ごとの設定です。組み込み方は[ログインを組み込む](README.md#ログインを組み込む)を参照してください。

## 対応プロバイダー

| プロバイダー | 識別子 | クラス | 方式 | 固有の設定 | IdP からのログアウト |
|---|---|---|---|---|---|
| Amazon | `amazon` | `AmazonProvider` | OAuth 2.0 | — | — |
| Apple | `apple` | `AppleProvider` | OIDC | — | — |
| Auth0 | `auth0` | `Auth0Provider` | OIDC | `domain` | 対応 |
| Amazon Cognito | `cognito` | `CognitoProvider` | OIDC | `domain` | 対応 |
| d アカウント | `d-account` | `DAccountProvider` | OIDC | — | — |
| Discord | `discord` | `DiscordProvider` | OAuth 2.0 | — | — |
| Facebook | `facebook` | `FacebookProvider` | OAuth 2.0 | — | — |
| GitHub | `github` | `GitHubProvider` | OAuth 2.0 | — | — |
| Google | `google` | `GoogleProvider` | OIDC | `hostedDomain`（任意） | — |
| Keycloak | `keycloak` | `KeycloakProvider` | OIDC | `domain` | 対応 |
| LINE | `line` | `LineProvider` | OIDC | — | — |
| Microsoft（個人アカウント） | `microsoft` | `MicrosoftProvider` | OIDC | — | 対応 |
| Microsoft Entra ID | `entra-id` | `EntraIdProvider` | OIDC | `tenantId` | 対応 |
| Okta | `okta` | `OktaProvider` | OIDC | `domain` | 対応 |
| OneLogin | `onelogin` | `OneLoginProvider` | OIDC | `domain` | 対応 |
| Slack | `slack` | `SlackProvider` | OIDC | — | — |
| Yahoo | `yahoo` | `YahooProvider` | OIDC | — | — |
| Yahoo! JAPAN | `yahoo-japan` | `YahooJapanProvider` | OIDC | — | — |
| その他の OIDC 準拠 IdP | `oidc` | `GenericOidcProvider` | OIDC | `discoveryUrl` | IdP による |

クラスの名前空間は `WPPack\Component\Security\Bridge\OAuth\Provider\` です。どのプロバイダーも、第 1 引数に `OAuthConfiguration` を渡して作成します。「固有の設定」はコンストラクターの引数です。ただし `discoveryUrl` は `OAuthConfiguration` に指定します。

## スコープ

`OAuthConfiguration` の `scopes` を省略すると、`openid`、`email`、`profile` を要求します。次のプロバイダーはスコープの名前が異なるため、`scopes: []` を指定してください。空の配列を渡すと、プロバイダーの既定のスコープが使用されます。

| プロバイダー | 既定のスコープ |
|---|---|
| Amazon | `profile` |
| Apple | `openid`、`email`、`name` |
| Discord | `identify`、`email` |
| Facebook | `email`、`public_profile` |
| GitHub | `read:user`、`user:email` |

## IdP の登録手順

いずれも、`https://example.com/oauth/callback` をコールバック URL とする例です。

### Google

1. Google Cloud Console の**認証情報**で、OAuth 2.0 クライアント ID を作成します。
2. **承認済みのリダイレクト URI** にコールバック URL を登録します。

ログインを Google Workspace の組織に限定するには、`hostedDomain` を指定します。複数のドメインは配列で指定します。ID トークンの `hd` クレームも検証するため、ほかの組織のアカウントではログインできません。

```php
$provider = new GoogleProvider($configuration, hostedDomain: 'example.com');
```

### Microsoft Entra ID

1. Azure Portal の**アプリの登録**で、新しいアプリケーションを登録します。
2. **リダイレクト URI** に、Web プラットフォームとしてコールバック URL を登録します。
3. **証明書とシークレット**で、クライアントシークレットを作成します。

```php
$provider = new EntraIdProvider($configuration, tenantId: 'your-tenant-id');
```

| `tenantId` | ログインできるアカウント |
|---|---|
| テナント ID（GUID） | そのテナントのユーザー |
| `organizations` | すべての組織のユーザー |
| `common` | すべての組織のユーザーと、個人の Microsoft アカウント |
| `consumers` | 個人の Microsoft アカウント（`MicrosoftProvider` と同じ） |

自社のユーザーだけに限定する場合は、テナント ID を指定してください。上記以外の値では `InvalidArgumentException` がスローされます。

### GitHub

1. GitHub の **Settings > Developer settings > OAuth Apps** で、新しい OAuth App を登録します。
2. **Authorization callback URL** にコールバック URL を登録します。

GitHub は ID トークンを発行しないため、ユーザー情報を API から取得します。`OAuthAuthenticator` に `httpClient` を渡してください。メールアドレスが確認済みかどうかは取得できないため、既定の設定では[既存ユーザーと紐付けられません](users.md#既存ユーザーとの紐付け)。

### Okta、Auth0、OneLogin、Keycloak、Cognito

`domain` からエンドポイントの URL を組み立てます。

```php
$provider = new OktaProvider($configuration, domain: 'dev-123456.okta.com');
```

| クラス | domain 例 |
|-------|-----------|
| `OktaProvider` | `dev-123456.okta.com` |
| `Auth0Provider` | `your-tenant.auth0.com` |
| `OneLoginProvider` | `your-company.onelogin.com` |
| `KeycloakProvider` | `keycloak.example.com/realms/myrealm` |
| `CognitoProvider` | `your-domain.auth.us-east-1.amazoncognito.com` |

### その他の OIDC 準拠 IdP

Discovery Document（`.well-known/openid-configuration`）の URL を指定します。

```php
use WPPack\Component\Security\Bridge\OAuth\Token\OidcDiscovery;

$configuration = new OAuthConfiguration(
    clientId: OIDC_CLIENT_ID,
    clientSecret: OIDC_CLIENT_SECRET,
    redirectUri: home_url('/oauth/callback'),
    discoveryUrl: 'https://idp.example.com/.well-known/openid-configuration',
);

$provider = new GenericOidcProvider(
    $configuration,
    discovery: new OidcDiscovery($httpClient, new TransientManager()),
);
```

Discovery Document は、最初に必要になった時点で取得し、24 時間キャッシュします。取得に失敗した場合、ログインは失敗します。Discovery に対応していない IdP では、`OAuthConfiguration` に[エンドポイントを個別に指定](reference.md#oauthconfiguration)します。

## プロバイダーごとの動作

| プロバイダー | 動作 |
|---|---|
| Amazon | `user_id` をユーザーの識別子として使用する |
| Apple | コールバックは POST（`form_post`）で届く。ユーザー情報は ID トークンから取得する |
| d アカウント | JWKS の URL は組み込み。`jwksUri` または Discovery Document を指定すると、そちらを優先する |
| Discord | メールアドレスの `verified` を、確認済みかどうかの判定に使用する |
| Facebook | Graph API v21.0 を使用する。PKCE の `code_challenge` は送信しない |
| GitHub | PKCE の `code_challenge` は送信しない |
| LINE | ID トークンがない場合は、`/v2/profile` からユーザー情報を取得する |
| Microsoft、Entra ID | アカウントの選択画面を毎回表示する（`prompt=select_account`） |

## 組み込みのエンドポイントを更新する

Google、Microsoft、Entra ID、Yahoo、Yahoo! JAPAN、d アカウント、Okta、Auth0、OneLogin、Keycloak、Cognito は、組み込みのエンドポイントを使用します。IdP が公開する最新の値を使用する場合は、Discovery Document を渡します。自動では取得しません。

```php
$provider->setDiscoveryDocument($discovery->discover($provider->getDiscoveryUrl()));
```

Google の URL は、定数 `GoogleProvider::DISCOVERY_URL` で取得します。

## プロバイダーの一覧をコードで取得する

設定画面などで選択肢を表示する場合は、`ProviderRegistry` を使用します。

```php
use WPPack\Component\Security\Bridge\OAuth\Provider\ProviderDefinition;
use WPPack\Component\Security\Bridge\OAuth\Provider\ProviderRegistry;

// 全プロバイダー定義を取得
$definitions = ProviderRegistry::definitions();

// 特定プロバイダーの定義
$def = ProviderRegistry::definition('google');
$def->type;           // 'google'
$def->label;          // 'Google'
$def->dropdownLabel;  // 'Google'
$def->oidc;           // true
$def->requiredFields; // []
$def->defaultScopes;  // ['openid', 'email', 'profile']

// プロバイダークラスを取得
$class = ProviderRegistry::providerClass('google'); // GoogleProvider::class

// プロバイダー識別子の一覧
$types = ProviderRegistry::types(); // ['amazon', 'apple', ...]
```

存在しない識別子では、`definition()` と `providerClass()` は `null` を返します。

| プロパティ | 型 | 説明 |
|-----------|------|------|
| `type` | `string` | プロバイダー識別子（`google`, `entra-id` 等） |
| `label` | `string` | 表示名（`Google`, `Entra ID` 等） |
| `dropdownLabel` | `string` | ドロップダウン用表示名（`Google`, `Microsoft Entra ID` 等） |
| `oidc` | `bool` | OIDC 対応かどうか |
| `requiredFields` | `list<string>` | 追加必須フィールド（`['domain']`, `['tenant_id']` 等） |
| `optionalFields` | `list<string>` | 追加の任意フィールド（Google の `['hosted_domain']`） |
| `defaultScopes` | `list<string>` | デフォルトスコープ（OAuth Login プラグインが使用） |
