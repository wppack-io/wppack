# Secret Component

**パッケージ:** `wppack/secret`
**名前空間:** `WPPack\Component\Secret\`
**Category:** Identity & Security

API キー、パスワード、トークンなどの秘密情報を暗号化して保存し、ログ、ダンプ、設定画面に出さないためのコンポーネントです。

## インストール

```bash
composer require wppack/secret
```

`ext-sodium` が必要です。

## 鍵の設定

鍵は DB の外に置きます。DB のダンプやバックアップが漏れても、鍵がなければ秘密情報は読めません。

```bash
openssl rand -base64 32
```

```php
// wp-config.php（環境変数でも可。両方あれば定数を使う）
define('WPPACK_SECRET_KEY', '生成した値');
```

| 名前 | 説明 |
|------|------|
| `WPPACK_SECRET_KEY` | 暗号化と復号に使う鍵。32 バイトを base64 にしたもの |
| `WPPACK_SECRET_PREVIOUS_KEYS` | 復号だけに使う古い鍵。カンマ区切りで複数指定できる |

> [!WARNING]
> 鍵を失うと、保存した秘密情報は復元できません。DB のバックアップとは別の場所に保管してください。WordPress の salt は変更されることがあるため、鍵には使いません。

鍵の形式が正しくない場合は `InvalidKeyException` になります。書き間違いに気づかないまま平文で保存するのを防ぐためです。

### プラグインの設定への効果

次のプラグインは、鍵を設定すると、設定画面で入力した秘密情報を暗号化して `wp_options` に保存します。鍵がなければ平文で保存します。

| プラグイン | 暗号化する値 |
|-----------|-------------|
| AmazonMailerPlugin | DSN、パスワード型の項目 |
| RedisCachePlugin | DSN、パスワード型の項目 |
| S3StoragePlugin | ストレージごとの DSN |
| OAuthLoginPlugin | プロバイダーの `client_secret` |
| ScimPlugin | Bearer トークン |
| MonitoringPlugin | 接続先の認証情報（`sensitiveFields()` の項目） |

鍵を設定する前に保存した平文の値も、そのまま使えます。設定画面で次に保存したときに暗号化されます。定数や環境変数で渡した値は DB に保存されないので、対象外です。

### 鍵の交換

1. 今の鍵を `WPPACK_SECRET_PREVIOUS_KEYS` に移し、新しい鍵を `WPPACK_SECRET_KEY` に設定する
2. 各プラグインの設定画面で保存し直す。`OptionSecretStore` の値は `set()` し直す
3. すべて保存し直したら、古い鍵を消す

### 鍵が見つからないとき

サイトは止まりません。復号できない値は未設定として扱い、`E_USER_WARNING` で知らせます。保存済みの暗号文は残るので、鍵を戻せば元どおり使えます。復号しないと保存できない設定（メールとキャッシュで秘密情報を変えない場合と、ストレージ）は、保存がエラーになります。

鍵を完全に失った場合は、設定画面で秘密情報を入力し直してください。ストレージだけは、先に `wp option delete wppack_storage` で設定を消す必要があります。

## SecretValue

秘密情報を持つ値オブジェクトです。中身は `reveal()` でしか取り出せません。

```php
use WPPack\Component\Secret\SecretValue;

$secret = new SecretValue($apiKey);

$secret->reveal();       // 中身
json_encode($secret);    // "********"
var_dump($secret);       // ******** と表示
serialize($secret);      // LogicException
$secret->equals($other); // 一定時間で比較
```

## SecretStoreInterface

| メソッド | 説明 |
|---------|------|
| `get(string $name): ?SecretValue` | 取得。なければ `null`。あるのに読めない場合は例外 |
| `set(string $name, SecretValue $value): void` | 作成または置き換え |
| `delete(string $name): void` | 削除。なければ何もしない |

| 実装 | パッケージ | 保存先 |
|------|-----------|--------|
| `OptionSecretStore` | `wppack/secret` | `wp_options`（暗号化、autoload なし） |
| [`SecretsManagerSecretStore`](./secrets-manager-secret.md) | `wppack/secrets-manager-secret` | AWS Secrets Manager |
| [`ParameterStoreSecretStore`](./parameter-store-secret.md) | `wppack/parameter-store-secret` | AWS Systems Manager Parameter Store |

```php
use WPPack\Component\Secret\Encryption\SecretEncrypter;
use WPPack\Component\Secret\SecretStoreInterface;
use WPPack\Component\Secret\SecretValue;
use WPPack\Component\Secret\Store\OptionSecretStore;

$encrypter = SecretEncrypter::fromEnvironment() ?? throw new \RuntimeException('WPPACK_SECRET_KEY is not set.');
$store = new OptionSecretStore($encrypter);

$store->set('my-plugin/api-key', new SecretValue($apiKey));
$apiKey = $store->get('my-plugin/api-key')?->reveal();
```

`OptionSecretStore` の名前に使えるのは、英小文字、数字、`_./-` です。`OptionSecretStore` は平文では保存しないため、鍵が必須です。

AWS の実装は、`get()` のたびに API を呼びます。同じリクエストで何度も使う値は、呼び出し側で保持してください。プラグインの設定は、今のところこのインターフェースを経由せず、`SecretSettings` で `wp_options` に保存します。

## SecretSettings

設定の配列に含まれる秘密情報を扱います。設定画面の REST コントローラーと、設定を読む側で使います。

| メソッド | 説明 |
|---------|------|
| `mask($values, $names)` | 設定済みの秘密情報を `********` に置き換える（ブラウザーへ送るとき） |
| `keep($submitted, $stored, $names)` | `********` のまま送られた項目を、保存済みの値に戻す |
| `encrypt($value, $path)` / `encryptFields($values, $names, $path)` | 保存用に暗号化する |
| `decrypt($value, $path)` / `decryptFields($values, $names, $path)` | 復号する。できなければ例外 |
| `read($value, $path)` | 復号する。できなければ警告を出し、空文字を返す |

```php
use WPPack\Component\Secret\SecretSettings;

$secrets = SecretSettings::fromEnvironment('my_plugin');
$stored = get_option('my_plugin', []);

$settings = SecretSettings::keep($submitted, $stored, ['api_key']);
$settings['api_key'] = $secrets->encrypt($settings['api_key'] ?? '', 'api_key');
update_option('my_plugin', $settings);

$apiKey = $secrets->read($settings['api_key'], 'api_key');
```

画面側は `@wppack/settings` の `secretControl` がこの取り決めに対応しています。空のまま保存すると保持、入力すると置き換え、Remove で削除です。

## 暗号化の方式

- XChaCha20-Poly1305（libsodium の AEAD）。改ざんされた値は復号できません。
- 保存形式は `wppack-secret:v1:{鍵の ID}:{base64url}` です。鍵の ID は鍵から導出した値で、ここから鍵は分かりません。
- 保存場所（オプション名と項目のパス）に結び付けて暗号化します。DB を書き換えて別の項目へ暗号文を移しても、復号できません。

守れるのは、DB の内容だけが漏れた場合です。PHP を実行できる攻撃者や、`wp-config.php` と DB の両方を読める攻撃者からは守れません。

## 依存関係

- **ext-sodium**
- **wppack/option** — `OptionSecretStore` の保存先
