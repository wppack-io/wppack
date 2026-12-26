# WordPress プラグイン脆弱性パターンと WPPack の対策

[English](../../guides/security.md) | 日本語

## はじめに

WordPress プラグインのセキュリティ脆弱性は、WordPress エコシステム全体で最も頻繁に報告されるセキュリティリスクです。Patchstack や WPScan の年次レポートによれば、報告される WordPress 脆弱性の 90% 以上がプラグインに起因しており、XSS・CSRF・認可の不備が上位を占めています。

このガイドでは、WordPress プラグインで頻出する脆弱性パターンを OWASP Top 10 ベースで体系的に整理し、WPPack の各コンポーネントがどのように対処しているかを示します。

**対象読者**: WPPack を利用するプロフェッショナル開発者、セキュリティレビュアー

> **注意**: WPPack のセキュリティコンポーネントは「安全なデフォルト」を提供しますが、すべての脆弱性を自動的に防ぐわけではありません。各セクションの「開発者の責任」を必ず確認してください。

---

## 1. SQL インジェクション

### 概要

SQL インジェクションは、ユーザー入力がそのまま SQL クエリに結合されることで、攻撃者が任意の SQL を実行できる脆弱性です。データの窃取・改ざん・削除、認証バイパス、さらにはサーバー全体の侵害に繋がります。

### 典型的な脆弱パターン

```php
// ❌ 危険: ユーザー入力を直接結合
$id = $_GET['id'];
$wpdb->query("SELECT * FROM {$wpdb->posts} WHERE ID = {$id}");

// ❌ 危険: LIKE 句でのワイルドカード未処理
$search = $_GET['s'];
$wpdb->query($wpdb->prepare(
    "SELECT * FROM {$wpdb->posts} WHERE post_title LIKE '%{$search}%'"
));

// ❌ 危険: IN 句の動的生成
$ids = implode(',', $_GET['ids']);
$wpdb->query("SELECT * FROM {$wpdb->posts} WHERE ID IN ({$ids})");
```

### WPPack の対策

**Database コンポーネント** はネイティブの Prepared Statements を提供します。値は SQL に埋め込まず、エンジンごとの方法でバインドします（MySQL / MariaDB は mysqli の `bind_param()`、PostgreSQL は `pg_query_params()`、SQLite は PDO の `bindValue()`）。プレースホルダーは `%s` / `%d` / `%f` と `?` のどちらでも書けますが、1つのクエリに混在させると `InvalidArgumentException` になります。

```php
use WPPack\Component\Database\DatabaseManager;

// ✅ 安全: パラメータバインディング（%s = string, %d = integer, %f = float）
$db->fetchAllAssociative(
    "SELECT * FROM {$db->posts} WHERE ID = %d",
    [$id]
);

// ✅ 安全: LIKE 句もパラメータバインディング
// $wpdb->esc_like() でワイルドカード文字をエスケープしてからバインド
$db->fetchAllAssociative(
    "SELECT * FROM {$db->posts} WHERE post_title LIKE %s",
    ['%' . $wpdb->esc_like($search) . '%']
);
```

`$wpdb->prepare()` は WordPress コアの関数で、値をエスケープして埋め込んだ SQL 文字列を返します。Database コンポーネントの `db.php` ドロップインを使う環境では、その SQL の実行時に、比較・`IN`・代入・`VALUES` などの値にあたる文字列をネイティブの Prepared Statement にバインドし直します。エスケープせずに連結した入力を安全にするものではありません。

**Query コンポーネント** は `WP_Query` ラッパーとして、ホワイトリストベースのプレフィクス検証を提供します。

```php
use WPPack\Component\Query\Builder\PostQueryBuilder;

// ✅ 安全: ビルダーパターンで安全なクエリ構築
$posts = (new PostQueryBuilder())
    ->where('meta.price:numeric > :price')
    ->andWhere('tax.category:slug IN :category')
    ->setParameters(['price' => 1000, 'category' => ['news']])
    ->get();
```

各ビルダーは許可されたプレフィクスのみを受け付けます:

| ビルダー | 許可プレフィクス |
|---------|----------------|
| `PostQueryBuilder` | `meta`, `tax`, `post` |
| `UserQueryBuilder` | `meta`, `user` |
| `TermQueryBuilder` | `meta`, `term` |

`m`（`meta`）、`t`（`PostQueryBuilder` では `tax`、`TermQueryBuilder` では `term`）、`p`（`post`）、`u`（`user`）の短縮形と `taxonomy`（`tax`）も使えます。

不正なプレフィクスが使用された場合は `InvalidArgumentException` がスローされます。

### ⚠ 開発者の責任

- Database コンポーネント経由で**必ず**パラメータバインディングを使用すること
- `$wpdb->query()` や `$wpdb->get_results()` に、ユーザー入力を連結した SQL を渡さないこと
- テーブル名やカラム名はバインディングできないため、`quoteIdentifier()` でエスケープするか、ホワイトリストで検証すること

---

## 2. クロスサイトスクリプティング（XSS）

### 概要

