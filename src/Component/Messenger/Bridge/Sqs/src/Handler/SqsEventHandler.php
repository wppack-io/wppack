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

namespace WPPack\Component\Messenger\Bridge\Sqs\Handler;

use Psr\Log\LoggerInterface;
use WPPack\Component\Messenger\Exception\NoHandlerForMessageException;
use WPPack\Component\Messenger\Handler\HandlerLocatorInterface;
use WPPack\Component\Messenger\MessageBusInterface;
use WPPack\Component\Messenger\Serializer\SerializerInterface;
use WPPack\Component\Messenger\Stamp\MultisiteStamp;
use WPPack\Component\Messenger\Stamp\ReceivedStamp;
use WPPack\Component\Serializer\Encoder\JsonEncoder;

/**
 * WordPress is loaded as the site of the message, with the plugins and the
 * theme of that site. It can only be loaded once in a process: the batch size
 * of the trigger should be 1, and each invocation have a process of its own, as
 * it has with Bref unless BREF_LOOP_MAX is set.
 */
final class SqsEventHandler
{
    private static bool $booted = false;

    /**
     * @param HandlerLocatorInterface $handlerLocator only messages that it has a handler for are decoded
     */
    public function __construct(
        private readonly string $wordpressPath,
        private readonly MessageBusInterface $messageBus,
        private readonly SerializerInterface $serializer,
        private readonly HandlerLocatorInterface $handlerLocator,
        private readonly ?LoggerInterface $logger = null,
        private readonly JsonEncoder $jsonEncoder = new JsonEncoder(),
    ) {}

    /**
     * Lambda handler for SQS events.
     *
     * Returns partial batch failure response so only failed messages are retried.
     *
     * @param array{Records?: list<array{messageId: string, body: string}>} $event
     *
     * @return array{batchItemFailures: list<array{itemIdentifier: string}>}
     */
    public function __invoke(array $event): array
    {
        $this->bootstrap(self::siteOf($event['Records'][0]['body'] ?? ''));

        $failures = [];

        foreach ($event['Records'] ?? [] as $record) {
            $messageId = $record['messageId'];

            try {
                $this->processRecord($record);
            } catch (\Throwable $e) {
                $this->logger?->error('Failed to process SQS message {messageId}: {error}', [
                    'messageId' => $messageId,
                    'error' => $e->getMessage(),
                    'exception' => $e,
                ]);

                $failures[] = ['itemIdentifier' => $messageId];
            }
        }

        return ['batchItemFailures' => $failures];
    }

    /**
     * @param array{messageId: string, body: string} $record
     */
    private function processRecord(array $record): void
    {
        $site = self::siteOf($record['body']);
        if ($site !== null && is_multisite() && $site !== get_current_blog_id()) {
            // Its plugins are not loaded: tasks would be lost without an error
            throw new \RuntimeException(\sprintf(
                'The message is for site %d, but WordPress is loaded as site %d. Set the batch size of the trigger to 1.',
                $site,
                get_current_blog_id(),
            ));
        }

        $data = $this->jsonEncoder->decode($record['body'], 'json');
        // Before decoding, which makes an object of whatever class is named
        $class = $data['headers']['type'] ?? null;
        if (!\is_string($class) || !$this->handlerLocator->handles($class)) {
            throw new NoHandlerForMessageException(\sprintf('No handler for message "%s".', \is_string($class) ? $class : get_debug_type($class)));
        }

        $envelope = $this->serializer->decode($data);

        $this->messageBus->dispatch($envelope->getMessage(), [...$envelope->all(), new ReceivedStamp('sqs')]);

        $this->logger?->info('Successfully processed SQS message {messageId}', [
            'messageId' => $record['messageId'],
            'messageClass' => $envelope->getMessage()::class,
        ]);
    }

    /**
     * Read before WordPress is loaded, and with it the classes of its plugins.
     */
    private static function siteOf(string $body): ?int
    {
        $stamps = json_decode($body, true)['headers']['stamps'][MultisiteStamp::class] ?? null;

        return \is_array($stamps) ? (int) (end($stamps)['blogId'] ?? 0) ?: null : null;
    }

    /**
     * A network looks for its site by the address of the request, which there
     * is none of here. The filter is in place before WordPress loads.
     *
     * @param int|null $site null for the main site
     */
    private static function selectSite(?int $site): void
    {
        $GLOBALS['wp_filter']['pre_get_site_by_path'][10][] = [
            'accepted_args' => 0,
            'function' => static function () use ($site): \WP_Site|false {
                $found = get_site($site ?? (\defined('BLOG_ID_CURRENT_SITE') ? (int) \constant('BLOG_ID_CURRENT_SITE') : 1));
                if ($found === null) {
                    return false;
                }

                $_SERVER['HTTP_HOST'] = $_SERVER['SERVER_NAME'] = $found->domain;
                $_SERVER['REQUEST_URI'] = $found->path;

                return $found;
            },
        ];
    }

    private function bootstrap(?int $site): void
    {
        if (self::$booted) {
            return;
        }

        $wpLoadPath = rtrim($this->wordpressPath, '/') . '/wp-load.php';

        if (!file_exists($wpLoadPath)) {
            throw new \RuntimeException(sprintf(
                'WordPress bootstrap file not found at "%s".',
                $wpLoadPath,
            ));
        }

        if (!\defined('WPINC')) {
            // Some plugins only add their background tasks then
            \defined('DOING_CRON') || \define('DOING_CRON', true);
            self::selectSite($site);
        }

        require_once $wpLoadPath;

        self::$booted = true;
    }
}
