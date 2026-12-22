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
use WPPack\Component\Database\Bridge\Sqlite\SchemaReader\SqliteSchemaReader;
use WPPack\Component\Database\Bridge\Sqlite\SqliteDriver;
use WPPack\Component\Database\DatabaseManager;
use WPPack\Component\Database\Tests\MySQLDialectTestTrait;
use WPPack\Component\Database\Tests\WpdbIntegrationTestTrait;
use WPPack\Component\Database\WPPackWpdb;

/**
 * WPPackWpdb integration tests with SQLite driver and SqliteQueryTranslator.
 *
 * Activates only when DATABASE_DSN selects the SQLite engine. The DSN path
 * is ignored — every test runs against a fresh ':memory:' database because
 * `createWordPressTables()` uses `CREATE TABLE IF NOT EXISTS` (idempotent)
 * and shared file-backed DBs let data leak across tests.
 */
final class SqliteWpdbIntegrationTest extends TestCase
{
    use MySQLDialectTestTrait;
    use WpdbIntegrationTestTrait;

    private WPPackWpdb $testWpdb;
    private SqliteDriver $driver;
    private ?\wpdb $originalWpdb = null;
    private ?string $originalTablePrefix = null;

    /**
     * SQLite keeps the types that MySQL was given.
     *
     * @return list<list<string|null>>
     */
    protected function describedShape(): array
    {
        return [
            ['id', 'bigint(20) unsigned', 'NO', 'PRI', null, 'auto_increment'],
            ['slug', 'varchar(200)', 'NO', 'UNI', "it's", ''],
            ['body', 'longtext', 'NO', 'MUL', null, ''],
            ['flag', 'tinyint(1)', 'YES', '', '1', ''],
            ['at', 'datetime', 'NO', 'MUL', '0000-00-00 00:00:00', ''],
            ['price', 'decimal(10,2)', 'YES', '', null, ''],
        ];
    }

    /**
     * SQLite, as MySQL, undoes the failed statement only.
     */
    protected function failedStatementAbortsTransaction(): bool
    {
        return false;
    }

    /**
     * As by the _ci collations of WordPress's tables, unless the column is
     * binary or of a _bin collation.
     */
    #[Test]
    public function textIsComparedWithoutItsCase(): void
    {
        $this->withTables(['ci' => 'id int NOT NULL AUTO_INCREMENT, name varchar(20) NOT NULL, code varchar(20) COLLATE utf8mb4_bin, PRIMARY KEY (id), UNIQUE KEY name (name)'], function (\wpdb $wpdb): void {
            $this->execute($wpdb, "INSERT INTO wpt_d_ci (name, code) VALUES ('Foo', 'Ab'), ('bar', 'ab')");
            $this->execute($wpdb, "INSERT INTO wpt_d_ci (name, code) VALUES ('foo', 'x') ON DUPLICATE KEY UPDATE code = VALUES(code)");

            self::assertSame('2', $wpdb->get_var('SELECT COUNT(*) FROM wpt_d_ci'));
            self::assertSame('x', $wpdb->get_var("SELECT code FROM wpt_d_ci WHERE name = 'FOO'"));
            self::assertSame(['bar', 'Foo'], $wpdb->get_col('SELECT name FROM wpt_d_ci ORDER BY name'));
            self::assertSame('0', $wpdb->get_var("SELECT COUNT(*) FROM wpt_d_ci WHERE code = 'AB'"));
            // Asked for, the case counts in a column without it as well.
            self::assertSame(['Foo'], $wpdb->get_col("SELECT name FROM wpt_d_ci WHERE name = BINARY 'Foo'"));
            self::assertSame(['Foo'], $wpdb->get_col($wpdb->prepare('SELECT name FROM wpt_d_ci WHERE name = BINARY %s', 'Foo')));
            self::assertSame([], $wpdb->get_col("SELECT name FROM wpt_d_ci WHERE name COLLATE utf8mb4_bin = 'FOO'"));
        });
    }

    #[Test]
    public function deleteFromTwoTablesReportsTheRowsDeletedFromBoth(): void
    {
        $this->withTables(self::PAIR, function (\wpdb $wpdb): void {
            $this->fillPair($wpdb);
            $this->execute($wpdb, 'INSERT INTO wpt_d_b (id) VALUES (3), (4), (5)');

            // MySQL counts the rows of both tables.
            self::assertSame(2, $this->execute($wpdb, 'DELETE a, b FROM wpt_d_a a JOIN wpt_d_b b ON a.id = b.id WHERE a.id = 2'));
            self::assertSame(2, $wpdb->rows_affected);
        });
    }

    protected function setUp(): void
    {
        $dsn = $_SERVER['DATABASE_DSN'] ?? $_ENV['DATABASE_DSN'] ?? '';

        if (!is_string($dsn) || !str_starts_with($dsn, 'sqlite:')) {
            self::markTestSkipped('Requires DATABASE_DSN=sqlite:... (got: ' . ($dsn === '' ? '(unset)' : $dsn) . ')');
        }

        $this->originalWpdb = $GLOBALS['wpdb'] ?? null;
        $this->originalTablePrefix = $GLOBALS['table_prefix'] ?? null;
        $GLOBALS['table_prefix'] = 'wpt_';

        $this->driver = new SqliteDriver(':memory:');
        $this->driver->connect();

        $this->testWpdb = new WPPackWpdb(
            writer: $this->driver,
            translator: $this->driver->getQueryTranslator(),
            dbname: 'test',
        );

        $this->createWordPressTables();
    }

    protected function tearDown(): void
    {
        if (isset($this->driver) && $this->driver->isConnected()) {
            $this->driver->close();
        }

        if ($this->originalWpdb !== null) {
            $GLOBALS['wpdb'] = $this->originalWpdb;
        }

        if ($this->originalTablePrefix !== null) {
            $GLOBALS['table_prefix'] = $this->originalTablePrefix;
        }
    }

    protected function getTestWpdb(): \wpdb
    {
        return $this->testWpdb;
    }

    /**
     * The export reads the schema through the drop-in, which translates it.
     */
    #[Test]
    public function schemaReaderWorksThroughTheDropIn(): void
    {
        $this->withTables(['export' => 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT, name varchar(20) NOT NULL, PRIMARY KEY (id)'], function (\wpdb $wpdb): void {
            $this->execute($wpdb, "INSERT INTO wpt_d_export (name) VALUES ('a')");
            $db = new DatabaseManager();
            $reader = new SqliteSchemaReader();

            self::assertContains('wpt_d_export', $reader->getTableNames($db));
            $schema = $reader->readTableSchema($db, 'wpt_d_export');
            self::assertSame(['id', 'name'], array_column($schema->columns, 'name'));
            self::assertSame(['id'], $schema->primaryKey);
            self::assertSame('auto_increment', $schema->columns[0]->extra);
            self::assertSame('a', iterator_to_array($reader->readRows($db, 'wpt_d_export', 10))[0][0]['name']);
        });
    }
}