XSS は、攻撃者が悪意のある JavaScript をページに注入し、他のユーザーのブラウザで実行させる脆弱性です。セッションハイジャック、管理者権限の奪取、フィッシングなどに利用されます。WordPress プラグイン脆弱性の中で最も報告件数が多いカテゴリです。

### 典型的な脆弱パターン

```php
// ❌ 危険: ユーザー入力をエスケープせず出力
echo $_GET['q'];

// ❌ 危険: データベースの値をそのまま出力
echo get_post_meta($post_id, 'custom_field', true);

// ❌ 危険: 属性値のエスケープ漏れ
echo '<input value="' . $user_input . '">';

// ❌ 危険: URL の未検証出力
echo '<a href="' . $url . '">Link</a>'; // javascript: スキームが通る
```

### WPPack の対策

**Escaper コンポーネント** はコンテキスト別のエスケープメソッドを提供します。

```php
use WPPack\Component\Escaper\Escaper;

// ✅ HTML 本文コンテキスト（&, <, >, ", ' をエスケープ）
echo $escaper->html($value);

// ✅ HTML 属性コンテキスト
echo '<input value="' . $escaper->attr($value) . '">';

// ✅ URL コンテキスト（スキーム検証 + エンティティエンコード）
echo '<a href="' . $escaper->url($value) . '">';

// ✅ JavaScript コンテキスト（クォート・バックスラッシュのエスケープ）
echo '<script>var x = "' . $escaper->js($value) . '";</script>';

// ✅ textarea コンテキスト（二重エンコード対応）
echo '<textarea>' . $escaper->textarea($value) . '</textarea>';

// ✅ 動的コンテキスト選択
echo $escaper->escape($value, 'html');
```

不正なストラテジー名が指定された場合は `InvalidArgumentException` がスローされます。

**Sanitizer コンポーネント** は入力時のサニタイズを提供します。

```php
use WPPack\Component\Sanitizer\Sanitizer;

$sanitizer->text($input);      // HTML タグ除去、UTF-8 検証、余分な空白除去
$sanitizer->textarea($input);  // 改行を保持した上でサニタイズ
$sanitizer->ksesPost($input);  // 投稿に許可された HTML タグのみ保持
$sanitizer->url($input);       // URL サニタイズ（DB 保存用）
$sanitizer->email($input);     // メールアドレスサニタイズ
$sanitizer->filename($input);  // ファイル名サニタイズ
$sanitizer->htmlClass($input); // HTML クラス名（英数字・ハイフン・アンダースコアのみ）
```

**Templating コンポーネント** の Twig ブリッジでは、自動エスケープが有効です。

```twig
{# ✅ 自動的に HTML エスケープされる #}
{{ post.title }}

{# ✅ WordPressExtension のフィルターも利用可能 #}
{{ value|esc_attr }}
{{ value|esc_html }}
{{ value|wp_kses_post }}
```

### ⚠ 開発者の責任

- **出力時に適切なコンテキストのエスケーパーを選択すること** — `html()` と `attr()` を混同しないこと
- **Sanitizer（入力用）と Escaper（出力用）を正しく使い分けること** — サニタイズは入力を正規化するもの、エスケープは出力を安全にするもの。両方を適切なタイミングで使用すること
- `wp_kses_post()` での許可タグが要件に合っているか確認すること

---

## 3. クロスサイトリクエストフォージェリ（CSRF）

### 概要

CSRF は、認証済みユーザーに意図しないリクエストを送信させる攻撃です。管理者がフォーラム投稿やメールのリンクをクリックしただけで、プラグイン設定の変更やデータ削除が実行される可能性があります。

### 典型的な脆弱パターン

```php
// ❌ 危険: admin_post ハンドラで nonce チェックなし
add_action('admin_post_delete_item', function () {
    $id = $_POST['id'];
    $wpdb->delete('items', ['id' => $id]);
    wp_redirect(admin_url());
});

// ❌ 危険: AJAX ハンドラで referer チェックなし
add_action('wp_ajax_update_settings', function () {
    update_option('my_setting', $_POST['value']);
});
```

### WPPack の対策

**Nonce コンポーネント** は WordPress の nonce メカニズムをラップします。

```php
use WPPack\Component\Nonce\NonceManager;

// nonce フィールドの出力
echo $nonce->field('delete_item_' . $id);

// nonce 検証
if (!$nonce->verify($_POST['_wpnonce'] ?? '', 'delete_item_' . $id)) {
    wp_die('Invalid nonce.');
}

// URL に nonce を付加
$url = $nonce->url(admin_url('admin-post.php?action=delete'), 'delete_action');
```

**Ajax コンポーネント** は `#[Ajax]` アトリビュートで宣言的に CSRF 保護を適用します。

```php
use WPPack\Component\Ajax\Attribute\Ajax;
use WPPack\Component\Ajax\Access;

class ItemController
{
    // ✅ checkReferer で自動的に nonce 検証
    #[Ajax(action: 'delete_item', access: Access::Authenticated, checkReferer: 'delete_item')]
    public function delete(): void
    {
        // check_ajax_referer() が自動的に呼ばれる
    }
}
```

