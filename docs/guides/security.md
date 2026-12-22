# WordPress Plugin Vulnerability Patterns and How WPPack Addresses Them

English | [日本語](../ja/guides/security.md)

## Introduction

Security vulnerabilities in WordPress plugins are the most frequently reported security risk in the whole WordPress ecosystem. According to the annual reports of Patchstack and WPScan, more than 90% of reported WordPress vulnerabilities come from plugins, with XSS, CSRF and broken authorization at the top.

This guide organizes the vulnerability patterns common in WordPress plugins, based on the OWASP Top 10, and shows how each WPPack component addresses them.

**Audience**: professional developers who use WPPack, and security reviewers

> **Note**: WPPack's security components provide "safe defaults", but they do not prevent every vulnerability automatically. Always read "Developer Responsibilities" in each section.

---

## 1. SQL Injection

### Overview

SQL injection is a vulnerability in which user input is concatenated directly into a SQL query, letting an attacker run arbitrary SQL. It leads to theft, tampering or deletion of data, authentication bypass, and even compromise of the whole server.

### Typical Vulnerable Patterns

```php
// ❌ Unsafe: user input concatenated directly
$id = $_GET['id'];
$wpdb->query("SELECT * FROM {$wpdb->posts} WHERE ID = {$id}");

// ❌ Unsafe: input put into a LIKE clause without binding or escaping wildcards
$search = $_GET['s'];
$wpdb->query($wpdb->prepare(
    "SELECT * FROM {$wpdb->posts} WHERE post_title LIKE '%{$search}%'"
));

// ❌ Unsafe: IN clause built from raw input
$ids = implode(',', $_GET['ids']);
$wpdb->query("SELECT * FROM {$wpdb->posts} WHERE ID IN ({$ids})");
```

### How WPPack Addresses It

The **Database component** provides native prepared statements. Values are not embedded in the SQL; they are bound the way each engine does it (mysqli's `bind_param()` for MySQL / MariaDB, `pg_query_params()` for PostgreSQL, PDO's `bindValue()` for SQLite). Placeholders can be written either as `%s` / `%d` / `%f` or as `?`, but mixing both in one query throws an `InvalidArgumentException`.

```php
use WPPack\Component\Database\DatabaseManager;

// ✅ Safe: parameter binding (%s = string, %d = integer, %f = float)
$db->fetchAllAssociative(
    "SELECT * FROM {$db->posts} WHERE ID = %d",
    [$id]
);

// ✅ Safe: LIKE clauses use parameter binding too
// Escape wildcard characters with $wpdb->esc_like(), then bind
$db->fetchAllAssociative(
    "SELECT * FROM {$db->posts} WHERE post_title LIKE %s",
    ['%' . $wpdb->esc_like($search) . '%']
);
```

`$wpdb->prepare()` is a WordPress core function that returns a SQL string with the escaped values embedded. Where the `db.php` drop-in of the Database component is in use, the strings in that SQL that stand for values (in comparisons, `IN`, assignments, `VALUES` and so on) are bound to a native prepared statement again when the query runs. This does not make input that was concatenated without escaping safe.

The **Query component** wraps `WP_Query` and validates prefixes against an allowlist.

```php
use WPPack\Component\Query\Builder\PostQueryBuilder;

// ✅ Safe: build the query with the builder
$posts = (new PostQueryBuilder())
    ->where('meta.price:numeric > :price')
    ->andWhere('tax.category:slug IN :category')
    ->setParameters(['price' => 1000, 'category' => ['news']])
    ->get();
```

Each builder accepts only its allowed prefixes:

| Builder | Allowed prefixes |
|---------|----------------|
| `PostQueryBuilder` | `meta`, `tax`, `post` |
| `UserQueryBuilder` | `meta`, `user` |
| `TermQueryBuilder` | `meta`, `term` |

The short forms `m` (`meta`), `t` (`tax` in `PostQueryBuilder`, `term` in `TermQueryBuilder`), `p` (`post`) and `u` (`user`), and `taxonomy` (`tax`), work too.

An invalid prefix throws an `InvalidArgumentException`.

### ⚠ Developer Responsibilities

