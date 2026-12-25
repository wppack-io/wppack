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
 * Plugin Name: WPPack EventBridge Scheduler
 * Description: Runs the events of WP-Cron and Action Scheduler with Amazon EventBridge Scheduler and AWS Lambda.
 * Version: 1.0.0
 * Requires PHP: 8.2
 * Requires at least: 7.2
 * Author: WPPack
 * License: MIT
 */

use WPPack\Component\Kernel\Kernel;
use WPPack\Plugin\EventBridgeSchedulerPlugin\EventBridgeSchedulerPlugin;

if (!defined('ABSPATH')) {
    exit;
}

if (file_exists(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
} elseif (file_exists(__DIR__ . '/../../vendor/autoload.php')) {
    require_once __DIR__ . '/../../vendor/autoload.php';
}

(static function (): void {
    $plugin = new EventBridgeSchedulerPlugin(__FILE__);
    // Not in boot(), at init: other plugins schedule their events before that
    $plugin->intercept();
    Kernel::registerPlugin($plugin);
})();