**Rest コンポーネント** の REST API エンドポイントは WordPress の REST nonce メカニズム（`X-WP-Nonce` ヘッダ）を使用します。

### ⚠ 開発者の責任

- フォーム送信・状態変更操作で**必ず** nonce を検証すること
- Ajax ハンドラでは `checkReferer` パラメータを設定すること
- nonce のアクション名はリソース固有にすること（例: `delete_item_{$id}`）

---

## 4. 認証・認可の不備（Broken Access Control）

### 概要

認証・認可の不備は、権限のないユーザーが保護されたリソースや機能にアクセスできてしまう脆弱性です。管理者のみが利用すべき機能が一般ユーザーや未認証者に公開されるなど、WordPress プラグインでは XSS に次いで多く報告されています。

### 典型的な脆弱パターン

```php
// ❌ 危険: nopriv で管理操作が可能
add_action('wp_ajax_nopriv_delete_all_posts', 'handle_delete_all');

// ❌ 危険: current_user_can() チェック漏れ
add_action('wp_ajax_export_users', function () {
    // 権限チェックなしでユーザーデータをエクスポート
    $users = get_users();
    wp_send_json($users);
});

// ❌ 危険: REST API で permission_callback なし
register_rest_route('myplugin/v1', '/settings', [
    'callback' => 'update_settings',
    // permission_callback が未設定
]);
```

### WPPack の対策

**Security コンポーネント** は Voter パターンによる DENY-first の認可システムを提供します。

```php
use WPPack\Component\Security\Authentication\Token\TokenInterface;
use WPPack\Component\Security\Authorization\Voter\VoterInterface;

class ArticleVoter implements VoterInterface
{
    public function vote(TokenInterface $token, string $attribute, mixed $subject = null): int
    {
        // 認証されていないユーザーは拒否
        if (!$token->isAuthenticated()) {
            return self::ACCESS_DENIED;
        }

        return match ($attribute) {
            'EDIT' => $this->canEdit($token->getUser(), $subject),
            'DELETE' => $this->canDelete($token->getUser(), $subject),
            default => self::ACCESS_ABSTAIN,
        };
    }
}
```

カスタム Voter に `#[AsVoter]`（または `security.voter` タグ）を付けてサービス登録すると、`RegisterVotersPass` が `AccessDecisionManager` に追加します。

組み込みの `CapabilityVoter` は WordPress の `user_can()` に委任します。`RoleVoter` は `ROLE_` プレフィクスのロールチェックを処理します。独自の属性は `'EDIT'` のように大文字・数字・`_` だけで書いてください。それ以外の属性は `CapabilityVoter` がケイパビリティとして判定し、ユーザーが持っていなければ拒否します。

**`#[IsGranted]` アトリビュート** は宣言的に権限チェックを適用します。

```php
use WPPack\Component\Role\Attribute\IsGranted;

class AdminController
{
    #[IsGranted('manage_options')]
    public function updateSettings(): void
    {
        // manage_options 権限がないユーザーはアクセス不可
    }
}
```

`#[IsGranted]` を評価するのは、Rest・Ajax・Routing の各コンポーネントが呼び出すハンドラーと、Admin・Setting・DashboardWidget の各ページやウィジェットです。通常のメソッド呼び出しには働きません。

**Rest コンポーネント** は `#[Permission]` と `#[IsGranted]` の 2 層で認可を制御します。`#[Permission]` の `callback` にはコントローラー自身の public メソッド名を指定します。

```php
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Rest\Attribute\RestRoute;
use WPPack\Component\Rest\Attribute\Permission;
use WPPack\Component\Rest\HttpMethod;
use WPPack\Component\Role\Attribute\IsGranted;

#[RestRoute(route: '/settings', namespace: 'myplugin/v1')]
class SettingsController
{
    // ✅ Permission + IsGranted の AND 条件
    #[RestRoute(methods: HttpMethod::POST)]
    #[Permission(callback: 'canUpdate')]
    #[IsGranted('manage_options')]
    public function update(Request $request): JsonResponse
    {
        // Permission callback と capability チェックの両方を通過する必要がある
    }

    public function canUpdate(\WP_REST_Request $request): bool
    {
        return !get_option('myplugin_settings_locked');
    }
}
```

**Ajax コンポーネント** は `Access` enum でアクセス範囲を制御します。

```php
use WPPack\Component\Ajax\Access;

// Authenticated: 認証済みユーザーのみ（wp_ajax_ のみ登録）
#[Ajax(action: 'admin_action', access: Access::Authenticated)]

// Public: 認証済み + 未認証（wp_ajax_ + wp_ajax_nopriv_ 両方登録）
#[Ajax(action: 'public_action', access: Access::Public)]

// Guest: 未認証ユーザーのみ（wp_ajax_nopriv_ のみ登録）
#[Ajax(action: 'guest_action', access: Access::Guest)]
```

**AuthenticationException** は `getSafeMessage()` により、ユーザー列挙攻撃を防ぐ汎用的なエラーメッセージを返します。