- **Always** use parameter binding through the Database component
- Do not pass SQL with concatenated user input to `$wpdb->query()` or `$wpdb->get_results()`
- Table and column names cannot be bound: escape them with `quoteIdentifier()` or validate them against an allowlist

---

## 2. Cross-Site Scripting (XSS)

### Overview

XSS is a vulnerability in which an attacker injects malicious JavaScript into a page and has it run in other users' browsers. It is used for session hijacking, taking over administrator privileges, phishing and more. It is the most frequently reported category of WordPress plugin vulnerabilities.

### Typical Vulnerable Patterns

```php
// ❌ Unsafe: user input printed without escaping
echo $_GET['q'];

// ❌ Unsafe: database value printed as is
echo get_post_meta($post_id, 'custom_field', true);

// ❌ Unsafe: attribute value not escaped
echo '<input value="' . $user_input . '">';

// ❌ Unsafe: URL printed without validation
echo '<a href="' . $url . '">Link</a>'; // the javascript: scheme gets through
```

### How WPPack Addresses It

The **Escaper component** provides an escaping method for each context.

```php
use WPPack\Component\Escaper\Escaper;

// ✅ HTML body context (escapes &, <, >, ", ')
echo $escaper->html($value);

// ✅ HTML attribute context
echo '<input value="' . $escaper->attr($value) . '">';

// ✅ URL context (scheme validation + entity encoding)
echo '<a href="' . $escaper->url($value) . '">';

// ✅ JavaScript context (escapes quotes and backslashes)
echo '<script>var x = "' . $escaper->js($value) . '";</script>';

// ✅ textarea context (double-encodes existing entities)
echo '<textarea>' . $escaper->textarea($value) . '</textarea>';

// ✅ Choose the context at run time
echo $escaper->escape($value, 'html');
```

An unknown strategy name throws an `InvalidArgumentException`.

The **Sanitizer component** sanitizes input.

```php
use WPPack\Component\Sanitizer\Sanitizer;

$sanitizer->text($input);      // Strips HTML tags, validates UTF-8, removes extra whitespace
$sanitizer->textarea($input);  // Sanitizes while keeping line breaks
$sanitizer->ksesPost($input);  // Keeps only the HTML tags allowed in posts
$sanitizer->url($input);       // Sanitizes a URL (for database storage)
$sanitizer->email($input);     // Sanitizes an email address
$sanitizer->filename($input);  // Sanitizes a file name
$sanitizer->htmlClass($input); // HTML class name (letters, digits, hyphens and underscores only)
```

The Twig bridge of the **Templating component** has auto-escaping enabled.

```twig
{# ✅ Escaped for HTML automatically #}
{{ post.title }}

{# ✅ The filters of WordPressExtension are available too #}
{{ value|esc_attr }}
{{ value|esc_html }}
{{ value|wp_kses_post }}
```

### ⚠ Developer Responsibilities

- **Choose the escaper for the right context on output** — do not confuse `html()` with `attr()`
- **Use Sanitizer (for input) and Escaper (for output) for their own purposes** — sanitizing normalizes input; escaping makes output safe. Use both, each at the right time
- Check that the tags `wp_kses_post()` allows meet your requirements

---

## 3. Cross-Site Request Forgery (CSRF)

### Overview

CSRF is an attack that makes an authenticated user send a request they did not intend. Just by clicking a link in a forum post or an email, an administrator may change plugin settings or delete data.

### Typical Vulnerable Patterns

```php
// ❌ Unsafe: admin_post handler without a nonce check
add_action('admin_post_delete_item', function () {
    $id = $_POST['id'];
    $wpdb->delete('items', ['id' => $id]);
    wp_redirect(admin_url());
});

// ❌ Unsafe: AJAX handler without a referer check
add_action('wp_ajax_update_settings', function () {
    update_option('my_setting', $_POST['value']);
});
```

### How WPPack Addresses It

The **Nonce component** wraps the WordPress nonce mechanism.

```php
use WPPack\Component\Nonce\NonceManager;

// Print the nonce field
echo $nonce->field('delete_item_' . $id);

// Verify the nonce
if (!$nonce->verify($_POST['_wpnonce'] ?? '', 'delete_item_' . $id)) {
    wp_die('Invalid nonce.');
}

// Add a nonce to a URL
$url = $nonce->url(admin_url('admin-post.php?action=delete'), 'delete_action');
```

