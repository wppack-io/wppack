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

namespace WPPack\Plugin\S3StoragePlugin\Message;

use Psr\Log\LoggerInterface;

final readonly class S3EventNormalizer
{
    public function __construct(
        private ?LoggerInterface $logger = null,
    ) {}

    public const GUARDDUTY_SCAN_RESULT = 'GuardDuty Malware Protection Object Scan Result';

    /**
     * Parse an S3 Event Notification, or a GuardDuty Malware Protection scan
     * result event from EventBridge, into message objects.
     *
     * @param array<string, mixed> $event
     * @return list<S3ObjectCreatedMessage|S3ObjectRemovedMessage|MalwareScanResultMessage>
     */
    public function normalize(array $event): array
    {
        if (($event['source'] ?? null) === 'aws.guardduty') {
            return $this->normalizeScanResult($event);
        }

        /** @var list<array<string, mixed>> $records */
        $records = $event['Records'] ?? [];

        $messages = [];

        foreach ($records as $record) {
            /** @var array<string, mixed> $s3Data */
            $s3Data = $record['s3'] ?? [];

            /** @var array<string, mixed> $bucketData */
            $bucketData = $s3Data['bucket'] ?? [];

            /** @var array<string, mixed> $objectData */
            $objectData = $s3Data['object'] ?? [];

            $bucket = (string) ($bucketData['name'] ?? '');
            $key = urldecode((string) ($objectData['key'] ?? ''));

            if ($bucket === '' || $key === '') {
                $this->logger?->debug('Skipping S3 event record with empty bucket or key.', [
                    'eventName' => (string) ($record['eventName'] ?? ''),
                ]);

                continue;
            }

            if ($this->isObjectCreatedEvent($record)) {
                $messages[] = new S3ObjectCreatedMessage(
                    bucket: $bucket,
                    key: $key,
                    size: (int) ($objectData['size'] ?? 0),
                    eTag: (string) ($objectData['eTag'] ?? ''),
                );
            } elseif ($this->isObjectRemovedEvent($record)) {
                $messages[] = new S3ObjectRemovedMessage(
                    bucket: $bucket,
                    key: $key,
                );
            }
        }

        return $messages;
    }

    /**
     * @param array<string, mixed> $event
     * @return list<MalwareScanResultMessage>
     */
    private function normalizeScanResult(array $event): array
    {
        $detail = \is_array($event['detail'] ?? null) ? $event['detail'] : [];
        $object = \is_array($detail['s3ObjectDetails'] ?? null) ? $detail['s3ObjectDetails'] : [];
        $result = \is_array($detail['scanResultDetails'] ?? null) ? $detail['scanResultDetails'] : [];

        $bucket = \is_string($object['bucketName'] ?? null) ? $object['bucketName'] : '';
        $key = \is_string($object['objectKey'] ?? null) ? $object['objectKey'] : '';
        $status = \is_string($result['scanResultStatus'] ?? null) ? $result['scanResultStatus'] : '';

        if (($event['detail-type'] ?? null) !== self::GUARDDUTY_SCAN_RESULT || $bucket === '' || $key === '') {
            $this->logger?->debug('Skipping GuardDuty event that is not an S3 object scan result.', [
                'detailType' => \is_string($event['detail-type'] ?? null) ? $event['detail-type'] : '',
            ]);

            return [];
        }

        return [new MalwareScanResultMessage(bucket: $bucket, key: $key, scanResultStatus: $status)];
    }

    /**
     * @param array<string, mixed> $record
     */
    private function isObjectCreatedEvent(array $record): bool
    {
        return str_starts_with($this->eventName($record), 'ObjectCreated:');
    }

    /**
     * @param array<string, mixed> $record
     */
    private function isObjectRemovedEvent(array $record): bool
    {
        return str_starts_with($this->eventName($record), 'ObjectRemoved:');
    }

    /**
     * The bucket's notification settings name an event "s3:ObjectCreated:Put",
     * the records S3 sends "ObjectCreated:Put".
     *
     * @param array<string, mixed> $record
     */
    private function eventName(array $record): string
    {
        $eventName = (string) ($record['eventName'] ?? '');

        return str_starts_with($eventName, 's3:') ? substr($eventName, 3) : $eventName;
    }
}