```php
// 内部的な詳細メッセージ（ログ用）
$exception->getMessage(); // 'User "jane" not found and auto-provisioning is disabled.'

// 安全なメッセージ（ユーザー向け）
$exception->getSafeMessage(); // "Authentication failed."
```

### ⚠ 開発者の責任

- **すべてのエンドポイントに適切な権限チェックを付与すること**
- REST API では `#[Permission]` または `#[IsGranted]` を必ず付けること。**両方を省略したルートは、誰でもアクセスできる公開ルートになります**。公開する場合は `#[Permission(public: true)]` で明示すること
- Ajax の `access` は、省略すると `Access::Public` になる。ログインが必要な処理では `Access::Authenticated` を指定し、必要な権限を `#[IsGranted]` で指定すること
- Ajax では `Access::Public` を使用する際に、本当に未認証アクセスが必要か確認すること
- Voter のカスタム実装では、未知の `$attribute` に対して `ACCESS_ABSTAIN` を返すこと

---

## 5. 安全でないデシリアライゼーション

### 概要

安全でないデシリアライゼーションは、PHP の `unserialize()` で信頼できないデータを処理することで、任意のクラスのインスタンス化や、マジックメソッド（`__wakeup()`, `__destruct()`）の悪用によるリモートコード実行に繋がる脆弱性です。

### 典型的な脆弱パターン

```php
// ❌ 危険: ユーザー入力を直接 unserialize
$data = unserialize($_POST['data']);

// ❌ 危険: maybe_unserialize() で任意クラスのインスタンス化
$options = maybe_unserialize(get_option('plugin_data'));

// ❌ 危険: Cookie からのデシリアライズ
$cart = unserialize($_COOKIE['cart']);
```

### WPPack の対策

**Serializer コンポーネント** は PHP の `unserialize()` を一切使用しません。`ObjectNormalizer` は公開プロパティだけを正規化し、復元はコンストラクタの引数で行います。

```php
use WPPack\Component\Serializer\Normalizer\ObjectNormalizer;

$normalizer = new ObjectNormalizer();

// ✅ 安全: コンストラクタ引数ベースでオブジェクトを復元
// ReflectionClass を使用し、コンストラクタパラメータとデータをマッチング
$object = $normalizer->denormalize($data, MyClass::class);
```

`ObjectNormalizer` のセキュリティ特性:
- 正規化の対象は `public` プロパティのみ（`private` / `protected` は出力しない）
- 復元では、コンストラクタの引数と同じ名前のデータだけを渡し、プロパティへ直接は書き込まない
- クラス存在チェック（`class_exists()` で不明なクラスを拒否）
- 必須の引数に対応するデータがなければ `NotNormalizableValueException`

**Messenger コンポーネント** の `JsonSerializer` は JSON ベースのシリアライゼーションを使用します。

```php
use WPPack\Component\Messenger\Serializer\JsonSerializer;

// ✅ JSON エンコード/デコード（unserialize 不使用）
$encoded = $serializer->encode($envelope);
// ['headers' => ['type' => 'App\Message\SendEmail', ...], 'body' => '{"to":"..."}']

$decoded = $serializer->decode($encoded);
```

`JsonSerializer` はデコード時にメッセージクラスとスタンプクラスの存在を検証します。存在しないスタンプクラスは無視します:

```php
// クラスが存在しない場合は MessageDecodingFailedException をスロー
if (!class_exists($messageClass)) {
    throw new MessageDecodingFailedException(
        sprintf('Message class "%s" not found.', $messageClass)
    );
}
```

### ⚠ 開発者の責任

- PHP の `unserialize()` をユーザー入力に対して使用しないこと
- Messenger のメッセージクラスは `class_exists()` チェックのみでクラスホワイトリストは組み込まれていないため、信頼境界外（外部キューなど）からのメッセージを処理する場合は、メッセージクラスの許可リストを別途実装することを検討すること
- `maybe_unserialize()` の使用を避け、JSON や Serializer コンポーネントを使用すること

---

## 6. サーバーサイドリクエストフォージェリ（SSRF）

### 概要

SSRF は、サーバーが攻撃者の指定した URL にリクエストを送信させられる脆弱性です。内部ネットワークへのアクセス、クラウドメタデータサービス（`169.254.169.254`）からのクレデンシャル窃取、ポートスキャンなどに悪用されます。

### 典型的な脆弱パターン

```php
// ❌ 危険: ユーザー入力 URL を直接リクエスト
$url = $_POST['url'];
$response = wp_remote_get($url);

// ❌ 危険: リダイレクト先の未検証
$response = wp_remote_get($url, ['redirection' => 5]);
// 攻撃者が http://example.com → http://169.254.169.254/ にリダイレクト

// ❌ 危険: URL パラメータの部分的な検証
$host = parse_url($_GET['url'], PHP_URL_HOST);
if ($host === 'api.example.com') { /* OK? */ }
// DNS リバインディングで回避可能
```

### WPPack の対策

