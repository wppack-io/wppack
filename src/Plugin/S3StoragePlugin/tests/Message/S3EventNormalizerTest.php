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

namespace WPPack\Plugin\S3StoragePlugin\Tests\Message;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Plugin\S3StoragePlugin\Message\MalwareScanResultMessage;
use WPPack\Plugin\S3StoragePlugin\Message\S3EventNormalizer;
use WPPack\Plugin\S3StoragePlugin\Message\S3ObjectCreatedMessage;
use WPPack\Plugin\S3StoragePlugin\Message\S3ObjectRemovedMessage;

final class S3EventNormalizerTest extends TestCase
{
    private S3EventNormalizer $normalizer;

    protected function setUp(): void
    {
        $this->normalizer = new S3EventNormalizer();
    }

    #[Test]
    public function normalizeValidS3Event(): void
    {
        $event = [
            'Records' => [
                [
                    'eventName' => 's3:ObjectCreated:Put',
                    's3' => [
                        'bucket' => ['name' => 'my-bucket'],
                        'object' => [
                            'key' => 'uploads/2024/01/photo.jpg',
                            'size' => 12345,
                            'eTag' => 'abc123',
                        ],
                    ],
                ],
            ],
        ];

        $messages = $this->normalizer->normalize($event);

        self::assertCount(1, $messages);
        self::assertInstanceOf(S3ObjectCreatedMessage::class, $messages[0]);
        self::assertSame('my-bucket', $messages[0]->bucket);
        self::assertSame('uploads/2024/01/photo.jpg', $messages[0]->key);
        self::assertSame(12345, $messages[0]->size);
        self::assertSame('abc123', $messages[0]->eTag);
    }

    #[Test]
    public function normalizeReadsEventNamesAsS3SendsThem(): void
    {
        $s3 = ['bucket' => ['name' => 'my-bucket'], 'object' => ['key' => 'uploads/photo.jpg', 'size' => 1, 'eTag' => 'e']];

        $messages = $this->normalizer->normalize(['Records' => [
            ['eventName' => 'ObjectCreated:Put', 's3' => $s3],
            ['eventName' => 'ObjectRemoved:Delete', 's3' => $s3],
        ]]);

        self::assertCount(2, $messages);
        self::assertInstanceOf(S3ObjectCreatedMessage::class, $messages[0]);
        self::assertInstanceOf(S3ObjectRemovedMessage::class, $messages[1]);
    }

    #[Test]
    public function normalizeMultipleRecords(): void
    {
        $event = [
            'Records' => [
                [
                    'eventName' => 's3:ObjectCreated:Put',
                    's3' => [
                        'bucket' => ['name' => 'my-bucket'],
                        'object' => [
                            'key' => 'uploads/file1.jpg',
                            'size' => 100,
                            'eTag' => 'etag1',
                        ],
                    ],
                ],
                [
                    'eventName' => 's3:ObjectCreated:CompleteMultipartUpload',
                    's3' => [
                        'bucket' => ['name' => 'my-bucket'],
                        'object' => [
                            'key' => 'uploads/file2.pdf',
                            'size' => 200,
                            'eTag' => 'etag2',
                        ],
                    ],
                ],
            ],
        ];

        $messages = $this->normalizer->normalize($event);

        self::assertCount(2, $messages);
        self::assertSame('uploads/file1.jpg', $messages[0]->key);
        self::assertSame('uploads/file2.pdf', $messages[1]->key);
    }

    #[Test]
    public function normalizeUrlDecodesKeys(): void
    {
        $event = [
            'Records' => [
                [
                    'eventName' => 's3:ObjectCreated:Put',
                    's3' => [
                        'bucket' => ['name' => 'my-bucket'],
                        'object' => [
                            'key' => 'uploads/2024/01/my+photo+%28copy%29.jpg',
                            'size' => 500,
                            'eTag' => 'etag1',
                        ],
                    ],
                ],
            ],
        ];

        $messages = $this->normalizer->normalize($event);

        self::assertCount(1, $messages);
        self::assertSame('uploads/2024/01/my photo (copy).jpg', $messages[0]->key);
    }

    #[Test]
    public function normalizeEmptyRecords(): void
    {
        $event = ['Records' => []];

        $messages = $this->normalizer->normalize($event);

        self::assertSame([], $messages);
    }

    #[Test]
    public function normalizeMissingRecordsKey(): void
    {
        $event = [];

        $messages = $this->normalizer->normalize($event);

        self::assertSame([], $messages);
    }

