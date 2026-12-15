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

namespace WPPack\Component\Monitoring\Bridge\CloudWatch\Tests;

use AsyncAws\CloudWatch\CloudWatchClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Monitoring\Bridge\CloudWatch\AwsProviderSettings;
use WPPack\Component\Monitoring\Bridge\CloudWatch\CloudWatchMetricProvider;
use WPPack\Component\Monitoring\MetricDefinition;
use WPPack\Component\Monitoring\MetricPoint;
use WPPack\Component\Monitoring\MetricTimeRange;
use WPPack\Component\Monitoring\MonitoringProvider;
use WPPack\Tests\Support\AwsEmulatorTrait;

#[CoversClass(CloudWatchMetricProvider::class)]
final class CloudWatchMetricProviderEmulatorTest extends TestCase
{
    use AwsEmulatorTrait;

    #[Test]
    public function queryReturnsTheStoredDataPointsOfEachMetric(): void
    {
        $client = self::awsClient(CloudWatchClient::class);
        $namespace = self::uniqueName('WPPack');
        $start = new \DateTimeImmutable('@' . (intdiv(time(), 300) * 300 - 1800));

        foreach ([[0, 2.0], [60, 4.0], [600, 10.0]] as [$offset, $value]) {
            $client->putMetricData([
                'Namespace' => $namespace,
                'MetricData' => [[
                    'MetricName' => 'Latency',
                    'Dimensions' => [['Name' => 'TableName', 'Value' => 'posts']],
                    'Timestamp' => $start->modify("+{$offset} seconds"),
                    'Value' => $value,
                    'Unit' => 'Milliseconds',
                ]],
            ])->resolve();
        }

        $provider = new CloudWatchMetricProvider();
        // The provider creates its own clients; one that trusts the
        // emulator's certificate takes the place of the cached one.
        (new \ReflectionProperty($provider, 'clients'))->setValue($provider, ['us-east-1:iam' => $client]);

        $metric = static fn(string $id, string $stat): MetricDefinition => new MetricDefinition(
            id: $id,
            label: $id,
            namespace: $namespace,
            metricName: 'Latency',
            unit: 'Milliseconds',
            stat: $stat,
            dimensions: ['TableName' => 'posts'],
            periodSeconds: 300,
        );

        $results = $provider->query(
            new MonitoringProvider('p', 'P', 'cloudwatch', new AwsProviderSettings('us-east-1'), [$metric('avg', 'Average'), $metric('max', 'Maximum')]),
            new MetricTimeRange($start, $start->modify('+1500 seconds')),
        );

        $values = [];
        foreach ($results as $result) {
            $values[$result->sourceId] = array_map(
                static fn(MetricPoint $point): array => [$point->timestamp->getTimestamp() - $start->getTimestamp(), $point->value],
                $result->datapoints,
            );
        }

        self::assertSame([
            'avg' => [[0, 3.0], [600, 10.0]],
            'max' => [[0, 4.0], [600, 10.0]],
        ], $values);
    }
}
