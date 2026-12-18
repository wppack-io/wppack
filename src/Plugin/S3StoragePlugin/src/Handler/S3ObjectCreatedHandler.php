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

        // With the malware scan on, only promotion registers direct uploads
        // (RegisterAttachmentController, MalwareScanResultHandler). A staged
        // upload is not scanned yet when this event arrives, and the copy
        // that promotion makes into the uploads path is registered by the
        // promotion itself, with the uploader as author.
        if ($this->guard !== null && $this->guard->isEnabled()) {
            $this->logger?->debug('Not registering "{key}" on ObjectCreated: the malware scan registers it once it is clean.', [
                'key' => $message->key,
            ]);

            return;
        }

        $this->registrar->register($message->key);
    }
}
