# Scim Component

[English](../../../components/scim/README.md) | 日本語

**パッケージ:** `wppack/scim`
**名前空間:** `WPPack\Component\Scim\`
**Category:** Identity & Security

WordPress 上で SCIM 2.0（RFC 7643/7644）プロビジョニングを実現するコンポーネントです。Azure AD、Okta、OneLogin などの IdP からのユーザー・グループの自動プロビジョニングを提供します。

## インストール

```bash
composer require wppack/scim
```

## 基本コンセプト

### Before（従来の WordPress）

```php
// IdP のユーザー変更を手動で反映
// - 管理者が CSV をインポート
// - カスタム API を独自実装
// - ユーザーの無効化は手動操作
```

### After（WPPack Scim）

```php
// IdP が SCIM API を呼び出し、自動的にプロビジョニング
// POST /wp-json/scim/v2/Users → ユーザー作成
// PATCH /wp-json/scim/v2/Users/42 → 属性更新
// DELETE /wp-json/scim/v2/Users/42 → ユーザー無効化（設定により削除）
// PUT /wp-json/scim/v2/Groups/editor → グループ更新
```

### アーキテクチャ概要

| 概念 | 説明 |
|---|---|
| Controller | REST API エンドポイント（Users, Groups, Schemas, ResourceTypes, ServiceProviderConfig） |
| Repository | WordPress ユーザー・ロールの CRUD 操作 |
| Mapper | SCIM 属性と WordPress データの双方向変換 |
| Filter | SCIM フィルター式の解析と `WP_User_Query` への変換 |
| PatchProcessor | RFC 7644 §3.5.2 PATCH 操作の処理 |
| Serializer | WordPress オブジェクトから SCIM JSON への変換 |
| Authenticator | Bearer トークン認証（`StatelessAuthenticatorInterface`）、無効化したユーザーのログイン拒否 |
| Event | プロビジョニングライフサイクルイベント |

## 認証

### Bearer トークン認証フロー

```
┌─ IdP ──────────────────────────────────────────┐
│                                                 │
│  1. Authorization: Bearer {token} でリクエスト   │
│                                                 │
│  2. ScimBearerAuthenticator::supports()         │
│     → パス /wp-json/scim/v2/* かつ              │
│       Authorization: Bearer ヘッダーあり？       │
│                                                 │
│  3. ScimBearerAuthenticator::authenticate()     │
│     → hash_equals() で定数時間トークン比較       │
│     → SelfValidatingPassport（サービス識別子）    │
│                                                 │
│  4. ServiceToken 生成                            │
│     → capabilities: ['scim_provision']           │
│     → WordPress ユーザーなし（トークンベース認可）│
│                                                 │
│  5. CapabilityVoter                              │
│     → ServiceToken の capabilities をチェック     │
│     → 'scim_provision' あり → GRANTED            │
│                                                 │
└─────────────────────────────────────────────────┘
```

`ScimBearerAuthenticator` は Security コンポーネントの `StatelessAuthenticatorInterface` を実装し、`determine_current_user` フィルター経由で毎リクエスト検証されます。認証成功時は `ServiceToken` を生成し、WordPress ユーザーに依存しないトークンベースの認可を行います。

```php
use WPPack\Component\Scim\Authentication\ScimBearerAuthenticator;

$authenticator = new ScimBearerAuthenticator(
    bearerToken: $token,               // #[\SensitiveParameter]
    pathPrefix: '/wp-json/scim/v2',    // デフォルト
);
```

`pathPrefix` は、サイトのディレクトリを除いたパス（`SitePath`）と比べます。`https://example.com/blog` のようなサブディレクトリのサイトでも、既定値のまま使えます。REST API のプレフィックスを `rest_url_prefix` フィルターで変えているサイトでは指定してください。空のトークンを渡すと `InvalidArgumentException` をスローします。

## ユーザープロビジョニング

### CRUD 操作

| 操作 | HTTP メソッド | エンドポイント | 説明 |
|------|-------------|---------------|------|
| 一覧 | GET | `/scim/v2/Users` | フィルター・ページネーション対応 |
| 取得 | GET | `/scim/v2/Users/{id}` | 単一ユーザー取得 |
| 作成 | POST | `/scim/v2/Users` | ユーザー作成。`userName` と `emails` が必須 |
| 置換 | PUT | `/scim/v2/Users/{id}` | 送られた属性を更新 |
| 部分更新 | PATCH | `/scim/v2/Users/{id}` | PATCH 操作 |
| 削除 | DELETE | `/scim/v2/Users/{id}` | ユーザーを無効化。`allowUserDeletion` が `true` なら削除 |

`UserController` の動作は、コンストラクタの引数で変えられます:

| 引数 | デフォルト | 説明 |
|---|---|---|
| `maxResults` | `100` | 一覧で返す件数の上限 |
| `baseUrl` | `''` | レスポンスの `meta.location` などに付ける REST API の URL（`rest_url()` の末尾のスラッシュを除いたもの） |
| `defaultRole` | `'subscriber'` | 作成したユーザーと、ロールがない状態で再有効化したユーザーのロール |
| `allowUserDeletion` | `false` | DELETE でユーザーを削除するか。`false` なら無効化する |
| `autoProvision` | `true` | `false` なら POST を 403 で断る |

`externalId` は一意です。ほかのユーザーが使っている `externalId` を送ると 409 になります。`active` は真偽値のほか、文字列（`"True"` / `"False"`）も受け付けます。

### 属性マッピング

`UserAttributeMapper` が SCIM 属性と WordPress データを双方向に変換します:

| SCIM 属性 | WordPress フィールド | 備考 |
|-----------|---------------------|------|
| `userName` | `user_login` | 作成後は immutable |
| `name.givenName` | `first_name` | |
| `name.familyName` | `last_name` | |
| `displayName` | `display_name` | |
| `nickName` | `nickname` | |
| `profileUrl` | `user_url` | |
| `emails[primary].value` | `user_email` | primary メールを使用。なければ先頭のメール |
| `externalId` | `_wppack_scim_external_id` (meta) | IdP 側 ID |
| `active` | `_wppack_scim_active` (meta) | `0`/`1` |
| `locale` | `locale` (meta) | |
| `timezone` | `_wppack_scim_timezone` (meta) | |
| `title` | `_wppack_scim_title` (meta) | |

PUT で省略した属性は、WordPress に保存されている値のまま残ります。`title` のような任意の属性の値を消すには、PUT で空文字列を送るか、PATCH の `remove` を使ってください。`displayName` と `nickName` を消すと、WordPress は代わりにログイン名を保存します。`emails` と `active` は消せず、値がそのまま残ります。

すべてのユーザー入力は WordPress のサニタイズ関数（`sanitize_user`, `sanitize_email`, `sanitize_text_field`, `esc_url_raw`）で処理されます。

SCIM で作ったユーザーには、ユーザーメタ `_wppack_provisioned`（`WPPack\Component\Security\Authentication\ProvisionedUser::META_KEY`）を `'1'` で保存します。SAML ログインは、NameID がこのユーザーのログイン名（`userName`）と同じなら、既存ユーザーを紐付けない設定でもこのユーザーに紐付けます（[SAML Security](../security/saml-security.md)）。

### カスタム属性マッピング

#### カスタムマッピング定義 (ScimAttributeMapping)

カスタムマッピングはユーザーメタのみを対象とします。`ScimAttributeMapping` でカスタム SCIM 属性と WordPress ユーザーメタの対応を定義します:

```php
use WPPack\Component\Scim\Mapping\ScimAttributeMapping;

// コンストラクタ: ScimAttributeMapping(string $scimPath, string $metaKey)
new ScimAttributeMapping('userType', 'user_type');
```

DI でカスタムマッピングを `UserAttributeMapper` に注入します:

```php
use WPPack\Component\Scim\Mapping\ScimAttributeMapping;
use WPPack\Component\Scim\Mapping\UserAttributeMapper;

$builder->findDefinition(UserAttributeMapper::class)
    ->setArgument('$customMappings', [
        new ScimAttributeMapping('userType', 'user_type'),
        new ScimAttributeMapping('urn:ietf:params:scim:schemas:extension:enterprise:2.0:User:department', 'department'),
    ]);
```

マッピングは両方向に働き、保存したメタはレスポンスにも含まれます。スキーマ拡張の属性を返すときは、`schemas` にそのスキーマも加えます。

対象は、値が文字列の属性です。入れ子の属性は `.` で（`name.middleName`）、スキーマ拡張の属性はスキーマ名の後に `:` を付けて書きます。

#### イベントによるカスタマイズ

カスタムマッピングで対応できないケース（条件分岐、複数属性の結合など）では、イベントリスナーで自由にカスタマイズできます。

**ScimUserAttributesMappedEvent**（SCIM → WordPress 方向）

SCIM 属性から WordPress データへのマッピング完了後、永続化前にディスパッチされます。`$data`（`wp_insert_user` / `wp_update_user` 引数）と `$meta`（ユーザーメタ）は変更可能、`$scimAttributes` は読み取り専用です。

**ScimUserSerializedEvent**（WordPress → SCIM 方向）

WordPress ユーザーから SCIM JSON への変換後にディスパッチされます。`$scimAttributes`（SCIM レスポンス属性）は変更可能、`$user`（`WP_User`）は読み取り専用です。

```php
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\Scim\Event\ScimUserAttributesMappedEvent;
use WPPack\Component\Scim\Event\ScimUserSerializedEvent;

final class CustomScimAttributeListener
{
    #[AsEventListener(event: ScimUserAttributesMappedEvent::class)]
    public function onAttributesMapped(ScimUserAttributesMappedEvent $event): void
    {
        $scimAttributes = $event->getScimAttributes();
        $meta = $event->getMeta();

        // Enterprise 拡張属性からカスタムメタに書き込み
        $costCenter = $scimAttributes['urn:ietf:params:scim:schemas:extension:enterprise:2.0:User']['costCenter'] ?? null;
        if ($costCenter !== null) {
            $meta['cost_center'] = sanitize_text_field($costCenter);
            $event->setMeta($meta);
        }
    }

    #[AsEventListener(event: ScimUserSerializedEvent::class)]
    public function onUserSerialized(ScimUserSerializedEvent $event): void
    {
        $user = $event->getUser();
        $scimAttributes = $event->getScimAttributes();

        // ユーザーメタから Enterprise 拡張属性に反映
        $costCenter = get_user_meta($user->ID, 'cost_center', true);
        if ($costCenter !== '') {
            $scimAttributes['urn:ietf:params:scim:schemas:extension:enterprise:2.0:User']['costCenter'] = $costCenter;
            $event->setScimAttributes($scimAttributes);
        }
    }
}
```

## グループ管理

SCIM Group は WordPress のロールに対応します:

| SCIM 属性 | WordPress | 説明 |
|-----------|-----------|------|
| `id` | ロール名（slug） | 例: `editor`, `administrator`。作成時は `displayName` を `sanitize_key()` で変換した値（"Shop Manager" → `shopmanager`） |
| `displayName` | ロールラベル | 例: "Editor", "Administrator" |
| `members` | ロールに属するユーザー一覧 | `value` = ユーザー ID |

> **メンバーシップはメタデータとして保存**
>
> SCIM グループメンバーシップは WordPress ロール割り当て（`$user->add_role()`）ではなく、ユーザーメタとして保存されます:
>
> - **ストレージ**: グループごとに `_wppack_scim_group_{roleName} = '1'` メタキーを保持
> - **メンバー追加** — `updateMeta()` でメタデータを `'1'` に設定
> - **メンバー削除** — `deleteMeta()` でメタデータを削除
> - **SCIM User レスポンス** — `groups` 配列に SCIM メタベースのグループメンバーシップが含まれる
> - **ロール割り当て** — メンバーシップを変えても、ユーザーの WordPress ロールは変わらない

### グループ CRUD

| 操作 | HTTP メソッド | エンドポイント | 説明 |
|------|-------------|---------------|------|
| 一覧 | GET | `/scim/v2/Groups` | ロール一覧。`filter` は `id` と `displayName`（大文字小文字を区別しない、`eq` / `ne` / `co` / `sw` / `ew` / `pr`、`and` / `or`）に対応。ほかの属性は `invalidFilter`（400） |
| 取得 | GET | `/scim/v2/Groups/{id}` | 単一ロール取得 |
| 作成 | POST | `/scim/v2/Groups` | ロール作成 |
| 置換 | PUT | `/scim/v2/Groups/{id}` | ロール更新・メンバー置換 |
| 部分更新 | PATCH | `/scim/v2/Groups/{id}` | メンバー追加・削除 |
| 削除 | DELETE | `/scim/v2/Groups/{id}` | ロール削除 |

作成したロールは権限を持ちません。`GroupController` の `allowGroupManagement`（デフォルト `true`）を `false` にすると、作成・置換・更新・削除を 403 で断り、一覧と取得だけを許可します。グループのメンバーを空にするには、PATCH で `members` を `remove` するか、PUT か PATCH の `replace` で `members` に空の配列を送ってください。

## フィルター

SCIM フィルター式（RFC 7644 §3.4.2.2）を解析し、`WP_User_Query` 引数に変換します。

### 対応演算子

| 演算子 | 説明 | 例 |
|--------|------|-----|
| `eq` | 等値 | `userName eq "john"` |
| `ne` | 不等値 | `active ne false` |
| `co` | 部分一致 | `displayName co "Smith"` |
| `sw` | 前方一致 | `userName sw "j"` |
| `ew` | 後方一致 | `emails.value ew "@example.com"` |
| `pr` | 存在確認 | `externalId pr` |

`gt` / `ge` / `lt` / `le` は解析されますが、対応する属性がないため `invalidFilter`（400）になります。

### 論理演算子

```
// AND（優先度高）
userName eq "john" and active eq true

// OR（優先度低）
name.familyName eq "Smith" or name.familyName eq "Jones"

// 括弧によるグルーピング
(name.familyName eq "Smith" or externalId eq "a1b2") and active eq true
```

ユーザーの検索は 1 つの `WP_User_Query` で行うため、組み合わせには制限があります:

- `or` は、両辺がユーザーメタの属性（`name.givenName`、`name.familyName`、`externalId`、`active`）のときに使えます。どちらかの辺に `userName`、`displayName`、`emails.value` がある `or` は `invalidFilter`（400）になります
- `and` では、`userName` の `co` / `sw` / `ew` と、`displayName`、`emails.value` の `eq` / `co` / `sw` / `ew` のうち、使えるのは 1 つまでです

ユーザーの検索はネットワーク全体が対象です。マルチサイトで、リクエストを受けたサイトに所属しないユーザーも見つかります。

### フィルター対応属性

| SCIM 属性 | WP_User_Query 変換先 |
|-----------|---------------------|
| `userName` | `login`（`eq`）、`search`（`user_login` 列） |
| `displayName` | `search`（`display_name` 列） |
| `name.givenName` | `meta_query`（`first_name`） |
| `name.familyName` | `meta_query`（`last_name`） |
| `emails.value` | `search`（`user_email` 列） |
| `externalId` | `meta_query`（`_wppack_scim_external_id`） |
| `active` | `meta_query`（`_wppack_scim_active`） |

属性名は表のとおりに書いてください（大文字小文字を区別します）。ほかの属性は `invalidFilter`（400）になります。`active` のメタがあるのは、SCIM で作成したユーザーか、SCIM で `active` を保存したユーザーだけです。

## PATCH 操作

RFC 7644 §3.5.2 に準拠した 3 種類の PATCH 操作をサポートします:

| 操作 | 説明 | 例 |
|------|------|-----|
| `add` | 属性の追加または既存値へのマージ | `{"op": "add", "path": "emails", "value": [...]}` |
| `replace` | 属性の置換 | `{"op": "replace", "path": "name.givenName", "value": "Jane"}` |
| `remove` | 属性の削除、複数値の属性からの値の削除 | `{"op": "remove", "path": "members", "value": [{"value": "5"}]}` |

操作名は大文字小文字を区別しません。`add` と `replace` は `path` を省略でき、そのときは `value` のオブジェクトをリソースにマージします。`path` の入れ子の属性は `.` で、スキーマ拡張の属性は `urn:ietf:params:scim:schemas:extension:enterprise:2.0:User:department` のように、スキーマ名の後に `:` を付けて書きます。コアスキーマの名前を付けた `urn:ietf:params:scim:schemas:core:2.0:User:displayName` は `displayName` と同じです。

ユーザーの属性に対する `remove` は、`emails` と `active` を除いて、保存されている値を消します（「属性マッピング」参照）。グループの `displayName` の `remove` は `invalidValue`（400）になります。

### 値の選択フィルター

複数値の属性は、`path` のフィルターで対象の値を選べます（RFC 7644 §3.5.2）。

| `path` の例 | 動作 |
|---|---|
| `emails[type eq "work"].value` | `type` が `work` のメールアドレスの `value` だけを変える |
| `members[value eq "5"]`（`remove`） | ID 5 のメンバーだけを外す |
| `emails[type eq "home"].primary`（`remove`） | 一致した値の `primary` だけを消す |

`replace` / `add` でどの値も一致しないとき、フィルターが `attr eq "値"` の 1 つだけなら、その属性を持つ値を追加します（`emails[type eq "work"].value` で work のメールアドレスがない場合など）。それ以外は `noTarget`（400）です。比較は大文字小文字を区別せず、`primary eq true` のような真偽値も比べられます。

### イミュータブル属性

`userName` と `id` は作成後に変更できません。PATCH でこれらを変更しようとすると `MutabilityException`（HTTP 400）が返されます。

### PATCH リクエスト例

```json
{
  "schemas": ["urn:ietf:params:scim:api:messages:2.0:PatchOp"],
  "Operations": [
    {
      "op": "replace",
      "path": "name.givenName",
      "value": "Jane"
    },
    {
      "op": "replace",
      "path": "active",
      "value": false
    }
  ]
}
```

## イベントシステム

プロビジョニングのライフサイクルで EventDispatcher イベントが発行されます:

### ユーザーイベント

| イベント | タイミング | 主なデータ |
|---------|----------|-----------|
| `UserProvisionedEvent` | ユーザー作成時 | `WP_User`, SCIM 属性 |
| `UserUpdatedEvent` | ユーザー更新時 | `WP_User`, SCIM 属性（PUT ではリクエストの内容、PATCH では適用後の全属性） |
| `UserDeactivatedEvent` | ユーザー無効化時（`active: false`、または `allowUserDeletion` が `false` のときの DELETE） | `WP_User` |
| `UserReactivatedEvent` | ユーザー再有効化時 | `WP_User` |
| `UserDeletedEvent` | ユーザー削除時 | userId, userLogin |
| `ScimUserAttributesMappedEvent` | SCIM→WP マッピング後（永続化前） | SCIM 属性, WP data, WP meta |
| `ScimUserSerializedEvent` | WP→SCIM マッピング後 | SCIM 属性, WP_User |

### グループイベント

| イベント | タイミング | 主なデータ |
|---------|----------|-----------|
| `GroupProvisionedEvent` | ロール作成時 | roleName, roleLabel |
| `GroupUpdatedEvent` | ロール更新時 | roleName, SCIM 属性（PUT ではリクエストの内容、PATCH では適用後の全属性） |
| `GroupDeletedEvent` | ロール削除時 | roleName |
| `GroupMembershipChangedEvent` | メンバー変更時 | roleName, added[], removed[] |

### イベントリスナー例

```php
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\Scim\Event\UserProvisionedEvent;
use WPPack\Component\Scim\Event\GroupMembershipChangedEvent;

final class ScimAuditListener
{
    #[AsEventListener(event: UserProvisionedEvent::class)]
    public function onUserProvisioned(UserProvisionedEvent $event): void
    {
        $user = $event->getUser();
        $attributes = $event->getScimAttributes();
        // 監査ログ記録...
    }

    #[AsEventListener(event: GroupMembershipChangedEvent::class)]
    public function onMembershipChanged(GroupMembershipChangedEvent $event): void
    {
        $roleName = $event->getRoleName();
        $added = $event->getAdded();       // list<int>
        $removed = $event->getRemoved();   // list<int>
        // メンバー変更の通知...
    }
}
```

## DI 統合

### ServiceProvider

```php
use WPPack\Component\Scim\DependencyInjection\ScimServiceProvider;

$builder->addServiceProvider(new ScimServiceProvider());
```

`ScimServiceProvider` は以下のサービスを登録します:

- Authentication（`ScimUserStatusChecker`）
- Schema（`ServiceProviderConfig`）
- Mapper（`UserAttributeMapper`, `GroupMapper`）
- Serializer（`ScimUserSerializer`, `ScimGroupSerializer`）
- Filter（`FilterParser`, `WpUserQueryAdapter`）
- Patch（`PatchProcessor`）
- Repository（`ScimUserRepository`, `ScimGroupRepository`）
- Controller（`UserController`, `GroupController`, `SchemaController`, `ResourceTypeController`, `ServiceProviderConfigController`）

`EventDispatcherServiceProvider`、`SecurityServiceProvider`（`UserRepositoryInterface` も登録）、`RestRegistry` は別に登録してください。`ScimBearerAuthenticator` は登録されないので、`security.authenticator` タグを付けて登録します。マルチサイトでは、リポジトリに Site コンポーネントのサービスを渡します。渡さないと、ロールの操作とユーザーの無効化が現在のサイトだけになります:

```php
use WPPack\Component\DependencyInjection\Reference;
use WPPack\Component\Scim\Authentication\ScimBearerAuthenticator;
use WPPack\Component\Scim\Repository\ScimGroupRepository;
use WPPack\Component\Scim\Repository\ScimUserRepository;
use WPPack\Component\Site\BlogSwitcher;
use WPPack\Component\Site\SiteRepository;

$builder->register(ScimBearerAuthenticator::class)
    ->addArgument($token)
    ->addTag('security.authenticator');

$builder->register(BlogSwitcher::class);
$builder->register(SiteRepository::class);

foreach ([ScimUserRepository::class, ScimGroupRepository::class] as $repository) {
    $builder->findDefinition($repository)
        ->setArgument('$blogSwitcher', new Reference(BlogSwitcher::class))
        ->setArgument('$siteRepository', new Reference(SiteRepository::class));
}
```

コンテナのコンパイル後、`AuthenticationManager::register()` を呼びます（[Security コンポーネント](../security/README.md)参照）。[SCIM プラグイン](../../plugins/scim-plugin.md)は、これらをすべて設定します。

### CompilerPass

```php
use WPPack\Component\EventDispatcher\DependencyInjection\RegisterEventListenersPass;
use WPPack\Component\Rest\DependencyInjection\RegisterRestControllersPass;
use WPPack\Component\Security\DependencyInjection\RegisterAuthenticatorsPass;

$builder->addCompilerPass(new RegisterAuthenticatorsPass());
$builder->addCompilerPass(new RegisterEventListenersPass());
$builder->addCompilerPass(new RegisterRestControllersPass());
```

## ディスカバリーエンドポイント

SCIM 2.0 仕様に準拠したディスカバリーエンドポイントを提供します。ほかのエンドポイントと同じく、Bearer トークンが必要です:

| エンドポイント | 説明 |
|--------------|------|
| GET `/scim/v2/ServiceProviderConfig` | サポート機能の公開（Patch, Filter, 認証スキーム） |
| GET `/scim/v2/Schemas` | User/Group スキーマ定義一覧 |
| GET `/scim/v2/Schemas/{id}` | 個別スキーマ取得 |
| GET `/scim/v2/ResourceTypes` | リソースタイプ定義一覧 |
| GET `/scim/v2/ResourceTypes/{id}` | 個別リソースタイプ取得 |

## マルチサイト対応

SCIM はマルチサイト環境を以下のように扱います:

- **ルート登録**: SCIM プラグインはメインサイトのみで REST API エンドポイントを登録。サブサイトでは、無効化したユーザーのログインを断る処理だけが動く
- **ロール定義**: `create` / `update` / `delete` 操作は `forEachSite()` で全サイトに伝播
- **メンバーシップ**: ユーザーメタ（`_wppack_scim_group_{roleName}`）はネットワーク共有のため全サイトで参照可能
- **ユーザー削除**: `allowUserDeletion` が `true` のときの削除はアカウントをネットワークから削除する（`UserRepository::deleteFromNetwork()`、`wpmu_delete_user()`）。サイトから外すだけの `wp_delete_user()` とは違い、ログイン名とメールアドレスを再利用できるようになる
- **ユーザー無効化**: 多層防御

| レイヤー | シングル | マルチ | 目的 |
|---------|--------|-------|------|
| `_wppack_scim_active = '0'` | ✅ | ✅ | SCIM 状態管理 |
| `wp_authenticate_user` / `wppack_security_check_login` フィルター、`wp_authenticate_application_password_errors` アクション | ✅ | ✅（全サイト） | ログインブロック（パスワード / SSO・パスキー / アプリケーションパスワード） |
| セッションの破棄 | ✅ | ✅ | ログイン中のセッションを終わらせる |
| `set_role('')` | 現在サイト | ユーザーが所属する全サイト | ロール剥奪 |
| `wp_users.deleted = 1` | — | ✅ | WP ネイティブ無効化（非推奨の `update_user_status()` と同じ列） |

## セキュリティ考慮事項

| 脅威 | 対策 | 実装箇所 |
|------|------|---------|
| トークン漏洩 | `#[\SensitiveParameter]` でスタックトレースからの漏洩防止 | `ScimBearerAuthenticator`、SCIM プラグインの `ScimConfiguration` |
| タイミング攻撃 | `hash_equals()` による定数時間比較 | `ScimBearerAuthenticator::authenticate()` |
| 不正アクセス | `#[IsGranted('scim_provision')]` + `ServiceToken` によるトークンベース認可 | 全コントローラー |
| XSS / インジェクション | WordPress サニタイズ関数による入力検証 | `UserAttributeMapper` |
| userName 変更 | `MutabilityException` でイミュータブル属性の変更を拒否 | `UserController`, `PatchProcessor` |
| 不正なフィルター | `InvalidFilterException` でパース失敗を安全にハンドリング | `FilterParser` |
| 重複・不正なユーザー | 使用中のログイン名・メールアドレスは `uniqueness`（409）、WordPress が保存を拒んだ値は `invalidValue`（400）。500 にしない | `ScimUserRepository` |
| 無効化ユーザーのログイン | パスワード・アプリケーションパスワード・SSO・パスキーのどのログインも断る | `ScimUserStatusChecker` |

## 依存パッケージ

| パッケージ | 用途 |
|-----------|------|
| wppack/dependency-injection | DI コンテナ統合（ScimServiceProvider） |
| wppack/event-dispatcher | イベントディスパッチ |
| wppack/http-foundation | Request/Response 抽象化 |
| wppack/rest | REST API エンドポイント定義（`AbstractRestController`, `#[RestRoute]`） |
| wppack/role | ロール・権限管理（`#[IsGranted]`） |
| wppack/sanitizer | 入力サニタイズ（UserAttributeMapper, GroupController） |
| wppack/security | 認証フレームワーク（`StatelessAuthenticatorInterface`, `SelfValidatingPassport`） |
| wppack/site | マルチサイト対応 |
| wppack/user | ユーザーリポジトリ（`UserRepositoryInterface`） |
