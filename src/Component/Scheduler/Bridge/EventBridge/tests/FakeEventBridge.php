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

use AsyncAws\Core\Credentials\NullProvider;
use AsyncAws\Scheduler\SchedulerClient;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduleFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduler;
use WPPack\Component\Scheduler\Bridge\EventBridge\MultisiteScheduleGroupResolver;
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;

/**
 * Answers the HTTP API of EventBridge Scheduler from memory.
 */
final class FakeEventBridge
{
    public const QUEUE = 'arn:aws:sqs:us-east-1:123456789012:wppack';
    public const ROLE = 'arn:aws:iam::123456789012:role/scheduler';

    /** @var array<string, array<string, mixed>> */
    public array $schedules = [];

    /** @var list<string> the requests that change something */
    public array $changes = [];

    /** The part of a schedule ID, or "schedules" for the list, whose requests are refused */
    public ?string $refuse = null;

    /** Called once, with the next change */
    public ?\Closure $onChange = null;

    public function scheduler(string $queue = self::QUEUE): EventBridgeScheduler
    {
        return new EventBridgeScheduler(
            new SchedulerClient(['region' => 'us-east-1'], new NullProvider(), new MockHttpClient($this->respond(...))),
            new EventBridgeScheduleFactory(),
            new SqsPayloadFactory(),
            new MultisiteScheduleGroupResolver(),
            $queue,
            self::ROLE,
        );
    }

    /**
     * @param array{body?: mixed} $options
     */
    private function respond(string $method, string $url, array $options): MockResponse
    {
        $name = rawurldecode(basename((string) parse_url($url, \PHP_URL_PATH)));

        if ($this->refuse !== null && str_contains($name, $this->refuse)) {
            return self::json(['message' => 'Not authorized'], 403, 'AccessDeniedException');
        }

        if ($method === 'GET' && $name === 'schedules') {
            parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
            $from = (int) ($query['NextToken'] ?? 0);

            // In pages of two, for the pagination to be tested too
            return self::json([
                'NextToken' => $from + 2 < \count($this->schedules) ? (string) ($from + 2) : null,
                'Schedules' => array_map(
                    static fn(array $schedule): array => ['Target' => ['Arn' => $schedule['Target']['Arn']]] + $schedule,
                    \array_slice(array_values($this->schedules), $from, 2),
                ),
            ]);
        }

        $exists = isset($this->schedules[$name]);
        if ($method !== 'POST' && !$exists) {
            return self::json(['Message' => 'Not found'], 404, 'ResourceNotFoundException');
        }
        if ($method === 'POST' && $exists) {
            return self::json(['Message' => 'Exists'], 409, 'ConflictException');
        }
        if ($method === 'GET') {
            return self::json($this->schedules[$name]);
        }

        $this->changes[] = $method . ' ' . $name;
        [$onChange, $this->onChange] = [$this->onChange, null];
        $onChange !== null && $onChange();
        if ($method === 'DELETE') {
            unset($this->schedules[$name]);

            return self::json([]);
        }

        $body = $options['body'] ?? '';
        $this->schedules[$name] = json_decode(\is_string($body) ? $body : '', true, flags: \JSON_THROW_ON_ERROR) + ['Name' => $name, 'State' => 'ENABLED', 'ActionAfterCompletion' => 'NONE'];

        return self::json(['ScheduleArn' => 'arn:aws:scheduler:us-east-1:123456789012:schedule/wppack/' . $name]);
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function json(array $data, int $status = 200, ?string $error = null): MockResponse
    {
        return new MockResponse(json_encode($data, \JSON_THROW_ON_ERROR), [
            'http_code' => $status,
            'response_headers' => array_filter(['content-type' => 'application/json', 'x-amzn-errortype' => $error]),
        ]);
    }
}
