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

namespace WPPack\Plugin\EventBridgeSchedulerPlugin\Lambda;

use Composer\InstalledVersions;
use WPPack\Component\Env\Env;
use WPPack\Component\Messenger\Bridge\Sqs\Handler\SqsEventHandler;
use WPPack\Component\Messenger\Serializer\JsonSerializer;
use WPPack\Plugin\EventBridgeSchedulerPlugin\Configuration\Installation;
use WPPack\Plugin\EventBridgeSchedulerPlugin\SchedulerFactory;

/**
 * What bin/consumer gives to Lambda.
 */
final class Consumer
{
    public static function create(): SqsEventHandler
    {
        Installation::consume();
        $messageBus = new KernelMessageBus();

        return new SqsEventHandler(
            wordpressPath: self::wordpressPath(),
            messageBus: $messageBus,
            serializer: new JsonSerializer(),
            handlerLocator: $messageBus,
            logger: SchedulerFactory::createLogger(),
        );
    }

    /**
     * Where wp-load.php is: WORDPRESS_PATH, or else where Composer has
     * installed WordPress.
     */
    private static function wordpressPath(): string
    {
        $path = Env::string('WORDPRESS_PATH');
        if ($path !== null) {
            return $path;
        }

        foreach (InstalledVersions::getInstalledPackagesByType('wordpress-core') as $package) {
            $path = InstalledVersions::getInstallPath($package);
            if ($path !== null && is_file($path . '/wp-load.php')) {
                return $path;
            }
        }

        throw new \RuntimeException('WordPress is not installed with Composer. Set the environment variable WORDPRESS_PATH to the directory of wp-load.php.');
    }
}
