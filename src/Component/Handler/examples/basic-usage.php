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

/**
 * Basic usage — minimal front controller.
 *
 * Place this file as web/index.php and point your web server here.
 */

use WPPack\Component\Handler\Configuration;
use WPPack\Component\Handler\Handler;

require dirname(__DIR__, 4) . '/vendor/autoload.php';

// The front controller itself is /index.php: name the one of WordPress
$config = new Configuration([
    'web_root' => __DIR__,
    'wordpress_index' => '/wp/index.php',
]);

$result = (new Handler($config))->run();
if ($result !== null) {
    require $result;
}
