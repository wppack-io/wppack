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

namespace WPPack\Component\Database\Bridge\AuroraDSQL;

use WPPack\Component\Database\Exception\DriverException;

/**
 * MySQL's named locks, kept in a table, as Aurora DSQL has no locks that
 * outlive a transaction.
 *
 * They are released when the driver is closed or PHP ends. Those of a process
 * that was killed last for as long as a session of DSQL can, 60 minutes.
 *
 * @internal
 */
final class NamedLocks
{
    public const TABLE = '_wppack_locks';

    private const CREATE = 'CREATE TABLE IF NOT EXISTS ' . self::TABLE
        . ' (lock_name varchar(255) PRIMARY KEY, owner bigint NOT NULL, expires_at timestamptz NOT NULL)';

    /** @var array<string, int> how often each lock is held, as MySQL counts them */
    private array $held = [];

    private bool $releasesAtEnd = false;

    /**
     * @param \Closure(string, list<mixed>): list<array<string, mixed>> $execute runs a statement outside any transaction
     * @param int                                                       $owner   the ID of the connection
     */
    public function __construct(
        private readonly \Closure $execute,
        private readonly int $owner,
    ) {}

    /**
     * @return int|null what the function returns in MySQL
     */
    public function call(string $function, ?string $name): ?int
    {
        // MySQL ignores the case of a name
        $name = $name === null ? null : mb_strtolower($name);

        return match (true) {
            $function === 'RELEASE_ALL_LOCKS' => $this->releaseAll(),
            $name === null => null,
            $function === 'GET_LOCK' => $this->acquire($name),
            $function === 'RELEASE_LOCK' => $this->release($name),
            $function === 'IS_FREE_LOCK' => $this->owner($name) === null ? 1 : 0,
            default => $this->owner($name),
        };
    }

    public function releaseAll(): int
    {
        if ($this->held === []) {
            return 0;
        }

        $count = array_sum($this->held);
        ($this->execute)('DELETE FROM ' . self::TABLE . ' WHERE owner = ?', [$this->owner]);
        $this->held = [];

        return $count;
    }

    private function acquire(string $name): int
    {
        // Taken over from an owner that is gone, not from one that is not
        $rows = $this->rows(
            'INSERT INTO ' . self::TABLE . " AS l (lock_name, owner, expires_at) VALUES (?, ?, now() + interval '60 minutes') "
            . 'ON CONFLICT (lock_name) DO UPDATE SET owner = EXCLUDED.owner, expires_at = EXCLUDED.expires_at '
            . 'WHERE l.owner = EXCLUDED.owner OR l.expires_at < now() RETURNING owner',
            [$name, $this->owner],
            true,
        );
        if ($rows === []) {
            return 0;
        }

        $this->held[$name] = ($this->held[$name] ?? 0) + 1;
        $this->releaseAtEnd();

        return 1;
    }

    private function release(string $name): ?int
    {
        if (!isset($this->held[$name])) {
            return $this->owner($name) === null ? null : 0;
        }

        if ($this->held[$name] === 1) {
            $this->rows('DELETE FROM ' . self::TABLE . ' WHERE lock_name = ? AND owner = ?', [$name, $this->owner]);
            unset($this->held[$name]);
        } else {
            --$this->held[$name];
        }

        return 1;
    }

    private function owner(string $name): ?int
    {
        $rows = $this->rows('SELECT owner FROM ' . self::TABLE . ' WHERE lock_name = ? AND expires_at >= now()', [$name]);

        return isset($rows[0]) ? (int) $rows[0]['owner'] : null;
    }

    /**
     * @param list<mixed> $params
     *
     * @return list<array<string, mixed>>
     */
    private function rows(string $sql, array $params, bool $creates = false): array
    {
        try {
            return ($this->execute)($sql, $params);
        } catch (DriverException $e) {
            if (!str_contains($e->getMessage(), 'relation "' . self::TABLE . '" does not exist')) {
                throw $e;
            }
        }

        // No lock has been taken yet
        if (!$creates) {
            return [];
        }

        ($this->execute)(self::CREATE, []);

        return ($this->execute)($sql, $params);
    }

    /**
     * A fatal error ends PHP without closing the driver.
     */
    private function releaseAtEnd(): void
    {
        if ($this->releasesAtEnd) {
            return;
        }
        $this->releasesAtEnd = true;

        $locks = \WeakReference::create($this);
        register_shutdown_function(static function () use ($locks): void {
            try {
                $locks->get()?->releaseAll();
            } catch (\Throwable) {
                // They expire
            }
        });
    }
}
