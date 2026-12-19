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

namespace WPPack\Plugin\S3StoragePlugin\Handler;

use Psr\Log\LoggerInterface;
use WPPack\Component\Messenger\Attribute\AsMessageHandler;
use WPPack\Plugin\S3StoragePlugin\Attachment\AttachmentRegistrar;
use WPPack\Plugin\S3StoragePlugin\Configuration\S3StorageConfiguration;
use WPPack\Plugin\S3StoragePlugin\MalwareScan\MalwareScanGuard;
use WPPack\Plugin\S3StoragePlugin\MalwareScan\MalwareScanVerdict;
use WPPack\Plugin\S3StoragePlugin\Message\S3ObjectCreatedMessage;

#[AsMessageHandler]
final readonly class S3ObjectCreatedHandler
{
    public function __construct(
        private AttachmentRegistrar $registrar,
        private S3StorageConfiguration $config,
        private ?MalwareScanGuard $guard = null,
        private ?LoggerInterface $logger = null,
    ) {}

    public function __invoke(S3ObjectCreatedMessage $message): void
    {
        if ($message->bucket !== $this->config->bucket) {
            $this->logger?->debug('Ignoring ObjectCreated event from bucket "{bucket}", expected "{expected}".', [
                'bucket' => $message->bucket,
                'expected' => $this->config->bucket,
            ]);

            return;
        }

        // With the malware scan on, the object is usually not scanned yet: the
        // scan result event registers it (MalwareScanResultHandler).
        if ($this->guard !== null && $this->guard->isEnabled()) {
            $verdict = $this->guard->inspect($message->key);

            if ($verdict !== MalwareScanVerdict::Clean) {
                $this->logger?->debug('Not registering "{key}" yet: malware scan verdict is {verdict}.', [
                    'key' => $message->key,
                    'verdict' => $verdict->value,
                ]);

                return;
            }
        }

        $this->registrar->register($message->key);
    }
}
