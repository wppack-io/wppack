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

namespace WPPack\Component\Mailer;

use PHPMailer\PHPMailer\Exception as PhpMailerException;
use WPPack\Component\Mailer\Transport\TransportInterface;

// WordPress loads its PHPMailer only in wp_mail(), and SMTP only when it
// creates the mailer itself
if (\defined('ABSPATH')) {
    require_once ABSPATH . 'wp-includes/PHPMailer/PHPMailer.php';
    require_once ABSPATH . 'wp-includes/PHPMailer/SMTP.php';
    require_once ABSPATH . 'wp-includes/PHPMailer/Exception.php';
    require_once ABSPATH . 'wp-includes/class-wp-phpmailer.php';
}

class PhpMailer extends \WP_PHPMailer
{
    private ?TransportInterface $transport = null;

    public function setTransport(TransportInterface $transport): void
    {
        $this->transport = $transport;
        $this->Mailer = $transport->getName();
    }

    /**
     * wp_mail() calls this for each email. PHPMailer builds the header for the
     * mailer named here: for "mail" without To and Subject, and with Bcc.
     */
    public function isMail(): void
    {
        if ($this->transport === null) {
            parent::isMail();

            return;
        }

        $this->Mailer = $this->transport->getName();
    }

    public function setLastMessageId(string $messageId): void
    {
        $this->lastMessageID = $messageId;
    }

    public function postSend(): bool
    {
        if ($this->transport !== null) {
            try {
                $this->transport->send($this);
            } catch (\Throwable $e) {
                $this->setError($e->getMessage());
                $this->edebug($e->getMessage());

                // The only exception that wp_mail() catches
                throw $e instanceof PhpMailerException ? $e : new PhpMailerException($e->getMessage(), $e->getCode(), $e);
            }

            return true;
        }

        return parent::postSend();
    }

    /**
     * Expose parent's postSend() for transports that delegate
     * to PHPMailer's built-in mailers (SMTP, mail, sendmail).
     */
    public function nativePostSend(): bool
    {
        return parent::postSend();
    }
}
