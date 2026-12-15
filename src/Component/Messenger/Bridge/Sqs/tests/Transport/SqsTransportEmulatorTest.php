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

namespace WPPack\Component\Messenger\Bridge\Sqs\Tests\Transport;

use AsyncAws\Sqs\SqsClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Messenger\Bridge\Sqs\Transport\SqsTransport;
use WPPack\Component\Messenger\Envelope;
use WPPack\Component\Messenger\Exception\TransportException;
use WPPack\Component\Messenger\Serializer\JsonSerializer;
use WPPack\Component\Messenger\Stamp\DelayStamp;
use WPPack\Component\Messenger\Stamp\SentStamp;
use WPPack\Component\Scheduler\Message\WpCronMessage;
use WPPack\Tests\Support\AwsEmulatorTrait;

#[CoversClass(SqsTransport::class)]
final class SqsTransportEmulatorTest extends TestCase
{
    use AwsEmulatorTrait;

    private SqsClient $client;
    private string $queueUrl;

    protected function setUp(): void
    {
        $this->client = self::awsClient(SqsClient::class);
        $this->queueUrl = (string) $this->client->createQueue(['QueueName' => self::uniqueName('wppack')])->getQueueUrl();
    }

    #[Test]
    public function sentMessageIsReceivedAndDecoded(): void
    {
        $message = new WpCronMessage('my_hook', ['\u{65e5}\u{672c}\u{8a9e}', 2], 'hourly', 1_800_000_000);

        $envelope = $this->transport()->send(Envelope::wrap($message));
        self::assertNotNull($envelope->last(SentStamp::class));

        $received = $this->client->receiveMessage(['QueueUrl' => $this->queueUrl, 'WaitTimeSeconds' => 2])->getMessages();
        self::assertCount(1, $received);

        $body = json_decode((string) $received[0]->getBody(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertEquals($message, (new JsonSerializer())->decode($body)->getMessage());
    }

    #[Test]
    public function delayedMessageIsNotYetVisible(): void
    {
        $this->transport()->send(Envelope::wrap(
            new WpCronMessage('later', [], false, 1_800_000_000),
            [new DelayStamp(60_000)],
        ));

        self::assertSame([], $this->client->receiveMessage(['QueueUrl' => $this->queueUrl])->getMessages());
        self::assertSame('1', $this->client->getQueueAttributes([
            'QueueUrl' => $this->queueUrl,
            'AttributeNames' => ['All'],
        ])->getAttributes()['ApproximateNumberOfMessagesDelayed'] ?? null);
    }

    #[Test]
    public function missingQueueIsReported(): void
    {
        $this->expectException(TransportException::class);

        (new SqsTransport($this->client, new JsonSerializer(), $this->queueUrl . '-none'))
            ->send(Envelope::wrap(new WpCronMessage('x', [], false, 1_800_000_000)));
    }

    private function transport(): SqsTransport
    {
        return new SqsTransport($this->client, new JsonSerializer(), $this->queueUrl);
    }
}
