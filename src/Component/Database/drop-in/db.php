<?php

/*
 * This file is part of the WPPack package.
 *
 * (c) Tsuyoshi Tsurushima
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

// Each setting is a constant or an environment variable of the same name
$wppackSetting = static fn(string $name): string => (string) (\defined($name) && !\in_array(\constant($name), ['', false, null], true) ? \constant($name) : ($_ENV[$name] ?? getenv($name)));

// Build DSN: explicit DATABASE_DSN or auto-build from WordPress DB_* constants
$wppackDatabaseDsn = $wppackSetting('DATABASE_DSN');

if ($wppackDatabaseDsn === '' && defined('DB_HOST') && defined('DB_NAME')) {
    // Auto-build MySQL DSN from standard WordPress constants
    $wppackDbUser = defined('DB_USER') ? DB_USER : 'root';
    $wppackDbPass = defined('DB_PASSWORD') ? DB_PASSWORD : '';
    $wppackDbHost = DB_HOST;
    $wppackDbPort = '3306';
    $wppackDbSocket = '';

    // "host:3307", "host:/path/to.sock", "::1" and "[::1]:3307", as
    // wpdb::parse_db_host() reads them
    if (($wppackPos = strpos($wppackDbHost, ':/')) !== false) {
        $wppackDbSocket = substr($wppackDbHost, $wppackPos + 1);
        $wppackDbHost = substr($wppackDbHost, 0, $wppackPos) ?: 'localhost';
    }

    if (preg_match('/^\[?([0-9a-f]*:[0-9a-f:]*:[0-9a-f.]*)\]?(?::(\d+))?$/i', $wppackDbHost, $wppackMatch)) {
        // mysqlnd takes an IPv6 address in brackets, as wpdb gives it
        [$wppackDbHost, $wppackDbPort] = ['[' . $wppackMatch[1] . ']', $wppackMatch[2] ?? '3306'];
    } elseif (str_contains($wppackDbHost, ':')) {
        [$wppackDbHost, $wppackDbPort] = explode(':', $wppackDbHost, 2);
    }

    /** @var string $wppackDbCharset */
    $wppackDbCharset = \defined('DB_CHARSET') ? DB_CHARSET : 'utf8mb4';
    $wppackDbCharset = $wppackDbCharset !== '' ? $wppackDbCharset : 'utf8mb4';

    $wppackDatabaseDsn = \sprintf(
        'mysql://%s:%s@%s:%s/%s?charset=%s%s',
        rawurlencode($wppackDbUser),
        rawurlencode($wppackDbPass),
        $wppackDbHost,
        $wppackDbPort,
        rawurlencode(DB_NAME),
        rawurlencode($wppackDbCharset),
        $wppackDbSocket !== '' ? '&socket=' . rawurlencode($wppackDbSocket) : '',
    );

    unset($wppackDbUser, $wppackDbPass, $wppackDbHost, $wppackDbPort, $wppackDbSocket, $wppackPos, $wppackMatch, $wppackDbCharset);
}

if ($wppackDatabaseDsn === '') {
    return;
}

// wpdb:// scheme — let WordPress create $wpdb normally
if (str_starts_with($wppackDatabaseDsn, 'wpdb://')) {
    return;
}

// Load Composer autoloader (unless the host app already loaded it)
if (!class_exists(\WPPack\Component\Database\Driver\Driver::class)) {
    $wppackAutoload = null;

    foreach ([
        ABSPATH . 'vendor/autoload.php',
        \dirname(ABSPATH) . '/vendor/autoload.php',
        \dirname(ABSPATH, 2) . '/vendor/autoload.php',
    ] as $candidate) {
        if (file_exists($candidate)) {
            $wppackAutoload = $candidate;

            break;
        }
    }

    if ($wppackAutoload === null) {
        trigger_error(
            'WPPack Database: Composer autoloader not found. Falling back to default wpdb.',
            \E_USER_WARNING,
        );

        return;
    }

    require_once $wppackAutoload;
    unset($wppackAutoload);
}

// Create writer driver
try {
    $wppackWriter = \WPPack\Component\Database\Driver\Driver::fromDsn($wppackDatabaseDsn);
} catch (\Throwable $e) {
    trigger_error(
        'WPPack Database: Failed to create driver from DSN: ' . $e->getMessage(),
        \E_USER_WARNING,
    );

    return;
}

// Create optional reader driver
$wppackReader = null;

$wppackReaderDsn = $wppackSetting('DATABASE_READER_DSN');

if ($wppackReaderDsn !== '') {
    try {
        $wppackReader = \WPPack\Component\Database\Driver\Driver::fromDsn($wppackReaderDsn);
    } catch (\Throwable $e) {
        trigger_error(
            'WPPack Database: Failed to create reader driver: ' . $e->getMessage(),
            \E_USER_WARNING,
        );
    }
}

// Extract database name, charset, and collate from DSN
$wppackDsnParsed = \WPPack\Component\Dsn\Dsn::fromString($wppackDatabaseDsn);
$wppackDbName = ltrim($wppackDsnParsed->getPath() ?? '', '/');

if ($wppackWriter->getName() === 'sqlite') {
    // The name that information_schema and DATABASE() give it
    $wppackDbName = 'main';
} elseif ($wppackDbName === '') {
    $wppackDbName = 'wordpress';
}

// WordPress core reads DB_NAME, to look for tables in information_schema, and
// plugins read the others.
$wppackConnection = [
    'DB_NAME' => $wppackDbName,
    'DB_HOST' => ($wppackDsnParsed->getHost() ?? '') . ($wppackDsnParsed->getPort() !== null ? ':' . $wppackDsnParsed->getPort() : ''),
    'DB_USER' => $wppackDsnParsed->getUser() ?? '',
    'DB_PASSWORD' => $wppackDsnParsed->getPassword() ?? '',
];
foreach ($wppackConnection as $wppackConstant => $wppackValue) {
    \defined($wppackConstant) || \define($wppackConstant, $wppackValue);
}

// charset: DSN → DB_CHARSET → 'utf8mb4'
$wppackCharset = $wppackDsnParsed->getOption('charset')
    ?? (\defined('DB_CHARSET') && DB_CHARSET !== '' ? DB_CHARSET : null)
    ?? 'utf8mb4';

// collate: DSN → DB_COLLATE → ''
$wppackCollate = $wppackDsnParsed->getOption('collate')
    ?? (\defined('DB_COLLATE') && DB_COLLATE !== '' ? DB_COLLATE : null)
    ?? '';

// Create WPPack wpdb replacement
$wpdb = new \WPPack\Component\Database\WPPackWpdb(
    writer: $wppackWriter,
    translator: $wppackWriter->getQueryTranslator(),
    dbname: $wppackDbName,
    reader: $wppackReader,
    charset: $wppackCharset,
    collate: $wppackCollate,
    dbhost: $wppackConnection['DB_HOST'],
    dbuser: $wppackConnection['DB_USER'],
    dbpassword: $wppackConnection['DB_PASSWORD'],
);

if (!$wpdb->getTranslator() instanceof \WPPack\Component\Database\Translator\NullQueryTranslator) {
    \WPPack\Component\Database\Compatibility\PluginCompatibility::register();
}

unset($wppackConnection, $wppackSetting, $wppackDatabaseDsn, $wppackReaderDsn, $wppackWriter, $wppackReader, $wppackDsnParsed, $wppackDbName, $wppackCharset, $wppackCollate, $wppackConstant, $wppackValue);
