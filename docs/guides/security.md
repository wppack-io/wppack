# Plugin Security

English | [日本語](../ja/guides/security.md)

The vulnerabilities often reported in WordPress plugins, and how to prevent them with the WPPack components.

The components provide safe defaults, but do not prevent every vulnerability on their own. Go through the [checklist](#checklist) when you implement a feature.

## Vulnerabilities and components

| Vulnerability | Components that prevent it | Supporting components |
|---|---|---|
| [SQL injection](#sql-injection) | Database, Query | — |
| [Cross-site scripting (XSS)](#cross-site-scripting-xss) | Escaper, Sanitizer | Templating (Twig) |
| [Cross-site request forgery (CSRF)](#cross-site-request-forgery-csrf) | Nonce | Ajax, Rest |
| [Broken access control](#broken-access-control) | Security, Role | Rest, Ajax |
| [Insecure deserialization](#insecure-deserialization) | Serializer | Messenger |
| [Server-side request forgery (SSRF)](#server-side-request-forgery-ssrf) | HttpClient | — |
| [File uploads and path traversal](#file-uploads-and-path-traversal) | Sanitizer, Storage | S3StoragePlugin |
| [Email header injection](#email-header-injection) | Mailer | — |
| [Exposure of sensitive data](#exposure-of-sensitive-data) | Security, Mailer | Logger |
| [Flaws in single sign-on](#flaws-in-single-sign-on) | OAuthSecurity, SamlSecurity | Security |

## SQL injection

If user input is concatenated into SQL, an attacker can run arbitrary SQL. This leads to stolen, altered or deleted data and bypassed authentication.

```php
// Vulnerable: concatenates the input
$wpdb->query("SELECT * FROM {$wpdb->posts} WHERE ID = {$_GET['id']}");

// Vulnerable: uses prepare(), but does not pass the value as an argument
$wpdb->query($wpdb->prepare("SELECT * FROM {$wpdb->posts} WHERE post_title LIKE '%{$_GET['s']}%'"));

// Vulnerable: builds the IN clause by concatenation
$ids = implode(',', $_GET['ids']);
$wpdb->query("SELECT * FROM {$wpdb->posts} WHERE ID IN ({$ids})");
```

With the [Database](../components/database/README.md) component, pass the values as the second argument. They are not embedded in the SQL, but bound to a prepared statement of the database.

```php
$db->fetchAllAssociative("SELECT * FROM {$db->posts} WHERE ID = %d", [$id]);

// For a LIKE clause, escape the wildcard characters first
$db->fetchAllAssociative(
    "SELECT * FROM {$db->posts} WHERE post_title LIKE %s",
    ['%' . $wpdb->esc_like($search) . '%'],
);
```

Table and column names cannot be passed as values. Escape them with `quoteIdentifier()`, or check them against a list of allowed names. See [Passing values](../components/database/queries.md#passing-values) for details.

Where the `db.php` drop-in is installed, the values in SQL built with `$wpdb->prepare()` are also bound to a prepared statement at run time. This does not make unescaped, concatenated input safe.

The [Query](../components/query/README.md) component keeps conditions and values apart.

```php
use WPPack\Component\Query\Builder\PostQueryBuilder;

$posts = (new PostQueryBuilder())
    ->where('meta.price:numeric > :price')
    ->andWhere('tax.category:slug IN :category')
    ->setParameters(['price' => 1000, 'category' => ['news']])
    ->get();
```

A condition with a [prefix that is not allowed](../components/query/conditions.md#prefixes) throws an `InvalidArgumentException`.

## Cross-site scripting (XSS)

If a value is output without escaping, JavaScript of an attacker runs in the browsers of other users. This leads to hijacked sessions and stolen administrator privileges.

```php
// Vulnerable: outputs input and database values as they are
echo $_GET['q'];
echo get_post_meta($post_id, 'custom_field', true);

// Vulnerable: does not check attribute values and URLs (javascript: URLs are output too)
echo '<input value="' . $user_input . '">';
echo '<a href="' . $url . '">Link</a>';
```

On output, use the method of the [Escaper](../components/escaper/README.md) component for the place where the value goes.

```php
use WPPack\Component\Escaper\Escaper;

$escaper = new Escaper();

echo '<p>' . $escaper->html($value) . '</p>';
echo '<input value="' . $escaper->attr($value) . '">';
echo '<a href="' . $escaper->url($value) . '">Link</a>';
echo '<script>var x = "' . $escaper->js($value) . '";</script>';
echo '<textarea>' . $escaper->textarea($value) . '</textarea>';
```

On input, normalize the values with the [Sanitizer](../components/sanitizer/README.md) component. Sanitizing does not replace escaping on output.

```php
use WPPack\Component\Sanitizer\Sanitizer;

$sanitizer = new Sanitizer();

$title = $sanitizer->text($input);        // Removes HTML tags and extra white space
$content = $sanitizer->ksesPost($input);  // Keeps only the HTML tags allowed in posts
$email = $sanitizer->email($input);
```

The Twig bridge of the [Templating](../components/templating/README.md) component escapes variables for HTML automatically. The `esc_attr`, `esc_html` and `wp_kses_post` filters are also available.

```twig
{{ post.title }}
{{ value|esc_attr }}
```

## Cross-site request forgery (CSRF)

If the origin of a request is not checked, a single click on a link by a logged-in user can change settings or delete data.

```php
// Vulnerable: does not verify a nonce
add_action('admin_post_delete_item', function () {
    global $wpdb;
    $wpdb->delete('items', ['id' => $_POST['id']]);
    wp_redirect(admin_url());
});
```

In forms, output a nonce with the [Nonce](../components/nonce/README.md) component and verify it before the work. Use an action name per resource, such as `delete_item_{$id}`.

```php
use WPPack\Component\Nonce\NonceManager;

$nonce = new NonceManager();

// Output in the form
echo $nonce->field('delete_item_' . $id);

// Verify on receipt
if (!$nonce->verify($_POST['_wpnonce'] ?? '', 'delete_item_' . $id)) {
    wp_die('Invalid nonce.');
}
```

Other requests are verified as follows.

| Request | Method |
|---|---|
| Ajax | Pass the nonce action name to `checkReferer` of `#[Ajax]` ([Nonces in Ajax](../components/ajax/README.md#nonce)) |
| REST API | Use the REST nonce of WordPress (the `X-WP-Nonce` header) |

## Broken access control

If permissions are not checked, ordinary users and visitors who are not logged in can use features and data meant for administrators.

```php
// Vulnerable: visitors who are not logged in can run it
add_action('wp_ajax_nopriv_delete_all_posts', 'handle_delete_all');

// Vulnerable: returns user data without checking a capability
add_action('wp_ajax_export_users', function () {
    wp_send_json(get_users());
});
```

Declare the capability that a handler requires with `#[IsGranted]`.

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
    // Runs only if both canUpdate() and manage_options pass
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

`#[IsGranted]` is evaluated for the handlers of Rest, Ajax and Routing, and for the pages and widgets of Admin, Setting and DashboardWidget. It has no effect on ordinary method calls.

What happens without a declaration depends on the component.

| Component | Without a declaration | See |
|---|---|---|
| Rest | A route with neither `#[Permission]` nor `#[IsGranted]` can be called by anyone. Mark public routes with `#[Permission(public: true)]` | [Restricting access](../components/rest/controllers.md#restricting-access) |
| Ajax | `access` is `Access::Public`, so visitors who are not logged in can call the handler. Use `Access::Authenticated` where a login is required | [Restricting access](../components/ajax/README.md#restricting-access) |

To decide by a condition other than a capability, such as who wrote a post, define a voter of the [Security](../components/security/README.md) component. Access is denied if any voter denies it. See [Deciding by a condition of your own](../components/security/authorization.md#deciding-by-a-condition-of-your-own) for details.

## Insecure deserialization

If untrusted data is restored with `unserialize()`, arbitrary classes are instantiated, and `__wakeup()` or `__destruct()` can lead to arbitrary code execution.

```php
// Vulnerable: passes input to unserialize()
$data = unserialize($_POST['data']);
$cart = maybe_unserialize($_COOKIE['cart']);
```

The [Serializer](../components/serializer/README.md) component does not use `unserialize()`. `ObjectNormalizer` creates an object of the class that you specify, and passes its constructor only the data whose names match the parameters.

```php
use WPPack\Component\Serializer\Normalizer\ObjectNormalizer;

$normalizer = new ObjectNormalizer();
$object = $normalizer->denormalize($data, MyClass::class);
```

`JsonSerializer` of the [Messenger](../components/messenger/README.md) component also stores messages as JSON. However, it only checks that the message class exists. When you decode messages from an untrusted queue, check the class against a list of allowed classes. `SqsEventHandler` decodes only messages that have a handler.

## Server-side request forgery (SSRF)

If the server sends requests to a URL given by a user, an attacker can use it to reach the internal network or to steal credentials from the cloud metadata service (`169.254.169.254`).

```php
// Vulnerable: does not check the URL, nor where it redirects to
$response = wp_remote_get($_POST['url']);
```

For URLs given by users, use `SafeHttpClient` or `HttpClient::safe()`. Both refuse requests to internal IP addresses and the like, and also check redirects.

```php
use WPPack\Component\HttpClient\HttpClient;

$http = new HttpClient();
$response = $http->safe()->get($userProvidedUrl);
```

All public external domains are allowed. To allow only certain domains, check them in your application. See [Safe requests](../components/http-client/safe-requests.md) for the URLs that are refused and for choosing a client.

## File uploads and path traversal

If the type and path of an uploaded file are not checked, attackers can place PHP files, or read and overwrite arbitrary files with paths that contain `../`.

```php
// Vulnerable: uses input as a path
move_uploaded_file($_FILES['file']['tmp_name'], ABSPATH . $_POST['path']);

// Vulnerable: trusts the type that the browser sent
if ($_FILES['file']['type'] === 'image/png') { /* ... */ }
```

Remove dangerous characters from file names with `Sanitizer::filename()`. Determine the file type on the server. `Sanitizer::mimeType()` only removes characters that are not allowed, so check the result against a list of allowed types.

```php
use WPPack\Component\Sanitizer\Sanitizer;

$sanitizer = new Sanitizer();

$sanitizer->filename('../../../etc/passwd');          // "etcpasswd"
$sanitizer->mimeType('image/png; charset=utf-8');     // "image/pngcharsetutf-8"
```

The components handle paths differently.

| Component | Paths |
|---|---|
| [Storage](../components/storage/README.md) | The local adapter (`LocalStorageAdapter`) rejects paths that contain `..` or NULL bytes. Cloud storage does not touch local files |
| [Filesystem](../components/filesystem/README.md) | Does not check paths. The caller has to normalize them with `realpath()` and check that they are inside the intended directory |
| [Wpress](../components/wpress/README.md) | `extractTo()` throws an `ArchiveException` for an entry that contains `..` |

[S3StoragePlugin](../plugins/s3-storage-plugin.md) checks files that browsers upload directly to S3 as follows.

| Item | Check |
|---|---|
| Permission | Requires the `upload_files` capability |
| File type | WordPress determines it from the extension and refuses types that are not allowed. The type sent by the browser is not used |
| Size | The default limit is 100 MB |
| Uploaded content | S3 checks the key, Content-Type and size against the POST policy |
| Registration | Checks that the key is in the upload location of the current site and that the file exists in S3. Resized images are not registered |

## Email header injection

Line breaks in an email address or header value can add headers and body text. Attackers use this to send spam or to receive copies through Bcc.

```php
// Vulnerable: uses input in a header
// "attacker@example.com\r\nBcc: victim@example.com" adds a recipient
wp_mail($to, $subject, $message, "From: {$_POST['from']}");
```

The [Mailer](../components/mailer/README.md) component throws an `InvalidArgumentException` for addresses and headers that contain line breaks or NULL bytes. It also checks the format of email addresses.

```php
use WPPack\Component\Mailer\Address;

new Address("user@example.com\r\nBcc: victim@example.com");
// InvalidArgumentException: Address contains invalid control characters.

new Address('not-an-email');
// InvalidArgumentException: "not-an-email" is not a valid email address.
```

See [Creating and sending emails](../components/mailer/email.md) for writing emails.

## Exposure of sensitive data

Credentials, SQL and internal paths in error messages, logs or responses help an attacker.

```php
// Vulnerable: shows exceptions and database errors as they are
echo $e->getMessage();
echo $wpdb->last_error;

// Vulnerable: writes an API key to the log
error_log("API Key: {$apiKey}");
```

Log exceptions with the [Logger](../components/logger/README.md) component and show users a general message. For an `AuthenticationException`, `getSafeMessage()` returns a message for users.

```php
use WPPack\Component\Security\Exception\AuthenticationException;

try {
    // ...
} catch (AuthenticationException $e) {
    $logger->error('Authentication failed', ['exception' => $e]);

    echo esc_html($e->getSafeMessage()); // "Authentication failed."
}
```

Do not show or log the following.

| Target | What it contains |
|---|---|
| Message of a `TransportException` | Responses of the SMTP server or the email API |
| Message of a `QueryException` | The database error and the first 200 characters of the SQL |
| `Dsn` object of Mailer | `var_dump()` and `print_r()` print the password |

Parameters that take passwords, API keys and tokens have `#[\SensitiveParameter]`, so stack traces do not show their values. This does not apply to exception messages.

## Flaws in single sign-on

Missing checks in OAuth 2.0, OpenID Connect or SAML lead to account takeover and privilege escalation.

```php
// Vulnerable: does not verify the state
$token = $provider->getAccessToken($_GET['code']);

// Vulnerable: does not verify the signature of the ID token
$claims = json_decode(base64_decode(explode('.', $idToken)[1]), true);

// Vulnerable: logs the user in by a matching email address alone
wp_set_auth_cookie(get_user_by('email', $claims['email'])->ID);

// Vulnerable: does not check where it redirects to
wp_redirect($_GET['redirect_to']);
```

OAuthSecurity and SamlSecurity verify the state, signatures, replays, redirect targets and more. These pages list the measures.

| Target | Measures | Linking to existing users |
|---|---|---|
| [OAuth / OpenID Connect](../components/security/oauth/README.md) | [Security measures](../components/security/oauth/reference.md#security-measures) | [By default, only if the email address verified by the IdP matches](../components/security/oauth/users.md#linking-to-existing-users) |
| [SAML](../components/security/saml/README.md) | [Security measures](../components/security/saml/reference.md#security-measures) | [Off by default](../components/security/saml/users.md#linking-to-existing-users) |

## Checklist

### Input

- [ ] User input is sanitized with Sanitizer
- [ ] SQL values are passed as arguments, and `$wpdb` gets no SQL with concatenated input either
- [ ] Table and column names are escaped with `quoteIdentifier()` or checked against a list
- [ ] `unserialize()` and `maybe_unserialize()` are not used on user input
- [ ] The type and size of uploaded files are checked on the server
- [ ] Paths of local files are checked to be inside the intended directory
- [ ] Requests to URLs given by users use `SafeHttpClient` or `safe()`

### Output

- [ ] Every value is escaped with the Escaper method for the place where it is output
- [ ] The tags allowed by `wp_kses_post()` fit the requirements
- [ ] Error messages contain no credentials, SQL or paths
- [ ] Logs are written with Logger instead of `error_log()` and contain no API keys, tokens or passwords
- [ ] Emails are sent with Mailer instead of `wp_mail()`

### Access control and CSRF

- [ ] Every REST API route has `#[Permission]` or `#[IsGranted]`
- [ ] Ajax handlers have the right `access` and `#[IsGranted]`
- [ ] Voters return `ACCESS_ABSTAIN` for attributes that they do not handle
- [ ] Everything that changes state verifies a nonce
- [ ] Ajax handlers have `checkReferer`
- [ ] Nonce action names are specific to the resource

### Single sign-on

- [ ] The endpoint URLs of the IdP are correct
- [ ] PKCE is on for OAuth (it is on by default)
- [ ] `default_role` of WordPress has minimal privileges if users are created automatically
- [ ] `ExistingUserLinking::Email` is used only if users cannot freely change their email address at the IdP
- [ ] `allowedHosts` contains only the hosts needed outside the network (sites in the network are allowed automatically)
- [ ] Redirect targets of your own are checked with `wp_validate_redirect()`

### Production environment

- [ ] `WP_DEBUG` is `false`
- [ ] Credentials are kept in environment variables or IAM roles, not in code
- [ ] HTTPS is enforced