**HttpClient コンポーネント** は WordPress の `wp_remote_request()` をラップし、WordPress のデフォルト SSL 検証とタイムアウト制御を提供します。

```php
use WPPack\Component\HttpClient\HttpClient;

// ✅ WordPress のデフォルトセキュリティ設定を継承
$client = (new HttpClient())
    ->baseUri('https://api.example.com')
    ->timeout(10)
    ->asJson();

$response = $client->get('/endpoint');
```

WordPress の `wp_remote_request()` は以下のデフォルト保護を提供します:
- SSL 証明書検証（`sslverify` デフォルト `true`）
- リダイレクト回数制限（デフォルト 5 回）
- タイムアウト制御

#### SSRF 防止: `safe()` メソッドと `SafeHttpClient`

ユーザー提供の URL にリクエストを送信する場合、`safe()` メソッドまたは `SafeHttpClient` を使用して SSRF 攻撃を防止できます。内部的に WordPress の `reject_unsafe_urls` オプション（`wp_http_validate_url()` による検証）を有効化し、以下の保護を提供します:

- プライベート IP・予約済み IP 範囲へのリクエストをブロック（`127.0.0.0/8`, `10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`, `100.64.0.0/10`、クラウドメタデータエンドポイントを含む `169.254.0.0/16` など）。サイト自身のホストは許可されます
- 許可ポートの制限（80, 443, 8080 と、サイト自身のホストではサイトのポート）
- URL に埋め込まれた認証情報の拒否（例: `http://user:pass@host/`）
- リダイレクト先の検証（間接的な SSRF を防止）

ブロックされた場合は `ConnectionException`（PSR-18 `NetworkExceptionInterface` 実装）がスローされます。

**`safe()` fluent メソッド — アドホックな利用に最適:**

```php
use WPPack\Component\HttpClient\HttpClient;

$http = new HttpClient();

// ✅ ユーザー提供 URL に対して safe() で SSRF 防止
$response = $http->safe()->get($userProvidedUrl);

// ✅ 他のオプションと組み合わせ可能
$response = $http
    ->safe()
    ->timeout(10)
    ->asJson()
    ->post($userProvidedUrl, ['json' => $data]);
```

**`SafeHttpClient` — DI 注入パターンに最適:**

`SafeHttpClient` は `reject_unsafe_urls` を常に有効にするサブクラスです。`withOptions()` で保護を無効化できないため、サービスコンテナからの注入に適しています。

```php
use WPPack\Component\HttpClient\SafeHttpClient;

// ✅ DI コンテナで SafeHttpClient を注入（保護を無効化不可）
final class WebhookService
{
    public function __construct(
        private readonly SafeHttpClient $http,
    ) {}

    public function send(string $userProvidedUrl, array $payload): void
    {
        // reject_unsafe_urls は常に有効
        $this->http->asJson()->post($userProvidedUrl, ['json' => $payload]);
    }
}
```

### ⚠ 開発者の責任

- **ユーザー提供 URL を扱う場合は `SafeHttpClient` または `safe()` を使用すること** — SSRF 保護が自動的に適用されます
- **`HttpClient`（safe なし）は信頼できる固定 URL 専用** — 自社 API や既知の外部サービスなど、URL がコード内でハードコードされている場合に使用
- **ドメインホワイトリストが必要な場合は別途実装すること** — `reject_unsafe_urls` はパブリック IP の外部ドメインをすべて許可するため、特定のドメインのみを許可したい場合はアプリケーション側で検証が必要

---

## 7. ファイルアップロード・パストラバーサル

### 概要

ファイルアップロードの不備は、悪意のあるファイル（PHP シェルなど）のアップロードやパストラバーサル（`../` を含むパス）によるサーバー上の任意ファイルの読み取り・上書きに繋がります。

### 典型的な脆弱パターン

```php
// ❌ 危険: アップロードファイルのパスを未検証で使用
$path = $_POST['path'];
move_uploaded_file($_FILES['file']['tmp_name'], ABSPATH . $path);

// ❌ 危険: ファイル名を未サニタイズで使用
$name = $_FILES['file']['name'];
file_put_contents(wp_upload_dir()['basedir'] . '/' . $name, $content);

// ❌ 危険: MIME タイプをクライアント申告のまま信頼
if ($_FILES['file']['type'] === 'image/png') { /* OK? */ }
```

### WPPack の対策

**Sanitizer コンポーネント** の `filename()` メソッドは、ファイル名から危険な文字を除去します。

```php
use WPPack\Component\Sanitizer\Sanitizer;

// ✅ 特殊文字除去、スペースをダッシュに置換
$safeName = $sanitizer->filename($userInput);
// "../../../etc/passwd" → "etcpasswd"

// MIME タイプ文字列から使えない文字を除去（形式や許可の検証はしない）
$safeMime = $sanitizer->mimeType($userInput);
// "image/png; charset=utf-8" → "image/pngcharsetutf-8"
```

`mimeType()` は検証ではないため、許可する MIME タイプの一覧と必ず照合してください。