The **Ajax component** applies CSRF protection declaratively with the `#[Ajax]` attribute.

```php
use WPPack\Component\Ajax\Attribute\Ajax;
use WPPack\Component\Ajax\Access;

class ItemController
{
    // ✅ checkReferer verifies the nonce automatically
    #[Ajax(action: 'delete_item', access: Access::Authenticated, checkReferer: 'delete_item')]
    public function delete(): void
    {
        // check_ajax_referer() has already been called
    }
}
```

REST API endpoints of the **Rest component** use the WordPress REST nonce mechanism (the `X-WP-Nonce` header).

### ⚠ Developer Responsibilities

- **Always** verify a nonce for form submissions and state-changing operations
- Set the `checkReferer` parameter on Ajax handlers
- Make nonce action names specific to the resource (e.g. `delete_item_{$id}`)

---

## 4. Broken Authentication and Authorization (Broken Access Control)

### Overview

Broken access control is a vulnerability that lets unauthorized users reach protected resources or features, for example when a feature meant only for administrators is open to ordinary users or guests. In WordPress plugins it is the most reported category after XSS.

### Typical Vulnerable Patterns

```php
// ❌ Unsafe: an administrative action open to nopriv
add_action('wp_ajax_nopriv_delete_all_posts', 'handle_delete_all');

// ❌ Unsafe: missing current_user_can() check
add_action('wp_ajax_export_users', function () {
    // Exports user data without a permission check
    $users = get_users();
    wp_send_json($users);
});

// ❌ Unsafe: REST route without a permission_callback
register_rest_route('myplugin/v1', '/settings', [
    'callback' => 'update_settings',
    // permission_callback is not set
]);
```

### How WPPack Addresses It

The **Security component** provides a DENY-first authorization system based on the voter pattern.

```php
use WPPack\Component\Security\Authentication\Token\TokenInterface;
use WPPack\Component\Security\Authorization\Voter\VoterInterface;

class ArticleVoter implements VoterInterface
{
    public function vote(TokenInterface $token, string $attribute, mixed $subject = null): int
    {
        // Deny users who are not authenticated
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

Register a custom voter as a service with the `security.voter` tag, and let `RegisterVotersPass` add it to the `AccessDecisionManager`. Adding `#[AsVoter]` alone does not add it.

The built-in `CapabilityVoter` delegates to WordPress's `user_can()`. `RoleVoter` handles role checks with the `ROLE_` prefix. Write your own attributes with uppercase letters, digits and `_` only, like `'EDIT'`. `CapabilityVoter` treats any other attribute as a capability and denies it when the user does not have it.

The **`#[IsGranted]` attribute** applies permission checks declaratively.

```php
use WPPack\Component\Role\Attribute\IsGranted;

class AdminController
{
    #[IsGranted('manage_options')]
    public function updateSettings(): void
    {
        // Users without the manage_options capability cannot get here
    }
}
```

`#[IsGranted]` is evaluated for handlers called by the Rest, Ajax and Routing components, and for the pages and widgets of Admin, Setting and DashboardWidget. It has no effect on ordinary method calls.

The **Rest component** controls authorization in two layers, `#[Permission]` and `#[IsGranted]`. The `callback` of `#[Permission]` is the name of a public method of the controller itself.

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
    // ✅ Permission AND IsGranted
    #[RestRoute(methods: HttpMethod::POST)]
    #[Permission(callback: 'canUpdate')]
    #[IsGranted('manage_options')]
    public function update(Request $request): JsonResponse
    {
        // The request must pass both the permission callback and the capability check
    }

    public function canUpdate(\WP_REST_Request $request): bool
    {
        return !get_option('myplugin_settings_locked');
    }
}
```

The **Ajax component** controls who has access with the `Access` enum.

```php
use WPPack\Component\Ajax\Access;

// Authenticated: logged-in users only (registers wp_ajax_ only)
#[Ajax(action: 'admin_action', access: Access::Authenticated)]

// Public: logged-in users and guests (registers both wp_ajax_ and wp_ajax_nopriv_)
#[Ajax(action: 'public_action', access: Access::Public)]

