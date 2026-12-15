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

namespace WPPack\Component\HttpFoundation\Exception;

class HttpException extends \RuntimeException implements ExceptionInterface
{
    /**
     * @param int<100, 599> $statusCode
     */
    public function __construct(
        string $message = '',
        private readonly int $statusCode = 500,
        private readonly string $errorCode = 'http_error',
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * @return int<100, 599>
     */
    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }
}
