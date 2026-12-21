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
     * SQLite makes the table again to change NOT NULL or a DEFAULT, and keeps
     * the rows, the indexes, the triggers and the counter of AUTOINCREMENT.
     */
    #[Test]
    public function notNullAndDefaultsAreChanged(): void
    {
        $this->withTables(['m' => "id int NOT NULL AUTO_INCREMENT, a varchar(10) NOT NULL DEFAULT 'x', b int, changed timestamp NOT NULL DEFAULT '2000-01-01 00:00:00' ON UPDATE CURRENT_TIMESTAMP, PRIMARY KEY (id), KEY a (a)"], function (\wpdb $wpdb): void {
            $this->execute($wpdb, "INSERT INTO wpt_d_m (a, b) VALUES ('p', 1), ('q', NULL), ('r', 3)");
            $this->execute($wpdb, 'DELETE FROM wpt_d_m WHERE id = 3');

            $this->execute($wpdb, 'ALTER TABLE wpt_d_m MODIFY a varchar(20) NULL');
            $this->execute($wpdb, 'ALTER TABLE wpt_d_m CHANGE b c int NOT NULL DEFAULT 7');
            $this->execute($wpdb, 'ALTER TABLE wpt_d_m ALTER COLUMN a SET DEFAULT \'y\'');

            self::assertSame([
                ['id', 'int', 'NO', 'PRI', null, 'auto_increment'],
                ['a', 'varchar(20)', 'YES', 'MUL', 'y', ''],
                ['c', 'int', 'NO', '', '7', ''],
                ['changed', 'timestamp', 'NO', '', '2000-01-01 00:00:00', 'on update CURRENT_TIMESTAMP'],
            ], $wpdb->get_results('DESCRIBE wpt_d_m', ARRAY_N), $wpdb->last_error);

            // The NULL of b is the zero of the type, as MySQL fills it
            self::assertSame([['1', 'p', '1'], ['2', 'q', '0']], $wpdb->get_results('SELECT id, a, c FROM wpt_d_m ORDER BY id', ARRAY_N));
            $this->execute($wpdb, 'INSERT INTO wpt_d_m (a) VALUES (NULL)');
            self::assertSame(4, $wpdb->insert_id, 'the counter goes on');
            $this->execute($wpdb, 'UPDATE wpt_d_m SET c = 5 WHERE id = 1');
            self::assertNotSame('2000-01-01 00:00:00', $wpdb->get_var('SELECT changed FROM wpt_d_m WHERE id = 1'), 'the trigger is kept');

            $this->execute($wpdb, 'ALTER TABLE wpt_d_m ALTER COLUMN a DROP DEFAULT');
            self::assertNull($wpdb->get_row('DESCRIBE wpt_d_m a', ARRAY_N)[4] ?? null);
        });
    }

    #[Test]
    public function aTableThatAViewReadsIsMadeAgainWithItsKeys(): void
    {
        $this->withTables(['v' => 'id int NOT NULL AUTO_INCREMENT, name varchar(20) NOT NULL, note text, PRIMARY KEY (id), UNIQUE KEY name (name)'], function (\wpdb $wpdb): void {
            $this->execute($wpdb, 'CREATE VIEW wpt_d_v_view AS SELECT id, note FROM wpt_d_v');

            try {
                $this->execute($wpdb, "INSERT INTO wpt_d_v (name, note) VALUES ('a', 'x'), ('b', NULL)");
                $this->execute($wpdb, 'ALTER TABLE wpt_d_v MODIFY note text NOT NULL');
                // MySQL ignores the case of a column's name.
                $this->execute($wpdb, 'ALTER TABLE wpt_d_v CHANGE NAME title varchar(30) NULL');

                self::assertSame([['1', 'x'], ['2', '']], $wpdb->get_results('SELECT id, note FROM wpt_d_v_view ORDER BY id', ARRAY_N));
                $this->execute($wpdb, "INSERT INTO wpt_d_v (title, note) VALUES ('c', '')");
                $wpdb->suppress_errors(true);
                self::assertFalse($wpdb->query("INSERT INTO wpt_d_v (title, note) VALUES ('a', '')"), 'the unique key is on the column');
                $wpdb->suppress_errors(false);
            } finally {
                $wpdb->query('DROP VIEW IF EXISTS wpt_d_v_view');
            }
        });
    }

    #[Test]
    public function aChangeThatMakesTheTableAgainStandsAlone(): void
    {
        $this->withTables(['n' => 'id int NOT NULL, a varchar(10), PRIMARY KEY (id)'], function (\wpdb $wpdb): void {
            $wpdb->suppress_errors(true);
            self::assertFalse($wpdb->query('ALTER TABLE wpt_d_n ADD COLUMN b int, MODIFY a varchar(10) NOT NULL'));
            self::assertStringContainsString('ALTER TABLE of its own', $wpdb->last_error);
            $wpdb->suppress_errors(false);
        });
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
}