// Guest: guests only (registers wp_ajax_nopriv_ only)
#[Ajax(action: 'guest_action', access: Access::Guest)]
```

**AuthenticationException** returns a generic error message from `getSafeMessage()` to prevent user enumeration attacks.

```php
// Detailed internal message (for logs)
$exception->getMessage(); // 'User "jane" not found and auto-provisioning is disabled.'

// Safe message (for users)
$exception->getSafeMessage(); // "Authentication failed."
```

### ⚠ Developer Responsibilities

- **Add an appropriate permission check to every endpoint**
- Always add `#[Permission]` or `#[IsGranted]` to REST routes. **A route with neither is public: anyone can access it**. State it with `#[Permission(public: true)]` when a route is meant to be public
- The `access` of an Ajax handler defaults to `Access::Public`. For actions that need a login, set `Access::Authenticated` and require the capability with `#[IsGranted]`
- When using `Access::Public` for Ajax, check that guests really need access
- In a custom voter, return `ACCESS_ABSTAIN` for an unknown `$attribute`

---

## 5. Insecure Deserialization

### Overview

Insecure deserialization is a vulnerability in which processing untrusted data with PHP's `unserialize()` leads to instantiation of arbitrary classes, and to remote code execution through magic methods (`__wakeup()`, `__destruct()`).

### Typical Vulnerable Patterns

```php
// ❌ Unsafe: unserialize() on user input
$data = unserialize($_POST['data']);

// ❌ Unsafe: maybe_unserialize() can instantiate any class
$options = maybe_unserialize(get_option('plugin_data'));

// ❌ Unsafe: deserializing a cookie
$cart = unserialize($_COOKIE['cart']);
```

### How WPPack Addresses It

The **Serializer component** never uses PHP's `unserialize()`. `ObjectNormalizer` normalizes public properties only, and restores objects through constructor arguments.

```php
use WPPack\Component\Serializer\Normalizer\ObjectNormalizer;

$normalizer = new ObjectNormalizer();

// ✅ Safe: the object is restored through its constructor arguments
// ReflectionClass is used to match the data to the constructor parameters
$object = $normalizer->denormalize($data, MyClass::class);
```

Security properties of `ObjectNormalizer`:
- Only `public` properties are normalized (`private` / `protected` ones are not output)
- When restoring, only data with the same name as a constructor argument is passed; properties are never written directly
- Class existence check (`class_exists()` rejects unknown classes)
- `NotNormalizableValueException` when there is no data for a required argument

`JsonSerializer` of the **Messenger component** uses JSON-based serialization.

```php
use WPPack\Component\Messenger\Serializer\JsonSerializer;

// ✅ JSON encoding/decoding (no unserialize)
$encoded = $serializer->encode($envelope);
// ['headers' => ['type' => 'App\Message\SendEmail', ...], 'body' => '{"to":"..."}']

$decoded = $serializer->decode($encoded);
```

When decoding, `JsonSerializer` checks that the message class and the stamp classes exist. Stamp classes that do not exist are ignored:

```php
// Throws MessageDecodingFailedException when the class does not exist
if (!class_exists($messageClass)) {
    throw new MessageDecodingFailedException(
        sprintf('Message class "%s" not found.', $messageClass)
    );
}
```

### ⚠ Developer Responsibilities

- Do not use PHP's `unserialize()` on user input
- Messenger checks message classes only with `class_exists()` and has no built-in class allowlist. If you process messages from outside the trust boundary (an external queue, for example), consider adding your own allowlist of message classes
- Avoid `maybe_unserialize()`; use JSON or the Serializer component

---

## 6. Server-Side Request Forgery (SSRF)

### Overview

SSRF is a vulnerability in which the server is made to send requests to a URL chosen by an attacker. It is abused to reach internal networks, steal credentials from the cloud metadata service (`169.254.169.254`), scan ports and more.

### Typical Vulnerable Patterns

```php
// ❌ Unsafe: request to a user-supplied URL
$url = $_POST['url'];
$response = wp_remote_get($url);

// ❌ Unsafe: redirect target not validated
$response = wp_remote_get($url, ['redirection' => 5]);
// The attacker redirects http://example.com → http://169.254.169.254/

// ❌ Unsafe: partial validation of a URL parameter
$host = parse_url($_GET['url'], PHP_URL_HOST);
if ($host === 'api.example.com') { /* OK? */ }
// Can be bypassed with DNS rebinding
```

