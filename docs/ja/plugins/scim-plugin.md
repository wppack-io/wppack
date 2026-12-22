# ScimPlugin

[English](../../plugins/scim-plugin.md) | 日本語

SCIM 2.0 プロビジョニングを WordPress に統合するプラグイン。`wppack/scim` コンポーネントを利用し、定数・環境変数・管理画面による設定・DI コンテナ統合・Bearer トークン認証を提供する。

## 概要

ScimPlugin は `wppack/scim` の SCIM 2.0 プロビジョニング機能を WordPress プラグインとして使えるようにするパッケージです:

- **ユーザープロビジョニング**: IdP からの自動ユーザー作成・更新・無効化・削除
- **グループ管理**: SCIM Group を WordPress ロールとして作成・更新・削除
- **Bearer トークン認証**: ステートレスな API 認証
- **設定**: `wp-config.php` の `define()`、環境変数、または管理画面で設定
- **イベント連携**: プロビジョニングライフサイクルイベントの発行
- **マルチサイト対応**: メインサイトのみでルート登録、全サイトにロール定義を伝播

## アーキテクチャ

### パッケージ構成

```
wppack/security              ← 認証基盤（AuthenticationManager, StatelessAuthenticatorInterface）
    ↑
wppack/scim                  ← SCIM 2.0 実装（Controller, Repository, Mapper, Filter, Patch）
    ↑
wppack/scim-plugin           ← WordPress 統合（DI, 認証, 設定）
```

### レイヤー構成

```
src/Plugin/ScimPlugin/
├── wppack-scim.php                               ← Bootstrap（Kernel::registerPlugin）
├── src/
│   ├── ScimPlugin.php                            ← PluginInterface 実装
│   ├── Admin/
│   │   ├── ScimSettingsPage.php                  ← 設定ページ UI（WordPress Components）
│   │   └── ScimSettingsController.php            ← 設定 REST API
│   ├── Configuration/
│   │   └── ScimConfiguration.php                 ← 設定 VO（定数 / 環境変数 / オプション）
│   └── DependencyInjection/
│       └── ScimPluginServiceProvider.php          ← サービス登録
└── tests/
```

## プロビジョニングフロー

### User CREATE

```
┌─ IdP ──────────────────────────────────────────┐
│                                                 │
│  1. POST /wp-json/scim/v2/Users                 │
│     Authorization: Bearer {token}               │
│     Body: { userName, emails, name, ... }       │
│                                                 │
│  2. ScimBearerAuthenticator                     │
│     → hash_equals() でトークン検証               │
│     → ServiceToken 生成（トークンベース認可）     │
│                                                 │
│  3. UserController::create()                    │
│     → userName と emails の必須チェック          │
│     → UserAttributeMapper::toWordPress()        │
│     → externalId 重複チェック                    │
│     → userName 重複チェック                      │
│     → ScimUserRepository::create()              │
│                                                 │
│  4. UserProvisionedEvent をディスパッチ           │
│                                                 │
│  5. HTTP 201 + SCIM User JSON + Location ヘッダー│
│                                                 │
└─────────────────────────────────────────────────┘
```

### User UPDATE / PATCH

```
┌─ IdP ──────────────────────────────────────────┐
│                                                 │
│  PUT  /wp-json/scim/v2/Users/{id}               │
│  PATCH /wp-json/scim/v2/Users/{id}              │
│                                                 │
│  → userName immutability チェック                │
│  → PatchProcessor で差分適用（PATCH の場合）      │
│  → UserAttributeMapper::toWordPress()           │
│  → active=false の場合 → deactivate()           │
│  → active=true に戻した場合 → reactivate()      │
│  → UserUpdatedEvent と、変化に応じて             │
│    UserDeactivatedEvent / UserReactivatedEvent  │
│                                                 │
└─────────────────────────────────────────────────┘
```

### Group CRUD

```
┌─ IdP ──────────────────────────────────────────┐
│                                                 │
│  SCIM Group = WordPress ロール                  │
│                                                 │
│  POST   /scim/v2/Groups     → ロール作成        │
│  PUT    /scim/v2/Groups/{id} → ロール更新       │
│  PATCH  /scim/v2/Groups/{id} → メンバー追加/削除│
│  DELETE /scim/v2/Groups/{id} → ロール削除       │
│                                                 │
│  メンバー変更時:                                 │
│  → GroupMembershipChangedEvent(added, removed)  │
│                                                 │
└─────────────────────────────────────────────────┘
```

