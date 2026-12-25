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

namespace WPPack\Component\Messenger\Exception;

use WPPack\Component\Messenger\Envelope;

class HandlerFailedException extends \RuntimeException implements ExceptionInterface
{
    /** @var list<\Throwable> */
    private readonly array $exceptions;

    /**
     * @param list<\Throwable> $exceptions
     */
    public function __construct(
        private readonly Envelope $envelope,
        array $exceptions,
    ) {
        $this->exceptions = $exceptions;

        $message = sprintf(
            'Handling "%s" failed: %d handler(s) threw exceptions. %s',
            $envelope->getMessage()::class,
            count($exceptions),
            implode(' ', array_map(static fn(\Throwable $exception): string => $exception->getMessage(), $exceptions)),
        );

        parent::__construct($message, 0, $exceptions[0] ?? null);
    }

    public function getEnvelope(): Envelope
    {
        return $this->envelope;
    }

    /**
     * @return list<\Throwable>
     */
    public function getExceptions(): array
    {
        return $this->exceptions;
    }
}