**Storage コンポーネント** はクラウドストレージ抽象化を提供し、ローカルファイルシステムへの直接アクセスを回避します。ローカル用の `LocalStorageAdapter` は、`..` や NULL バイトを含むパスを拒否します。

```php
use WPPack\Component\Storage\Adapter\Storage;

// ✅ クラウドストレージ経由（ローカルパストラバーサルのリスクなし）
$adapter = Storage::fromDsn('s3://my-bucket.s3.ap-northeast-1.amazonaws.com');
$adapter->write('uploads/document.pdf', $content, [
    'Content-Type' => 'application/pdf',
]);
```

**S3StoragePlugin** は以下のセキュリティ対策を実装しています:

| 対策 | 詳細 |
|------|------|
| 権限チェック | `#[IsGranted('upload_files')]` — WordPress の `upload_files` 権限を要求 |
| MIME ホワイトリスト | ファイルの拡張子から WordPress の `wp_check_filetype()` / `get_allowed_mime_types()` で種類を決め、許可されないものは拒否。ブラウザが申告した種類は使わない |
| ファイルサイズ制限 | 100 MB（`UploadPolicy` のデフォルト値） |
| 署名付きアップロード | サーバーを経由せずにクライアントから直接 S3 にアップロード。キー・Content-Type・サイズは S3 が POST ポリシーで検証 |
| 登録前検証 | キーが現在のサイトのアップロード先にあり、ファイルが S3 に実際に存在するか確認してからアタッチメント登録 |
| リサイズ画像の拒否 | リサイズ済み画像の重複登録を防止 |

### ⚠ 開発者の責任

- Filesystem コンポーネントを使用する場合、パスの検証は呼び出し側の責任
- Wpress コンポーネントの `extractTo()` はアーカイブエントリのパスを直接使用するため、信頼できないアーカイブを展開する場合はパストラバーサルに注意すること
- アップロードされたファイルの MIME タイプは、クライアント申告値ではなくサーバー側で検証すること
- ローカルファイルシステムに書き込む場合は `realpath()` でパスを正規化し、意図したディレクトリ内であることを確認すること

---

## 8. メールヘッダーインジェクション

### 概要

メールヘッダーインジェクションは、メールアドレスやヘッダー値に改行文字（CR/LF）を挿入することで、追加のヘッダーや本文を注入する攻撃です。スパム送信、BCC によるメール窃取、フィッシングメールの送信に悪用されます。

### 典型的な脆弱パターン

```php
// ❌ 危険: ユーザー入力をヘッダーに直接使用
$from = $_POST['from'];
wp_mail($to, $subject, $message, "From: {$from}");
// 攻撃者: "attacker@evil.com\r\nBcc: victim@example.com"

// ❌ 危険: 件名の未検証
$subject = $_POST['subject'];
wp_mail($to, $subject, $message);
// 攻撃者: "Hello\r\nBcc: spam-list@evil.com\r\n\r\nSpam body"
```

### WPPack の対策

**Mailer コンポーネント** は多層的なインジェクション防止を実装しています。

**Address クラス** — メールアドレスと表示名の検証:

```php
use WPPack\Component\Mailer\Address;

// ✅ CR/LF/NULL を含むアドレスは InvalidArgumentException
new Address("user@example.com\r\nBcc: victim@example.com", 'Name');
// → InvalidArgumentException: Address contains invalid control characters.

// ✅ FILTER_VALIDATE_EMAIL による形式検証
new Address('not-an-email');
// → InvalidArgumentException: "not-an-email" is not a valid email address.
```

**Headers クラス** — ヘッダー値のインジェクション防止:

```php
use WPPack\Component\Mailer\Header\Headers;

// ✅ ヘッダー名・値に CR/LF/NULL が含まれると拒否
$headers->add('X-Custom', "value\r\nBcc: attacker@evil.com");
// → InvalidArgumentException: Header contains invalid control characters.
```

**DSN クレデンシャル保護** — `Dsn` と `SmtpTransport` のパスワード引数には `#[\SensitiveParameter]` を付けているため、例外のスタックトレースには値が出ません。形式が不正な DSN の例外メッセージにも、DSN は含まれません。ただし、`var_dump()` や `print_r()` で `Dsn` オブジェクトを出力するとパスワードも表示されるので、オブジェクトや DSN 文字列をログに出さないでください。

**TLS デフォルト** — `smtp://` はポート 587（STARTTLS）、`smtps://` はポート 465（SSL/TLS）をデフォルトで使用します。

> 詳細: [メールの作成と送信](../components/mailer/email.md)、[Mailer の設定](../components/mailer/configuration.md)

### ⚠ 開発者の責任

- `wp_mail()` を直接使用せず、Mailer コンポーネント経由でメールを送信すること
- DSN クレデンシャルは環境変数で管理し、コードに埋め込まないこと
- 可能であれば IAM ロール認証（クレデンシャルレス）を使用すること

---

## 9. 機密情報の漏洩

### 概要