> **メンバーシップとロール操作**
>
> - SCIM グループメンバーシップはユーザーメタ（`_wppack_scim_group_{roleName} = '1'`）として保存される
> - メンバー追加・削除は WordPress ロール割り当てに影響しない（メタデータのみ）
> - メンバーシップに応じてロールを割り当てるには、`GroupMembershipChangedEvent`（`getRoleName()`、`getAdded()`、`getRemoved()`）のリスナーを書く
> - ユーザー無効化時（`active=false`）は、所属する全サイトで `set_role('')` によるロール剥奪 + ログインブロック（パスワード・SSO・パスキー）+ セッションの破棄 + マルチサイトでは `wp_users` の `deleted` フラグの設定
> - 再有効化時（`active=true`）は、所属するサイトのうちロールのないサイトで `SCIM_DEFAULT_ROLE` を割り当てる（無効化前のロールは戻らない）

> **SSO との組み合わせ**
>
> SCIM で作ったユーザーは、SAML の NameID がログイン名（`userName`）と同じなら、最初の SAML ログインでそのまま紐付きます（`SAML_LINK_EXISTING_USERS=never` でも）。OAuth ではこの扱いはないので、SSO のみのサイトではプロバイダーの `link_existing_users` を確かめてください（[OAuth Login プラグイン](./oauth-login-plugin.md)）。

## カスタム属性マッピング

デフォルトの SCIM 属性マッピングに加え、カスタム SCIM 属性を WordPress ユーザーメタにマッピングできます。

### 宣言的マッピング（ScimAttributeMapping）

`ScimAttributeMapping` で、リソース直下の SCIM 属性名と WordPress メタキーの対応を定義します:

```php
use WPPack\Component\Scim\Mapping\ScimAttributeMapping;
use WPPack\Component\Scim\Mapping\UserAttributeMapper;

// カスタム ServiceProvider でオーバーライド
$builder->findDefinition(UserAttributeMapper::class)
    ->setArgument('$customMappings', [
        new ScimAttributeMapping('userType', 'user_type'),
        new ScimAttributeMapping('preferredLanguage', 'preferred_language'),
    ]);
```

値が文字列の属性だけを対象とし、`sanitize_text_field()` でサニタイズしてユーザーメタに保存します。保存した値は、PATCH の差分を適用する元のデータにも使います。SCIM レスポンスには含まれません。

Enterprise 拡張（`urn:ietf:params:scim:schemas:extension:enterprise:2.0:User`）のような入れ子の属性には使えません。次のイベントで処理してください。

### イベントによるカスタマイズ

条件分岐や値の結合など、宣言的マッピングで対応できない複雑なロジックにはイベントリスナーを使用します:

```php
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\Scim\Event\ScimUserAttributesMappedEvent;

final class CustomScimMapper
{
    #[AsEventListener]
    public function __invoke(ScimUserAttributesMappedEvent $event): void
    {
        $scim = $event->getScimAttributes();
        $meta = $event->getMeta();

        // 条件付きマッピング
        if (isset($scim['title']) && str_contains($scim['title'], 'Manager')) {
            $meta['is_manager'] = '1';
        }

        // 入れ子の属性（Enterprise 拡張）
        $department = $scim['urn:ietf:params:scim:schemas:extension:enterprise:2.0:User']['department'] ?? null;
        if (is_string($department)) {
            $meta['department'] = sanitize_text_field($department);
        }

        $event->setMeta($meta);
    }
}
```

