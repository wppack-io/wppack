# PasskeySecurity

[English](../../../components/security/passkey-security.md) | 日本語

WebAuthn/Passkey 認証ブリッジ

## 概要

| 項目 | 値 |
|------|-----|
| パッケージ名 | `wppack/passkey-security` |
| 名前空間 | `WPPack\Component\Security\Bridge\Passkey\` |
| レイヤー | Abstraction（Bridge） |
| 主な依存 | `wppack/security`, `web-auth/webauthn-lib ^5.3` |

WebAuthn/Passkey によるパスワードレス認証を WPPack Security コンポーネントに統合する Bridge パッケージです。`web-auth/webauthn-lib` を使用した WebAuthn プロトコル実装と、クレデンシャルのストレージ抽象化を提供します。

## インストール

```bash
composer require wppack/passkey-security
```

## コアクラス

### CeremonyManager

WebAuthn の登録（Attestation）と認証（Assertion）のセレモニーを管理します。チャレンジの生成・保存・消費を担当し、`TransientManager` でチャレンジを一時保存します。

```php
use WPPack\Component\Security\Bridge\Passkey\Ceremony\CeremonyManager;

$ceremonyManager = new CeremonyManager(
    config: $config,               // PasskeyConfiguration
    repository: $repository,       // CredentialRepositoryInterface
    transients: $transientManager,
    blogContext: $blogContext,     // マルチサイトで RP ID の既定値をメインサイトにする（省略可）
);

// 登録オプション生成（ログイン済みユーザー向け）
['options' => $options, 'challengeKey' => $challengeKey] = $ceremonyManager->createRegistrationOptions($user);

// 認証オプション生成（ログインページ向け）
['options' => $options, 'challengeKey' => $challengeKey] = $ceremonyManager->createAuthenticationOptions();

// チャレンジの消費（検証時に使用）。1 回だけ使え、使えないときは null
$data = $ceremonyManager->consumeChallenge($challengeKey);

// 検証のセレモニーステップ（localhost の RP ID だけ http のオリジンを受け付ける）
$factory = $ceremonyManager->createCeremonyStepManagerFactory($rpId);
```

主な設定（チャレンジ TTL 以外は `PasskeyConfiguration` で変更可能）:

- **Resident Key**: `required`（discoverable credential のみ許可）
- **アルゴリズム**: ES256（-7）、RS256（-257）
- **チャレンジ TTL**: 300 秒（固定）
- **Attestation**: `none`

### CredentialRepositoryInterface

パスキークレデンシャルの永続化インターフェースです。`DatabaseCredentialRepository` がデフォルト実装として提供されます。

```php
interface CredentialRepositoryInterface
{
    /** @return list<PasskeyCredential> */
    public function findByUserId(int $userId): array;
    public function findByCredentialId(string $credentialId): ?PasskeyCredential;
    public function save(PasskeyCredential $credential): void;
    public function updateCounter(int $id, int $newCounter): void;
    public function updateLastUsed(int $id): void;
    public function updateDeviceName(int $id, string $name): void;
    public function delete(int $id): void;

    /** @return list<PasskeyCredential> */
    public function findAll(): array;
}
```

`DatabaseCredentialRepository` は `wppack_passkey_credentials` テーブル（ベースプレフィックス付き、マルチサイトではネットワーク共有）を使います。Bridge はこのテーブルを作りません。[Passkey Login プラグイン](../../plugins/passkey-login-plugin.md)はマイグレーションで作成します。

### AaguidResolver

AAGUID から認証器のデバイス名を推定するユーティリティクラスです。Apple iCloud Passkey、Google Password Manager、Windows Hello、YubiKey、1Password、Bitwarden 等の主要な認証器をサポートします。

```php
use WPPack\Component\Security\Bridge\Passkey\Storage\AaguidResolver;

$name = AaguidResolver::resolve('fbfc3007-154e-4ecc-8c0b-6e020557d7bd');
// => 'iCloud Passkey'

