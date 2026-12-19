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

namespace WPPack\Plugin\AmazonMailerPlugin\Tests\Handler;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use WPPack\Component\Option\SiteOptionManager;
use WPPack\Plugin\AmazonMailerPlugin\Handler\BounceHandler;
use WPPack\Plugin\AmazonMailerPlugin\Message\SesBounceMessage;
use WPPack\Plugin\AmazonMailerPlugin\SuppressionList;

#[CoversClass(BounceHandler::class)]
final class BounceHandlerTest extends TestCase
{
    private const OPTION_KEY = 'wppack_ses_suppression_list';

    protected function setUp(): void
    {
        delete_site_option(self::OPTION_KEY);
    }

    protected function tearDown(): void
    {
        delete_site_option(self::OPTION_KEY);
    }

    #[Test]
    public function permanentBounceAddsToSuppressionList(): void
    {
        $handler = new BounceHandler(new SuppressionList(new SiteOptionManager()));

        $message = new SesBounceMessage(
            messageId: 'msg-001',
            bounceType: 'Permanent',
            bounceSubType: 'General',
            bouncedRecipients: ['bounce@example.com', 'invalid@example.com'],
            timestamp: new \DateTimeImmutable('2024-01-15T10:30:00Z'),
        );

        $handler($message);

        /** @var string $json */
        $json = get_site_option(self::OPTION_KEY, '[]');
        /** @var list<string> $list */
        $list = json_decode($json, true);

        self::assertContains('bounce@example.com', $list);
        self::assertContains('invalid@example.com', $list);
    }

    #[Test]
    public function transientBounceDoesNotAddToSuppressionList(): void
    {
        $handler = new BounceHandler(new SuppressionList(new SiteOptionManager()));

        $message = new SesBounceMessage(
            messageId: 'msg-002',
            bounceType: 'Transient',
            bounceSubType: 'MailboxFull',
            bouncedRecipients: ['full@example.com'],
            timestamp: new \DateTimeImmutable('2024-01-15T12:00:00Z'),
        );

        $handler($message);

        /** @var string $json */
        $json = get_site_option(self::OPTION_KEY, '[]');
        /** @var list<string> $list */
        $list = json_decode($json, true);

        self::assertSame([], $list);
    }

    #[Test]
    public function logsWhenLoggerProvided(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())
            ->method('info')
            ->with('SES bounce received', self::callback(static function (array $context): bool {
                return $context['messageId'] === 'msg-005'
                    && $context['bounceType'] === 'Permanent';
            }));

        $handler = new BounceHandler(new SuppressionList(new SiteOptionManager()), logger: $logger);

        $message = new SesBounceMessage(
            messageId: 'msg-005',
            bounceType: 'Permanent',
            bounceSubType: 'General',
            bouncedRecipients: ['test@example.com'],
            timestamp: new \DateTimeImmutable('2024-01-15T18:00:00Z'),
        );

        $handler($message);
    }
}
