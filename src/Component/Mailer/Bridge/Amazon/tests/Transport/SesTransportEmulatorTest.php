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

namespace WPPack\Component\Mailer\Bridge\Amazon\Tests\Transport;

use AsyncAws\Ses\SesClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Mailer\Bridge\Amazon\Transport\SesApiTransport;
use WPPack\Component\Mailer\Bridge\Amazon\Transport\SesHttpTransport;
use WPPack\Component\Mailer\Exception\TransportException;
use WPPack\Component\Mailer\PhpMailer;
use WPPack\Tests\Support\AwsEmulatorTrait;

#[CoversClass(SesApiTransport::class)]
#[CoversClass(SesHttpTransport::class)]
final class SesTransportEmulatorTest extends TestCase
{
    use AwsEmulatorTrait;

    private SesClient $client;
    private string $domain;

    protected function setUp(): void
    {
        $this->client = self::awsClient(SesClient::class);
        $this->domain = self::uniqueName('wppack') . '.example.com';

        // The account is in the SES sandbox: recipients are checked as well.
        foreach (['from', 'to', 'cc', 'bcc'] as $user) {
            self::awsRequest('ses', '/v2/email/identities', ['content-type' => 'application/json'], json_encode([
                'EmailIdentity' => $user . '@' . $this->domain,
            ], \JSON_THROW_ON_ERROR))->getContent();
        }

        // The emulator verifies an identity on its own after a moment.
        foreach (['from', 'to', 'cc', 'bcc'] as $user) {
            for ($deadline = time() + 30; time() < $deadline; usleep(200_000)) {
                if ($this->client->getEmailIdentity(['EmailIdentity' => $user . '@' . $this->domain])->getVerifiedForSendingStatus()) {
                    continue 2;
                }
            }
            self::fail('The emulator did not verify ' . $user . '@' . $this->domain);
        }
    }

    /**
     * @return iterable<string, array{class-string<SesApiTransport|SesHttpTransport>}>
     */
    public static function transports(): iterable
    {
        yield 'api' => [SesApiTransport::class];
        yield 'https' => [SesHttpTransport::class];
    }

    /**
     * @param class-string<SesApiTransport|SesHttpTransport> $transport
     */
    #[Test]
    #[DataProvider('transports')]
    public function mailWithEveryPartIsAccepted(string $transport): void
    {
        $mail = $this->mail();
        $mail->addAddress('to@' . $this->domain, '\u{5b9b}\u{5148}');
        $mail->addCC('cc@' . $this->domain);
        $mail->addBCC('bcc@' . $this->domain);
        $mail->addReplyTo('from@' . $this->domain, 'Reply');
        $mail->isHTML(true);
        $mail->AltBody = 'plain';
        $mail->addStringAttachment("a,b\n1,2\n", '\u{8868}.csv', PhpMailer::ENCODING_BASE64, 'text/csv');

        (new $transport($this->client))->send($mail);

        self::assertMatchesRegularExpression('/^<[^<>]+>$/', $mail->getLastMessageID());
    }

    /**
     * @param class-string<SesApiTransport|SesHttpTransport> $transport
     */
    #[Test]
    #[DataProvider('transports')]
    public function rejectedMailIsReported(string $transport): void
    {
        $mail = $this->mail();
        $mail->addAddress('unverified@' . $this->domain);

        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('not verified');

        (new $transport($this->client))->send($mail);
    }

    private function mail(): PhpMailer
    {
        $mail = new PhpMailer(true);
        $mail->CharSet = PhpMailer::CHARSET_UTF8;
        $mail->setFrom('from@' . $this->domain, '\u{5dee}\u{51fa}\u{4eba}');
        $mail->Subject = '\u{4ef6}\u{540d}';
        $mail->Body = '<p>\u{672c}\u{6587}</p>';

        return $mail;
    }
}
