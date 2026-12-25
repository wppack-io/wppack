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
 * A driver of an engine whose transactions differ from MySQL's, for code that
 * is written for MySQL: $wpdb runs its statements through this.
 *
 * In MySQL a statement that fails within a transaction is undone alone, and
 * what came before it can still be committed.
 */
interface MySQLTransactionInterface
{
    /**
     * Runs a statement as MySQL does within the transaction that is open, if any.
     *
     * @template T
     *
     * @param string        $sql       the statement as it was written for MySQL
     * @param \Closure(): T $statement runs what it was translated to
     *
     * @return T
     */
    public function runAsMySQL(string $sql, \Closure $statement): mixed;
}