$name = AaguidResolver::resolve('unknown-aaguid');
// => 'Passkey'
```

### REST コントローラー

3 つの REST コントローラーが提供されます:

| コントローラー | 名前空間 | 説明 |
|--------------|---------|------|
| `AuthenticationController` | `wppack/v1/passkey` | Assertion セレモニー（パブリック） |
| `RegistrationController` | `wppack/v1/passkey` | Attestation セレモニー（要ログイン） |
| `CredentialController` | `wppack/v1/passkey` | ログイン中のユーザー自身のクレデンシャルの一覧・名前変更・削除（要ログイン） |

| メソッド | ルート | 説明 |
|---|---|---|
| POST | `/authenticate/options` | 認証オプションと `challengeKey` を返す |
| POST | `/authenticate/verify` | Assertion を検証し、ログインさせる |
| POST | `/register/options` | 登録オプションと `challengeKey` を返す |
| POST | `/register/verify` | Attestation を検証し、クレデンシャルを保存する（201）。`deviceName` を省略すると AAGUID から決める |
| GET | `/credentials` | クレデンシャルの一覧 |
| PUT | `/credentials/{id}` | `deviceName` の変更 |
| DELETE | `/credentials/{id}` | クレデンシャルの削除 |

### セキュリティ上の動作

- **チャレンジは 1 回だけ**: `consumeChallenge()` は、チャレンジのトランジェントを自分で削除できたリクエストにだけデータを返します。同じチャレンジで同時に届いた 2 つのリクエストの片方は、`Invalid or expired challenge.` になります
- **http のオリジン**: `localhost` と `*.localhost` の RP ID だけが http のオリジンを受け付けます（ブラウザが安全なコンテキストとして扱うため）。それ以外の RP ID では https のオリジンだけを受け付けます
- **登録**: 登録のチャレンジは、それを作ったログイン中のユーザーにしか使えません。保存の直前に、ユーザーあたりの上限数（`maxCredentialsPerUser`）を改めて確認します
- **ログイン**: パスキーの検証に通ったあと、`AuthenticationSession::checkLogin()` でマルチサイトのスパム判定と `wppack_security_check_login` フィルターを確かめ（拒否されたユーザーは 403）、Cookie を設定して `wp_login` アクションを実行します。ユーザー検証（PIN や生体認証）を経たパスキーは二要素なので、Two Factor プラグインの `wp_login` は外します。ユーザー検証を経ていないパスキーでは、Two Factor を使うユーザーは 403 になります（二要素認証を使うユーザーには `userVerification: 'required'` が必要）

## データモデル

### PasskeyCredential

パスキークレデンシャルの Value Object です。

```php
final readonly class PasskeyCredential
{
    public function __construct(
        public int $id,
        public int $userId,
        public string $credentialId,     // Base64URL エンコード
        public string $publicKey,         // Base64 エンコード
        public int $counter,              // 署名カウンター
        public array $transports,         // ['internal', 'hybrid', ...]
        public string $deviceName,        // デバイス名
        public string $aaguid,            // AAGUID (UUID)
        public bool $backupEligible,      // Synced パスキーかどうか
        public \DateTimeImmutable $createdAt,
        public ?\DateTimeImmutable $lastUsedAt,
    ) {}
}
```

### PasskeyConfiguration

WebAuthn セレモニーの設定を定義する Value Object です。

```php
use WPPack\Component\Security\Bridge\Passkey\Configuration\PasskeyConfiguration;

$config = new PasskeyConfiguration(
    rpName: 'My WordPress Site',
    rpId: 'example.com',
    userVerification: 'preferred',
    timeout: 60000,
    attestation: 'none',
);
```

| パラメータ | 型 | デフォルト | 説明 |
|---|---|---|---|
| `rpName` | `string` | `''` | RP の表示名。空ならサイト名 |
| `rpId` | `string` | `''` | RP ID。空ならサイト（マルチサイトではメインサイト）の URL のホスト |
| `origin` | `string` | `''` | 検証には使われない |
| `timeout` | `int` | `60000` | セレモニーのタイムアウト（ミリ秒）。`0` 以下なら指定しない |
| `attestation` | `string` | `'none'` | Attestation の要求 |
| `userVerification` | `string` | `'preferred'` | ユーザー検証（`required` / `preferred` / `discouraged`） |
| `residentKey` | `string` | `'required'` | Resident Key の要求 |
| `algorithms` | `list<int>` | `[-7, -257]` | COSE アルゴリズム ID |
| `authenticatorAttachment` | `string` | `''` | 認証器の種類（`platform` / `cross-platform`）。空なら指定しない |
| `maxCredentialsPerUser` | `int` | `3` | ユーザーあたりのパスキーの上限数 |

## 依存ライブラリ

| ライブラリ | バージョン | 用途 |
|-----------|-----------|------|
| `web-auth/webauthn-lib` | `^5.3` | WebAuthn プロトコル実装（Attestation/Assertion 検証、CBOR パース） |
