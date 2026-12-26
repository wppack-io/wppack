# パスキーのリファレンス

[English](../../../../components/security/passkey/reference.md) | 日本語

設定項目、REST API、クラスの一覧です。導入の手順は[パスキーでログインする](README.md)を参照してください。

## PasskeyConfiguration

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

## REST API

ルートの先頭は `/wp-json/wppack/v1/passkey` です。

| メソッド | ルート | ログイン | 説明 |
|---|---|---|---|
| POST | `/authenticate/options` | 不要 | 認証オプションと `challengeKey` を返す |
| POST | `/authenticate/verify` | 不要 | 署名を検証し、ログインさせる |
| POST | `/register/options` | 必要 | 登録オプションと `challengeKey` を返す |
| POST | `/register/verify` | 必要 | 登録の結果を検証し、パスキーを保存する（201）。`deviceName` を省略すると、認証器の種類から名前を決める |
| GET | `/credentials` | 必要 | 自分のパスキーの一覧を返す |
| PUT | `/credentials/{id}` | 必要 | 自分のパスキーの `deviceName` を変更する |
| DELETE | `/credentials/{id}` | 必要 | 自分のパスキーを削除する |

`verify` には、ブラウザの WebAuthn API の結果（バイナリは Base64URL）と `challengeKey` を送信します。`challengeKey` は 300 秒以内に 1 回だけ使用できます。

## セキュリティ対策

| 項目 | 動作 |
|---|---|
| チャレンジの再利用 | 1 回の検証で無効になる。同時に届いたリクエストも、片方だけを受け付ける |
| オリジン | HTTPS だけを受け付ける。RP ID が `localhost`、`*.localhost` の場合は HTTP も受け付ける |
| 登録 | チャレンジを要求したユーザー本人だけが完了できる。上限数は、保存の直前にも確認する |
| ログインの拒否 | マルチサイトのスパム判定と `wppack_security_check_login` フィルターで拒否されたユーザーには 403 を返す |

### Two Factor プラグインとの併用

PIN や生体認証で本人確認をしたパスキーは、それだけで二要素認証になるため、Two Factor プラグインの 2 段階目を省略します。本人確認をしていないパスキーでは、Two Factor を使用するユーザーのログインを拒否します（403）。併用する場合は、`userVerification: 'required'` を指定してください。

## クラス

| クラス | 役割 |
|---|---|
| `CeremonyManager` | 登録とログインのオプション、チャレンジを管理する |
| `AuthenticationController`、`RegistrationController`、`CredentialController` | REST API |
| `DatabaseCredentialRepository` | パスキーをデータベースに保存する |
| `PasskeyCredential` | 保存されたパスキー |
| `AaguidResolver` | 認証器の識別子（AAGUID）から、`iCloud Passkey` などの名前を取得する |

### CeremonyManager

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

### CredentialRepositoryInterface

パスキーをデータベース以外に保存する場合に実装します。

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

### PasskeyCredential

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
