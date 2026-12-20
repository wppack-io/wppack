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

namespace WPPack\Component\Database\Bridge\MySQLDataApi\Tests;

use AsyncAws\RdsDataService\RdsDataServiceClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Database\Bridge\MySQLDataApi\MySQLDataApiDriver;
use WPPack\Component\Database\Connection;
use WPPack\Component\Database\Exception\DriverException;
use WPPack\Tests\Support\AwsEmulatorTrait;

/**
 * Covers the Data API protocol. The emulator's SQL engine knows only a
 * subset of Aurora's SQL, so the dialect is left to the native driver tests.
 */
#[CoversClass(MySQLDataApiDriver::class)]
final class MySQLDataApiDriverEmulatorTest extends TestCase
{
    use AwsEmulatorTrait;

    private const CLUSTER = 'wppack-mysql-data-api';

    private static string $secretArn = '';

    private MySQLDataApiDriver $driver;
    private string $table;

    protected function setUp(): void
    {
        $client = self::awsClient(RdsDataServiceClient::class);

        if (self::$secretArn === '') {
            self::$secretArn = self::dataApiCluster(self::CLUSTER, 'aurora-mysql');
        }

        $this->driver = new MySQLDataApiDriver(
            $client,
            'arn:aws:rds:us-east-1:000000000000:cluster:' . self::CLUSTER,
            self::$secretArn,
            'wppack',
        );

        for ($deadline = time() + 60; ; sleep(1)) {
            try {
                $this->driver->executeQuery('SELECT 1 AS one');
                break;
            } catch (DriverException $e) {
                if (time() > $deadline) {
                    throw $e;
                }
            }
        }

        $this->table = str_replace('-', '_', self::uniqueName('t'));
        $this->driver->executeStatement("CREATE TABLE {$this->table} (id bigint NOT NULL AUTO_INCREMENT PRIMARY KEY, name varchar(191), score double)");
    }

    #[Test]
    public function valuesRoundTripByType(): void
    {
        self::assertSame(2, $this->driver->executeStatement(
            "INSERT INTO {$this->table} (name, score) VALUES (?, ?), (?, ?)",
            ['\u{65e5}\u{672c}\u{8a9e}', 1.5, null, 2.0],
        ));

        self::assertSame(
            [['id' => 1, 'name' => '\u{65e5}\u{672c}\u{8a9e}', 'score' => 1.5], ['id' => 2, 'name' => null, 'score' => 2.0]],
            $this->driver->executeQuery("SELECT id, name, score FROM {$this->table} WHERE id < ? ORDER BY id", [10])->fetchAllAssociative(),
        );
    }

    #[Test]
    public function questionMarkInALiteralIsNotAPlaceholder(): void
    {
        $this->driver->executeStatement("INSERT INTO {$this->table} (name, score) VALUES ('what?', ?)", [1.0]);

        self::assertSame('what?', $this->driver->executeQuery("SELECT name FROM {$this->table}")->fetchOne());
    }

    #[Test]
    public function transactionIsCommittedOrRolledBack(): void
    {
        $insert = "INSERT INTO {$this->table} (name) VALUES (?)";
        $count = fn(): int => (int) $this->driver->executeQuery("SELECT COUNT(*) AS n FROM {$this->table}")->fetchOne();

        $this->driver->beginTransaction();
        self::assertTrue($this->driver->inTransaction());
        $this->driver->executeStatement($insert, ['a']);
        $this->driver->rollBack();
        self::assertFalse($this->driver->inTransaction());
        self::assertSame(0, $count());

        $this->driver->beginTransaction();
        $this->driver->executeStatement($insert, ['b']);
        $this->driver->commit();
        self::assertSame(1, $count());
    }

    #[Test]
    public function aTransactionBegunBySqlUsesTheTransactionApi(): void
    {
        $insert = "INSERT INTO {$this->table} (name) VALUES (?)";
        $count = fn(): int => (int) $this->driver->executeQuery("SELECT COUNT(*) AS n FROM {$this->table}")->fetchOne();

        // Each call has a session of its own: without the API it would end here
        $this->driver->executeStatement('START TRANSACTION');
        self::assertTrue($this->driver->inTransaction());
        $this->driver->executeStatement($insert, ['a']);
        $this->driver->executeStatement('ROLLBACK');
        self::assertFalse($this->driver->inTransaction());
        self::assertSame(0, $count());

        // transactional() joins it, and the caller's COMMIT saves the row
        $connection = new Connection($this->driver);
        $connection->executeStatement('START TRANSACTION');
        $connection->transactional(static fn(Connection $inner): int => $inner->executeStatement($insert, ['b']));
        self::assertTrue($this->driver->inTransaction());
        $connection->executeStatement('COMMIT');
        self::assertSame(1, $count());

        // Outside a transaction COMMIT does nothing
        $this->driver->executeStatement('COMMIT');
        self::assertFalse($this->driver->inTransaction());
    }

    #[Test]
    public function aBeginInsideATransactionCommitsItFirstAsMySqlDoes(): void
    {
        $insert = "INSERT INTO {$this->table} (name) VALUES (?)";

        $this->driver->executeStatement('START TRANSACTION');
        $this->driver->executeStatement($insert, ['kept']);
        $this->driver->executeStatement('/* app */ START TRANSACTION');
        $this->driver->executeStatement($insert, ['undone']);
        $this->driver->executeStatement('ROLLBACK');

        self::assertSame(['kept'], $this->driver->executeQuery("SELECT name FROM {$this->table}")->fetchFirstColumn());
    }

    #[Test]
    public function aTransactionThatFailsToEndIsLeft(): void
    {
        $this->driver->beginTransaction();
        // As when the transaction timed out
        (new \ReflectionProperty($this->driver, 'transactionId'))->setValue($this->driver, 'gone');

        try {
            $this->driver->commit();
            self::fail('The COMMIT should have failed.');
        } catch (DriverException) {
        }

        self::assertFalse($this->driver->inTransaction());
        self::assertSame(1, (int) $this->driver->executeQuery('SELECT 1 AS one')->fetchOne());
    }

    #[Test]
    public function errorsAreDriverExceptions(): void
    {
        try {
            $this->driver->executeQuery('SELECT * FROM not_there');
            self::fail('The query did not throw.');
        } catch (DriverException $e) {
            self::assertStringContainsString('not_there', $e->getMessage());
        }

        $broken = new MySQLDataApiDriver(
            self::awsClient(RdsDataServiceClient::class),
            'arn:aws:rds:us-east-1:000000000000:cluster:not-there',
            self::$secretArn,
            'wppack',
        );
        $this->expectException(DriverException::class);
        $broken->beginTransaction();
    }

    #[Test]
    public function lastInsertIdIsTheGeneratedKeyOfTheLastInsert(): void
    {
        self::assertSame(0, $this->driver->lastInsertId());

        $this->driver->executeStatement("INSERT INTO {$this->table} (name) VALUES (?)", ['a']);
        self::assertSame(1, $this->driver->lastInsertId());

        $this->driver->executeStatement("INSERT INTO {$this->table} (name) VALUES (?)", ['b']);
        self::assertSame(2, $this->driver->lastInsertId());
        $this->driver->executeQuery("SELECT name FROM {$this->table}");
        self::assertSame(2, $this->driver->lastInsertId());
    }
}
