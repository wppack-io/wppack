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

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Messenger\Serializer\JsonSerializer;
use WPPack\Component\Messenger\Stamp\MultisiteStamp;
use WPPack\Component\Scheduler\Bridge\EventBridge\ScheduleIdGenerator;
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;
use WPPack\Component\Scheduler\Message\ActionSchedulerMessage;
use WPPack\Component\Scheduler\Message\WpCronMessage;
use WPPack\Component\Site\BlogContextInterface;

final class SqsPayloadFactoryTest extends TestCase
{
    private SqsPayloadFactory $factory;

    protected function setUp(): void
    {
        $this->factory = new SqsPayloadFactory();
    }

    #[Test]
    public function createProducesValidJson(): void
    {
        $message = new WpCronMessage(hook: 'my_hook', key: 'k');
        $payload = $this->factory->create($message);

        $decoded = json_decode($payload, true, 512, \JSON_THROW_ON_ERROR);

        self::assertArrayHasKey('headers', $decoded);
        self::assertArrayHasKey('body', $decoded);
        self::assertSame(WpCronMessage::class, $decoded['headers']['type']);
    }

    #[Test]
    public function createPayloadIsCompatibleWithJsonSerializer(): void
    {
        $message = new WpCronMessage(
            hook: 'my_cron_hook',
            key: 'k',
            schedule: 'hourly',
            timestamp: 1700000000,
        );

        $payload = $this->factory->create($message);

        // Simulate SqsEventHandler: json_decode the SQS body, then pass to serializer
        $data = json_decode($payload, true, 512, \JSON_THROW_ON_ERROR);
        $serializer = new JsonSerializer();
        $envelope = $serializer->decode($data);

        $decoded = $envelope->getMessage();

        self::assertInstanceOf(WpCronMessage::class, $decoded);
        self::assertSame('my_cron_hook', $decoded->hook);
        self::assertSame('k', $decoded->key);
        self::assertSame('hourly', $decoded->schedule);
        self::assertSame(1700000000, $decoded->timestamp);
    }

    #[Test]
    public function createWithStampsIncludesStampsInHeaders(): void
    {
        $message = new WpCronMessage(hook: 'hook', key: 'k');
        $stamps = [new MultisiteStamp(blogId: 5)];

        $payload = $this->factory->create($message, $stamps);

        $decoded = json_decode($payload, true, 512, \JSON_THROW_ON_ERROR);

        self::assertArrayHasKey(MultisiteStamp::class, $decoded['headers']['stamps']);
        self::assertSame(5, $decoded['headers']['stamps'][MultisiteStamp::class][0]['blogId']);
    }

    #[Test]
    public function createWithStampsRoundTripsViaJsonSerializer(): void
    {
        $message = new WpCronMessage(hook: 'hook', key: 'k', schedule: 'daily', timestamp: 1700000000);
        $stamps = [new MultisiteStamp(blogId: 3)];

        $payload = $this->factory->create($message, $stamps);

        $data = json_decode($payload, true, 512, \JSON_THROW_ON_ERROR);
        $serializer = new JsonSerializer();
        $envelope = $serializer->decode($data);

        $multisiteStamp = $envelope->last(MultisiteStamp::class);
        self::assertNotNull($multisiteStamp);
        self::assertSame(3, $multisiteStamp->blogId);
    }

    #[Test]
    public function createForWpCronEventProducesCorrectPayload(): void
    {
        $payload = $this->factory->createForWpCronEvent(
            hook: 'my_hook',
            args: ['a', 'b'],
            schedule: 'daily',
            timestamp: 1700000000,
        );

        $data = json_decode($payload, true, 512, \JSON_THROW_ON_ERROR);
        $serializer = new JsonSerializer();
        $envelope = $serializer->decode($data);

        $decoded = $envelope->getMessage();
        self::assertInstanceOf(WpCronMessage::class, $decoded);
        self::assertSame('my_hook', $decoded->hook);
        self::assertSame(md5(serialize(['a', 'b'])), $decoded->key);
        self::assertSame('daily', $decoded->schedule);
        self::assertSame(1700000000, $decoded->timestamp);
        // EventBridge fills in the time of each run
        self::assertSame('<aws.scheduler.scheduled-time>', $decoded->scheduledTime);
        self::assertSame((new ScheduleIdGenerator())->forWpCronEvent('my_hook', ['a', 'b'], 'daily', 1700000000), $decoded->scheduleId);
    }

