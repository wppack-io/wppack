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
     * As by the _ci collations of WordPress's tables, unless the column is
     * binary or of a _bin collation.
     */
    #[Test]
    public function startingATransactionCommitsTheOneBefore(): void
    {
        $this->withTables(['x' => 'id int NOT NULL'], function (\wpdb $wpdb): void {
            foreach (['START TRANSACTION', 'INSERT INTO wpt_d_x VALUES (1)', 'START TRANSACTION', 'INSERT INTO wpt_d_x VALUES (2)', 'ROLLBACK'] as $sql) {
                $this->execute($wpdb, $sql);
            }

            self::assertSame(['1'], $wpdb->get_col('SELECT id FROM wpt_d_x'));
        });
    }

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

    #[Test]
    public function foreignKeysAndChecksAreEnforced(): void
    {
        $wpdb = $this->getTestWpdb();
        $fails = static function (string $sql) use ($wpdb): bool {
            $suppressed = $wpdb->suppress_errors();
            $result = $wpdb->query($sql);
            $wpdb->suppress_errors($suppressed);

            return $result === false;
        };

        $this->withTables([
            'p' => 'id int NOT NULL AUTO_INCREMENT, PRIMARY KEY (id)',
            'c' => 'id int NOT NULL, p_id int, n int CHECK (n > 0), CONSTRAINT fk FOREIGN KEY (p_id) REFERENCES wpt_d_p (id) ON DELETE CASCADE, CONSTRAINT small CHECK (n < 100), PRIMARY KEY (id)',
        ], function (\wpdb $wpdb) use ($fails): void {
            $this->execute($wpdb, 'INSERT INTO wpt_d_p (id) VALUES (1), (2)');
            $this->execute($wpdb, 'INSERT INTO wpt_d_c VALUES (1, 1, 5), (2, 2, 6)');
            self::assertTrue($fails('INSERT INTO wpt_d_c VALUES (3, 9, 5)'));
            self::assertTrue($fails('INSERT INTO wpt_d_c VALUES (3, 1, 0)'));
            self::assertTrue($fails('INSERT INTO wpt_d_c VALUES (3, 1, 100)'));
            $this->execute($wpdb, 'DELETE FROM wpt_d_p WHERE id = 2');
            self::assertSame(['1'], $wpdb->get_col('SELECT id FROM wpt_d_c'));

            self::assertStringContainsString(
                'CONSTRAINT `fk` FOREIGN KEY (`p_id`) REFERENCES `wpt_d_p` (`id`) ON DELETE CASCADE',
                (string) $wpdb->get_var('SHOW CREATE TABLE wpt_d_c', 1),
            );
            self::assertSame(
                ['PRIMARY KEY' => 'PRIMARY', 'FOREIGN KEY' => 'fk'],
                array_column($wpdb->get_results("SELECT CONSTRAINT_TYPE AS t, CONSTRAINT_NAME AS n FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_NAME = 'wpt_d_c' AND CONSTRAINT_TYPE <> 'CHECK'", ARRAY_A), 'n', 't'),
            );

            // An import switches them off
            $this->execute($wpdb, 'SET FOREIGN_KEY_CHECKS = 0');
            $this->execute($wpdb, 'INSERT INTO wpt_d_c VALUES (4, 9, 5)');
            $this->execute($wpdb, 'DELETE FROM wpt_d_c WHERE id = 4');
            $this->execute($wpdb, 'SET FOREIGN_KEY_CHECKS = 1');

            $this->execute($wpdb, 'ALTER TABLE wpt_d_c DROP FOREIGN KEY fk, DROP CHECK small');
            $this->execute($wpdb, 'INSERT INTO wpt_d_c VALUES (3, 9, 500)');
            self::assertTrue($fails('ALTER TABLE wpt_d_c DROP FOREIGN KEY fk'));
        });
    }

    #[Test]
    public function keysAreAddedToATable(): void
    {
        // As in the exports of phpMyAdmin
        $this->withTables(['p' => 'id int NOT NULL, v int, note varchar(9)'], function (\wpdb $wpdb): void {
            $this->execute($wpdb, "INSERT INTO wpt_d_p (id, v, note) VALUES (5, 1, 'a')");
            $this->execute($wpdb, 'ALTER TABLE wpt_d_p ADD PRIMARY KEY (id), ADD KEY v (v)');
            $this->execute($wpdb, 'ALTER TABLE wpt_d_p MODIFY id int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8');
            $this->execute($wpdb, "INSERT INTO wpt_d_p (v, note) VALUES (2, 'b')");
            self::assertSame(['5', '8'], $wpdb->get_col('SELECT id FROM wpt_d_p ORDER BY id'));
            self::assertSame('9', $wpdb->get_var("SELECT AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_NAME = 'wpt_d_p'"));

            $this->execute($wpdb, 'ALTER TABLE wpt_d_p ADD CONSTRAINT positive CHECK (v > 0)');
            $this->execute($wpdb, 'ALTER TABLE wpt_d_p DROP PRIMARY KEY');
            self::assertSame(['v'], $wpdb->get_col('SHOW INDEX FROM wpt_d_p', 2));
            self::assertSame('(v > 0)', $wpdb->get_var("SELECT CONCAT('(', TRIM(CHECK_CLAUSE), ')') FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_NAME = 'positive'"));
        });
    }

    #[Test]
    public function commentsAreKept(): void
    {
        $this->withTables(['c' => "id int NOT NULL COMMENT 'the ''key''', v int, PRIMARY KEY (id)"], function (\wpdb $wpdb): void {
            $this->execute($wpdb, "ALTER TABLE wpt_d_c MODIFY v int COMMENT 'a value', COMMENT = 'a table'");
            $this->execute($wpdb, 'RENAME TABLE wpt_d_c TO wpt_d_c2');
            self::assertSame(['the \'key\'', 'a value'], $wpdb->get_col('SHOW FULL COLUMNS FROM wpt_d_c2', 8));
            self::assertSame('a table', $wpdb->get_row("SHOW TABLE STATUS LIKE 'wpt\\_d\\_c2'")->Comment);
            $this->execute($wpdb, 'RENAME TABLE wpt_d_c2 TO wpt_d_c');
        });
    }

    #[Test]
    public function tablesAreSwappedAgainAfterTheOldOneIsDropped(): void
    {
        $this->withTables(['s' => 'id int NOT NULL, v int, PRIMARY KEY (id)'], function (\wpdb $wpdb): void {
            foreach ([1, 2] as $_) {
                $this->execute($wpdb, 'CREATE TABLE wpt_d_s_new LIKE wpt_d_s');
                $this->execute($wpdb, 'RENAME TABLE wpt_d_s TO wpt_d_s_old, wpt_d_s_new TO wpt_d_s');
                $this->execute($wpdb, 'DROP TABLE wpt_d_s_old');
            }
            self::assertSame(['int', 'int'], $wpdb->get_col('SHOW COLUMNS FROM wpt_d_s', 1));
        });
    }

    #[Test]
    public function aMissingColumnHasNoIndex(): void
    {
        $this->withTables(['i' => 'id int NOT NULL, v int, PRIMARY KEY (id)'], function (\wpdb $wpdb): void {
            $suppressed = $wpdb->suppress_errors();
            self::assertFalse($wpdb->query('ALTER TABLE wpt_d_i ADD INDEX v (missing)'));
            $wpdb->suppress_errors($suppressed);
            $this->execute($wpdb, 'ALTER TABLE wpt_d_i ADD INDEX v (v)');
            self::assertSame(['PRIMARY', 'v'], $wpdb->get_col('SHOW INDEX FROM wpt_d_i', 2));
            $this->execute($wpdb, 'ALTER TABLE wpt_d_i DROP COLUMN v');
        });
    }

    /**
     * @param list<string> $statements
     */
    private function assertFails(\wpdb $wpdb, array $statements): void
    {
        $suppressed = $wpdb->suppress_errors();
        foreach ($statements as $statement) {
            self::assertFalse($wpdb->query($statement), $statement);
        }
        $wpdb->suppress_errors($suppressed);
    }

    #[Test]
    public function aLongTextStaysInTheStatement(): void
    {
        $this->withTables(['l' => 'id int NOT NULL, v longtext, PRIMARY KEY (id)'], function (\wpdb $wpdb): void {
            $text = str_repeat("it''s \\\\ ", 20000);
            $this->execute($wpdb, "INSERT INTO wpt_d_l VALUES (1, 'STRAIGHT_JOIN')");
            $this->execute($wpdb, "UPDATE wpt_d_l SET v = CONCAT(v, '$text')");
            self::assertSame((string) (13 + 7 * 20000), $wpdb->get_var('SELECT LENGTH(v) FROM wpt_d_l'));
        });
    }

    #[Test]
    public function aTableThatOthersReferToIsNotDropped(): void
    {
        $tables = ['p' => 'id int NOT NULL, PRIMARY KEY (id)', 'c' => 'id int NOT NULL, p_id int, PRIMARY KEY (id), FOREIGN KEY (p_id) REFERENCES wpt_d_p (id) ON DELETE CASCADE'];
        $this->withTables($tables, function (\wpdb $wpdb): void {
            $this->execute($wpdb, 'INSERT INTO wpt_d_p VALUES (1)');
            $this->execute($wpdb, 'INSERT INTO wpt_d_c VALUES (1, 1)');
            $this->assertFails($wpdb, ['DROP TABLE wpt_d_p', 'TRUNCATE TABLE wpt_d_p']);
            self::assertSame('1', $wpdb->get_var('SELECT COUNT(*) FROM wpt_d_c'));

            $this->execute($wpdb, 'CREATE TABLE wpt_d_c2 LIKE wpt_d_c');
            self::assertStringNotContainsString('FOREIGN KEY', $wpdb->get_var('SHOW CREATE TABLE wpt_d_c2', 1));
            self::assertStringContainsString('CONSTRAINT `wpt_d_c_ibfk_1` FOREIGN KEY', $wpdb->get_var('SHOW CREATE TABLE wpt_d_c', 1));
            $this->execute($wpdb, 'DROP TABLE wpt_d_p, wpt_d_c, wpt_d_c2');

            $this->execute($wpdb, 'CREATE TABLE wpt_d_p (id int NOT NULL, PRIMARY KEY (id))');
            $this->execute($wpdb, 'CREATE TABLE wpt_d_c (id int NOT NULL, p_id int, FOREIGN KEY (p_id) REFERENCES wpt_d_p (id))');
            $this->execute($wpdb, 'SET FOREIGN_KEY_CHECKS = FALSE');
            $this->execute($wpdb, 'DROP TABLE wpt_d_p');
            $this->execute($wpdb, 'SET FOREIGN_KEY_CHECKS = 1');
        });
    }

    #[Test]
    public function constraintsAreNumberedAndDropped(): void
    {
        $this->withTables(['n' => "a int COMMENT 'please check (it)', b varchar(9) CHECK (b <> '('), UNIQUE KEY b (b)"], function (\wpdb $wpdb): void {
            $this->execute($wpdb, 'ALTER TABLE wpt_d_n ADD CHECK (a > 0), MODIFY a int NOT NULL');
            $names = 'SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_NAME = \'wpt_d_n\' ORDER BY CONSTRAINT_NAME';
            self::assertSame(['b', 'wpt_d_n_chk_1', 'wpt_d_n_chk_2'], $wpdb->get_col($names));
            $this->execute($wpdb, "INSERT INTO wpt_d_n VALUES ('5 apples', 'x')");
            self::assertSame('5', $wpdb->get_var('SELECT a FROM wpt_d_n'));
            $this->assertFails($wpdb, ["INSERT INTO wpt_d_n VALUES (1, '(')", 'INSERT INTO wpt_d_n (a) VALUES (-1)', 'ALTER TABLE wpt_d_n DROP CONSTRAINT missing']);

            $this->execute($wpdb, 'ALTER TABLE wpt_d_n DROP CONSTRAINT b, DROP CONSTRAINT IF EXISTS missing, DROP CHECK wpt_d_n_chk_1');
            self::assertSame(['wpt_d_n_chk_2'], $wpdb->get_col($names));
        });
    }

    #[Test]
    public function aChangeThatFailsLeavesTheTableAsItWas(): void
    {
        $this->withTables(['f' => 'id int NOT NULL, name varchar(9), n int, PRIMARY KEY (id), KEY n (n), CHECK (n > 0)', 'r' => 'f_id int, FOREIGN KEY (f_id) REFERENCES wpt_d_f (id)'], function (\wpdb $wpdb): void {
            $this->execute($wpdb, 'START TRANSACTION');
            $this->assertFails($wpdb, ['ALTER TABLE wpt_d_f DROP COLUMN n', 'ALTER TABLE wpt_d_f CHANGE name title varchar(20) NOT NULL']);
            $this->execute($wpdb, 'COMMIT');
            self::assertSame(['id', 'name', 'n'], $wpdb->get_col('SHOW COLUMNS FROM wpt_d_f'));
            self::assertSame(['PRIMARY', 'n'], $wpdb->get_col('SHOW INDEX FROM wpt_d_f', 2));
            self::assertSame(['int', 'varchar(9)', 'int'], $wpdb->get_col('SHOW COLUMNS FROM wpt_d_f', 1));
        });
    }

    #[Test]
    public function aChangedColumnKeepsTheOtherKeyAndItsTrigger(): void
    {
        $this->withTables(['k' => 'id bigint NOT NULL, code varchar(9) NOT NULL, u datetime NULL ON UPDATE CURRENT_TIMESTAMP, PRIMARY KEY (code), KEY id (id)'], function (\wpdb $wpdb): void {
            $this->execute($wpdb, 'ALTER TABLE wpt_d_k MODIFY id bigint NOT NULL AUTO_INCREMENT');
            $this->execute($wpdb, "INSERT INTO wpt_d_k (code) VALUES ('a')");
            $this->assertFails($wpdb, ["INSERT INTO wpt_d_k (code) VALUES ('a')"]);

            $extra = static fn(): array => $wpdb->get_col('SHOW COLUMNS FROM wpt_d_k', 5);
            $this->execute($wpdb, 'ALTER TABLE wpt_d_k CHANGE u v datetime NULL ON UPDATE CURRENT_TIMESTAMP');
            self::assertStringContainsStringIgnoringCase('on update', $extra()[2]);
            $this->execute($wpdb, 'ALTER TABLE wpt_d_k MODIFY v datetime NULL');
            self::assertNull($extra()[2]);
            $this->execute($wpdb, "UPDATE wpt_d_k SET code = 'b'");
            self::assertNull($wpdb->get_var('SELECT v FROM wpt_d_k'));
        });
    }

    #[Test]
    public function integersOfMoreThan32BitsStayWhole(): void
    {
        $this->withTables(['b' => 'id int NOT NULL AUTO_INCREMENT, n bigint NOT NULL, PRIMARY KEY (id)'], function (\wpdb $wpdb): void {
            self::assertSame(1, $wpdb->insert('wpt_d_b', ['n' => '1700000000123']), $wpdb->last_error);
            self::assertSame(1, $wpdb->query("INSERT INTO wpt_d_b (n) VALUES ('5000000000')"), $wpdb->last_error);
            self::assertSame(1, $wpdb->update('wpt_d_b', ['n' => '-5000000001'], ['id' => 2]), $wpdb->last_error);
            self::assertSame(['1700000000123', '-5000000001'], $wpdb->get_col('SELECT n FROM wpt_d_b ORDER BY id'));
            self::assertSame('1', $wpdb->get_var('SELECT COUNT(*) FROM wpt_d_b WHERE n > 1700000000000'));
            self::assertSame(['4278255873', '7808711814', '1', '0'], $wpdb->get_row(
                "SELECT INET_ATON('255.1.1.1'), SUM(CRC32('a')), CRC32('a') > 5, CRC32('a') > 5000000000 FROM wpt_d_b",
                ARRAY_N,
            ), $wpdb->last_error);
        });
    }

    #[Test]
    public function aTableIsMadeOfASelect(): void
    {
        $wpdb = $this->getTestWpdb();
        $this->execute($wpdb, "CREATE TEMPORARY TABLE IF NOT EXISTS wpt_d_ids SELECT DISTINCT 1 AS id");
        self::assertSame('1', $wpdb->get_var('SELECT id FROM wpt_d_ids'));
        $this->execute($wpdb, 'DROP TEMPORARY TABLE wpt_d_ids');
        $this->execute($wpdb, "CREATE TEMPORARY TABLE wpt_d_like LIKE {$wpdb->options}");
        $this->execute($wpdb, 'DROP TEMPORARY TABLE wpt_d_like');
        self::assertSame((string) crc32('a'), $wpdb->get_var("SELECT CRC32('a')"));
    }

    #[Test]
    public function variablesBitsAndSeedsWork(): void
    {
        $this->withTables(['b' => "id int NOT NULL, flag bit(1) NOT NULL DEFAULT b'1', PRIMARY KEY (id)"], function (\wpdb $wpdb): void {
            $this->execute($wpdb, 'INSERT INTO wpt_d_b (id) VALUES (1)');
            $this->execute($wpdb, "INSERT INTO wpt_d_b VALUES (2, b'0')");
            self::assertSame(['1', '0'], $wpdb->get_col('SELECT flag + 0 FROM wpt_d_b ORDER BY id'));

            $this->execute($wpdb, "SET @a = 3, @b = CONCAT('x', 'y')");
            self::assertSame(['4', 'xy', null], $wpdb->get_row('SELECT @a + 1, @b, @unknown', ARRAY_N));
            self::assertSame(['cba', '1', '1', '1'], $wpdb->get_row("SELECT REVERSE('abc'), 'abc' RLIKE 'B', _binary 'a' = 'a', RAND() BETWEEN 0 AND 1", ARRAY_N));
            self::assertSame('1', $wpdb->get_var('SELECT RAND(3) = RAND(3)'));
            // The numbers of MySQL 8.4
            self::assertSame(['0.90576975597606', '0.37307905813035'], array_map(static fn(string $n): string => (string) round((float) $n, 14), $wpdb->get_col('SELECT RAND(3) FROM wpt_d_b ORDER BY id')));

            $this->execute($wpdb, 'CREATE INDEX extra ON wpt_d_b (flag)');
            $this->execute($wpdb, 'DROP INDEX extra ON wpt_d_b');
            self::assertSame(['wpt_test.b' => 'OK'], ['wpt_test.b' => $wpdb->get_row('CHECK TABLE wpt_d_b')->Msg_text]);
            self::assertSame('utf8mb4', $wpdb->get_row("SHOW COLLATION LIKE 'utf8mb4_unicode_ci'")->Charset);
            self::assertSame('2', $wpdb->get_var('SELECT COUNT(*) FROM information_schema.SCHEMATA'));
        });
    }

    #[Test]
    public function anAutoIncrementColumnNeedsNoPrimaryKey(): void
    {
        // As LearnPress has it
        $this->withTables(['s' => 'id bigint NOT NULL AUTO_INCREMENT, code char(32) NOT NULL, note varchar(9) DEFAULT NULL, UNIQUE KEY id (id), PRIMARY KEY (code)'], function (\wpdb $wpdb): void {
            $this->execute($wpdb, "INSERT INTO wpt_d_s (code) VALUES ('a')");
            $this->execute($wpdb, "INSERT INTO wpt_d_s (code) VALUES ('b')");
            self::assertSame(2, $wpdb->insert_id);
            $this->execute($wpdb, "INSERT INTO wpt_d_s (code) VALUES ('a') ON DUPLICATE KEY UPDATE note = 'again'");
            self::assertSame([['1', 'a', 'again'], ['2', 'b', null]], $wpdb->get_results('SELECT * FROM wpt_d_s ORDER BY id', ARRAY_N));
        });
    }

    #[Test]
    public function aTableIsMadeLikeAnother(): void
    {
        $this->withTables(['a' => "id int NOT NULL AUTO_INCREMENT, name varchar(20) NOT NULL DEFAULT 'x', PRIMARY KEY (id), UNIQUE KEY name (name)"], function (\wpdb $wpdb): void {
            try {
                $this->execute($wpdb, 'CREATE TABLE wpt_d_like LIKE wpt_d_a');
                self::assertSame(
                    str_replace('wpt_d_a', 'wpt_d_like', (string) $wpdb->get_var('SHOW CREATE TABLE wpt_d_a', 1)),
                    $wpdb->get_var('SHOW CREATE TABLE wpt_d_like', 1),
                );
            } finally {
                $wpdb->query('DROP TABLE IF EXISTS wpt_d_like');
            }
        });
    }

    #[Test]
    public function functionsOfTheTimeTakeParentheses(): void
    {
        $wpdb = $this->getTestWpdb();
        self::assertSame(['1', '1', '1'], $wpdb->get_row("SELECT CURRENT_TIMESTAMP() > '2024-01-01', NOW(6) > '2024-01-01', CURRENT_DATE() > '2024-01-01'", ARRAY_N));
        self::assertSame([['n' => '1', 'big' => '1']], $wpdb->get_results('SELECT COUNT(*) AS n, CASE WHEN (x = 1 OR x > 5) THEN 1 ELSE 0 END AS big FROM (SELECT 6 AS x) AS t GROUP BY big', ARRAY_A));
    }
}
