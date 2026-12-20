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

namespace WPPack\Component\Database\Bridge\Sqlite\Tests;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Database\Bridge\Sqlite\SqliteDriver;
use WPPack\Component\Database\Connection;
use WPPack\Component\Database\Exception\QueryException;

/**
 * Integration tests for Connection + SqliteDriver with real prepared statements.
 */
final class SqliteConnectionTest extends TestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        $driver = new SqliteDriver(':memory:');
        $this->connection = new Connection($driver);
        $this->connection->executeStatement('CREATE TABLE test (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, score REAL)');
    }

    #[Test]
    public function insertAndFetchWithPreparedStatements(): void
    {
        $this->connection->executeStatement('INSERT INTO test (name, score) VALUES (?, ?)', ['Alice', 95.5]);
        $this->connection->executeStatement('INSERT INTO test (name, score) VALUES (?, ?)', ['Bob', 88.0]);

        $rows = $this->connection->fetchAllAssociative('SELECT * FROM test ORDER BY id');

        self::assertCount(2, $rows);
        self::assertSame('Alice', $rows[0]['name']);
        self::assertSame('Bob', $rows[1]['name']);
    }

    #[Test]
    public function fetchAssociativeWithParams(): void
    {
        $this->connection->executeStatement('INSERT INTO test (name) VALUES (?)', ['Charlie']);

        $row = $this->connection->fetchAssociative('SELECT * FROM test WHERE name = ?', ['Charlie']);

        self::assertNotNull($row);
        self::assertSame('Charlie', $row['name']);
    }

    #[Test]
    public function fetchOneWithParams(): void
    {
        $this->connection->executeStatement('INSERT INTO test (name) VALUES (?)', ['Dave']);
        $this->connection->executeStatement('INSERT INTO test (name) VALUES (?)', ['Eve']);

        $count = $this->connection->fetchOne('SELECT COUNT(*) FROM test WHERE name LIKE ?', ['D%']);

        self::assertSame(1, (int) $count);
    }

    #[Test]
    public function fetchFirstColumnWithParams(): void
    {
        $this->connection->executeStatement('INSERT INTO test (name, score) VALUES (?, ?)', ['Alice', 95.5]);
        $this->connection->executeStatement('INSERT INTO test (name, score) VALUES (?, ?)', ['Bob', 88.0]);
        $this->connection->executeStatement('INSERT INTO test (name, score) VALUES (?, ?)', ['Charlie', 72.0]);

        $names = $this->connection->fetchFirstColumn('SELECT name FROM test WHERE score > ? ORDER BY name', [80.0]);

        self::assertSame(['Alice', 'Bob'], $names);
    }

    #[Test]
    public function preparedStatementReuse(): void
    {
        $stmt = $this->connection->prepare('INSERT INTO test (name, score) VALUES (?, ?)');
        $stmt->executeStatement(['Alice', 95.5]);
        $stmt->executeStatement(['Bob', 88.0]);
        $stmt->executeStatement(['Charlie', 72.0]);
        $stmt->close();

        $count = $this->connection->fetchOne('SELECT COUNT(*) FROM test');

        self::assertSame(3, (int) $count);
    }

    #[Test]
    public function preparedStatementWithBindValue(): void
    {
        $stmt = $this->connection->prepare('INSERT INTO test (name) VALUES (?)');
        $stmt->bindValue(1, 'Frank');
        $stmt->executeStatement();
        $stmt->close();

        self::assertSame('Frank', $this->connection->fetchOne('SELECT name FROM test'));
    }

    #[Test]
    public function transactionalCommitsOnSuccess(): void
    {
        $result = $this->connection->transactional(function (Connection $conn) {
            $conn->executeStatement('INSERT INTO test (name) VALUES (?)', ['Grace']);

            return 'ok';
        });

        self::assertSame('ok', $result);
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM test'));
    }

    #[Test]
    public function transactionalRollsBackOnException(): void
    {
        try {
            $this->connection->transactional(function (Connection $conn) {
                $conn->executeStatement('INSERT INTO test (name) VALUES (?)', ['Heidi']);

                throw new \RuntimeException('fail');
            });
        } catch (\RuntimeException) {
        }

        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM test'));
    }

    #[Test]
    public function aNestedTransactionalIsPartOfTheOuterTransaction(): void
    {
        $this->connection->beginTransaction();
        $this->connection->executeStatement('INSERT INTO test (name) VALUES (?)', ['outer']);

        $this->connection->transactional(static fn(Connection $conn): int => $conn->executeStatement('INSERT INTO test (name) VALUES (?)', ['inner']));
        self::assertTrue($this->connection->inTransaction());

        try {
            $this->connection->transactional(static fn(): never => throw new \RuntimeException('fail'));
        } catch (\RuntimeException) {
        }

        // Still open: the caller's ROLLBACK undoes both rows
        self::assertTrue($this->connection->inTransaction());
        $this->connection->rollBack();
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM test'));
    }

    #[Test]
    public function transactionalJoinsATransactionBegunBySql(): void
    {
        $this->connection->executeStatement('BEGIN');
        self::assertTrue($this->connection->inTransaction());

        $this->connection->transactional(static fn(Connection $conn): int => $conn->executeStatement('INSERT INTO test (name) VALUES (?)', ['inner']));

        $this->connection->executeStatement('ROLLBACK');
        self::assertFalse($this->connection->inTransaction());
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM test'));
    }

    #[Test]
    public function aTransactionEndsEitherWayWhicheverWayItBegan(): void
    {
        $count = fn(): int => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM test');

        // Begun by SQL behind a comment, committed by the API
        $this->connection->executeStatement('/* app */ BEGIN');
        $this->connection->executeStatement('INSERT INTO test (name) VALUES (?)', ['a']);
        $this->connection->commit();
        self::assertFalse($this->connection->inTransaction());

        // Begun by the API, committed by SQL: PDO knows, so the next begins
        $this->connection->beginTransaction();
        $this->connection->executeStatement('INSERT INTO test (name) VALUES (?)', ['b']);
        $this->connection->executeQuery('COMMIT');
        self::assertFalse($this->connection->inTransaction());
        $this->connection->beginTransaction();
        $this->connection->rollBack();

        // A failed statement leaves no transaction open behind it
        try {
            $this->connection->executeStatement('INSERT INTO nosuch VALUES (1)');
            self::fail('The INSERT should have failed.');
        } catch (QueryException) {
        }
        $this->connection->executeStatement('INSERT INTO test (name) VALUES (?)', ['c']);
        self::assertFalse($this->connection->inTransaction());
        $this->connection->beginTransaction();
        $this->connection->rollBack();
        self::assertSame(3, $count());
    }

    #[Test]
    public function aSavepointOutsideATransactionKeepsNothingOpen(): void
    {
        $this->connection->executeStatement('SAVEPOINT a');
        $this->connection->executeStatement('INSERT INTO test (name) VALUES (?)', ['a']);

        self::assertFalse($this->connection->inTransaction());
        // SQLite would refuse it inside a transaction
        $this->connection->beginTransaction();
        $this->connection->rollBack();
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM test'));
    }

    #[Test]
    public function lastInsertId(): void
    {
        $this->connection->executeStatement('INSERT INTO test (name) VALUES (?)', ['Ivan']);

        self::assertSame(1, $this->connection->getDriver()->lastInsertId());
    }

    #[Test]
    public function quoteIdentifierUsesSqlitePlatform(): void
    {
        // SQLite uses double-quotes for identifiers
        self::assertSame('"test"', $this->connection->quoteIdentifier('test'));
    }

    #[Test]
    public function queryTranslatorIsAvailable(): void
    {
        $translator = $this->connection->getDriver()->getQueryTranslator();

        self::assertInstanceOf(
            \WPPack\Component\Database\Bridge\Sqlite\Translator\SqliteQueryTranslator::class,
            $translator,
        );
    }
}