機密情報の漏洩は、エラーメッセージ・ログ・レスポンスに含まれるデータベースクレデンシャル、API キー、内部パスなどが攻撃者に露出する脆弱性です。本番環境での `WP_DEBUG = true` は最も一般的な原因の一つです。

### 典型的な脆弱パターン

```php
// ❌ 危険: デバッグ情報をそのまま出力
var_dump($wpdb->last_query);
echo $wpdb->last_error;

// ❌ 危険: 例外メッセージをユーザーに表示
try {
    $db->query($sql);
} catch (\Exception $e) {
    echo $e->getMessage(); // DB クレデンシャルが含まれる可能性
}

// ❌ 危険: error_log に機密情報
error_log("API Key: {$apiKey}, Response: {$response}");
```

### WPPack の対策

**`#[\SensitiveParameter]`** — パスワード・API キー・トークンなどを受け取る引数に付けており、例外のスタックトレースでは値が伏せられます。例外メッセージそのものは対象外です。`TransportException` のメッセージには SMTP サーバーやメール送信 API の応答が、`QueryException` のメッセージにはデータベースのエラーと SQL の先頭 200 文字が含まれるため、ユーザーにそのまま表示しないでください。

**Security コンポーネント** — `AuthenticationException::getSafeMessage()` でユーザー向けの安全なエラーメッセージを返し、内部詳細を隠蔽します。

```php
use Psr\Log\LoggerInterface;

// ✅ Logger コンポーネントでの安全なログ出力
$logger->error('Authentication failed', [
    'exception' => $e,
    // クレデンシャルや個人情報をコンテキストに含めない
]);
```

**OAuthSecurity / SamlSecurity** — 認証に失敗すると、理由を示さない共通のエラー表示（`oauth_error` / `saml_error` を付けたログイン画面）に戻し、ユーザー列挙攻撃を防止します。

### ⚠ 開発者の責任

- 本番環境で `WP_DEBUG` を `false` に設定すること
- `error_log()` を直接使用せず、Logger コンポーネント経由でログを出力すること
- 例外をキャッチした際、ユーザー向けには汎用的なエラーメッセージを返すこと
- API キーやトークンをログに出力しないこと

---

## 10. OAuth / SSO 実装の不備

### 概要

OAuth 2.0 / OpenID Connect および SAML の実装不備は、アカウント乗っ取り、セッションハイジャック、権限昇格に繋がります。特に state パラメータの未検証やリダイレクト URI の未制限は深刻な脆弱性となります。

### 典型的な脆弱パターン

```php
// ❌ 危険: state パラメータ未検証（CSRF）
$code = $_GET['code'];
$token = $provider->getAccessToken($code);

// ❌ 危険: リダイレクト先の未検証（Open Redirect）
$redirect = $_GET['redirect_to'];
wp_redirect($redirect);

// ❌ 危険: ID トークンの署名未検証
$claims = json_decode(base64_decode(explode('.', $idToken)[1]));

// ❌ 危険: email のみでアカウントを紐付け
$user = get_user_by('email', $claims['email']);
wp_set_auth_cookie($user->ID);
```

### WPPack の対策

**OAuthSecurity コンポーネント** は以下の保護を提供します:

| 脅威 | 対策 |
|------|------|
| 認可コード傍受 | PKCE（RFC 7636）S256 がデフォルト有効 |
| CSRF（ログイン CSRF） | state パラメータのワンタイム検証（サイトトランジェント、10分で失効）と、ログインを始めたブラウザの Cookie との照合（HTTPS でないサイトでは、IdP が POST で戻すログインは照合できない） |
| トークン偽造 | JWKS による JWT 署名検証 + claims 検証（OIDC の ID トークン） |
| リプレイ攻撃 | nonce + state の消費（使い捨て） |
| オープンリダイレクト | 同一オリジンチェック + `wp_validate_redirect()` |
| アカウント乗っ取り | Subject ID バインディング。既存ユーザーとの自動紐付けは、デフォルトでは IdP が検証済みとした（`email_verified`）メールアドレスが一致したときだけ |
| タイミング攻撃 | nonce とクロスサイトトークンの HMAC を `hash_equals()` で比較 |
| セッション固定 | 認証成功時に既存の認証 Cookie を消して発行し直す |
| XSS / プロフィール改ざん | OAuth claims のサニタイズ |
| MITM / ダウングレード | トークン・JWKS・UserInfo・ディスカバリーの URL は `https://` のみ許可 |

ユーザーは IdP の `sub` クレームで識別します。まだ紐付いていない既存ユーザーを、同じメールアドレスのログインに紐付けるかどうかは `ExistingUserLinking` で決めます:

| 値 | 動作 |
|----|------|
| `Never`（`never`） | 自動では紐付けない。ユーザーがログインしてから自分で紐付ける |
| `VerifiedEmail`（`verified_email`、OAuth のデフォルト） | IdP が検証済みとしたメールアドレスが一致したときだけ紐付ける |
| `Email`（`email`） | メールアドレスが一致すれば紐付ける。IdP がメールアドレスを管理している場合だけ使う |

SAML には検証済みを示す情報がないため、SAML のデフォルトは `Never` です。