    #[Test]
    public function normalizeFiltersUnrecognizedEvents(): void
    {
        $event = [
            'Records' => [
                [
                    'eventName' => 's3:Replication:OperationCompletedReplication',
                    's3' => [
                        'bucket' => ['name' => 'my-bucket'],
                        'object' => [
                            'key' => 'uploads/replicated.jpg',
                            'size' => 300,
                            'eTag' => 'etag3',
                        ],
                    ],
                ],
                [
                    'eventName' => 's3:ObjectRestore:Completed',
                    's3' => [
                        'bucket' => ['name' => 'my-bucket'],
                        'object' => [
                            'key' => 'uploads/restored.jpg',
                            'size' => 400,
                            'eTag' => 'etag4',
                        ],
                    ],
                ],
            ],
        ];

        $messages = $this->normalizer->normalize($event);

        self::assertSame([], $messages);
    }

    #[Test]
    public function normalizeSkipsRecordsWithEmptyBucketOrKey(): void
    {
        $event = [
            'Records' => [
                [
                    'eventName' => 's3:ObjectCreated:Put',
                    's3' => [
                        'bucket' => ['name' => ''],
                        'object' => [
                            'key' => 'uploads/file.jpg',
                            'size' => 100,
                            'eTag' => 'etag1',
                        ],
                    ],
                ],
                [
                    'eventName' => 's3:ObjectCreated:Put',
                    's3' => [
                        'bucket' => ['name' => 'my-bucket'],
                        'object' => [
                            'key' => '',
                            'size' => 200,
                            'eTag' => 'etag2',
                        ],
                    ],
                ],
            ],
        ];

        $messages = $this->normalizer->normalize($event);

        self::assertSame([], $messages);
    }

    #[Test]
    public function normalizeHandlesAllObjectCreatedSubtypes(): void
    {
        $event = [
            'Records' => [
                [
                    'eventName' => 's3:ObjectCreated:Put',
                    's3' => [
                        'bucket' => ['name' => 'b'],
                        'object' => ['key' => 'a.jpg', 'size' => 1, 'eTag' => 'e'],
                    ],
                ],
                [
                    'eventName' => 's3:ObjectCreated:Post',
                    's3' => [
                        'bucket' => ['name' => 'b'],
                        'object' => ['key' => 'b.jpg', 'size' => 1, 'eTag' => 'e'],
                    ],
                ],
                [
                    'eventName' => 's3:ObjectCreated:Copy',
                    's3' => [
                        'bucket' => ['name' => 'b'],
                        'object' => ['key' => 'c.jpg', 'size' => 1, 'eTag' => 'e'],
                    ],
                ],
                [
                    'eventName' => 's3:ObjectCreated:CompleteMultipartUpload',
                    's3' => [
                        'bucket' => ['name' => 'b'],
                        'object' => ['key' => 'd.jpg', 'size' => 1, 'eTag' => 'e'],
                    ],
                ],
            ],
        ];

        $messages = $this->normalizer->normalize($event);

        self::assertCount(4, $messages);
    }

    #[Test]
    public function normalizeObjectRemovedDeleteEvent(): void
    {
        $event = [
            'Records' => [
                [
                    'eventName' => 's3:ObjectRemoved:Delete',
                    's3' => [
                        'bucket' => ['name' => 'my-bucket'],
                        'object' => [
                            'key' => 'uploads/2024/01/deleted.jpg',
                        ],
                    ],
                ],
            ],
        ];

        $messages = $this->normalizer->normalize($event);

        self::assertCount(1, $messages);
        self::assertInstanceOf(S3ObjectRemovedMessage::class, $messages[0]);
        self::assertSame('my-bucket', $messages[0]->bucket);
        self::assertSame('uploads/2024/01/deleted.jpg', $messages[0]->key);
    }

    #[Test]
    public function normalizeObjectRemovedDeleteMarkerCreatedEvent(): void
    {
        $event = [
            'Records' => [
                [
                    'eventName' => 's3:ObjectRemoved:DeleteMarkerCreated',
                    's3' => [
                        'bucket' => ['name' => 'my-bucket'],
                        'object' => [
                            'key' => 'uploads/2024/01/versioned.jpg',
                        ],
                    ],
                ],
            ],
        ];

        $messages = $this->normalizer->normalize($event);

        self::assertCount(1, $messages);
        self::assertInstanceOf(S3ObjectRemovedMessage::class, $messages[0]);
        self::assertSame('uploads/2024/01/versioned.jpg', $messages[0]->key);
    }