リスナーのクラスは DI コンテナにサービスとして登録してください。詳細は [Scim コンポーネントのドキュメント](../components/scim/README.md#カスタム属性マッピング) を参照してください。

## 依存パッケージ

| パッケージ | 用途 |
|-----------|------|
| wppack/scim | SCIM 2.0 コア実装（Controller, Repository, Mapper, Filter） |
| wppack/security | 認証基盤（AuthenticationManager, StatelessAuthenticatorInterface） |
| wppack/dependency-injection | DI コンテナ |
| wppack/event-dispatcher | イベントシステム |
| wppack/http-foundation | Request/Response 抽象化 |
| wppack/kernel | プラグインブートストラップ（PluginInterface） |
| wppack/rest | REST API エンドポイント登録（RestRegistry） |
| wppack/site | マルチサイト対応（BlogSwitcher） |
| wppack/user | ユーザーリポジトリ（UserRepositoryInterface） |

## 名前空間

```
WPPack\Plugin\ScimPlugin\
```

## 設定

### 環境変数

`wp-config.php` で `define()` を使って設定します。環境変数（`getenv()` で読めるもの）にも対応。`SCIM_BEARER_TOKEN` がどこにも設定されていない間は、SCIM のエンドポイントは登録されません。

優先順位: **定数 > 環境変数 > オプション（マルチサイトではネットワークオプション） > デフォルト**

#### 必須

| 変数 | 説明 |
|------|------|
| `SCIM_BEARER_TOKEN` | SCIM API 認証用 Bearer トークン |

#### オプション

| 変数 | デフォルト | 説明 |
|------|-----------|------|
| `SCIM_AUTO_PROVISION` | `true` | SCIM によるユーザー作成の許可（`false` では作成を 403 で断る。更新と無効化はできる） |
| `SCIM_DEFAULT_ROLE` | `subscriber` | 作成時と再有効化時に割り当てるロール |
| `SCIM_ALLOW_GROUP_MANAGEMENT` | `true` | SCIM によるグループ（ロール）の作成・更新・削除の許可 |
| `SCIM_ALLOW_USER_DELETION` | `false` | 永続的なユーザー削除の許可（false = 無効化のみ） |
| `SCIM_MAX_RESULTS` | `100` | 一覧リクエストの最大結果数（1〜1000） |

### 設定例

```php
// wp-config.php
define('SCIM_BEARER_TOKEN', 'your-secure-random-token');
define('SCIM_DEFAULT_ROLE', 'subscriber');
define('SCIM_ALLOW_USER_DELETION', false);
```

## エンドポイント一覧

| メソッド | エンドポイント | 説明 |
|---------|--------------|------|
| GET | `/wp-json/scim/v2/ServiceProviderConfig` | サービスプロバイダー設定 |
| GET | `/wp-json/scim/v2/Schemas` | スキーマ定義一覧 |
| GET | `/wp-json/scim/v2/Schemas/{id}` | 個別スキーマ取得 |
| GET | `/wp-json/scim/v2/ResourceTypes` | リソースタイプ定義一覧 |
| GET | `/wp-json/scim/v2/ResourceTypes/{id}` | 個別リソースタイプ取得 |
| GET | `/wp-json/scim/v2/Users` | ユーザー一覧（フィルター・ページネーション対応） |
| POST | `/wp-json/scim/v2/Users` | ユーザー作成 |
| GET | `/wp-json/scim/v2/Users/{id}` | ユーザー取得 |
| PUT | `/wp-json/scim/v2/Users/{id}` | ユーザー置換 |
| PATCH | `/wp-json/scim/v2/Users/{id}` | ユーザー部分更新 |
| DELETE | `/wp-json/scim/v2/Users/{id}` | ユーザー削除（`SCIM_ALLOW_USER_DELETION=false` では無効化） |
| GET | `/wp-json/scim/v2/Groups` | グループ一覧 |
| POST | `/wp-json/scim/v2/Groups` | グループ作成 |
| GET | `/wp-json/scim/v2/Groups/{id}` | グループ取得 |
| PUT | `/wp-json/scim/v2/Groups/{id}` | グループ置換 |
| PATCH | `/wp-json/scim/v2/Groups/{id}` | グループ部分更新 |
| DELETE | `/wp-json/scim/v2/Groups/{id}` | グループ削除 |

Bearer トークンは `/wp-json/scim/v2` で始まるパスでだけ受け付けます。パーマリンクを「基本」以外にしてください。ユーザーの作成には `userName` と `emails` が必要で、`userName` は作成後に変更できません。

## IdP 設定ガイド

### Entra ID (Azure AD)

1. Azure Portal → Enterprise Applications → 新しいアプリケーション作成
2. Provisioning → Automatic に設定
3. 以下を入力:
   - Tenant URL: `https://your-site.com/wp-json/scim/v2`
   - Secret Token: `SCIM_BEARER_TOKEN` に設定した値

```php
// wp-config.php
define('SCIM_BEARER_TOKEN', 'your-azure-provisioning-token');
```

### Okta

1. Applications → SCIM 2.0 アプリを作成
2. Provisioning → Integration に設定:
   - SCIM connector base URL: `https://your-site.com/wp-json/scim/v2`
   - Authentication Mode: HTTP Header
   - Authorization: `SCIM_BEARER_TOKEN` の値

```php
define('SCIM_BEARER_TOKEN', 'your-okta-provisioning-token');
```

### OneLogin

1. Applications → SCIM 2.0 アプリを追加
2. Configuration:
   - SCIM Base URL: `https://your-site.com/wp-json/scim/v2`
   - SCIM Bearer Token: `SCIM_BEARER_TOKEN` の値

```php
define('SCIM_BEARER_TOKEN', 'your-onelogin-provisioning-token');
```

## 設定ページ

管理画面の **設定 > SCIM** に設定ページを提供します。WordPress Components（`@wordpress/components`）で構築され、カスタム REST API エンドポイント（`/wppack/v1/scim/settings`）を使用します。

### 機能

- **Bearer トークン設定**: SCIM API 認証用トークンの設定
- **プロビジョニング設定**: 自動プロビジョニング、デフォルトロール、グループ管理、ユーザー削除の切り替え
- **最大結果数設定**: 一覧リクエストの最大結果数
- **エンドポイント URL 表示**: SCIM の各リソース（Users, Groups など）の URL を表示

### セキュリティ

- `#[IsGranted('manage_options')]` による権限チェック。マルチサイトでは加えて `manage_network_options` が必要
- 設定はネットワークオプション（`get_site_option` / `update_site_option`）に保存し、すべてのサイトで同じ設定を使います。マルチサイトで設定を変更できるのは `manage_network_options` 権限を持つユーザー（スーパー管理者）だけで、サイトの管理者（`manage_options`）は変更できません。サイトの管理者が自分のサイトに Bearer トークンを設定し、ネットワーク全体のユーザーをプロビジョニングすることを防ぐためです。設定画面は、プラグインをネットワークで有効にしたかサイトごとに有効にしたかに関係なく、ネットワーク管理画面に置きます。シングルサイトでは、これまでどおり `wp_options` に保存し、サイトの管理画面から `manage_options` で変更できます。
- PHP 定数/環境変数で設定されている項目は readonly 表示
- Bearer トークンは API レスポンスでマスク（`ScimConfiguration::MASKED_VALUE`）
- マスク値がそのまま送信された場合は既存値を保持

### REST API エンドポイント

| メソッド | エンドポイント | 説明 |
|---------|--------------|------|
| GET | `/wppack/v1/scim/settings` | 現在の設定を取得 |
| POST | `/wppack/v1/scim/settings` | 設定を保存 |

## セキュリティ考慮事項

- **トークン管理**: `SCIM_BEARER_TOKEN` は十分な長さ（64 文字以上推奨）のランダム文字列を使用。シークレット管理サービス経由での注入を推奨
- **SensitiveParameter**: `ScimConfiguration::$bearerToken` は `#[\SensitiveParameter]` でスタックトレースからの漏洩を防止
- **定数時間比較**: `hash_equals()` によるタイミング攻撃対策
- **HTTPS 必須**: Bearer トークンは平文で送信されるため、本番環境では HTTPS を必須化
- **トークンベース認可**: SCIM API は `ServiceToken` を使用し、WordPress ユーザーに依存しない最小権限（`scim_provision`）で認可。`manage_options` のような広い権限を付与しない
- **削除制御**: デフォルトで `SCIM_ALLOW_USER_DELETION=false`（無効化のみ）。完全削除は明示的に有効化が必要
- **ユーザー無効化の多層防御**: SCIM メタ（`_wppack_scim_active = '0'`）+ ログインブロック（パスワード・SSO・パスキー）+ セッションの破棄 + 所属する全サイトでのロール剥奪 + マルチサイトでの `wp_users` の `deleted` フラグ
- **ログインブロックの範囲**: 無効化したユーザーのログインを断るのは、プラグインが有効で `SCIM_BEARER_TOKEN` が設定されている間だけです。アプリケーションパスワードによる API の認証は断りません（ロールは剥奪済み）。必要ならアプリケーションパスワードも取り消してください
- **マルチサイト**: SCIM エンドポイントはメインサイトのみで登録。無効化したユーザーのログインは全サイトで断る。ロール定義 CRUD は全サイトに伝播
