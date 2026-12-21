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

namespace WPPack\Component\Database\Driver;

/**
 * A driver that repeats a whole transaction when it conflicts with another.
 *
 * Engines with optimistic concurrency control report a conflict at COMMIT at
 * the latest, and only the code that made the changes can make them again.
 */
interface TransactionRetryInterface
{
    /**
     * Run the callback inside a transaction, again after each conflict up to
     * the limit of the driver. Not to be called inside an open transaction:
     * what came before the callback would be lost (Connection::transactional()
     * runs the callback once there).
     *
     * @template T
     *
     * @param callable(static): T $callback
     *
     * @return T
     */
    public function transaction(callable $callback): mixed;
}