### How WPPack Addresses It

The **HttpClient component** wraps WordPress's `wp_remote_request()` and provides the WordPress defaults for SSL verification and timeouts.

```php
use WPPack\Component\HttpClient\HttpClient;

// ✅ Inherits the WordPress default security settings
$client = (new HttpClient())
    ->baseUri('https://api.example.com')
    ->timeout(10)
    ->asJson();

$response = $client->get('/endpoint');
```

WordPress's `wp_remote_request()` provides the following protection by default:
- SSL certificate verification (`sslverify` defaults to `true`)
- A limit on the number of redirects (5 by default)
- Timeouts

#### Preventing SSRF: The `safe()` Method and `SafeHttpClient`

When you send a request to a user-supplied URL, use the `safe()` method or `SafeHttpClient` to prevent SSRF. Internally they turn on WordPress's `reject_unsafe_urls` option (validation with `wp_http_validate_url()`), which provides the following protection:

- Blocks requests to private and reserved IP ranges (`127.0.0.0/8`, `10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`, `100.64.0.0/10`, `169.254.0.0/16`, which includes the cloud metadata endpoint, and others). The site's own host is allowed
- Limits the ports (80, 443 and 8080, plus the site's own port on the site's own host)
- Rejects credentials embedded in the URL (e.g. `http://user:pass@host/`)
- Validates redirect targets (prevents indirect SSRF)

