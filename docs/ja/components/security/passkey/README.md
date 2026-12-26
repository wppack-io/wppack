# パスキーでログインする

[English](../../../../components/security/passkey/README.md) | 日本語

指紋認証、顔認証、画面ロック、セキュリティキーなどを使用するパスキー（WebAuthn）で、WordPress にログインできるようにするパッケージです。パスキーの登録、ログイン、管理を行う REST API を提供します。

```mermaid
sequenceDiagram
    actor U as 利用者
    participant B as ブラウザ
    participant W as WordPress

    B->>W: ログインを要求
    W->>B: チャレンジを返す
    B->>U: 指紋認証などを要求
    U->>B: 確認
    B->>W: 署名を送信
    W->>W: 登録済みの公開鍵で署名を検証
    W->>B: ログイン完了
```

## 目的別の案内

| 目的 | ページ |
|---|---|
| コードを書かずに、設定画面で導入する | [Passkey Login プラグイン](../../../plugins/passkey-login-plugin.md) |
| 独自のプラグインに組み込む | このページの[REST API を組み込む](#rest-api-を組み込む) |
| 設定項目、REST API、セキュリティ対策を調べる | [リファレンス](reference.md) |

プラグインには、ログイン画面のボタン、プロフィールの管理画面、テーブルの作成が含まれます。独自に組み込む場合は、これらを実装する必要があります。

## インストール

```bash
composer require wppack/passkey-security
```

## REST API を組み込む

[Security のコンテナを作成](../README.md#1-コンテナを作成する)済みであることを前提とします。

> [!IMPORTANT]
> パスキーには HTTPS が必要です。`localhost` だけは HTTP でも使用できます。

### 1. テーブルを作成する

パスキーを保存するテーブル `wppack_passkey_credentials` を、プラグインの有効化時などに作成します。マルチサイトでは、ネットワークで 1 つのテーブルを共有します。

```php
use WPPack\Component\Database\DatabaseManager;

require_once ABSPATH . 'wp-admin/includes/upgrade.php';

$db = new DatabaseManager();
$table = $db->basePrefix() . 'wppack_passkey_credentials';
$charsetCollate = $db->charsetCollate();

dbDelta("CREATE TABLE {$table} (
    id bigint(20) NOT NULL AUTO_INCREMENT,
    user_id bigint(20) NOT NULL,
    credential_id varchar(1024) NOT NULL,
    public_key text NOT NULL,
    counter bigint(20) NOT NULL DEFAULT 0,
    transports varchar(255) DEFAULT '[]',
    device_name varchar(255) DEFAULT '',
    aaguid char(36) DEFAULT '',
    backup_eligible tinyint(1) DEFAULT 0,
    created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_used_at datetime DEFAULT NULL,
    PRIMARY KEY  (id),
    UNIQUE KEY credential_id (credential_id(191)),
    KEY user_id (user_id)
) {$charsetCollate};");
```

### 2. REST API を登録する

```php
use Psr\Log\NullLogger;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Rest\RestRegistry;
use WPPack\Component\Security\AuthenticationSession;
use WPPack\Component\Security\Bridge\Passkey\Ceremony\CeremonyManager;
use WPPack\Component\Security\Bridge\Passkey\Configuration\PasskeyConfiguration;
use WPPack\Component\Security\Bridge\Passkey\Controller\AuthenticationController;
use WPPack\Component\Security\Bridge\Passkey\Controller\CredentialController;
use WPPack\Component\Security\Bridge\Passkey\Controller\RegistrationController;
use WPPack\Component\Security\Bridge\Passkey\Storage\DatabaseCredentialRepository;
use WPPack\Component\Site\BlogContext;
use WPPack\Component\Transient\TransientManager;

$config = new PasskeyConfiguration(userVerification: 'required');
$repository = new DatabaseCredentialRepository(new DatabaseManager());
$session = $container->get(AuthenticationSession::class);
$blogContext = new BlogContext();
$ceremony = new CeremonyManager($config, $repository, new TransientManager(), $blogContext);
$logger = new NullLogger();

$rest = new RestRegistry($container->get(Request::class));
$rest->register(new AuthenticationController($ceremony, $repository, $config, $session, $logger, $blogContext));
$rest->register(new RegistrationController($ceremony, $repository, $config, $session, $logger, $blogContext));
$rest->register(new CredentialController($repository, $session));
```

`plugins_loaded` など、`rest_api_init` より前に実行してください。`$logger` に PSR-3 のロガーを渡すと、失敗の原因が記録されます。

### 3. ブラウザから呼び出す

ログインのボタンの例です。`options` でチャレンジを取得し、ブラウザの WebAuthn API の結果を `verify` に送信します。

```js
// ログイン画面で読み込むスクリプト
const api = '/wp-json/wppack/v1/passkey';
const post = ( path, body = {} ) =>
	fetch( api + path, {
		method: 'POST',
		headers: { 'Content-Type': 'application/json' },
		body: JSON.stringify( body ),
	} ).then( ( response ) => response.json() );

document.querySelector( '#passkey-login' ).addEventListener( 'click', async () => {
	const { challengeKey, ...options } = await post( '/authenticate/options' );

	// 利用者に指紋認証などを要求する
	const credential = await navigator.credentials.get( {
		publicKey: PublicKeyCredential.parseRequestOptionsFromJSON( options ),
	} );

	const result = await post( '/authenticate/verify', { ...credential.toJSON(), challengeKey } );
	if ( result.success ) {
		window.location.href = '/wp-admin/'; // ログイン後に表示する URL
	}
} );
```

登録も同じ手順です。`/register/options` の結果を `PublicKeyCredential.parseCreationOptionsFromJSON()` と `navigator.credentials.create()` に渡し、結果を `/register/verify` へ送信します。登録と管理の API はログインが必要なため、`X-WP-Nonce` ヘッダーに `wp_create_nonce('wp_rest')` の値を指定してください。
