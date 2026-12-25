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

namespace WPPack\Component\Database\Bridge\PostgreSQL\Tests;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Database\Bridge\PostgreSQL\PostgreSQLDriver;
use WPPack\Component\Database\Bridge\PostgreSQL\SchemaReader\PostgreSQLSchemaReader;
use WPPack\Component\Database\DatabaseManager;
use WPPack\Component\Database\Tests\MySQLDialectTestTrait;
use WPPack\Component\Database\Tests\WpdbIntegrationTestTrait;
use WPPack\Component\Database\WPPackWpdb;
use WPPack\Component\Dsn\Dsn;

/**
 * WPPackWpdb integration tests with PostgreSQL driver and PostgreSQLQueryTranslator.
 *
 * Activates only when DATABASE_DSN selects the PostgreSQL engine. Connection
 * details (host, port, user, password, database) are parsed from the DSN.
 */
final class PostgreSQLWpdbIntegrationTest extends TestCase
{
    use MySQLDialectTestTrait;
    use WpdbIntegrationTestTrait;

    private WPPackWpdb $testWpdb;
    private PostgreSQLDriver $driver;
    private ?\wpdb $originalWpdb = null;
    private ?string $originalTablePrefix = null;

    protected function setUp(): void
    {
        $dsn = $_SERVER['DATABASE_DSN'] ?? $_ENV['DATABASE_DSN'] ?? '';

        if (!is_string($dsn) || !str_starts_with($dsn, 'pgsql:')) {
            self::markTestSkipped('Requires DATABASE_DSN=pgsql:... (got: ' . ($dsn === '' ? '(unset)' : $dsn) . ')');
        }

        $parsed = Dsn::fromString($dsn);

        $this->originalWpdb = $GLOBALS['wpdb'] ?? null;
        $this->originalTablePrefix = $GLOBALS['table_prefix'] ?? null;
        $GLOBALS['table_prefix'] = 'wpt_';

        $this->driver = new PostgreSQLDriver(
            host: $parsed->getHost() ?? '127.0.0.1',
            username: $parsed->getUser() ?? 'wppack',
            password: $parsed->getPassword() ?? '',
            database: ltrim($parsed->getPath() ?? '', '/') ?: 'wppack_test',
            port: $parsed->getPort() ?? 5432,
        );
        $this->driver->connect();

        $this->dropTestTables();

        $this->testWpdb = new WPPackWpdb(
            writer: $this->driver,
            translator: $this->driver->getQueryTranslator(),
            dbname: ltrim($parsed->getPath() ?? '', '/') ?: 'wppack_test',
        );

        $this->createWordPressTables();
    }

    protected function tearDown(): void
    {
        if (isset($this->driver) && $this->driver->isConnected()) {
            $this->dropTestTables();
            $this->driver->close();
        }

        if ($this->originalWpdb !== null) {
            $GLOBALS['wpdb'] = $this->originalWpdb;
        }

        if ($this->originalTablePrefix !== null) {
            $GLOBALS['table_prefix'] = $this->originalTablePrefix;
        }

        // The swapped-in wpdb seeded cache entries (users, options,
        // user_meta, cron) keyed to the temporary 'wpt_' prefix. Dropping
        // WP's in-memory caches keeps those stale rows from shadowing the
        // real 'wptests_' tables in subsequent tests.
        \wp_cache_flush();
    }

    protected function getTestWpdb(): \wpdb
    {
        return $this->testWpdb;
    }

    #[Test]
    public function temporaryTableHidesThePermanentOne(): void
    {
        $this->withTables(['t' => 'id int NOT NULL, PRIMARY KEY (id)'], function (\wpdb $wpdb): void {
            $this->execute($wpdb, 'INSERT INTO wpt_d_t (id) VALUES (1)');
            $this->execute($wpdb, 'CREATE TEMPORARY TABLE wpt_d_t (id int NOT NULL AUTO_INCREMENT, note varchar(10), PRIMARY KEY (id))');
            $this->execute($wpdb, "INSERT INTO wpt_d_t (note) VALUES ('a'), ('b')");
            self::assertSame('2', $wpdb->get_var('SELECT COUNT(*) FROM wpt_d_t'));
            $this->execute($wpdb, 'DROP TEMPORARY TABLE wpt_d_t');
            self::assertSame('1', $wpdb->get_var('SELECT COUNT(*) FROM wpt_d_t'));
            $this->execute($wpdb, 'DROP TEMPORARY TABLE IF EXISTS wpt_d_t');
            self::assertSame('1', $wpdb->get_var('SELECT COUNT(*) FROM wpt_d_t'));
        });
    }