A blocked request throws a `ConnectionException` (which implements PSR-18's `NetworkExceptionInterface`).

**The fluent `safe()` method — best for ad hoc use:**

```php
use WPPack\Component\HttpClient\HttpClient;

$http = new HttpClient();

// ✅ safe() prevents SSRF for user-supplied URLs
$response = $http->safe()->get($userProvidedUrl);

// ✅ Can be combined with other options
$response = $http
    ->safe()
    ->timeout(10)
    ->asJson()
    ->post($userProvidedUrl, ['json' => $data]);
```

**`SafeHttpClient` — best for dependency injection:**

`SafeHttpClient` is a subclass that always turns `reject_unsafe_urls` on. `withOptions()` cannot turn the protection off, which makes it suitable for injection from the service container.

```php
use WPPack\Component\HttpClient\SafeHttpClient;

// ✅ SafeHttpClient injected by the DI container (the protection cannot be turned off)
final class WebhookService
{
    public function __construct(
        private readonly SafeHttpClient $http,
    ) {}

    public function send(string $userProvidedUrl, array $payload): void
    {
        // reject_unsafe_urls is always on
        $this->http->asJson()->post($userProvidedUrl, ['json' => $payload]);
    }
}
```

### ⚠ Developer Responsibilities

- **Use `SafeHttpClient` or `safe()` for user-supplied URLs** — the SSRF protection is applied automatically
- **Use `HttpClient` (without safe) only for trusted, fixed URLs** — when the URL is hard-coded, such as your own API or a known external service
- **Implement your own domain allowlist if you need one** — `reject_unsafe_urls` allows every external domain with a public IP address, so to allow only certain domains you must validate them in the application

---

## 7. File Uploads and Path Traversal

### Overview

Flaws in file uploads let attackers upload malicious files (such as PHP shells), or read and overwrite arbitrary files on the server through path traversal (paths containing `../`).

### Typical Vulnerable Patterns

```php
// ❌ Unsafe: upload path used without validation
$path = $_POST['path'];
move_uploaded_file($_FILES['file']['tmp_name'], ABSPATH . $path);

// ❌ Unsafe: file name used without sanitizing
$name = $_FILES['file']['name'];
file_put_contents(wp_upload_dir()['basedir'] . '/' . $name, $content);

// ❌ Unsafe: trusting the MIME type the client declares
if ($_FILES['file']['type'] === 'image/png') { /* OK? */ }
```

### How WPPack Addresses It

The `filename()` method of the **Sanitizer component** removes dangerous characters from a file name.

```php
use WPPack\Component\Sanitizer\Sanitizer;

// ✅ Removes special characters, replaces spaces with dashes
$safeName = $sanitizer->filename($userInput);
// "../../../etc/passwd" → "etcpasswd"

// Removes invalid characters from a MIME type string (checks neither the format nor whether it is allowed)
$safeMime = $sanitizer->mimeType($userInput);
// "image/png; charset=utf-8" → "image/pngcharsetutf-8"
```

`mimeType()` does not validate, so always compare the result with a list of allowed MIME types.

The **Storage component** provides a cloud storage abstraction, which avoids direct access to the local file system. `LocalStorageAdapter`, the adapter for local files, rejects paths containing `..` or a NULL byte.

```php
use WPPack\Component\Storage\Adapter\Storage;

// ✅ Through cloud storage (no risk of local path traversal)
$adapter = Storage::fromDsn('s3://my-bucket.s3.ap-northeast-1.amazonaws.com');
$adapter->write('uploads/document.pdf', $content, [
    'Content-Type' => 'application/pdf',
]);
```

**S3StoragePlugin** implements the following security measures:

| Measure | Details |
|------|------|
| Permission check | `#[IsGranted('upload_files')]` — requires the WordPress `upload_files` capability |
| MIME allowlist | The type is determined from the file extension with WordPress's `wp_check_filetype()` / `get_allowed_mime_types()`, and types that are not allowed are rejected. The type declared by the browser is not used |
| File size limit | 100 MB (the default of `UploadPolicy`) |
| Signed uploads | The client uploads directly to S3 without going through the server. S3 checks the key, Content-Type and size against a POST policy |
| Check before registration | The attachment is registered only after checking that the key is in the uploads of the current site and that the file exists in S3 |
| Rejection of resized images | Prevents resized images from being registered as separate attachments |

### ⚠ Developer Responsibilities

- When you use the Filesystem component, validating paths is the caller's responsibility
- `extractTo()` of the Wpress component uses the paths of the archive entries as they are, so beware of path traversal when extracting an untrusted archive
- Check the MIME type of uploaded files on the server, not by the value the client declares
- When writing to the local file system, normalize the path with `realpath()` and check that it is inside the intended directory

---

## 8. Mail Header Injection

### Overview

Mail header injection is an attack that inserts line breaks (CR/LF) into an email address or header value to inject additional headers or body text. It is abused to send spam, steal mail through BCC, and send phishing mail.

### Typical Vulnerable Patterns

```php
// ❌ Unsafe: user input used directly in a header
$from = $_POST['from'];
wp_mail($to, $subject, $message, "From: {$from}");
// Attacker: "attacker@evil.com\r\nBcc: victim@example.com"

// ❌ Unsafe: subject not validated
$subject = $_POST['subject'];
wp_mail($to, $subject, $message);
// Attacker: "Hello\r\nBcc: spam-list@evil.com\r\n\r\nSpam body"
```

### How WPPack Addresses It

The **Mailer component** prevents injection at several layers.

**Address class** — validates the email address and display name:

```php
use WPPack\Component\Mailer\Address;

// ✅ An address containing CR/LF/NULL throws InvalidArgumentException
new Address("user@example.com\r\nBcc: victim@example.com", 'Name');
// → InvalidArgumentException: Address contains invalid control characters.

// ✅ Format validated with FILTER_VALIDATE_EMAIL
new Address('not-an-email');
// → InvalidArgumentException: "not-an-email" is not a valid email address.
```

**Headers class** — prevents injection through header values:

```php
use WPPack\Component\Mailer\Header\Headers;

// ✅ Rejected when the header name or value contains CR/LF/NULL
$headers->add('X-Custom', "value\r\nBcc: attacker@evil.com");
// → InvalidArgumentException: Header contains invalid control characters.
```

**DSN credential protection** — the password arguments of `Dsn` and `SmtpTransport` have `#[\SensitiveParameter]`, so their values do not appear in exception stack traces. The exception for a malformed DSN, however, contains the whole DSN string in its message. Printing a `Dsn` object with `var_dump()` or `print_r()` does show the password, so do not log the object or the DSN string.

**TLS by default** — `smtp://` uses port 587 (STARTTLS) and `smtps://` uses port 465 (SSL/TLS) by default.

> Details: [Mailer security guide](../ja/components/mailer/security.md) (Japanese)

### ⚠ Developer Responsibilities

- Send mail through the Mailer component instead of calling `wp_mail()` directly
- Keep DSN credentials in environment variables; do not embed them in code
- Use IAM role authentication (no credentials) where possible

---

## 9. Sensitive Data Exposure

### Overview

Sensitive data exposure is a vulnerability in which database credentials, API keys, internal paths and so on reach an attacker through error messages, logs or responses. `WP_DEBUG = true` in production is one of the most common causes.

### Typical Vulnerable Patterns

```php
// ❌ Unsafe: debug information printed as is
var_dump($wpdb->last_query);
echo $wpdb->last_error;

// ❌ Unsafe: exception message shown to users
try {
    $db->query($sql);
} catch (\Exception $e) {
    echo $e->getMessage(); // may contain database credentials
}

// ❌ Unsafe: sensitive data in error_log
error_log("API Key: {$apiKey}, Response: {$response}");
```

### How WPPack Addresses It

**`#[\SensitiveParameter]`** — added to arguments that receive passwords, API keys, tokens and so on, so their values are hidden in exception stack traces. It does not cover the exception message itself. The message of a `TransportException` contains the response of the SMTP server or mail API, and the message of a `QueryException` contains the database error and the first 200 characters of the SQL, so do not show them to users as they are.

**Security component** — `AuthenticationException::getSafeMessage()` returns an error message that is safe to show to users and hides the internal details.

```php
use Psr\Log\LoggerInterface;

// ✅ Safe logging with the Logger component
$logger->error('Authentication failed', [
    'exception' => $e,
    // Do not put credentials or personal data in the context
]);
```

**OAuthSecurity / SamlSecurity** — a failed login returns to a common error display (the login screen with `oauth_error` / `saml_error`) that does not give the reason, which prevents user enumeration attacks.

### ⚠ Developer Responsibilities

- Set `WP_DEBUG` to `false` in production
- Log through the Logger component instead of calling `error_log()` directly
- When you catch an exception, return a generic error message to users
- Do not log API keys or tokens

---

## 10. Flaws in OAuth / SSO Implementations

### Overview

Flaws in an OAuth 2.0 / OpenID Connect or SAML implementation lead to account takeover, session hijacking and privilege escalation. A state parameter that is not validated and unrestricted redirect URIs are especially serious.

### Typical Vulnerable Patterns

```php
// ❌ Unsafe: state parameter not validated (CSRF)
$code = $_GET['code'];
$token = $provider->getAccessToken($code);

// ❌ Unsafe: redirect target not validated (open redirect)
$redirect = $_GET['redirect_to'];
wp_redirect($redirect);

// ❌ Unsafe: ID token signature not verified
$claims = json_decode(base64_decode(explode('.', $idToken)[1]));

// ❌ Unsafe: account linked by email alone
$user = get_user_by('email', $claims['email']);
wp_set_auth_cookie($user->ID);
```

### How WPPack Addresses It

The **OAuthSecurity component** provides the following protection:

| Threat | Measure |
|------|------|
| Authorization code interception | PKCE (RFC 7636) with S256, enabled by default |
| CSRF (login CSRF) | One-time validation of the state parameter (site transient, expires after 10 minutes), and a match with a cookie of the browser that started the login (on a site without HTTPS, a login the IdP returns with a POST cannot be matched) |
| Token forgery | JWT signature verification with JWKS + claims validation (OIDC ID tokens) |
| Replay attacks | nonce and state are consumed (single use) |
| Open redirect | Same-origin check + `wp_validate_redirect()` |
| Account takeover | Subject ID binding. By default an existing user is linked automatically only when an email address the IdP reports as verified (`email_verified`) matches |
| Timing attacks | The nonce and the HMAC of cross-site tokens are compared with `hash_equals()` |
| Session fixation | Existing auth cookies are cleared and reissued on successful login |
| XSS / profile tampering | OAuth claims are sanitized |
| MITM / downgrade | Only `https://` token, JWKS, UserInfo and discovery URLs are allowed |

Users are identified by the IdP's `sub` claim. `ExistingUserLinking` decides whether an existing user who is not linked yet is linked to a login with the same email address:

| Value | Behavior |
|----|------|
| `Never` (`never`) | Never links automatically. Users link the account themselves after logging in |
| `VerifiedEmail` (`verified_email`, the default for OAuth) | Links only when an email address the IdP reports as verified matches |
| `Email` (`email`) | Links whenever the email address matches. Use it only when the IdP controls the email addresses |

SAML has nothing that says an email address is verified, so the default for SAML is `Never`.

The **SamlSecurity component** provides the following protection:

| Threat | Measure |
|------|------|
| Replay attacks | InResponseTo validation (once per request) and rejection of Assertions that were already used |
| Signature forgery | Signature verification of the Response or the Assertion with the IdP certificate |
| Responses for another SP, or expired | Validation of Destination, Issuer, Audience, Recipient and validity period |
| Login CSRF | A match with a cookie of the browser that started the login (HTTPS sites only). An IdP-initiated Response does not log the user in; an SP-initiated login is started instead |
| Account takeover | NameID binding. Automatic linking to existing users is off by default (except users created by SCIM whose login name equals the NameID) |
| Privilege escalation | Roles are not set from SAML attributes. New users get the WordPress default role |
| Information disclosure | The reason for a failure is not shown on the login screen |

Signatures, InResponseTo and the rest are always validated, whatever the settings. A Response without a signature is not accepted.

**CrossSiteRedirector** (multisite SSO) redirects only to the domains of sites in the network and to the hosts given in `allowedHosts`. It never sends from an HTTPS site to HTTP. For OAuth, it passes a single-use token with an HMAC signature that is valid for 120 seconds, and also checks that it comes from the browser that started the login. For SAML, it passes the received Response to the ACS of the target site, which validates it again.

> Details: [OAuth Security](../ja/components/security/oauth-security.md) (Japanese) / [SAML Security](../ja/components/security/saml-security.md) (Japanese)

### ⚠ Developer Responsibilities

- Set the correct IdP endpoint URLs in the OAuth/SAML configuration
- When you use JIT (just-in-time) user provisioning, set WordPress's "New User Default Role" (`default_role`) to the least privileged role
- Use `ExistingUserLinking::Email` only when users cannot freely change their email address at the IdP
- Put only the hosts outside the network that need access in `allowedHosts` (sites in the network are allowed automatically)

---

## Security Checklist

Items to check during development.

### Input Handling

- [ ] Is all user input sanitized with the Sanitizer component?
- [ ] Do SQL queries use the parameter binding of the Database component?
- [ ] Are the MIME type and file size validated for file uploads?
- [ ] Do requests to user-supplied URLs use `SafeHttpClient` or `safe()`?

### Output Handling

- [ ] Is all output escaped with the Escaper component for the right context?
- [ ] Are error messages free of sensitive data (credentials, SQL queries, paths)?
- [ ] Are logs free of API keys and passwords?

### Authentication and Authorization

- [ ] Does every endpoint have `#[Permission]` or `#[IsGranted]`?
- [ ] Is the `Access` enum set appropriately on Ajax handlers?
- [ ] Are administrator features out of reach of ordinary users and guests?

### CSRF Protection

- [ ] Is a nonce verified for state-changing operations (POST/PUT/DELETE)?
- [ ] Is `checkReferer` set on Ajax handlers?

### SSO

- [ ] Is PKCE enabled for OAuth (enabled by default)?
- [ ] Are redirect targets validated with `wp_validate_redirect()`?

### Infrastructure

- [ ] Is `WP_DEBUG` set to `false` in production?
- [ ] Are credentials managed with environment variables or IAM roles?
- [ ] Is HTTPS enforced?

---

## WPPack Security Component Matrix

How the vulnerability categories map to components.

| Vulnerability category | Primary components | Supporting components |
|--------------|------------------|------------------|
| SQL injection | Database, Query | — |
| XSS | Escaper, Sanitizer | Templating (Twig) |
| CSRF | Nonce | Ajax, Rest |
| Broken access control | Security (Voter) | Rest, Ajax, Role |
| Deserialization | Serializer | Messenger |
| SSRF | HttpClient (SafeHttpClient) | — |
| File uploads | Sanitizer, Storage | S3StoragePlugin |
| Mail header injection | Mailer | — |
| Sensitive data exposure | Security, Mailer | Logger |
| OAuth/SSO | OAuthSecurity, SamlSecurity | Security |

### Legend

- **Primary components**: provide direct protection against the vulnerability
- **Supporting components**: strengthen the protection when used together
