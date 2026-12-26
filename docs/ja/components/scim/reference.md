# Scim リファレンス

[English](../../../components/scim/reference.md) | 日本語

認証の流れ、エンドポイント、サービス、セキュリティ対策の一覧です。使い方は [Scim](README.md) を参照してください。

## 認証の流れ

```mermaid
sequenceDiagram
    participant I as IdP
    participant A as ScimBearerAuthenticator
    participant V as CapabilityVoter

    I->>A: リクエスト<br/>Authorization: Bearer {token}
    A->>A: supports()<br/>パスと Authorization ヘッダーを確認
    A->>A: authenticate()<br/>hash_equals() でトークンを比較
    A->>A: createToken()<br/>ServiceToken を作成<br/>権限: scim_provision
    A->>V: ServiceToken
    V->>V: scim_provision を持つ場合は許可
```

`ScimBearerAuthenticator` は、[Security](../security/README.md) コンポーネントの `StatelessAuthenticatorInterface` を実装しています。`determine_current_user` フィルターで、リクエストのたびにトークンを検証します。認証に成功すると `ServiceToken` を作成し、WordPress のユーザーを使用せずに権限を判定します。

## ディスカバリーエンドポイント

ほかのエンドポイントと同じく、Bearer トークンが必要です。ユーザーとグループのエンドポイントは、[ユーザーとグループ](resources.md)を参照してください。

| エンドポイント | 説明 |
|---|---|
| GET `/scim/v2/ServiceProviderConfig` | 対応している機能（PATCH、フィルター、認証方式） |
| GET `/scim/v2/Schemas` | ユーザーとグループのスキーマの一覧 |
| GET `/scim/v2/Schemas/{id}` | スキーマ |
| GET `/scim/v2/ResourceTypes` | リソースタイプの一覧 |
| GET `/scim/v2/ResourceTypes/{id}` | リソースタイプ |

## サービス

`ScimServiceProvider` は、次のサービスを登録します。

| 名前空間 | サービス | 役割 |
|---|---|---|
| `Controller` | `UserController`、`GroupController`、`SchemaController`、`ResourceTypeController`、`ServiceProviderConfigController` | REST API のエンドポイント |
| `Repository` | `ScimUserRepository`、`ScimGroupRepository` | ユーザーとロールの取得、保存 |
| `Mapping` | `UserAttributeMapper`、`GroupMapper` | SCIM の属性と WordPress のデータの変換 |
| `Serialization` | `ScimUserSerializer`、`ScimGroupSerializer` | WordPress のデータから SCIM の JSON への変換 |
| `Filter` | `FilterParser`、`WpUserQueryAdapter` | フィルターの解析と `WP_User_Query` への変換 |
| `Patch` | `PatchProcessor` | PATCH の操作の適用 |
| `Schema` | `ServiceProviderConfig` | 対応している機能の定義 |
| `Authentication` | `ScimUserStatusChecker` | 無効化したユーザーのログインの拒否 |

`ScimBearerAuthenticator` は登録されません。[Scim](README.md#最初のエンドポイントを設定する) の手順で登録してください。

## ログインを拒否するフック

`ScimUserStatusChecker` は、次のフックで、無効化したユーザーのログインを拒否します。

| フック | 種類 | 対象 |
|---|---|---|
| `wp_authenticate_user` | フィルター | パスワード |
| `wppack_security_check_login` | フィルター | SSO、パスキー |
| `wp_authenticate_application_password_errors` | アクション | アプリケーションパスワード |

## セキュリティ対策

| 脅威 | 対策 | 実装箇所 |
|---|---|---|
| トークンの漏洩 | `#[\SensitiveParameter]` で、スタックトレースへの出力を防ぐ | `ScimBearerAuthenticator`、SCIM プラグインの `ScimConfiguration` |
| タイミング攻撃 | `hash_equals()` でトークンを比較する | `ScimBearerAuthenticator` |
| 不正なアクセス | `#[IsGranted('scim_provision')]` と `ServiceToken` で権限を判定する | すべてのコントローラー |
| XSS、インジェクション | WordPress のサニタイズ関数で入力を処理する | `UserAttributeMapper` |
| `userName` の変更 | `mutability`（400）を返す | `UserController`、`PatchProcessor` |
| 不正なフィルター | `invalidFilter`（400）を返す | `FilterParser` |
| 重複または不正なユーザー | 使用中のログイン名とメールアドレスには `uniqueness`（409）、WordPress が保存を拒否した値には `invalidValue`（400）を返す | `ScimUserRepository` |
| 無効化したユーザーのログイン | すべてのログイン方法を拒否する | `ScimUserStatusChecker` |

## 依存パッケージ

次のパッケージは、自動的にインストールされます。

| パッケージ | 用途 |
|---|---|
| `wppack/dependency-injection` | サービスの登録 |
| `wppack/event-dispatcher` | イベントのディスパッチ |
| `wppack/http-foundation` | リクエストとレスポンス |
| `wppack/rest` | REST API のエンドポイント |
| `wppack/role` | ロールの操作、`#[IsGranted]` |
| `wppack/sanitizer` | 入力のサニタイズ |
| `wppack/security` | 認証 |
| `wppack/site` | マルチサイトへの対応 |
| `wppack/user` | ユーザーの操作 |
