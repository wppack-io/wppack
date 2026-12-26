# PasskeyLoginPlugin

[English](../../plugins/passkey-login-plugin.md) | 日本語

パスキー（WebAuthn）で WordPress にログインできるようにするプラグインです。ログイン画面に**パスキーでログイン**ボタンを追加し、プロフィール画面でパスキーを登録、管理できるようにします。

```mermaid
flowchart LR
    profile["プロフィール画面<br/>（パスキーを登録）"] --> plugin["PasskeyLoginPlugin"]
    login["ログイン画面<br/>（パスキーでログイン）"] --> plugin
    plugin --> table[("パスキーのテーブル")]
```

| 目的 | ページ |
|---|---|
| パスキーを導入する | [セットアップ](#セットアップ) |
| 設定項目を調べる | [設定項目](#設定項目) |
| パスキーを登録、管理する | [パスキーの管理](#パスキーの管理) |
| 複数のサイトで同じパスキーを使用する | [RP ID](#rp-id) |
| ほかのログイン方法と併用する | [ほかのログイン方法との併用](#ほかのログイン方法との併用) |

## セットアップ

PHP 8.2 以降と WordPress 7.2 以降が必要です。サイトには HTTPS が必要です。`localhost` では HTTP でも使用できます。

```bash
composer require wppack/passkey-login-plugin
```

プラグインを有効化すると、パスキーを使用できます。ユーザーは、[プロフィール画面でパスキーを登録](#パスキーの管理)してください。設定は、**設定 > パスキーログイン**で変更します。

## 設定項目

優先順位は、定数、環境変数、管理画面の設定、デフォルトの順です。定数または環境変数で設定した項目は、管理画面では変更できません。

| 管理画面の項目 | 定数・環境変数 | デフォルト | 内容 |
|---|---|---|---|
| 有効 | `PASSKEY_ENABLED` | `true` | パスキーを使用する |
| リライングパーティ名 | `PASSKEY_RP_NAME` | サイト名 | パスキーの確認画面に表示する名前 |
| リライングパーティ ID | `PASSKEY_RP_ID` | サイトのドメイン | パスキーを使用できる[ドメイン](#rp-id) |
| ボタン表示 | `PASSKEY_BUTTON_DISPLAY` | `icon-text` | ボタンの形式。`icon-text`（アイコン + テキスト）、`icon-left`（アイコン左 + テキスト）、`icon-only`（アイコンのみ）、`text-only`（テキストのみ） |
| 新規登録を許可 | `PASSKEY_ALLOW_SIGNUP` | `false` | マルチサイトのアカウント有効化画面（`wp-activate.php`）で、[パスキーの登録を案内する](#アカウント有効化時の登録) |
| ユーザー検証 | `PASSKEY_REQUIRE_USER_VERIFICATION` | `preferred` | 生体認証または PIN による[本人確認の要求](#ユーザー検証) |
| ユーザーあたりの最大パスキー数 | `PASSKEY_MAX_CREDENTIALS_PER_USER` | `3` | 1 人のユーザーが登録できる数。管理画面では 1〜20 |
| COSE アルゴリズム | `PASSKEY_ALGORITHMS` | `-7,-257` | 登録時に受け付ける COSE アルゴリズム ID。カンマで区切る |
| アテステーション | `PASSKEY_ATTESTATION` | `none` | アテステーションの要求（`none`、`indirect`、`direct`、`enterprise`） |
| 認証器の接続方式 | `PASSKEY_AUTHENTICATOR_ATTACHMENT` | 制限なし | 認証器の種類の制限（`platform`、`cross-platform`） |
| セレモニータイムアウト | `PASSKEY_TIMEOUT` | `60000` | ブラウザでの操作のタイムアウト（ミリ秒）。管理画面では 1000〜300000 |
| レジデントキー | `PASSKEY_RESIDENT_KEY` | `required` | レジデントキーの要求（`required`、`preferred`、`discouraged`） |

### RP ID

パスキーは、登録したときの RP ID（ドメイン）に紐付けられ、ほかのドメインでは使用できません。サブドメインのサイトでは、親ドメインを指定できます。

```php
// app.example.com で指定すると、example.com のすべてのサブドメインで使用できる
define('PASSKEY_RP_ID', 'example.com');
```

### ユーザー検証

| 値 | 動作 |
|---|---|
| `preferred`（デフォルト） | 可能な場合は、生体認証または PIN を要求する |
| `required` | 生体認証または PIN を必須とする |
| `discouraged` | 生体認証と PIN を省略する |

### マルチサイト

設定画面はネットワーク管理画面にあり、すべてのサイトで同じ設定を使用します。変更には `manage_options` 権限に加えて `manage_network_options` 権限が必要です。サイトの管理者が RP ID などを変更し、ネットワーク全体のログインに影響することを防止するためです。

RP ID のデフォルトは、メインサイトのドメインです。パスキーはネットワークで共有され、サブディレクトリ型とサブドメイン型のサブサイトで同じパスキーを使用できます。メインサイトと別のドメインを割り当てたサブサイトでは、WebAuthn の制約により使用できません。

## パスキーの管理

ユーザーは、プロフィール画面の**パスキー**で、パスキーの一覧の確認、**パスキーを追加**ボタンでの登録、名前の変更、削除を行います。一覧には、名前、タイプ（同期 / デバイス固定）、登録日時、最終使用日時が表示されます。

管理できるのは本人のパスキーだけのため、ほかのユーザーのプロフィール画面には表示されません。

登録時の名前は、認証器の識別子（AAGUID）から決定します。iCloud Passkey、Google Password Manager、Windows Hello、YubiKey、1Password、Bitwarden に対応し、それ以外は「Passkey」になります。

### アカウント有効化時の登録

マルチサイトで**新規登録を許可**を有効にすると、新規ユーザーは、アカウント有効化画面でログインせずにパスキーを登録できます。登録には、画面の表示から 10 分間、1 回だけ使用できるトークンを使用します。

## ログイン

ログイン画面の**パスキーでログイン**ボタンを選択するか、ユーザー名の入力欄に表示されるパスキーの候補を選択します。

候補は、ブラウザが Conditional UI（`PublicKeyCredential.isConditionalMediationAvailable()`）に対応し、サイトのパスキーが登録されている場合に表示されます。対応していないブラウザでは、ボタンを使用します。

マルチサイトでスパムと判定されたユーザーと、[SCIM](scim-plugin.md) で無効化されたユーザーは、パスキーでもログインできません。

### ほかのログイン方法との併用

- **Two Factor プラグイン**: 二要素認証を使用するユーザーは、ユーザー検証を行ったパスキーでログインできます。ユーザー検証を行っていないパスキーでのログインは拒否されます。
- **SSO 専用モード**: `SAML_SSO_ONLY` と `OAUTH_SSO_ONLY` は、パスワードでのログインだけを無効にします。パスキーも無効にする場合は、`PASSKEY_ENABLED` を `false` にしてください。

## 内部構成

パスキーの処理は [passkey-security](../components/security/passkey/README.md) が行い、プラグインは設定画面、ログインフォーム、プロフィール画面、テーブルの作成を提供します。

パスキーは、ネットワーク共通のテーブル `{base_prefix}wppack_passkey_credentials` に保存します。テーブルはプラグインの起動時に作成します。

設定は、ネットワークオプション `wppack_passkey_login`（シングルサイトでは `wp_options`）に保存します。

パスキーの登録、ログイン、管理の [REST API](../components/security/passkey/reference.md#rest-api) に加えて、プラグインは次のルートを登録します。

| メソッド | ルート | 内容 |
|---|---|---|
| GET、POST | `/wppack/v1/passkey-login/settings` | 設定の取得と保存 |
| POST | `/wppack/v1/passkey/activate/options` | アカウント有効化時の登録の開始。`PASSKEY_ALLOW_SIGNUP` が有効な場合だけ登録する |
| POST | `/wppack/v1/passkey/activate/verify` | アカウント有効化時の登録の完了。同上 |

## 関連ドキュメント

- [パスキーでログインする](../components/security/passkey/README.md): 独自のプラグインへの組み込み
- [パスキーのリファレンス](../components/security/passkey/reference.md): REST API、セキュリティ対策
