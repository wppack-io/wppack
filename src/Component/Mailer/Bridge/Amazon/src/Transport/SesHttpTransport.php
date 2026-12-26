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

namespace WPPack\Component\Mailer\Bridge\Amazon\Transport;

use AsyncAws\Ses\Input\SendEmailRequest;
use AsyncAws\Ses\SesClient;
use WPPack\Component\Mailer\Exception\TransportException;
use WPPack\Component\Mailer\PhpMailer;
use WPPack\Component\Mailer\Transport\AbstractTransport;

final class SesHttpTransport extends AbstractTransport
{
    public function __construct(
        private readonly SesClient $sesClient,
        private readonly ?string $configurationSet = null,
    ) {}

    public function getName(): string
    {
        return 'ses+https';
    }

    protected function doSend(PhpMailer $phpMailer): void
    {
        $mime = PhpMailer::normalizeBreaks($phpMailer->getSentMIMEMessage(), "\r\n");

        // The MIME message has no Bcc header, so SES must be told about
        // every recipient. The From address given here replaces the one in the
        // message, so it needs the name; a long one comes in several lines.
        $request = [
            'FromEmailAddress' => str_replace(["\r", "\n"], '', $phpMailer->addrFormat([$phpMailer->From, $phpMailer->FromName])),
            'Destination' => [
                'ToAddresses' => self::emails($phpMailer->getToAddresses()),
                'CcAddresses' => self::emails($phpMailer->getCcAddresses()),
                'BccAddresses' => self::emails($phpMailer->getBccAddresses()),
            ],
            'Content' => ['Raw' => ['Data' => $mime]],
        ];

        if ($this->configurationSet !== null) {
            $request['ConfigurationSetName'] = $this->configurationSet;
        }

        $messageId = $this->sesClient->sendEmail(new SendEmailRequest($request))->getMessageId();

        if ($messageId === '' || $messageId === null) {
            throw new TransportException('SES email send succeeded but no message ID was returned.');
        }

        if (!str_starts_with($messageId, '<')) {
            $messageId = '<' . $messageId . '>';
        }

        $phpMailer->setLastMessageId($messageId);
    }

    /**
     * @param array<int, array<int, mixed>> $addresses
     *
     * @return list<string>
     */
    private static function emails(array $addresses): array
    {
        return array_values(array_filter(array_column($addresses, 0), \is_string(...)));
    }
}