**SamlSecurity コンポーネント** は以下の保護を提供します:

| 脅威 | 対策 |
|------|------|
| リプレイ攻撃 | InResponseTo の検証（1つのリクエストに1回だけ）と、使用済み Assertion の拒否 |
| 署名偽造 | IdP の証明書による Response または Assertion の署名検証 |
| 他の SP 宛て・期限切れの Response | Destination・Issuer・Audience・Recipient・有効期間の検証 |
| ログイン CSRF | ログインを始めたブラウザの Cookie との照合（HTTPS のサイトのみ）。IdP 起点の Response ではログインさせず、SP 起点のログインを始め直す |
| アカウント乗っ取り | NameID バインディング。既存ユーザーとの自動紐付けはデフォルトで無効（SCIM で作成され、ログイン名が NameID と一致するユーザーを除く） |
| 権限昇格 | SAML 属性からロールを設定しない。新規ユーザーは WordPress のデフォルトロールになる |
| 情報漏洩 | 失敗の理由をログイン画面に表示しない |

署名・InResponseTo などの検証は、設定にかかわらず常に行います。署名のない Response は受け付けません。

**CrossSiteRedirector**（マルチサイト SSO）は、ネットワーク内のサイトのドメインと `allowedHosts` に指定したホストにだけリダイレクトします。HTTPS のサイトから HTTP へは送りません。OAuth では、HMAC 署名付きで 120 秒だけ有効な使い捨てトークンを渡し、ログインを始めたブラウザから届いたことも確かめます。SAML では、受け取った Response を転送先の ACS に渡し、転送先で改めて検証します。

> 詳細: [OAuth Security](../components/security/oauth/README.md) / [SAML Security](../components/security/saml/README.md)

### ⚠ 開発者の責任

- OAuth/SAML の設定で IdP のエンドポイント URL を正しく設定すること
- JIT（Just-In-Time）ユーザープロビジョニングを使う場合は、WordPress の「新規ユーザーのデフォルト権限グループ」（`default_role`）を最小権限に設定すること
- `ExistingUserLinking::Email` は、IdP のメールアドレスを利用者が自由に変更できない場合だけ使うこと
- `allowedHosts` には、ネットワーク外で許可が必要なホストだけを指定すること（ネットワーク内のサイトは自動で許可される）

---

## セキュリティチェックリスト

開発時に確認すべき項目の一覧です。

### 入力処理

- [ ] すべてのユーザー入力を Sanitizer コンポーネントでサニタイズしているか
- [ ] SQL クエリは Database コンポーネントのパラメータバインディングを使用しているか
- [ ] ファイルアップロードで MIME タイプとファイルサイズを検証しているか
- [ ] ユーザー提供 URL へのリクエストに `SafeHttpClient` または `safe()` を使用しているか

### 出力処理

- [ ] すべての出力を Escaper コンポーネントの適切なコンテキストでエスケープしているか
- [ ] エラーメッセージに機密情報（クレデンシャル、SQL クエリ、パス）が含まれていないか
- [ ] ログ出力に API キーやパスワードが含まれていないか

### 認証・認可

- [ ] すべてのエンドポイントに `#[Permission]` または `#[IsGranted]` が付与されているか
- [ ] Ajax ハンドラで `Access` enum が適切に設定されているか
- [ ] 管理者向け機能が一般ユーザーや未認証者からアクセスできないか

### CSRF 対策

- [ ] 状態変更操作（POST/PUT/DELETE）で nonce を検証しているか
- [ ] Ajax ハンドラで `checkReferer` を設定しているか

### SSO

- [ ] OAuth で PKCE が有効になっているか（デフォルト有効）
- [ ] リダイレクト先が `wp_validate_redirect()` で検証されているか

### インフラストラクチャ

- [ ] 本番環境で `WP_DEBUG` が `false` に設定されているか
- [ ] クレデンシャルが環境変数または IAM ロールで管理されているか
- [ ] HTTPS が強制されているか

---

## WPPack セキュリティコンポーネント横断マトリクス

脆弱性カテゴリと対応するコンポーネントの関係を示します。

| 脆弱性カテゴリ | 主要コンポーネント | 補助コンポーネント |
|--------------|------------------|------------------|
| SQL インジェクション | Database, Query | — |
| XSS | Escaper, Sanitizer | Templating (Twig) |
| CSRF | Nonce | Ajax, Rest |
| 認証・認可の不備 | Security (Voter) | Rest, Ajax, Role |
| デシリアライゼーション | Serializer | Messenger |
| SSRF | HttpClient (SafeHttpClient) | — |
| ファイルアップロード | Sanitizer, Storage | S3StoragePlugin |
| メールヘッダーインジェクション | Mailer | — |
| 機密情報の漏洩 | Security, Mailer | Logger |
| OAuth/SSO | OAuthSecurity, SamlSecurity | Security |

### 凡例

- **主要コンポーネント**: 脆弱性に対する直接的な防御機能を提供
- **補助コンポーネント**: 組み合わせて使用することで防御を強化
