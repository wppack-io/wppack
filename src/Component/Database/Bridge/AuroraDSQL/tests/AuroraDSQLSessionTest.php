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

namespace WPPack\Component\Database\Bridge\AuroraDSQL\Tests;

use AsyncAws\Core\Credentials\Credentials;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Database\Bridge\AuroraDSQL\AuroraDSQLDriver;
use WPPack\Component\Database\Connection;
use WPPack\Component\Database\Exception\DriverException;

/**
 * Sessions that end, and transactions that conflict.
 */
final class AuroraDSQLSessionTest extends TestCase
{
    use DSQLProxyTrait;

    private const CONFLICT = 'ERROR:  change conflicts with another transaction (OC000)';

    private AuroraDSQLDriver $driver;

    protected function setUp(): void
    {
        $this->driver = $this->connectToProxy(credentials: new Credentials('AKIDEXAMPLE', 'example'));
        $this->driver->executeStatement('DROP TABLE IF EXISTS session_test');
        $this->driver->executeStatement('CREATE TABLE session_test (id bigint PRIMARY KEY)');
    }

    protected function tearDown(): void
    {
        if (isset($this->driver)) {
            $this->driver->executeStatement('DROP TABLE IF EXISTS session_test');
            $this->driver->close();
        }
    }

    #[Test]
    public function aTransactionBeginsInANewSessionWhenTheOldOneIsAboutToEnd(): void
    {
        $session = $this->age();

        $this->driver->beginTransaction();
        self::assertNotSame($session, $this->driver->getNativeConnection());

        // From here on the transaction depends on the session.
        $session = $this->age();
        $this->driver->executeStatement('INSERT INTO session_test VALUES (1)');
        $this->driver->prepare('SELECT 1')->executeQuery([]);
        self::assertSame($session, $this->driver->getNativeConnection());

        $this->driver->commit();
        self::assertSame([1], $this->ids());
    }

    #[Test]
    public function aStatementIsPreparedInANewSessionWhenTheOldOneIsAboutToEnd(): void
    {
        $session = $this->age();

        $statement = $this->driver->prepare('SELECT 1 AS one');

        self::assertNotSame($session, $this->driver->getNativeConnection());
        self::assertSame(1, (int) $statement->executeQuery([])->fetchOne());
    }

    #[Test]
    public function transactionalRepeatsTheCallbackAfterAConflict(): void
    {
        $runs = 0;
        $connection = new Connection($this->driver);

        $result = $connection->transactional(function (Connection $inner) use ($connection, &$runs): string {
            self::assertSame($connection, $inner);
            $inner->executeStatement('INSERT INTO session_test VALUES (?)', [++$runs]);
            if ($runs === 1) {
                throw new DriverException(self::CONFLICT);
            }

            return 'done';
        });

        self::assertSame('done', $result);
        self::assertSame(2, $runs);
        self::assertSame([2], $this->ids());
    }

    #[Test]
    public function nothingIsRepeatedInsideAnOpenTransaction(): void
    {
        $runs = 0;
        $this->driver->executeStatement('BEGIN');

        try {
            (new Connection($this->driver))->transactional(function () use (&$runs): never {
                ++$runs;
                throw new DriverException(self::CONFLICT);
            });
        } catch (DriverException $e) {
            self::assertSame(self::CONFLICT, $e->getMessage());
        }

        self::assertSame(1, $runs);
    }

    #[Test]
    public function insideAnOpenTransactionTheCallerEndsIt(): void
    {
        $this->driver->executeStatement('BEGIN');
        $this->driver->executeStatement('INSERT INTO session_test VALUES (1)');

        $connection = new Connection($this->driver);
        self::assertSame('done', $connection->transactional(static function (Connection $inner): string {
            $inner->executeStatement('INSERT INTO session_test VALUES (2)');

            return 'done';
        }));

        try {
            $connection->transactional(static fn(): never => throw new \RuntimeException('failed'));
        } catch (\RuntimeException) {
        }

        // Neither committed nor rolled back: the caller's ROLLBACK undoes both
        $this->driver->executeStatement('ROLLBACK');
        self::assertSame([], $this->ids());
    }

    private function age(): mixed
    {
        (new \ReflectionProperty(AuroraDSQLDriver::class, 'connectedAt'))->setValue($this->driver, time() - 3360);

        return $this->driver->getNativeConnection();
    }

    /**
     * @return list<int>
     */
    private function ids(): array
    {
        return array_map(
            static fn(array $row): int => (int) $row['id'],
            $this->driver->executeQuery('SELECT id FROM session_test ORDER BY id')->fetchAllAssociative(),
        );
    }
}