    #[Test]
    public function normalizeMixedCreatedAndRemovedEvents(): void
    {
        $event = [
            'Records' => [
                [
                    'eventName' => 's3:ObjectCreated:Put',
                    's3' => [
                        'bucket' => ['name' => 'my-bucket'],
                        'object' => [
                            'key' => 'uploads/created.jpg',
                            'size' => 200,
                            'eTag' => 'etag1',
                        ],
                    ],
                ],
                [
                    'eventName' => 's3:ObjectRemoved:Delete',
                    's3' => [
                        'bucket' => ['name' => 'my-bucket'],
                        'object' => [
                            'key' => 'uploads/deleted.jpg',
                        ],
                    ],
                ],
                [
                    'eventName' => 's3:Replication:OperationCompletedReplication',
                    's3' => [
                        'bucket' => ['name' => 'my-bucket'],
                        'object' => [
                            'key' => 'uploads/replicated.jpg',
                            'size' => 300,
                            'eTag' => 'etag3',
                        ],
                    ],
                ],
            ],
        ];

        $messages = $this->normalizer->normalize($event);

        self::assertCount(2, $messages);
        self::assertInstanceOf(S3ObjectCreatedMessage::class, $messages[0]);
        self::assertSame('uploads/created.jpg', $messages[0]->key);
        self::assertInstanceOf(S3ObjectRemovedMessage::class, $messages[1]);
        self::assertSame('uploads/deleted.jpg', $messages[1]->key);
    }

    #[Test]
    public function normalizeObjectRemovedUrlDecodesKeys(): void
    {
        $event = [
            'Records' => [
                [
                    'eventName' => 's3:ObjectRemoved:Delete',
                    's3' => [
                        'bucket' => ['name' => 'my-bucket'],
                        'object' => [
                            'key' => 'uploads/2024/01/my+photo+%28copy%29.jpg',
                        ],
                    ],
                ],
            ],
        ];

        $messages = $this->normalizer->normalize($event);

        self::assertCount(1, $messages);
        self::assertSame('uploads/2024/01/my photo (copy).jpg', $messages[0]->key);
    }

    #[Test]
    public function normalizeObjectRemovedSkipsEmptyBucketOrKey(): void
    {
        $event = [
            'Records' => [
                [
                    'eventName' => 's3:ObjectRemoved:Delete',
                    's3' => [
                        'bucket' => ['name' => ''],
                        'object' => ['key' => 'uploads/file.jpg'],
                    ],
                ],
                [
                    'eventName' => 's3:ObjectRemoved:Delete',
                    's3' => [
                        'bucket' => ['name' => 'my-bucket'],
                        'object' => ['key' => ''],
                    ],
                ],
            ],
        ];

        $messages = $this->normalizer->normalize($event);

        self::assertSame([], $messages);
    }

    #[Test]
    public function normalizeGuardDutyScanResultEvent(): void
    {
        // Shape of the EventBridge event GuardDuty Malware Protection for S3 sends.
        $event = [
            'version' => '0',
            'id' => '72c7d362-737a-6dce-fc78-9e27a0171419',
            'detail-type' => 'GuardDuty Malware Protection Object Scan Result',
            'source' => 'aws.guardduty',
            'account' => '111122223333',
            'region' => 'us-east-1',
            'resources' => ['arn:aws:guardduty:us-east-1:111122223333:malware-protection-plan/b4c7f464ab3a4EXAMPLE'],
            'detail' => [
                'schemaVersion' => '1.0',
                'scanStatus' => 'COMPLETED',
                'resourceType' => 'S3_OBJECT',
                's3ObjectDetails' => [
                    'bucketName' => 'my-bucket',
                    'objectKey' => 'wp-content/uploads/2026/12/abc-my photo.jpg',
                    'eTag' => 'ASIAI44QH8DHBEXAMPLE',
                    'versionId' => 'd41d8cd98f00b204e9800998eEXAMPLE',
                    's3Throttled' => false,
                ],
                'scanResultDetails' => [
                    'scanResultStatus' => 'THREATS_FOUND',
                    'threats' => [['name' => 'EICAR-Test-File (not a virus)']],
                ],
            ],
        ];

        $messages = $this->normalizer->normalize($event);

        self::assertEquals([
            new MalwareScanResultMessage(
                bucket: 'my-bucket',
                key: 'wp-content/uploads/2026/12/abc-my photo.jpg',
                scanResultStatus: 'THREATS_FOUND',
            ),
        ], $messages);
    }

    #[Test]
    public function skipsOtherGuardDutyEvents(): void
    {
        self::assertSame([], $this->normalizer->normalize([
            'source' => 'aws.guardduty',
            'detail-type' => 'GuardDuty Finding',
            'detail' => ['type' => 'Recon:EC2/PortProbeUnprotectedPort'],
        ]));

        self::assertSame([], $this->normalizer->normalize([
            'source' => 'aws.guardduty',
            'detail-type' => 'GuardDuty Malware Protection Object Scan Result',
            'detail' => ['s3ObjectDetails' => ['bucketName' => 'my-bucket']],
        ]));
    }
}
