<?php

declare(strict_types=1);

/**
 * Front controller for PHP built-in server.
 *
 * Usage: php -S localhost:8080 -t web web/handler.php
 */

use WPPack\Component\Handler\Configuration;
use WPPack\Component\Handler\Handler;

require dirname(__DIR__) . '/vendor/autoload.php';

$config = new Configuration([
    'web_root' => __DIR__,
    'wordpress_index' => '/wp/index.php',
    'multisite' => true,
]);

$result = (new Handler($config))->run();
if ($result !== null) {
    require $result;

    return true;
}

// The server is to send the file itself, unless Handler has sent a response
return http_response_code() !== 200;
