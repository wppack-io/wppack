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

namespace WPPack\Component\Scheduler\Bridge\EventBridge\Tests;

use AsyncAws\Scheduler\SchedulerClient;
use AsyncAws\Sqs\SqsClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Messenger\Serializer\JsonSerializer;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduleFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduler;
use WPPack\Component\Scheduler\Bridge\EventBridge\Exception\EventBridgeException;
use WPPack\Component\Scheduler\Bridge\EventBridge\MultisiteScheduleGroupResolver;
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\Synchronization\ScheduleSynchronizer;
use WPPack\Component\Scheduler\Bridge\EventBridge\Synchronization\SynchronizationResult;
use WPPack\Component\Scheduler\Message\WpCronMessage;
use WPPack\Tests\Support\AwsEmulatorTrait;

#[CoversClass(EventBridgeScheduler::class)]
final class EventBridgeSchedulerEmulatorTest extends TestCase
{
    use AwsEmulatorTrait;

    private SchedulerClient $client;
    private SqsClient $sqs;
    private string $group;
    private string $queueUrl;

    protected function setUp(): void
    {
        $this->client = self::awsClient(SchedulerClient::class);
        $this->sqs = self::awsClient(SqsClient::class);
        $this->group = self::uniqueName('wppack');
        $this->client->createScheduleGroup(['Name' => $this->group])->resolve();
        $this->queueUrl = (string) $this->sqs->createQueue(['QueueName' => $this->group])->getQueueUrl();

        self::awsQuery('iam', '2010-05-08', 'CreateRole', [
            'RoleName' => $this->group,
            'AssumeRolePolicyDocument' => json_encode([
                'Version' => '2012-10-17',
                'Statement' => [['Effect' => 'Allow', 'Principal' => ['Service' => 'scheduler.amazonaws.com'], 'Action' => 'sts:AssumeRole']],
            ], \JSON_THROW_ON_ERROR),
        ]);
        self::awsQuery('iam', '2010-05-08', 'PutRolePolicy', [
            'RoleName' => $this->group,
            'PolicyName' => 'send',
            'PolicyDocument' => json_encode([
                'Version' => '2012-10-17',
                'Statement' => [['Effect' => 'Allow', 'Action' => 'sqs:SendMessage', 'Resource' => '*']],
            ], \JSON_THROW_ON_ERROR),
        ]);
    }

    #[Test]
    public function scheduleIsCreatedUpdatedAndDeleted(): void
    {
        $scheduler = $this->scheduler($this->group);
        self::assertFalse($scheduler->has('job'));

        $scheduler->createScheduleRaw('job', 'rate(1 hour)', '{"n":1}');
        self::assertTrue($scheduler->has('job'));

        $scheduler->createScheduleRaw('job', 'rate(2 hours)', '{"n":2}');
        $schedule = $this->client->getSchedule(['Name' => 'job', 'GroupName' => $this->group]);
        self::assertSame('rate(2 hours)', $schedule->getScheduleExpression());
        self::assertSame('{"n":2}', $schedule->getTarget()?->getInput());

        $scheduler->unschedule('job');
        self::assertFalse($scheduler->has('job'));
        $scheduler->unschedule('job');
    }

    #[Test]
    public function dueScheduleDeliversItsMessageToTheQueueAndIsDeleted(): void
    {
        $scheduler = $this->scheduler($this->group);
        $at = time() - 60; // Overdue: the emulator never runs a past at() itself
        $message = new WpCronMessage('my_hook', 'k', false, $at);

        $scheduler->createScheduleRaw(
            'once',
            (new EventBridgeScheduleFactory())->fromTimestamp($at)['expression'],
            (new SqsPayloadFactory())->create($message),
            true,
        );

        $received = [];
        for ($deadline = time() + 90; $received === [] && time() < $deadline;) {
            $received = $this->sqs->receiveMessage(['QueueUrl' => $this->queueUrl, 'WaitTimeSeconds' => 5])->getMessages();
        }
        self::assertCount(1, $received);

        $body = json_decode((string) $received[0]->getBody(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertEquals($message, (new JsonSerializer())->decode($body)->getMessage());

        for ($deadline = time() + 10; $scheduler->has('once') && time() < $deadline;) {
            sleep(1);
        }
        self::assertFalse($scheduler->has('once'));
    }

    #[Test]
    public function synchronizingAgainChangesNothing(): void
    {
        _set_cron_array([]);
        wp_schedule_event(time() + 600, 'hourly', 'recurring', ['a']);
        wp_schedule_event(time() - 5400, 'daily', 'overdue');
        wp_schedule_single_event(time() + 7200, 'once');

        try {
            $synchronizer = new ScheduleSynchronizer($this->scheduler($this->group), new EventBridgeScheduleFactory(), new SqsPayloadFactory());

            self::assertEquals(new SynchronizationResult(created: 3), $synchronizer->synchronize());
            self::assertEquals(new SynchronizationResult(unchanged: 3), $synchronizer->synchronize());

            wp_clear_scheduled_hook('once');
            self::assertEquals(new SynchronizationResult(deleted: 1, unchanged: 2), $synchronizer->synchronize());
        } finally {
            _set_cron_array([]);
        }
    }

    #[Test]
    public function serviceErrorsAreReported(): void
    {
        $this->expectException(EventBridgeException::class);

        $this->scheduler($this->group)->createScheduleRaw('bad', 'rate(nonsense)', '{}');
    }

    #[Test]
    public function missingGroupIsCreated(): void
    {
        $scheduler = $this->scheduler($this->group . '-new');

        $scheduler->createScheduleRaw('job', 'rate(1 hour)', '{}');
        self::assertTrue($scheduler->has('job'));

        $scheduler->createScheduleRaw('other', 'rate(1 hour)', '{}');
        self::assertTrue($scheduler->has('other'));
    }

    private function scheduler(string $group): EventBridgeScheduler
    {
        return new EventBridgeScheduler(
            $this->client,
            new EventBridgeScheduleFactory(),
            new SqsPayloadFactory(),
            new MultisiteScheduleGroupResolver(prefix: $group),
            'arn:aws:sqs:us-east-1:000000000000:' . $this->group,
            'arn:aws:iam::000000000000:role/' . $this->group,
        );
    }
}