    #[Test]
    public function createForSingleEventWithFalseSchedule(): void
    {
        $payload = $this->factory->createForWpCronEvent(
            hook: 'one_time_hook',
            args: [],
            schedule: false,
            timestamp: 1700000000,
        );

        $data = json_decode($payload, true, 512, \JSON_THROW_ON_ERROR);
        $serializer = new JsonSerializer();
        $envelope = $serializer->decode($data);

        $decoded = $envelope->getMessage();
        self::assertInstanceOf(WpCronMessage::class, $decoded);
        self::assertFalse($decoded->schedule);
    }

    #[Test]
    public function onASingleSiteThePayloadHasNoStamps(): void
    {
        if (is_multisite()) {
            self::markTestSkipped('On a network the payload names its site.');
        }

        $message = new WpCronMessage(hook: 'hook', key: 'k');
        $payload = $this->factory->create($message, []);

        $decoded = json_decode($payload, true, 512, \JSON_THROW_ON_ERROR);

        self::assertEmpty($decoded['headers']['stamps']);
    }

    #[Test]
    public function createForActionSchedulerActionProducesCorrectPayload(): void
    {
        $payload = $this->factory->createForActionSchedulerAction(
            hook: 'as_hook',
            args: ['x', 'y'],
            group: 'my-group',
            actionId: 42,
        );

        $data = json_decode($payload, true, 512, \JSON_THROW_ON_ERROR);
        $serializer = new JsonSerializer();
        $envelope = $serializer->decode($data);

        $decoded = $envelope->getMessage();
        self::assertInstanceOf(ActionSchedulerMessage::class, $decoded);
        self::assertSame('as_hook', $decoded->hook);
        self::assertSame(['x', 'y'], $decoded->args);
        self::assertSame('my-group', $decoded->group);
        self::assertSame(42, $decoded->actionId);
    }

    #[Test]
    public function createForActionSchedulerActionWithStamps(): void
    {
        $stamps = [new MultisiteStamp(blogId: 7)];

        $payload = $this->factory->createForActionSchedulerAction(
            hook: 'as_stamp_hook',
            args: [],
            group: 'stamp-group',
            actionId: 1,
            stamps: $stamps,
        );

        $data = json_decode($payload, true, 512, \JSON_THROW_ON_ERROR);
        $serializer = new JsonSerializer();
        $envelope = $serializer->decode($data);

        $multisiteStamp = $envelope->last(MultisiteStamp::class);
        self::assertNotNull($multisiteStamp);
        self::assertSame(7, $multisiteStamp->blogId);
    }

    #[Test]
    public function onANetworkThePayloadNamesItsSite(): void
    {
        $context = $this->createStub(BlogContextInterface::class);
        $context->method('isMultisite')->willReturn(true);
        $context->method('getCurrentBlogId')->willReturn(4);
        $factory = new SqsPayloadFactory(blogContext: $context);

        $sites = static fn(string $payload): array => array_column(
            json_decode($payload, true, flags: \JSON_THROW_ON_ERROR)['headers']['stamps'][MultisiteStamp::class],
            'blogId',
        );

        self::assertSame([4], $sites($factory->createForWpCronEvent('hook', [], false, 1)));
        self::assertSame([4], $sites($factory->createForActionSchedulerAction('hook', [], '', 1)));
        self::assertSame([7], $sites($factory->create(new \stdClass(), [new MultisiteStamp(7)])));
    }
}
