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

namespace WPPack\Component\Database\Bridge\PostgreSQLDataApi\Tests;

use AsyncAws\RdsDataService\RdsDataServiceClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Database\Bridge\PostgreSQL\PostgreSQLDriver;
use WPPack\Component\Database\Bridge\PostgreSQLDataApi\PostgreSQLDataApiDriver;
use WPPack\Component\Database\Connection;
use WPPack\Component\Database\Exception\DriverException;
use WPPack\Component\Database\WPPackWpdb;
use WPPack\Tests\Support\AwsEmulatorTrait;

/**
 * Covers the Data API protocol. The emulator's SQL engine knows only a
 * subset of Aurora's SQL, so the dialect is left to the native driver tests.
 */
#[CoversClass(PostgreSQLDataApiDriver::class)]
final class PostgreSQLDataApiDriverEmulatorTest extends TestCase
{
    use AwsEmulatorTrait;

    private const CLUSTER = 'wppack-postgresql-data-api';

    private static string $secretArn = '';

    private PostgreSQLDataApiDriver $driver;
    private string $table;

    protected function setUp(): void
    {
        $client = self::awsClient(RdsDataServiceClient::class);

        if (self::$secretArn === '') {
            self::$secretArn = self::dataApiCluster(self::CLUSTER, 'aurora-postgresql');
        }

        $this->driver = new PostgreSQLDataApiDriver(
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
        $this->driver->executeStatement("CREATE TABLE {$this->table} (id bigserial PRIMARY KEY, name varchar(191), score double precision)");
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
    public function nulBytesInTextAreKept(): void
    {
        $this->driver->executeStatement("INSERT INTO {$this->table} (name) VALUES (?)", ["a\0b"]);

        self::assertSame("a\0b", $this->driver->executeQuery("SELECT name FROM {$this->table}")->fetchOne());
    }

    #[Test]
    public function zeroDatesAreRestored(): void
    {
        $this->driver->executeStatement("ALTER TABLE {$this->table} ADD COLUMN at timestamp(0)");
        $this->driver->executeStatement("ALTER TABLE {$this->table} ADD COLUMN day date");
        $this->driver->executeStatement(
            "INSERT INTO {$this->table} (name, at, day) VALUES (?, CAST(? AS timestamp), CAST(? AS date)), ('x', '2026-12-24 01:02:03', '2026-12-24')",
            ['0001-01-01', '0000-00-00 00:00:00', '0000-00-00'],
        );

        self::assertSame(
            [
                // A text that looks like the stored form stays as it is
                ['name' => '0001-01-01', 'at' => '0000-00-00 00:00:00', 'day' => '0000-00-00'],
                ['name' => 'x', 'at' => '2026-12-24 01:02:03', 'day' => '2026-12-24'],
            ],
            $this->driver->executeQuery("SELECT name, at, day FROM {$this->table} ORDER BY id")->fetchAllAssociative(),
        );
    }

    #[Test]
    public function wpdbWritesDatesAndNumbersGivenAsStrings(): void
    {
        $this->driver->executeStatement("ALTER TABLE {$this->table} ADD COLUMN at timestamp(0)");
        // Its constructor takes the place of the global one
        $global = $GLOBALS['wpdb'];
        $wpdb = new WPPackWpdb(writer: $this->driver, translator: $this->driver->getQueryTranslator(), dbname: 'wppack');
        $GLOBALS['wpdb'] = $global;

        self::assertSame(1, $wpdb->insert($this->table, ['name' => '2026-12-24 00:00:00', 'score' => '1.5', 'at' => '0000-00-00 00:00:00']), $wpdb->last_error);
        self::assertSame(1, $wpdb->query($wpdb->prepare("UPDATE {$this->table} SET at = %s WHERE id = %s", '2026-12-24 01:02:03', '1')), $wpdb->last_error);
        self::assertSame(
            ['name' => '2026-12-24 00:00:00', 'at' => '2026-12-24 01:02:03'],
            $wpdb->get_row($wpdb->prepare("SELECT name, at FROM {$this->table} WHERE at > %s", '2026-01-01 00:00:00'), ARRAY_A),
        );
    }

    #[Test]
    public function insertReportsTheGeneratedIdOutsideOfATransaction(): void
    {
        $insert = \sprintf('INSERT INTO %s (name) VALUES (?), (?) RETURNING id AS "%s"', $this->table, PostgreSQLDriver::INSERT_ID_COLUMN);

        self::assertSame(2, $this->driver->executeStatement($insert, ['a', 'b']));
        self::assertSame(1, $this->driver->lastInsertId());
        self::assertSame(2, $this->driver->executeStatement($insert, ['c', 'd']));
        self::assertSame(3, $this->driver->lastInsertId());

        $this->driver->executeStatement("INSERT INTO {$this->table} (name) VALUES ('e')");
        self::assertSame(0, $this->driver->lastInsertId(), 'an ID that was not asked for is not known');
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
        $this->driver->executeStatement('BEGIN');
        self::assertTrue($this->driver->inTransaction());
        $this->driver->executeStatement($insert, ['a']);
        $this->driver->executeStatement('ROLLBACK');
        self::assertFalse($this->driver->inTransaction());
        self::assertSame(0, $count());

        // transactional() joins it, and the caller's COMMIT saves the row
        $connection = new Connection($this->driver);
        $connection->executeStatement('BEGIN');
        $connection->transactional(static fn(Connection $inner): int => $inner->executeStatement($insert, ['b']));
        self::assertTrue($this->driver->inTransaction());
        $connection->executeStatement('COMMIT');
        self::assertSame(1, $count());

        // Outside a transaction COMMIT does nothing
        $this->driver->executeStatement('COMMIT');
        self::assertFalse($this->driver->inTransaction());
    }

    #[Test]
    public function aBeginInsideATransactionIsIgnoredAsPostgreSqlDoes(): void
    {
        $insert = "INSERT INTO {$this->table} (name) VALUES (?)";

        $this->driver->executeStatement('BEGIN');
        $this->driver->executeStatement($insert, ['a']);
        $this->driver->executeStatement('BEGIN');
        $this->driver->executeStatement($insert, ['b']);
        $this->driver->executeStatement('ROLLBACK');

        self::assertSame(0, (int) $this->driver->executeQuery("SELECT COUNT(*) AS n FROM {$this->table}")->fetchOne());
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

        $broken = new PostgreSQLDataApiDriver(
            self::awsClient(RdsDataServiceClient::class),
            'arn:aws:rds:us-east-1:000000000000:cluster:not-there',
            self::$secretArn,
            'wppack',
        );
        $this->expectException(DriverException::class);
        $broken->beginTransaction();
    }
}
