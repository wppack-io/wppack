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

namespace WPPack\Component\Media\Exception;

class AttachmentException extends \RuntimeException implements ExceptionInterface
{
    /**
     * @param list<string> $wpErrorCodes
     * @param list<string> $wpErrorMessages
     */
    public function __construct(
        string $message = '',
        private readonly array $wpErrorCodes = [],
        private readonly array $wpErrorMessages = [],
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function fromWpError(\WP_Error $error): self
    {
        return new self(
            message: $error->get_error_message(),
            // WP_Error codes may be int or string; cast them so the
            // list<string> constructor contract holds. array_values()
            // normalises the messages to a list for the same contract.
            wpErrorCodes: array_map('strval', $error->get_error_codes()),
            wpErrorMessages: array_values($error->get_error_messages()),
        );
    }

    /**
     * @return list<string>
     */
    public function getWpErrorCodes(): array
    {
        return $this->wpErrorCodes;
    }

    /**
     * @return list<string>
     */
    public function getWpErrorMessages(): array
    {
        return $this->wpErrorMessages;
    }
}
