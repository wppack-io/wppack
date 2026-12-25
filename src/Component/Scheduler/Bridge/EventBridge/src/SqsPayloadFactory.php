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

namespace WPPack\Component\Scheduler\Bridge\EventBridge;

use WPPack\Component\Messenger\Stamp\MultisiteStamp;
use WPPack\Component\Messenger\Stamp\StampInterface;
use WPPack\Component\Scheduler\Message\ActionSchedulerMessage;
use WPPack\Component\Scheduler\Message\WpCronMessage;
use WPPack\Component\Serializer\Encoder\JsonEncoder;
use WPPack\Component\Serializer\Normalizer\BackedEnumNormalizer;
use WPPack\Component\Serializer\Normalizer\DateTimeNormalizer;
use WPPack\Component\Serializer\Normalizer\ObjectNormalizer;
use WPPack\Component\Serializer\Serializer;
use WPPack\Component\Serializer\SerializerInterface;
use WPPack\Component\Site\BlogContext;
use WPPack\Component\Site\BlogContextInterface;

/**
 * Builds SQS message payloads compatible with SqsEventHandler + JsonSerializer::decode().
 *
 * The output JSON string becomes the EventBridge Target.Input, which is delivered
 * as the SQS message body. SqsEventHandler decodes it via JsonEncoder and feeds
 * the result to JsonSerializer::decode().
 */
final class SqsPayloadFactory
{
    /**
     * EventBridge Scheduler puts the planned time of each run in its place.
     *
     * @see https://docs.aws.amazon.com/scheduler/latest/UserGuide/managing-schedule-context-attributes.html
     */
    private const SCHEDULED_TIME = '<aws.scheduler.scheduled-time>';

    private readonly SerializerInterface $serializer;
    private readonly JsonEncoder $jsonEncoder;

    public function __construct(
        ?SerializerInterface $serializer = null,
        private readonly BlogContextInterface $blogContext = new BlogContext(),
    ) {
        $this->jsonEncoder = new JsonEncoder();
        $this->serializer = $serializer ?? new Serializer(
            normalizers: [new BackedEnumNormalizer(), new DateTimeNormalizer(), new ObjectNormalizer()],
            encoders: [$this->jsonEncoder],
        );
    }

    /**
     * Create an SQS payload from a message object and optional stamps. On a
     * network it names the current site, for the consumer to run it there.
     *
     * @param list<StampInterface> $stamps
     */
    public function create(object $message, array $stamps = []): string
    {
        if ($this->blogContext->isMultisite() && array_filter($stamps, static fn(StampInterface $stamp): bool => $stamp instanceof MultisiteStamp) === []) {
            $stamps[] = new MultisiteStamp($this->blogContext->getCurrentBlogId());
        }

        $normalizedStamps = [];
        foreach ($stamps as $stamp) {
            $normalizedStamps[$stamp::class][] = $this->serializer->normalize($stamp);
        }

        return $this->jsonEncoder->encode([
            'headers' => [
                'type' => $message::class,
                'stamps' => $normalizedStamps,
            ],
            'body' => $this->serializer->serialize($message, 'json'),
        ], 'json');
    }

    /**
     * Create an SQS payload for a WP-Cron event.
     *
     * @param array<mixed> $args
     * @param list<StampInterface> $stamps
     */
    public function createForWpCronEvent(
        string $hook,
        array $args,
        string|false $schedule,
        int $timestamp,
        array $stamps = [],
    ): string {
        return $this->create(
            new WpCronMessage(
                hook: $hook,
                key: CronArrayHelper::key($args),
                schedule: $schedule,
                timestamp: $timestamp,
                scheduledTime: self::SCHEDULED_TIME,
                scheduleId: (new ScheduleIdGenerator())->forWpCronEvent($hook, $args, $schedule, $timestamp),
            ),
            $stamps,
        );
    }

    /**
     * Create an SQS payload for an Action Scheduler action.
     *
     * @param array<mixed> $args
     * @param list<StampInterface> $stamps
     */
    public function createForActionSchedulerAction(
        string $hook,
        array $args,
        string $group,
        int $actionId,
        array $stamps = [],
    ): string {
        return $this->create(
            new ActionSchedulerMessage(
                hook: $hook,
                args: $args,
                group: $group,
                actionId: $actionId,
                scheduledTime: self::SCHEDULED_TIME,
            ),
            $stamps,
        );
    }
}
