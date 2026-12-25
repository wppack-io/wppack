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

namespace WPPack\Component\Monitoring\Bridge\CloudWatch\Discovery;

use WPPack\Component\Dsn\Dsn;
use WPPack\Component\Dsn\Exception\InvalidDsnException;
use WPPack\Component\Monitoring\Bridge\CloudWatch\AwsProviderSettings;
use WPPack\Component\Monitoring\Bridge\CloudWatch\ServiceSetting;
use WPPack\Component\Monitoring\MetricDefinition;
use WPPack\Component\Monitoring\MonitoringProvider;
use WPPack\Component\Monitoring\MonitoringProviderInterface;

final class DynamoDbDiscovery implements MonitoringProviderInterface
{
    public function getProviders(): array
    {
        $dsnString = ServiceSetting::get('CACHE_DSN');

        if ($dsnString === '') {
            return [];
        }

        try {
            $dsn = Dsn::fromString($dsnString);
        } catch (InvalidDsnException) {
            return [];
        }

        if ($dsn->getScheme() !== 'dynamodb') {
            return [];
        }

        $host = $dsn->getHost();

        if ($host === null) {
            return [];
        }

        // Extract region from host (e.g., "us-east-1")
        $region = $host;

        if (!preg_match('/^[a-z]{2,4}-[a-z]+-\d+$/', $region)) {
            return [];
        }

        $path = $dsn->getPath();
        $tableName = $path !== null ? ltrim($path, '/') : 'cache';

        if ($tableName === '') {
            $tableName = 'cache';
        }

        $dimensions = ['TableName' => $tableName];

        return [
            new MonitoringProvider(
                id: 'dynamodb',
                label: \sprintf('DynamoDB (%s)', $tableName),
                bridge: 'cloudwatch',
                settings: new AwsProviderSettings(region: $region),
                metrics: [
                    new MetricDefinition(
                        id: 'dynamodb.consumed_read_capacity_units',
                        label: 'Read Capacity',
                        namespace: 'AWS/DynamoDB',
                        metricName: 'ConsumedReadCapacityUnits',
                        unit: 'Count',
                        stat: 'Sum',
                        dimensions: $dimensions,
                        locked: true,
                    ),
                    new MetricDefinition(
                        id: 'dynamodb.consumed_write_capacity_units',
                        label: 'Write Capacity',
                        namespace: 'AWS/DynamoDB',
                        metricName: 'ConsumedWriteCapacityUnits',
                        unit: 'Count',
                        stat: 'Sum',
                        dimensions: $dimensions,
                        locked: true,
                    ),
                    new MetricDefinition(
                        id: 'dynamodb.read_throttle_events',
                        label: 'Read Throttles',
                        namespace: 'AWS/DynamoDB',
                        metricName: 'ReadThrottleEvents',
                        unit: 'Count',
                        stat: 'Sum',
                        dimensions: $dimensions,
                        locked: true,
                    ),
                    new MetricDefinition(
                        id: 'dynamodb.write_throttle_events',
                        label: 'Write Throttles',
                        namespace: 'AWS/DynamoDB',
                        metricName: 'WriteThrottleEvents',
                        unit: 'Count',
                        stat: 'Sum',
                        dimensions: $dimensions,
                        locked: true,
                    ),
                    new MetricDefinition(
                        id: 'dynamodb.successful_request_latency',
                        label: 'Request Latency',
                        namespace: 'AWS/DynamoDB',
                        metricName: 'SuccessfulRequestLatency',
                        unit: 'Milliseconds',
                        stat: 'Average',
                        dimensions: $dimensions,
                        locked: true,
                    ),
                    new MetricDefinition(
                        id: 'dynamodb.user_errors',
                        label: 'User Errors',
                        namespace: 'AWS/DynamoDB',
                        metricName: 'UserErrors',
                        unit: 'Count',
                        stat: 'Sum',
                        dimensions: $dimensions,
                        locked: true,
                    ),
                ],
                locked: true,
            ),
        ];
    }
}
