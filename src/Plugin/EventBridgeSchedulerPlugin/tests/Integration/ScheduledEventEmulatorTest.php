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

namespace WPPack\Plugin\EventBridgeSchedulerPlugin\Tests\Integration;

use AsyncAws\Scheduler\SchedulerClient;
use AsyncAws\Sqs\SqsClient;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduleFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduler;
use WPPack\Component\Scheduler\Bridge\EventBridge\MultisiteScheduleGroupResolver;
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\Synchronization\ScheduleEntry;
use WPPack\Component\Scheduler\Bridge\EventBridge\Synchronization\ScheduleSynchronizer;
use WPPack\Component\Scheduler\Bridge\EventBridge\Synchronization\SynchronizationResult;
use WPPack\Plugin\EventBridgeSchedulerPlugin\SynchronizationTask;
use WPPack\Tests\Support\AwsEmulatorTrait;

/**
 * An event on its whole way: from WordPress to EventBridge and SQS, and with
 * bin/consumer, in a process of its own as on Lambda, back to its hook.
 */
#[CoversNothing]
final class ScheduledEventEmulatorTest extends TestCase
{
    use AwsEmulatorTrait;

    private const CONSTANTS = [
        'ABSPATH', 'WP_CONTENT_DIR', 'DATABASE_DSN', 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'DB_HOST', 'DB_CHARSET', 'DB_COLLATE',
        'MULTISITE', 'SUBDOMAIN_INSTALL', 'DOMAIN_CURRENT_SITE', 'PATH_CURRENT_SITE', 'SITE_ID_CURRENT_SITE', 'BLOG_ID_CURRENT_SITE',
    ];

    private SqsClient $sqs;
    private string $name;
    private string $queueUrl;
    private string $directory;

    protected function setUp(): void
    {
        $this->sqs = self::awsClient(SqsClient::class);
        $this->name = self::uniqueName('wppack-e2e');
        $this->queueUrl = (string) $this->sqs->createQueue(['QueueName' => $this->name])->getQueueUrl();
        self::awsQuery('iam', '2010-05-08', 'CreateRole', [
            'RoleName' => $this->name,
            'AssumeRolePolicyDocument' => json_encode([
                'Version' => '2012-10-17',
                'Statement' => [['Effect' => 'Allow', 'Principal' => ['Service' => 'scheduler.amazonaws.com'], 'Action' => 'sts:AssumeRole']],
            ], \JSON_THROW_ON_ERROR),
        ]);
        self::awsQuery('iam', '2010-05-08', 'PutRolePolicy', [
            'RoleName' => $this->name,
            'PolicyName' => 'send',
            'PolicyDocument' => json_encode([
                'Version' => '2012-10-17',
                'Statement' => [['Effect' => 'Allow', 'Action' => 'sqs:SendMessage', 'Resource' => '*']],
            ], \JSON_THROW_ON_ERROR),
        ]);

        $this->directory = sys_get_temp_dir() . '/' . $this->name;
        mkdir($this->directory . '/mu-plugins', 0777, true);
        $this->writeWordPress();

        wp_cache_flush();
        _set_cron_array([]);
    }

    protected function tearDown(): void
    {
        if (!isset($this->directory)) {
            return; // Skipped
        }

        foreach ([...glob($this->directory . '/mu-plugins/*') ?: [], ...glob($this->directory . '/*.*') ?: []] as $file) {
            unlink($file);
        }
        rmdir($this->directory . '/mu-plugins');
        rmdir($this->directory);

        // The other processes have changed the database
        wp_cache_flush();
        _set_cron_array([]);
    }

    #[Test]
    public function eventRunsOnceAndAFailedOneIsNotSentAgain(): void
    {
        wp_schedule_single_event(time() - 5, 'e2e_event', ['hello']);
        wp_schedule_single_event(time() - 5, 'e2e_failing');
        wp_schedule_event(time() + 600, 'hourly', 'e2e_recurring');

        self::assertEquals(new SynchronizationResult(created: 3), $this->synchronizer()->synchronize());
        self::assertEquals(new SynchronizationResult(unchanged: 3), $this->synchronizer()->synchronize());

        $messages = $this->receive(2);

        // SQS can deliver a message more than once
        self::assertSame([0, []], $this->consume($messages['e2e_event']));
        self::assertSame([0, []], $this->consume($messages['e2e_event']));
        self::assertSame(["hello\n"], file($this->directory . '/runs.log'));

        self::assertSame([1, ['the-message']], $this->consume($messages['e2e_failing']));

        wp_cache_flush();
        self::assertEqualsCanonicalizing(
            // Loaded by the consumer, the plugin has scheduled its own event
            ['e2e_failing' => 'failed', 'e2e_recurring' => 'registered', SynchronizationTask::HOOK => 'registered'],
            $this->statuses(['e2e_event', 'e2e_failing', 'e2e_recurring', SynchronizationTask::HOOK]),
        );
        self::assertSame(0, $this->synchronizer()->synchronize()->failed);
        self::assertSame('failed', $this->statuses(['e2e_failing'])['e2e_failing']);
    }

