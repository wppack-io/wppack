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

namespace WPPack\Plugin\S3StoragePlugin\Subscriber;

use WPPack\Component\Asset\AssetManager;
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\Nonce\NonceManager;
use WPPack\Component\Rest\RestUrlGenerator;
use WPPack\Plugin\S3StoragePlugin\PreSignedUrl\UploadPolicy;

final readonly class AdminAssetSubscriber
{
    public function __construct(
        private string $pluginUrl,
        private UploadPolicy $policy,
        private AssetManager $asset,
        private NonceManager $nonce,
        private RestUrlGenerator $restUrl,
    ) {}

    /**
     * Keeps media frame uploads on wp.Uploader, where the direct upload
     * takes them over.
     *
     * Since WordPress 7.2, media-frame-upload.js routes the uploads of the
     * Media Library grid and the media modal through the client-side
     * pipeline (REST /wp/v2/media, /sideload, /finalize) in isolated
     * Chromium browsers. That pipeline sends the file through PHP, bypassing
     * the direct upload and its policy. wp_enqueue_media() enqueues the
     * script just before this action fires. The block editor's own
     * client-side processing is left alone.
     */
    #[AsEventListener(event: 'wp_enqueue_media')]
    public function keepMediaFramesOnDirectUpload(): void
    {
        $this->asset->dequeueScript('media-frame-upload');
    }

    #[AsEventListener(event: 'admin_enqueue_scripts')]
    public function enqueueScripts(): void
    {
        if (!$this->asset->scriptIs('media-upload', 'enqueued') && !$this->asset->scriptIs('media-views', 'enqueued')) {
            return;
        }

        $this->asset->enqueueScript(
            'wppack-s3-upload',
            $this->pluginUrl . 'assets/js/s3-upload.js',
            ['jquery', 'media-views'],
            '1.0.0',
            true,
        );

        try {
            $config = json_encode([
                'presignedUrl' => $this->restUrl->url('wppack/v1/s3/presigned-url'),
                'registerUrl' => $this->restUrl->url('wppack/v1/s3/register-attachment'),
                'nonce' => $this->nonce->create('wp_rest'),
                'maxFileSize' => $this->policy->getMaxFileSize(),
                'allowedTypes' => $this->policy->getAllowedMimeTypes(),
            ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
        } catch (\JsonException) {
            return;
        }

        $this->asset->addInlineScript('wppack-s3-upload', sprintf(
            'var wppS3Upload = %s;',
            $config,
        ), 'before');
    }
}
