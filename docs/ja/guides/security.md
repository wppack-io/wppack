# プラグインのセキュリティ

[English](../../guides/security.md) | 日本語

WordPress プラグインで報告の多い脆弱性と、WPPack のコンポーネントによる対策を説明します。

コンポーネントは安全なデフォルトを提供しますが、すべての脆弱性を自動的に防ぐわけではありません。実装時に、[チェックリスト](#チェックリスト)を確認してください。

## 脆弱性とコンポーネント

| 脆弱性 | 対策に使用するコンポーネント | 補助的に使用するコンポーネント |
|---|---|---|
| [SQL インジェクション](#sql-インジェクション) | Database、Query | — |
| [クロスサイトスクリプティング（XSS）](#クロスサイトスクリプティングxss) | Escaper、Sanitizer | Templating（Twig） |
| [クロスサイトリクエストフォージェリ（CSRF）](#クロスサイトリクエストフォージェリcsrf) | Nonce | Ajax、Rest |
| [認可の不備](#認可の不備) | Security、Role | Rest、Ajax |
| [安全でないデシリアライゼーション](#安全でないデシリアライゼーション) | Serializer | Messenger |
| [サーバーサイドリクエストフォージェリ（SSRF）](#サーバーサイドリクエストフォージェリssrf) | HttpClient | — |
| [ファイルアップロードとパストラバーサル](#ファイルアップロードとパストラバーサル) | Sanitizer、Storage | S3StoragePlugin |
| [メールヘッダーインジェクション](#メールヘッダーインジェクション) | Mailer | — |
| [機密情報の漏洩](#機密情報の漏洩) | Security、Mailer | Logger |
| [シングルサインオンの不備](#シングルサインオンの不備) | OAuthSecurity、SamlSecurity | Security |

## SQL インジェクション

ユーザーの入力を SQL に連結すると、攻撃者が任意の SQL を実行できます。データの窃取、改ざん、削除や、認証の回避につながります。

```php
// 脆弱: 入力を連結している
$wpdb->query("SELECT * FROM {$wpdb->posts} WHERE ID = {$_GET['id']}");

// 脆弱: prepare() を使用しているが、値を引数で渡していない
$wpdb->query($wpdb->prepare("SELECT * FROM {$wpdb->posts} WHERE post_title LIKE '%{$_GET['s']}%'"));

// 脆弱: IN 句を連結で作成している
$ids = implode(',', $_GET['ids']);
$wpdb->query("SELECT * FROM {$wpdb->posts} WHERE ID IN ({$ids})");
```

[Database](../components/database/README.md) コンポーネントでは、値を 2 番目の引数で渡します。値は SQL に埋め込まれず、データベースのプリペアドステートメントにバインドされます。

```php
$db->fetchAllAssociative("SELECT * FROM {$db->posts} WHERE ID = %d", [$id]);

// LIKE 句では、ワイルドカードの文字をエスケープしてから渡す
$db->fetchAllAssociative(
    "SELECT * FROM {$db->posts} WHERE post_title LIKE %s",
    ['%' . $wpdb->esc_like($search) . '%'],
);
```

テーブル名と列名は、値として渡せません。`quoteIdentifier()` でエスケープするか、許可する名前の一覧と照合してください。詳細は[値を渡す](../components/database/queries.md#値を渡す)を参照してください。

`db.php` ドロップインを使用する環境では、`$wpdb->prepare()` で作成した SQL の値も、実行時にプリペアドステートメントにバインドされます。ただし、エスケープせずに連結した入力は安全になりません。

[Query](../components/query/README.md) コンポーネントでは、条件と値を分けて指定します。

```php
use WPPack\Component\Query\Builder\PostQueryBuilder;

$posts = (new PostQueryBuilder())
    ->where('meta.price:numeric > :price')
    ->andWhere('tax.category:slug IN :category')
    ->setParameters(['price' => 1000, 'category' => ['news']])
    ->get();
```

[許可されていないプレフィックス](../components/query/conditions.md#プレフィックス)を条件に使用すると、`InvalidArgumentException` がスローされます。

## クロスサイトスクリプティング（XSS）

エスケープしていない値を出力すると、攻撃者の JavaScript がほかのユーザーのブラウザーで実行されます。セッションの乗っ取りや管理者権限の奪取につながります。

```php
// 脆弱: 入力やデータベースの値をそのまま出力している
echo $_GET['q'];
echo get_post_meta($post_id, 'custom_field', true);

// 脆弱: 属性値と URL を検証していない（javascript: の URL も出力される）
echo '<input value="' . $user_input . '">';
echo '<a href="' . $url . '">Link</a>';
```

出力時には、[Escaper](../components/escaper/README.md) コンポーネントで、出力する場所に応じたメソッドを使用します。

```php
use WPPack\Component\Escaper\Escaper;

$escaper = new Escaper();

echo '<p>' . $escaper->html($value) . '</p>';
echo '<input value="' . $escaper->attr($value) . '">';
echo '<a href="' . $escaper->url($value) . '">Link</a>';
echo '<script>var x = "' . $escaper->js($value) . '";</script>';
echo '<textarea>' . $escaper->textarea($value) . '</textarea>';
```

入力時には、[Sanitizer](../components/sanitizer/README.md) コンポーネントで値を正規化します。サニタイズは、出力時のエスケープの代わりにはなりません。

```php
use WPPack\Component\Sanitizer\Sanitizer;

$sanitizer = new Sanitizer();

$title = $sanitizer->text($input);        // HTML タグと余分な空白を除去
$content = $sanitizer->ksesPost($input);  // 投稿で許可された HTML タグだけを保持
$email = $sanitizer->email($input);
```

[Templating](../components/templating/README.md) コンポーネントの Twig ブリッジでは、変数が自動的に HTML エスケープされます。`esc_attr`、`esc_html`、`wp_kses_post` のフィルターも使用できます。

```twig
{{ post.title }}
{{ value|esc_attr }}
```

## クロスサイトリクエストフォージェリ（CSRF）

リクエストの送信元を確認しない場合、ログイン中のユーザーがリンクをクリックしただけで、設定の変更やデータの削除が実行される可能性があります。

```php
// 脆弱: nonce を検証していない
add_action('admin_post_delete_item', function () {
    global $wpdb;
    $wpdb->delete('items', ['id' => $_POST['id']]);
    wp_redirect(admin_url());
});
```

フォームでは、[Nonce](../components/nonce/README.md) コンポーネントで nonce を出力し、処理の前に検証します。アクション名は、`delete_item_{$id}` のようにリソースごとに指定します。

```php
use WPPack\Component\Nonce\NonceManager;

$nonce = new NonceManager();

// フォームに出力する
echo $nonce->field('delete_item_' . $id);

// 受信時に検証する
if (!$nonce->verify($_POST['_wpnonce'] ?? '', 'delete_item_' . $id)) {
    wp_die('Invalid nonce.');
}
```

そのほかのリクエストでは、次の方法で検証します。

| リクエスト | 方法 |
|---|---|
| Ajax | `#[Ajax]` の `checkReferer` に nonce のアクション名を指定する（[Ajax の nonce](../components/ajax/README.md#nonce)） |
| REST API | WordPress の REST の nonce（`X-WP-Nonce` ヘッダー）を使用する |

## 認可の不備

権限を確認しない場合、一般のユーザーやログインしていない訪問者が、管理者向けの機能やデータを利用できます。

```php
// 脆弱: ログインしていない訪問者も実行できる
add_action('wp_ajax_nopriv_delete_all_posts', 'handle_delete_all');

// 脆弱: 権限を確認せずにユーザーの情報を返している
add_action('wp_ajax_export_users', function () {
    wp_send_json(get_users());
});
```

ハンドラーに必要な権限は、`#[IsGranted]` で指定します。

```php
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Rest\Attribute\Permission;
use WPPack\Component\Rest\Attribute\RestRoute;
use WPPack\Component\Rest\HttpMethod;
use WPPack\Component\Role\Attribute\IsGranted;

#[RestRoute(route: '/settings', namespace: 'my-plugin/v1')]
final class SettingsController
{
    // canUpdate() と manage_options の両方を満たす場合だけ実行される
    #[RestRoute(methods: HttpMethod::POST)]
    #[Permission(callback: 'canUpdate')]
    #[IsGranted('manage_options')]
    public function update(Request $request): JsonResponse
    {
        // ...
    }

    public function canUpdate(\WP_REST_Request $request): bool
    {
        return !get_option('my_plugin_settings_locked');
    }
}
```

`#[IsGranted]` を評価するのは、Rest、Ajax、Routing のハンドラーと、Admin、Setting、DashboardWidget のページやウィジェットです。通常のメソッド呼び出しでは評価されません。

指定を省略した場合の動作は、コンポーネントによって異なります。

| コンポーネント | 省略した場合 | 参照先 |
|---|---|---|
| Rest | `#[Permission]` と `#[IsGranted]` の両方がないルートは、誰でも呼び出せる。公開するルートでは `#[Permission(public: true)]` を指定する | [アクセスを制限する](../components/rest/controllers.md#アクセスを制限する) |
| Ajax | `access` は `Access::Public` になり、ログインしていない訪問者も呼び出せる。ログインが必要な処理では `Access::Authenticated` を指定する | [アクセスを制限する](../components/ajax/README.md#アクセスを制限する) |

投稿の作成者かどうかなど、権限以外の条件で判定する場合は、[Security](../components/security/README.md) コンポーネントの Voter を定義します。Voter のうち 1 つでも拒否すると、アクセスは拒否されます。詳細は[独自の条件で判定する](../components/security/authorization.md#独自の条件で判定する)を参照してください。

## 安全でないデシリアライゼーション

信頼できないデータを `unserialize()` で復元すると、任意のクラスがインスタンス化され、`__wakeup()` や `__destruct()` を通じて任意のコードが実行される可能性があります。

```php
// 脆弱: 入力を unserialize() に渡している
$data = unserialize($_POST['data']);
$cart = maybe_unserialize($_COOKIE['cart']);
```

[Serializer](../components/serializer/README.md) コンポーネントは、`unserialize()` を使用しません。`ObjectNormalizer` は、指定したクラスのコンストラクタに、引数と同じ名前のデータだけを渡してオブジェクトを作成します。

```php
use WPPack\Component\Serializer\Normalizer\ObjectNormalizer;

$normalizer = new ObjectNormalizer();
$object = $normalizer->denormalize($data, MyClass::class);
```

[Messenger](../components/messenger/README.md) コンポーネントの `JsonSerializer` も、メッセージを JSON で保存します。ただし、`JsonSerializer` が確認するのは、メッセージのクラスが存在することだけです。信頼できないキューのメッセージを復元する場合は、許可するクラスの一覧と照合してください。`SqsEventHandler` は、ハンドラーのあるメッセージだけを復元します。

## サーバーサイドリクエストフォージェリ（SSRF）

ユーザーが指定した URL にサーバーからリクエストを送信すると、内部ネットワークへの接続や、クラウドのメタデータサービス（`169.254.169.254`）からの認証情報の窃取に悪用される可能性があります。

```php
// 脆弱: 入力された URL を検証していない（リダイレクト先も検証されない）
$response = wp_remote_get($_POST['url']);
```

ユーザーが指定する URL には、`SafeHttpClient` または `HttpClient::safe()` を使用します。どちらも、内部の IP アドレスなどへのリクエストを拒否し、リダイレクト先も検証します。

```php
use WPPack\Component\HttpClient\HttpClient;

$http = new HttpClient();
$response = $http->safe()->get($userProvidedUrl);
```

パブリックな外部ドメインはすべて許可されます。特定のドメインだけを許可する場合は、アプリケーションで検証してください。拒否される URL とクライアントの選択方法は、[安全なリクエスト](../components/http-client/safe-requests.md)を参照してください。

## ファイルアップロードとパストラバーサル

アップロードされたファイルの種類やパスを検証しない場合、PHP ファイルの設置や、`../` を含むパスによる任意のファイルの読み取り、上書きにつながります。

```php
// 脆弱: 入力をパスに使用している
move_uploaded_file($_FILES['file']['tmp_name'], ABSPATH . $_POST['path']);

// 脆弱: ブラウザーが申告した種類を信頼している
if ($_FILES['file']['type'] === 'image/png') { /* ... */ }
```

ファイル名は、`Sanitizer::filename()` で危険な文字を除去します。ファイルの種類は、サーバー側で判定します。`Sanitizer::mimeType()` は使用できない文字を除去するだけのため、許可する種類の一覧と照合してください。

```php
use WPPack\Component\Sanitizer\Sanitizer;

$sanitizer = new Sanitizer();

$sanitizer->filename('../../../etc/passwd');          // "etcpasswd"
$sanitizer->mimeType('image/png; charset=utf-8');     // "image/pngcharsetutf-8"
```

パスの扱いは、コンポーネントによって異なります。

| コンポーネント | パスの扱い |
|---|---|
| [Storage](../components/storage/README.md) | ローカルのアダプター（`LocalStorageAdapter`）は、`..` や NULL バイトを含むパスを拒否する。クラウドストレージでは、ローカルのファイルを操作しない |
| [Filesystem](../components/filesystem/README.md) | パスを検証しない。`realpath()` で正規化し、対象のディレクトリ内であることを呼び出し側で確認する |
| [Wpress](../components/wpress/README.md) | `extractTo()` は、`..` を含むエントリがあると `ArchiveException` をスローする |

[S3StoragePlugin](../plugins/s3-storage-plugin.md) では、ブラウザーから S3 に直接アップロードするファイルを次のように検証します。

| 項目 | 検証の内容 |
|---|---|
| 権限 | `upload_files` 権限を要求する |
| ファイルの種類 | 拡張子から WordPress が判定し、許可されていない種類を拒否する。ブラウザーが申告した種類は使用しない |
| サイズ | デフォルトの上限は 100 MB |
| アップロードの内容 | キー、Content-Type、サイズを、S3 が POST ポリシーで検証する |
| 登録 | キーが現在のサイトのアップロード先にあり、S3 にファイルが存在することを確認する。リサイズ済みの画像は登録しない |

## メールヘッダーインジェクション

メールアドレスやヘッダーの値に改行を挿入すると、ヘッダーや本文を追加できます。スパムの送信や、Bcc によるメールの窃取に悪用されます。

```php
// 脆弱: 入力をヘッダーに使用している
// "attacker@example.com\r\nBcc: victim@example.com" を送信されると、宛先が追加される
wp_mail($to, $subject, $message, "From: {$_POST['from']}");
```

[Mailer](../components/mailer/README.md) コンポーネントは、改行または NULL バイトを含むアドレスとヘッダーに対して、`InvalidArgumentException` をスローします。メールアドレスの形式も検証します。

```php
use WPPack\Component\Mailer\Address;

new Address("user@example.com\r\nBcc: victim@example.com");
// InvalidArgumentException: Address contains invalid control characters.

new Address('not-an-email');
// InvalidArgumentException: "not-an-email" is not a valid email address.
```

メールの作成方法は、[メールの作成と送信](../components/mailer/email.md)を参照してください。

## 機密情報の漏洩

エラーメッセージ、ログ、レスポンスに、認証情報、SQL、内部のパスなどが含まれると、攻撃者に利用されます。

```php
// 脆弱: 例外やデータベースのエラーをそのまま表示している
echo $e->getMessage();
echo $wpdb->last_error;

// 脆弱: API キーをログに出力している
error_log("API Key: {$apiKey}");
```

例外は [Logger](../components/logger/README.md) コンポーネントでログに記録し、ユーザーには一般的なメッセージを表示します。`AuthenticationException` では、`getSafeMessage()` がユーザー向けのメッセージを返します。

```php
use WPPack\Component\Security\Exception\AuthenticationException;

try {
    // ...
} catch (AuthenticationException $e) {
    $logger->error('Authentication failed', ['exception' => $e]);

    echo esc_html($e->getSafeMessage()); // "Authentication failed."
}
```

次の情報は、ユーザーへの表示やログへの出力を避けてください。

| 対象 | 含まれる情報 |
|---|---|
| `TransportException` のメッセージ | SMTP サーバーやメール送信 API の応答 |
| `QueryException` のメッセージ | データベースのエラーと、SQL の先頭 200 文字 |
| Mailer の `Dsn` オブジェクト | `var_dump()` や `print_r()` で出力すると、パスワードが表示される |

パスワード、API キー、トークンを受け取る引数には `#[\SensitiveParameter]` が付いているため、例外のスタックトレースに値は表示されません。例外のメッセージは対象外です。

## シングルサインオンの不備

OAuth 2.0、OpenID Connect、SAML の検証に不備があると、アカウントの乗っ取りや権限昇格につながります。

```php
// 脆弱: state を検証していない
$token = $provider->getAccessToken($_GET['code']);

// 脆弱: ID トークンの署名を検証していない
$claims = json_decode(base64_decode(explode('.', $idToken)[1]), true);

// 脆弱: メールアドレスの一致だけでログインさせている
wp_set_auth_cookie(get_user_by('email', $claims['email'])->ID);

// 脆弱: リダイレクト先を検証していない
wp_redirect($_GET['redirect_to']);
```

OAuthSecurity と SamlSecurity は、state、署名、リプレイ、リダイレクト先などを検証します。対策の一覧は、次のページを参照してください。

| 対象 | 対策の一覧 | 既存ユーザーとの紐付け |
|---|---|---|
| [OAuth / OpenID Connect](../components/security/oauth/README.md) | [セキュリティ対策](../components/security/oauth/reference.md#セキュリティ対策) | [デフォルトは、IdP が検証したメールアドレスが一致する場合だけ](../components/security/oauth/users.md#既存ユーザーとの紐付け) |
| [SAML](../components/security/saml/README.md) | [セキュリティ対策](../components/security/saml/reference.md#セキュリティ対策) | [デフォルトは無効](../components/security/saml/users.md#既存ユーザーとの紐付け) |

## チェックリスト

### 入力

- [ ] ユーザーの入力を Sanitizer でサニタイズしている
- [ ] SQL の値を引数で渡し、`$wpdb` にも入力を連結した SQL を渡していない
- [ ] テーブル名と列名を `quoteIdentifier()` でエスケープするか、一覧と照合している
- [ ] ユーザーの入力に `unserialize()` と `maybe_unserialize()` を使用していない
- [ ] アップロードされたファイルの種類とサイズを、サーバー側で検証している
- [ ] ローカルのファイルのパスが、対象のディレクトリ内であることを確認している
- [ ] ユーザーが指定する URL に、`SafeHttpClient` または `safe()` を使用している

### 出力

- [ ] すべての値を、出力する場所に応じた Escaper のメソッドでエスケープしている
- [ ] `wp_kses_post()` で許可されるタグが要件に合っている
- [ ] エラーメッセージに、認証情報、SQL、パスが含まれていない
- [ ] ログを `error_log()` ではなく Logger で出力し、API キー、トークン、パスワードを含めていない
- [ ] メールを、`wp_mail()` ではなく Mailer で送信している

### アクセス制御と CSRF

- [ ] REST API のすべてのルートに、`#[Permission]` または `#[IsGranted]` を指定している
- [ ] Ajax のハンドラーに、適切な `access` と `#[IsGranted]` を指定している
- [ ] Voter が、対象外の属性に対して `ACCESS_ABSTAIN` を返している
- [ ] 状態を変更するすべての処理で、nonce を検証している
- [ ] Ajax のハンドラーに `checkReferer` を指定している
- [ ] nonce のアクション名を、リソースごとに指定している

### シングルサインオン

- [ ] IdP のエンドポイントの URL を正しく設定している
- [ ] OAuth の PKCE が有効になっている（デフォルトで有効）
- [ ] ユーザーを自動作成する場合に、WordPress の `default_role` を最小限の権限にしている
- [ ] `ExistingUserLinking::Email` を、利用者が IdP のメールアドレスを自由に変更できない場合だけ使用している
- [ ] `allowedHosts` に、ネットワーク外の必要なホストだけを指定している（ネットワーク内のサイトは自動的に許可される）
- [ ] 独自のリダイレクト先を `wp_validate_redirect()` で検証している

### 本番環境

- [ ] `WP_DEBUG` を `false` に設定している
- [ ] 認証情報をコードに含めず、環境変数または IAM ロールで管理している
- [ ] HTTPS を強制している
