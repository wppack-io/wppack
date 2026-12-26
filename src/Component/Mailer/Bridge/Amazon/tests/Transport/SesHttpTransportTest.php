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

use AsyncAws\Ses\Input\SendEmailRequest;
use AsyncAws\Ses\Result\SendEmailResponse;
use AsyncAws\Ses\SesClient;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Mailer\Address;
use WPPack\Component\Mailer\Bridge\Amazon\Transport\SesHttpTransport;
use WPPack\Component\Mailer\Email;
use WPPack\Component\Mailer\Mailer;
use WPPack\Component\Mailer\PhpMailer;

final class SesHttpTransportTest extends TestCase
{
    protected function setUp(): void
    {
        if (!class_exists(SesClient::class)) {
            self::markTestSkipped('async-aws/ses is not installed.');
        }
    }

    #[Test]
    public function getNameReturnsSesHttps(): void
    {
        $transport = new SesHttpTransport($this->createMock(SesClient::class));

        self::assertSame('ses+https', $transport->getName());
    }

    #[Test]
    public function sendUsesRawMimeContent(): void
    {
        $capturedRequest = null;
        $sesClient = $this->createMock(SesClient::class);
        $sesClient->method('sendEmail')
            ->willReturnCallback(function (SendEmailRequest $request) use (&$capturedRequest) {
                $capturedRequest = $request;
                $response = $this->createMock(SendEmailResponse::class);
                $response->method('getMessageId')->willReturn('raw-msg-id');

                return $response;
            });

        $transport = new SesHttpTransport($sesClient);
        $phpMailer = new PhpMailer(true);
        $phpMailer->setFrom('sender@example.com');
        $phpMailer->addAddress('user@example.com');
        $phpMailer->Subject = 'Raw Test';
        $phpMailer->Body = 'Hello';
        $phpMailer->preSend();

        $transport->send($phpMailer);

        self::assertNotNull($capturedRequest);
        self::assertSame('<raw-msg-id>', $phpMailer->getLastMessageID());
    }

    #[Test]
    public function sendDoesNotDoubleWrapMessageId(): void
    {
        $sesClient = $this->createMock(SesClient::class);
        $sesClient->method('sendEmail')
            ->willReturnCallback(function () {
                $response = $this->createMock(SendEmailResponse::class);
                $response->method('getMessageId')->willReturn('<already-wrapped>');

                return $response;
            });

        $transport = new SesHttpTransport($sesClient);
        $phpMailer = new PhpMailer(true);
        $phpMailer->setFrom('sender@example.com');
        $phpMailer->addAddress('user@example.com');
        $phpMailer->Subject = 'Test';
        $phpMailer->Body = 'Hello';
        $phpMailer->preSend();

        $transport->send($phpMailer);

        self::assertSame('<already-wrapped>', $phpMailer->getLastMessageID());
    }

    #[Test]
    public function sendWithConfigurationSet(): void
    {
        $capturedRequest = null;
        $sesClient = $this->createMock(SesClient::class);
        $sesClient->method('sendEmail')
            ->willReturnCallback(function (SendEmailRequest $request) use (&$capturedRequest) {
                $capturedRequest = $request;
                $response = $this->createMock(SendEmailResponse::class);
                $response->method('getMessageId')->willReturn('cfg-msg');

                return $response;
            });

        $transport = new SesHttpTransport($sesClient, 'my-config-set');
        $phpMailer = new PhpMailer(true);
        $phpMailer->setFrom('sender@example.com');
        $phpMailer->addAddress('user@example.com');
        $phpMailer->Subject = 'Config Set Test';
        $phpMailer->Body = 'Hello';
        $phpMailer->preSend();

        $transport->send($phpMailer);

        self::assertNotNull($capturedRequest);
    }

    #[Test]
    public function sendThrowsOnEmptyMessageId(): void
    {
        $sesClient = $this->createMock(SesClient::class);
        $sesClient->method('sendEmail')
            ->willReturnCallback(function () {
                $response = $this->createMock(SendEmailResponse::class);
                $response->method('getMessageId')->willReturn('');

                return $response;
            });

        $transport = new SesHttpTransport($sesClient);
        $phpMailer = new PhpMailer(true);
        $phpMailer->setFrom('sender@example.com');
        $phpMailer->addAddress('user@example.com');
        $phpMailer->Subject = 'Test';
        $phpMailer->Body = 'Hello';
        $phpMailer->preSend();

        $this->expectException(\WPPack\Component\Mailer\Exception\TransportException::class);
        $this->expectExceptionMessage('no message ID');
        $transport->send($phpMailer);
    }

    #[Test]
    public function everyRecipientIsInTheDestination(): void
    {
        $capturedRequest = null;
        $sesClient = $this->createMock(SesClient::class);
        $sesClient->method('sendEmail')
            ->willReturnCallback(function (SendEmailRequest $request) use (&$capturedRequest) {
                $capturedRequest = $request;
                $response = $this->createMock(SendEmailResponse::class);
                $response->method('getMessageId')->willReturn('id');

                return $response;
            });

        $transport = new SesHttpTransport($sesClient);
        $phpMailer = new PhpMailer(true);
        $phpMailer->setTransport($transport);
        $phpMailer->setFrom('from@example.com', 'From');
        $phpMailer->addAddress('to@example.com', 'To');
        $phpMailer->addCC('cc@example.com');
        $phpMailer->addBCC('bcc@example.com');
        $phpMailer->Body = 'Hello';
        $phpMailer->send();

        self::assertInstanceOf(SendEmailRequest::class, $capturedRequest);
        self::assertSame('From <from@example.com>', $capturedRequest->getFromEmailAddress());
        self::assertSame(['to@example.com'], $capturedRequest->getDestination()?->getToAddresses());
        self::assertSame(['cc@example.com'], $capturedRequest->getDestination()->getCcAddresses());
        self::assertSame(['bcc@example.com'], $capturedRequest->getDestination()->getBccAddresses());
        // Nobody else may see who was in Bcc.
        self::assertStringNotContainsString('bcc@example.com', (string) $capturedRequest->getContent()?->getRaw()?->getData());
    }

    /**
     * SES replaces the From address of the message with the one in the request.
     */
    #[Test]
    public function mailerSendsTheNameOfTheSender(): void
    {
        $capturedRequest = null;
        $sesClient = $this->createMock(SesClient::class);
        $sesClient->method('sendEmail')
            ->willReturnCallback(function (SendEmailRequest $request) use (&$capturedRequest) {
                $capturedRequest = $request;
                $response = $this->createMock(SendEmailResponse::class);
                $response->method('getMessageId')->willReturn('id');

                return $response;
            });

        (new Mailer(new SesHttpTransport($sesClient)))->send((new Email())
            ->from(new Address('from@example.com', '差出人'))
            ->to('user@example.com')
            ->subject('Test')
            ->html('<b>HTML</b>')
            ->text('Text'));

        self::assertNotNull($capturedRequest);
        self::assertSame('=?utf-8?B?' . base64_encode('差出人') . '?= <from@example.com>', $capturedRequest->getFromEmailAddress());

        $mime = (string) $capturedRequest->getContent()->getRaw()?->getData();
        self::assertStringContainsString('From: =?utf-8?B?' . base64_encode('差出人') . "?= <from@example.com>\r\n", $mime);
        self::assertDoesNotMatchRegularExpression('/(?<!\r)\n/', $mime);
    }
}