    /**
     * What Lambda has of the site: the same database, with the plugin active.
     */
    private function writeWordPress(): void
    {
        $constants = ['WPMU_PLUGIN_DIR' => $this->directory . '/mu-plugins', 'WP_DEBUG' => true, 'WP_DEBUG_DISPLAY' => false, 'WP_HTTP_BLOCK_EXTERNAL' => true];
        foreach (self::CONSTANTS as $constant) {
            if (\defined($constant)) {
                $constants[$constant] = \constant($constant);
            }
        }

        file_put_contents($this->directory . '/wp-load.php', \sprintf(
            "<?php\nforeach (%s as \$name => \$value) {\n    define(\$name, \$value);\n}\n\$table_prefix = %s;\nrequire ABSPATH . 'wp-settings.php';\n",
            var_export($constants, true),
            var_export($GLOBALS['wpdb']->base_prefix, true),
        ));
        file_put_contents($this->directory . '/mu-plugins/e2e.php', \sprintf(
            <<<'PHP'
                <?php
                require %s;
                add_action('e2e_event', static function (string $text): void {
                    file_put_contents(%s, $text . "\n", FILE_APPEND);
                });
                add_action('e2e_failing', static function (): void {
                    throw new RuntimeException('Broken');
                });
                PHP,
            var_export(\dirname(__DIR__, 2) . '/wppack-eventbridge-scheduler.php', true),
            var_export($this->directory . '/runs.log', true),
        ));
    }

    /**
     * @return array<string, string> the bodies, by hook
     */
    private function receive(int $count): array
    {
        $bodies = [];
        for ($deadline = time() + 90; \count($bodies) < $count && time() < $deadline;) {
            foreach ($this->sqs->receiveMessage(['QueueUrl' => $this->queueUrl, 'WaitTimeSeconds' => 5, 'MaxNumberOfMessages' => 10])->getMessages() as $message) {
                $envelope = json_decode((string) $message->getBody(), true, flags: \JSON_THROW_ON_ERROR);
                $bodies[json_decode($envelope['body'], true, flags: \JSON_THROW_ON_ERROR)['hook']] = (string) $message->getBody();
            }
        }
        self::assertCount($count, $bodies, 'EventBridge has not sent the messages');

        return $bodies;
    }

    /**
     * @return array{int, list<string>} the exit code and the messages that failed
     */
    private function consume(string $body): array
    {
        $ca = (string) getenv('WPPACK_TEST_AWS_CA');
        file_put_contents($this->directory . '/event.json', json_encode(['Records' => [['messageId' => 'the-message', 'body' => $body]]], \JSON_THROW_ON_ERROR));

        $process = proc_open(
            [\PHP_BINARY, '-d', 'curl.cainfo=' . $ca, '-d', 'openssl.cafile=' . $ca, \dirname(__DIR__, 2) . '/bin/consumer'],
            [['file', $this->directory . '/event.json', 'r'], ['pipe', 'w'], ['file', $this->directory . '/error.log', 'w']],
            $pipes,
            null,
            [
                'WORDPRESS_PATH' => $this->directory,
                'SCHEDULER_QUEUE_ARN' => $this->queueArn(),
                'SCHEDULER_ROLE_ARN' => $this->roleArn(),
                'SCHEDULER_GROUP' => $this->name,
                'AWS_ENDPOINT_URL' => (string) getenv('WPPACK_TEST_AWS_ENDPOINT'),
                'AWS_ACCESS_KEY_ID' => 'test',
                'AWS_SECRET_ACCESS_KEY' => 'test',
            ] + getenv(),
        );
        self::assertIsResource($process);
        $output = (string) stream_get_contents($pipes[1]);
        $exitCode = proc_close($process);

        $result = json_decode($output, true);
        self::assertIsArray($result, $output . file_get_contents($this->directory . '/error.log'));

        return [$exitCode, array_column($result['batchItemFailures'], 'itemIdentifier')];
    }

    /**
     * @param list<string> $hooks
     *
     * @return array<string, string>
     */
    private function statuses(array $hooks): array
    {
        $entries = array_filter(
            $this->synchronizer()->entries(compare: true),
            static fn(ScheduleEntry $entry): bool => \in_array($entry->hook, $hooks, true),
        );

        return array_combine(
            array_map(static fn(ScheduleEntry $entry): string => $entry->hook, $entries),
            array_map(static fn(ScheduleEntry $entry): string => $entry->status->value, $entries),
        );
    }

    private function synchronizer(): ScheduleSynchronizer
    {
        return new ScheduleSynchronizer(
            new EventBridgeScheduler(
                self::awsClient(SchedulerClient::class),
                new EventBridgeScheduleFactory(),
                new SqsPayloadFactory(),
                new MultisiteScheduleGroupResolver(prefix: $this->name),
                $this->queueArn(),
                $this->roleArn(),
            ),
            new EventBridgeScheduleFactory(),
            new SqsPayloadFactory(),
        );
    }

    private function queueArn(): string
    {
        return 'arn:aws:sqs:us-east-1:000000000000:' . $this->name;
    }

    private function roleArn(): string
    {
        return 'arn:aws:iam::000000000000:role/' . $this->name;
    }
}