    #[Test]
    public function columnsAreChangedInPlace(): void
    {
        $this->withTables(['c' => "id int NOT NULL, n varchar(10) DEFAULT '5', PRIMARY KEY (id), KEY n (n)"], function (\wpdb $wpdb): void {
            $this->execute($wpdb, "INSERT INTO wpt_d_c (id, n) VALUES (1, '42')");
            $this->execute($wpdb, "ALTER TABLE wpt_d_c CHANGE n num int(11) unsigned NOT NULL DEFAULT '7', ADD COLUMN label varchar(5) NOT NULL, ADD UNIQUE KEY label (label), DROP PRIMARY KEY, ADD PRIMARY KEY (id, num)");
            self::assertSame([
                ['id', 'int(11)', 'NO', 'PRI', null, ''],
                ['num', 'bigint(20)', 'NO', 'PRI', '7', ''],
                ['label', 'varchar(5)', 'NO', 'UNI', null, ''],
            ], $wpdb->get_results('DESCRIBE wpt_d_c', ARRAY_N), $wpdb->last_error);
            self::assertSame([['1', '42', '']], $wpdb->get_results('SELECT * FROM wpt_d_c', ARRAY_N));

            $this->execute($wpdb, 'ALTER TABLE wpt_d_c DROP PRIMARY KEY, MODIFY id bigint(20) NOT NULL AUTO_INCREMENT, ADD PRIMARY KEY (id)');
            $this->execute($wpdb, "INSERT INTO wpt_d_c (label) VALUES ('x')");
            self::assertSame(2, $wpdb->insert_id);

            // Once more, as dbDelta() does: nothing is left to change.
            self::assertSame([], $this->driver->getQueryTranslator()->translate("ALTER TABLE wpt_d_c CHANGE COLUMN num num int(11) unsigned NOT NULL DEFAULT '7'"));
        });
    }

    #[Test]
    public function anIdThatIsGivenNeverMovesTheSequenceBack(): void
    {
        $this->withTables(['s' => 'id bigint(20) NOT NULL AUTO_INCREMENT, note varchar(10), PRIMARY KEY (id)'], function (\wpdb $wpdb): void {
            $this->execute($wpdb, "INSERT INTO wpt_d_s (note) VALUES ('a'), ('b'), ('c')");
            $this->execute($wpdb, 'DELETE FROM wpt_d_s WHERE id = 3');

            // As an importer gives an ID below the next one
            $this->execute($wpdb, "INSERT INTO wpt_d_s (id, note) VALUES (2, 'x') ON DUPLICATE KEY UPDATE note = VALUES(note)");
            $this->execute($wpdb, "INSERT INTO wpt_d_s (note) VALUES ('d')");
            self::assertSame(4, $wpdb->insert_id, 'InnoDB does not give 3 again');

            // 0 bound to the ID asks for one, as NULL does
            self::assertSame(1, $wpdb->insert('wpt_d_s', ['id' => 0, 'note' => 'e'], ['%d', '%s']), $wpdb->last_error);
            self::assertSame(5, $wpdb->insert_id);
            self::assertSame(1, $wpdb->insert('wpt_d_s', ['id' => 9, 'note' => 'f'], ['%d', '%s']), $wpdb->last_error);
            $this->execute($wpdb, "INSERT INTO wpt_d_s (note) VALUES ('g')");
            self::assertSame(10, $wpdb->insert_id);
        });
    }

    #[Test]
    public function onUpdateCurrentTimestamp(): void
    {
        $this->withTables(['u' => "id int NOT NULL, n int, changed timestamp NOT NULL DEFAULT '2000-01-01 00:00:00' ON UPDATE CURRENT_TIMESTAMP, PRIMARY KEY (id)"], function (\wpdb $wpdb): void {
            $read = static fn(): string => (string) $wpdb->get_var('SELECT changed FROM wpt_d_u');
            $this->execute($wpdb, 'INSERT INTO wpt_d_u (id, n) VALUES (1, 1)');
            $this->execute($wpdb, 'UPDATE wpt_d_u SET n = 1');
            self::assertSame('2000-01-01 00:00:00', $read(), 'nothing changed');
            $this->execute($wpdb, "UPDATE wpt_d_u SET n = 2, changed = '2001-01-01 00:00:00'");
            self::assertSame('2001-01-01 00:00:00', $read(), 'the column was set');
            $this->execute($wpdb, 'UPDATE wpt_d_u SET n = 3');
            self::assertMatchesRegularExpression('/^20[2-9]\d-\d\d-\d\d \d\d:\d\d:\d\d$/', $read());
        });
    }

    #[Test]
    public function tablesAreCopied(): void
    {
        $this->withTables(['s' => 'id int NOT NULL AUTO_INCREMENT, n int, PRIMARY KEY (id), KEY n (n)'], function (\wpdb $wpdb): void {
            $this->execute($wpdb, 'INSERT INTO wpt_d_s (n) VALUES (1), (2), (3)');
            foreach (['CREATE TABLE wpt_d_copy LIKE wpt_d_s', 'CREATE TABLE wpt_d_copy2 AS SELECT * FROM wpt_d_s WHERE n > 1'] as $sql) {
                $this->execute($wpdb, $sql);
            }

            try {
                $wpdb->insert('wpt_d_copy', ['n' => 1]);
                self::assertSame(1, $wpdb->insert_id, 'the copy counts for itself');
                self::assertSame('2', $wpdb->get_var('SELECT COUNT(*) FROM wpt_d_copy2'));
            } finally {
                $wpdb->query('DROP TABLE IF EXISTS wpt_d_copy, wpt_d_copy2');
            }
        });
    }

    /**
     * Inside a transaction, reading what does not exist must not fail, or
     * every statement that follows does.
     */
    #[Test]
    public function transactionSurvivesATableWithoutIds(): void
    {
        $this->withTables(['p' => 'k varchar(5) NOT NULL, v int, PRIMARY KEY (k)'], function (\wpdb $wpdb): void {
            $this->driver->close();
            $this->driver->connect();
            $this->execute($wpdb, 'START TRANSACTION');
            $this->execute($wpdb, "INSERT INTO wpt_d_p (k, v) VALUES ('a', 1)");
            $this->execute($wpdb, "REPLACE INTO wpt_d_p (k, v) VALUES ('a', 2)");
            $this->execute($wpdb, 'COMMIT');
            self::assertSame('2', $wpdb->get_var('SELECT v FROM wpt_d_p'));
        });
    }

    private function dropTestTables(): void
    {
        foreach (['wpt_term_relationships', 'wpt_postmeta', 'wpt_usermeta', 'wpt_posts', 'wpt_users', 'wpt_options'] as $table) {
            $this->driver->executeStatement("DROP TABLE IF EXISTS {$table}");
        }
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
            $reader = new PostgreSQLSchemaReader();

            self::assertContains('wpt_d_export', $reader->getTableNames($db));
            $schema = $reader->readTableSchema($db, 'wpt_d_export');
            self::assertSame(['id', 'name'], array_column($schema->columns, 'name'));
            self::assertSame(['id'], $schema->primaryKey);
            self::assertSame('auto_increment', $schema->columns[0]->extra);
            self::assertSame('a', iterator_to_array($reader->readRows($db, 'wpt_d_export', 10))[0][0]['name']);
        });
    }

    /**
     * $wpdb and Connection share a driver.
     */
    #[Test]
    public function aStatementSavepointEndsWithItsTransaction(): void
    {
        $this->withTables(['s' => 'id int NOT NULL, PRIMARY KEY (id)'], function (\wpdb $wpdb): void {
            self::assertInstanceOf(WPPackWpdb::class, $wpdb);
            $connection = new \WPPack\Component\Database\Connection($wpdb->getWriter());
            $connection->beginTransaction();
            $this->execute($wpdb, 'INSERT INTO wpt_d_s VALUES (1)');
            $connection->commit();
            $this->execute($wpdb, 'START TRANSACTION');
            $this->execute($wpdb, 'INSERT INTO wpt_d_s VALUES (2)');
            $this->execute($wpdb, 'COMMIT');
            self::assertSame('2', $wpdb->get_var('SELECT COUNT(*) FROM wpt_d_s'));
        });
    }

    #[Test]
    public function aBinaryColumnBecomesTextAndBack(): void
    {
        $this->withTables(['c' => 'id int NOT NULL, data blob, PRIMARY KEY (id)'], function (\wpdb $wpdb): void {
            $wpdb->insert('wpt_d_c', ['id' => 1, 'data' => 'a\\101 日本']);
            foreach (['longtext', 'longblob'] as $type) {
                $this->execute($wpdb, "ALTER TABLE wpt_d_c MODIFY data $type");
                self::assertSame('a\\101 日本', $wpdb->get_var('SELECT data FROM wpt_d_c'));
            }
        });
    }
}
