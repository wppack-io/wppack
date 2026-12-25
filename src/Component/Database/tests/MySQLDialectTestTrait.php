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

namespace WPPack\Component\Database\Tests;

use PHPUnit\Framework\Attributes\Test;
use WPPack\Component\Database\Compatibility\ActivityLog;
use WPPack\Component\Database\Compatibility\AllInOneMigration;
use WPPack\Component\Database\Compatibility\AllInOneMigrationDatabase;
use WSAL\Entities\Occurrences_Entity;

/**
 * MySQL statements that have no direct counterpart in PostgreSQL, run on the
 * engines that translate them to it.
 */
trait MySQLDialectTestTrait
{
    abstract protected function getTestWpdb(): \wpdb;

    /**
     * @param list<string> $definitions MySQL definitions by table, without the prefix `wpt_d_`
     */
    private function withTables(array $definitions, \Closure $test): void
    {
        $wpdb = $this->getTestWpdb();
        $drop = static fn() => array_map(static fn(string $t) => $wpdb->query("DROP TABLE IF EXISTS wpt_d_$t"), array_reverse(array_keys($definitions)));
        $drop();

        try {
            foreach ($definitions as $table => $definition) {
                self::assertNotFalse($wpdb->query("CREATE TABLE wpt_d_$table ($definition)"), $wpdb->last_error);
            }
            $test($wpdb);
        } finally {
            $drop();
        }
    }

    private function execute(\wpdb $wpdb, string $sql): int
    {
        $result = $wpdb->query($sql);
        self::assertNotFalse($result, $sql . "\n" . $wpdb->last_error);

        return (int) $result;
    }

    private const PAIR = [
        'a' => 'id int NOT NULL, n int DEFAULT 0, name varchar(20) DEFAULT NULL, PRIMARY KEY (id)',
        'b' => 'id int NOT NULL, n int DEFAULT 0, name varchar(20) DEFAULT NULL, PRIMARY KEY (id)',
    ];

    private function fillPair(\wpdb $wpdb): void
    {
        $this->execute($wpdb, "INSERT INTO wpt_d_a (id, n, name) VALUES (1, 10, 'x'), (2, 20, 'y'), (3, 30, 'z')");
        $this->execute($wpdb, "INSERT INTO wpt_d_b (id, n, name) VALUES (1, 100, 'p'), (2, 200, 'q')");
    }

    #[Test]
    public function queriesReturnWhatMySQLReturns(): void
    {
        $fixture = require __DIR__ . '/Fixtures/mysql-results.php';
        ['tables' => $tables, 'rows' => $rows] = $fixture;
        unset($fixture['tables'], $fixture['rows']);

        $this->withTables($tables, function (\wpdb $wpdb) use ($rows, $fixture): void {
            foreach ($rows as $insert) {
                $this->execute($wpdb, $insert);
            }

            // 2.0000 is 2, and 0.33 that of any precision.
            $normalize = static fn(array $rows): array => array_map(static fn(array $row): array => array_map(
                static fn(?string $value): string|float|null => is_numeric($value) ? round((float) $value, 4) : $value,
                array_values($row),
            ), $rows);

            foreach ($fixture as $topic => $cases) {
                foreach ($cases as [$sql, $arguments, $expected]) {
                    // Without arguments, prepare() only turns %% into %.
                    $query = $arguments === [] ? str_replace('%%', '%', $sql) : $wpdb->prepare($sql, ...$arguments);
                    $actual = $wpdb->get_results($query, ARRAY_A);
                    self::assertSame('', $wpdb->last_error, $topic . ': ' . $sql);
                    self::assertSame($normalize($expected), $normalize($actual), $topic . ': ' . $sql);
                }
            }
        });
    }

    /**
     * Topics of plugin-queries.php that the engine refuses.
     *
     * @return list<string>
     */
    protected function unsupportedTopics(): array
    {
        return [];
    }

    #[Test]
    public function queriesOfPluginsReturnWhatMySQLReturns(): void
    {
        $fixture = require __DIR__ . '/Fixtures/plugin-queries.php';
        ['tables' => $tables, 'rows' => $rows] = $fixture;
        unset($fixture['tables'], $fixture['rows']);

        $this->withTables($tables, function (\wpdb $wpdb) use ($rows, $fixture): void {
            foreach ($rows as $insert) {
                $this->execute($wpdb, $insert);
            }

            $normalize = static fn(array $rows): array => array_map(static fn(array $row): array => array_map(
                static fn(?string $value): string|float|null => is_numeric($value) ? round((float) $value, 4) : $value,
                $row,
            ), $rows);

            $failures = [];
            foreach (array_diff_key($fixture, array_flip($this->unsupportedTopics())) as $topic => $cases) {
                foreach ($cases as [$sql, $arguments, $expected]) {
                    // A plugin uses %1$s twice, which WordPress reports as a wrong number of arguments
                    add_filter('doing_it_wrong_trigger_error', '__return_false');
                    $query = $arguments === [] ? str_replace('%%', '%', $sql) : $wpdb->prepare($sql, ...$arguments);
                    remove_filter('doing_it_wrong_trigger_error', '__return_false');
                    $actual = $expected === null ? $wpdb->query($query) : $wpdb->get_results($query, ARRAY_A);
                    if ($wpdb->last_error !== '') {
                        $failures[] = [$topic, $sql, $wpdb->last_error];
                    } elseif ($expected !== null && $normalize($expected) !== $normalize($actual)) {
                        $failures[] = [$topic, $sql, $expected, $actual];
                    }
                }
            }
            self::assertSame([], $failures);
        });
    }

    #[Test]
    public function escapedValuesStayWithinTheirQuotes(): void
    {
        $this->withTables(['s' => 'id int NOT NULL, a text, b text, PRIMARY KEY (id)'], function (\wpdb $wpdb): void {
            // What follows a trailing backslash must not be read as SQL.
            $values = ['c:\\dir\\', ", (SELECT 1)) -- UTC_TIMESTAMP() '", "it's", '\\\'', "\n\\n", '100%', '?', '"'];
            foreach ($values as $i => $value) {
                $other = $values[($i + 1) % \count($values)];
                $this->execute($wpdb, \sprintf("INSERT INTO wpt_d_s (id, a, b) VALUES (%d, '%s', '%s')", $i, esc_sql($value), esc_sql($other)));
                self::assertSame(
                    ['a' => $value, 'b' => $other],
                    $wpdb->get_row(\sprintf("SELECT a, b FROM wpt_d_s WHERE a = '%s' AND b = '%s'", esc_sql($value), esc_sql($other)), ARRAY_A),
                    $value,
                );
            }
        });
    }

    #[Test]
    public function zeroDatesAreReadAsTheyWereWritten(): void
    {
        $this->withTables(['z' => "id int NOT NULL, at datetime NOT NULL DEFAULT '0000-00-00 00:00:00', d date DEFAULT NULL, PRIMARY KEY (id)"], function (\wpdb $wpdb): void {
            $this->execute($wpdb, "INSERT INTO wpt_d_z (id, d) VALUES (1, '0000-00-00')");
            self::assertSame(['id' => '1', 'at' => '0000-00-00 00:00:00', 'd' => '0000-00-00'], $wpdb->get_row($wpdb->prepare('SELECT * FROM wpt_d_z WHERE at = %s', '0000-00-00 00:00:00'), ARRAY_A));
        });
    }

    #[Test]
    public function aFailedStatementIsUndoneAlone(): void
    {
        $this->withTables(self::PAIR, function (\wpdb $wpdb): void {
            $this->execute($wpdb, 'START TRANSACTION');
            $this->execute($wpdb, 'INSERT INTO wpt_d_a (id) VALUES (1)');
            $suppressed = $wpdb->suppress_errors();
            self::assertFalse($wpdb->query('INSERT INTO wpt_d_a (id) VALUES (1)'));
            self::assertFalse($wpdb->query('SELECT * FROM wpt_d_none LIMIT 1'));
            $wpdb->suppress_errors($suppressed);
            $this->execute($wpdb, 'INSERT INTO wpt_d_a (id) VALUES (2)');
            $this->execute($wpdb, 'COMMIT');

            self::assertSame(['1', '2'], $wpdb->get_col('SELECT id FROM wpt_d_a ORDER BY id'));
        });
    }

    #[Test]
    public function deleteTakesRowsOfTheNamedTableOnly(): void
    {
        $this->withTables(self::PAIR, function (\wpdb $wpdb): void {
            $this->fillPair($wpdb);
            self::assertSame(1, $this->execute($wpdb, 'DELETE b FROM wpt_d_a a JOIN wpt_d_b b ON a.id = b.id WHERE a.n = 10'));
            self::assertSame(['2'], $wpdb->get_col('SELECT id FROM wpt_d_b'));
            self::assertSame('3', $wpdb->get_var('SELECT COUNT(*) FROM wpt_d_a'));
        });
    }

    #[Test]
    public function deleteOfOrphansWithALeftJoin(): void
    {
        $this->withTables(self::PAIR, function (\wpdb $wpdb): void {
            $this->fillPair($wpdb);
            self::assertSame(1, $this->execute($wpdb, 'DELETE a FROM wpt_d_a a LEFT JOIN wpt_d_b b ON a.id = b.id WHERE b.id IS NULL'));
            self::assertSame(['1', '2'], $wpdb->get_col('SELECT id FROM wpt_d_a ORDER BY id'));
        });
    }

    #[Test]
    public function deleteFromTwoTables(): void
    {
        $this->withTables(self::PAIR, function (\wpdb $wpdb): void {
            $this->fillPair($wpdb);
            $this->execute($wpdb, 'DELETE a, b FROM wpt_d_a a JOIN wpt_d_b b ON a.id = b.id WHERE a.id = 2');
            self::assertSame(['1', '3'], $wpdb->get_col('SELECT id FROM wpt_d_a ORDER BY id'));
            self::assertSame(['1'], $wpdb->get_col('SELECT id FROM wpt_d_b'));
        });
    }

    #[Test]
    public function aSavepointRecoversFromAnError(): void
    {
        $this->withTables(self::PAIR, function (\wpdb $wpdb): void {
            $this->execute($wpdb, 'START TRANSACTION');
            $this->execute($wpdb, 'INSERT INTO wpt_d_a (id) VALUES (1)');
            $this->execute($wpdb, 'SAVEPOINT `Before`');
            $this->execute($wpdb, 'INSERT INTO wpt_d_a (id) VALUES (2)');

            $suppressed = $wpdb->suppress_errors();
            self::assertFalse($wpdb->query('INSERT INTO wpt_d_a (id) VALUES (1)'));
            $wpdb->suppress_errors($suppressed);

            $this->execute($wpdb, 'ROLLBACK TO SAVEPOINT before');
            $this->execute($wpdb, 'INSERT INTO wpt_d_a (id) VALUES (3)');
            $this->execute($wpdb, 'RELEASE SAVEPOINT before');
            $this->execute($wpdb, 'COMMIT');

            self::assertSame(['1', '3'], $wpdb->get_col('SELECT id FROM wpt_d_a ORDER BY id'));
        });
    }

    /**
     * The query of delete_expired_transients().
     */
    #[Test]
    public function expiredTransientsAreDeleted(): void
    {
        $wpdb = $this->getTestWpdb();
        $options = $wpdb->prefix . 'options';
        foreach (['_transient_old' => 'v', '_transient_timeout_old' => '1000000000', '_transient_new' => 'v', '_transient_timeout_new' => '9999999999'] as $name => $value) {
            $wpdb->insert($options, ['option_name' => $name, 'option_value' => $value, 'autoload' => 'no']);
        }

        self::assertSame(2, $this->execute($wpdb, $wpdb->prepare(
            "DELETE a, b FROM {$options} a, {$options} b
                WHERE a.option_name LIKE %s
                AND a.option_name NOT LIKE %s
                AND b.option_name = CONCAT( '_transient_timeout_', SUBSTRING( a.option_name, 12 ) )
                AND b.option_value < %d",
            $wpdb->esc_like('_transient_') . '%',
            $wpdb->esc_like('_transient_timeout_') . '%',
            time(),
        )));
        self::assertSame(
            ['_transient_new', '_transient_timeout_new'],
            $wpdb->get_col("SELECT option_name FROM {$options} WHERE option_name LIKE '%transient%' ORDER BY option_name"),
        );
    }

    #[Test]
    public function updateWithAJoin(): void
    {
        $this->withTables(self::PAIR, function (\wpdb $wpdb): void {
            $this->fillPair($wpdb);
            $sql = $wpdb->prepare(
                'UPDATE wpt_d_a a JOIN wpt_d_b b ON a.id = b.id AND b.n < %d SET a.n = a.n + b.n, a.name = %s WHERE a.name <> %s',
                1000,
                'joined',
                'y',
            );
            self::assertSame(1, $this->execute($wpdb, $sql));
            self::assertSame(
                [['1', '110', 'joined'], ['2', '20', 'y'], ['3', '30', 'z']],
                $wpdb->get_results('SELECT id, n, name FROM wpt_d_a ORDER BY id', ARRAY_N),
            );

            $this->execute($wpdb, "UPDATE wpt_d_a a LEFT JOIN wpt_d_b b USING (id) SET a.n = '7' WHERE b.id IS NULL");
            self::assertSame('7', $wpdb->get_var('SELECT n FROM wpt_d_a WHERE id = 3'));

            $this->execute($wpdb, 'UPDATE wpt_d_a, wpt_d_b SET wpt_d_b.name = wpt_d_a.name WHERE wpt_d_a.id = wpt_d_b.id');
            self::assertSame(['joined', 'y'], $wpdb->get_col('SELECT name FROM wpt_d_b ORDER BY id'));
        });
    }

    #[Test]
    public function updateAndDeleteTheFirstRowsOfAnOrder(): void
    {
        $this->withTables(self::PAIR, function (\wpdb $wpdb): void {
            $this->fillPair($wpdb);
            self::assertSame(1, $this->execute($wpdb, $wpdb->prepare('UPDATE `wpt_d_a` SET `n` = %d WHERE `n` > %d ORDER BY `n` DESC LIMIT 1', 1, 0)));
            self::assertSame(['10', '20', '1'], $wpdb->get_col('SELECT n FROM wpt_d_a ORDER BY id'));
            self::assertSame(1, $this->execute($wpdb, 'DELETE FROM `wpt_d_a` ORDER BY `n` LIMIT 1'));
            self::assertSame(['1', '2'], $wpdb->get_col('SELECT id FROM wpt_d_a ORDER BY id'));
            self::assertSame(2, $this->execute($wpdb, 'DELETE FROM `wpt_d_a` ORDER BY `n`'));
        });
    }

    #[Test]
    public function onDuplicateKeyUpdateFindsTheKey(): void
    {
        $this->withTables([
            'hits' => 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT, page varchar(50) NOT NULL, day date NOT NULL, hits int unsigned NOT NULL DEFAULT 1, PRIMARY KEY (id), UNIQUE KEY page_day (page, day)',
        ], function (\wpdb $wpdb): void {
            $sql = "INSERT INTO wpt_d_hits (page, day, hits) VALUES ('/', '2026-01-01', 3) ON DUPLICATE KEY UPDATE page = VALUES(page), hits = hits + VALUES(hits)";
            $this->execute($wpdb, $sql);
            $id = $wpdb->insert_id;
            self::assertGreaterThan(0, $id);
            $this->execute($wpdb, $sql);
            self::assertSame($id, $wpdb->insert_id);
            self::assertSame([['/', '6']], $wpdb->get_results('SELECT page, hits FROM wpt_d_hits', ARRAY_N));

            $this->execute($wpdb, "INSERT INTO wpt_d_hits (page, day) VALUES ('/', '2026-01-01') AS new ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id), hits = IF(hits > 5, new.hits, 0)");
            self::assertSame($id, $wpdb->insert_id);
            self::assertSame('1', $wpdb->get_var('SELECT hits FROM wpt_d_hits'));
        });
    }

    #[Test]
    public function replaceResetsColumnsThatAreNotGiven(): void
    {
        $this->withTables([
            'r' => "id int NOT NULL, name varchar(20) DEFAULT 'none', n int DEFAULT NULL, PRIMARY KEY (id)",
        ], function (\wpdb $wpdb): void {
            $this->execute($wpdb, "INSERT INTO wpt_d_r (id, name, n) VALUES (1, 'a', 5)");
            $this->execute($wpdb, 'REPLACE INTO wpt_d_r (id, n) VALUES (1, 6)');
            self::assertSame([['1', 'none', '6']], $wpdb->get_results('SELECT id, name, n FROM wpt_d_r', ARRAY_N));
        });
    }

    #[Test]
    public function insertIdIsThatOfTheStatement(): void
    {
        $this->withTables([
            'ids' => 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT, n int, PRIMARY KEY (id)',
            'plain' => 'k varchar(20) NOT NULL, PRIMARY KEY (k)',
        ], function (\wpdb $wpdb): void {
            $wpdb->insert('wpt_d_ids', ['n' => 1]);
            $first = $wpdb->insert_id;
            self::assertGreaterThan(0, $first);

            $wpdb->insert('wpt_d_plain', ['k' => 'a']);
            self::assertSame(0, $wpdb->insert_id, 'the table generates no ID');

            $wpdb->insert('wpt_d_ids', ['id' => 500, 'n' => 2]);
            self::assertSame(500, $wpdb->insert_id);

            self::assertSame(2, $this->execute($wpdb, 'INSERT INTO wpt_d_ids (id, n) VALUES (NULL, 3), (0, 4)'));
            self::assertSame(501, $wpdb->insert_id, 'the first of the generated IDs');

            $this->execute($wpdb, 'INSERT IGNORE INTO wpt_d_ids (id, n) VALUES (500, 9)');
            self::assertSame(0, $wpdb->insert_id);

            self::assertSame(3, $this->execute($wpdb, 'INSERT INTO wpt_d_ids (id, n) VALUES (601, 1), (602, 2), (603, 3)'));
        });
    }

    #[Test]
    public function numbersInTextCompareAsInMySQL(): void
    {
        $wpdb = $this->getTestWpdb();
        $meta = $wpdb->prefix . 'postmeta';
        foreach (['10', '9', 'none', '1.5', ''] as $i => $value) {
            $wpdb->insert($meta, ['post_id' => $i + 1, 'meta_key' => 'price', 'meta_value' => $value]);
        }

        self::assertSame(['10', '9', '1.5'], \array_slice($wpdb->get_col("SELECT meta_value FROM {$meta} WHERE meta_key = 'price' ORDER BY {$meta}.meta_value+0 DESC"), 0, 3), $wpdb->last_error);
        self::assertSame(['9', '10'], $wpdb->get_col("SELECT meta_value FROM {$meta} WHERE meta_key = 'price' AND CAST({$meta}.meta_value AS SIGNED) > '1' ORDER BY CAST({$meta}.meta_value AS SIGNED)"), $wpdb->last_error);
    }

    /**
     * WordPress runs MySQL without ANSI_QUOTES, and plugins write strings so.
     */
    #[Test]
    public function doubleQuotedTextIsAString(): void
    {
        $this->withTables(['q' => 'id int NOT NULL, k varchar(20), PRIMARY KEY (id)'], function (\wpdb $wpdb): void {
            $this->execute($wpdb, 'INSERT INTO wpt_d_q (id, k) VALUES (1, "_thumbnail_id")');
            self::assertSame('1', $wpdb->get_var('SELECT id FROM wpt_d_q WHERE k = "_thumbnail_id"'), $wpdb->last_error);
        });
    }

    #[Test]
    public function literalsAreNotTranslated(): void
    {
        $wpdb = $this->getTestWpdb();
        self::assertSame("x AS 'y' meta_value + 0 ORDER BY", $wpdb->get_var("SELECT 'x AS ''y'' meta_value + 0 ORDER BY'"), $wpdb->last_error);
    }

    #[Test]
    public function countKeepsTheOrderOfItsGroups(): void
    {
        $this->withTables(self::PAIR, function (\wpdb $wpdb): void {
            $this->execute($wpdb, 'INSERT INTO wpt_d_a (id, n) VALUES (1, 1), (2, 2), (3, 2), (4, 3), (5, 3), (6, 3)');
            self::assertSame(['3', '2'], $wpdb->get_col('SELECT COUNT(*) FROM wpt_d_a GROUP BY n ORDER BY COUNT(*) DESC LIMIT 2'));
            self::assertSame('6', $wpdb->get_var('SELECT COUNT(*) FROM wpt_d_a ORDER BY n'));
        });
    }

    /**
     * How DESCRIBE shows the table of tablesAreDescribedAsInMySQL(): an
     * engine that keeps the types MySQL was given shows them as they were.
     *
     * @return list<list<string|null>>
     */
    protected function describedShape(): array
    {
        return [
            ['id', 'bigint(20)', 'NO', 'PRI', null, 'auto_increment'],
            ['slug', 'varchar(200)', 'NO', 'UNI', "it's", ''],
            ['body', 'longtext', 'NO', '', null, ''],
            ['flag', 'smallint(6)', 'YES', '', '1', ''],
            ['at', 'datetime', 'NO', 'MUL', '0000-00-00 00:00:00', ''],
            ['price', 'decimal(10,2)', 'YES', '', null, ''],
        ];
    }

    #[Test]
    public function tablesAreDescribedAsInMySQL(): void
    {
        $this->withTables([
            'shape' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT, slug varchar(200) NOT NULL DEFAULT 'it''s', body longtext NOT NULL, flag bool DEFAULT TRUE, at datetime NOT NULL DEFAULT '0000-00-00 00:00:00', price decimal(10,2) DEFAULT NULL, PRIMARY KEY (id), UNIQUE KEY slug (slug), KEY body (body(50)), KEY at_flag (at, flag)",
        ], function (\wpdb $wpdb): void {
            $described = $this->describedShape();
            self::assertSame($described, $wpdb->get_results('DESCRIBE wpt_d_shape', ARRAY_N), $wpdb->last_error);
            self::assertSame($described, $wpdb->get_results('SHOW COLUMNS FROM `wpt_d_shape`', ARRAY_N));
            self::assertSame(['slug'], $wpdb->get_col("SHOW COLUMNS FROM wpt_d_shape LIKE 'sl%'"));
            self::assertSame(['at'], $wpdb->get_col($wpdb->prepare('SHOW COLUMNS FROM wpt_d_shape LIKE %s', 'at')));
            self::assertSame(['flag', 'price'], $wpdb->get_col("SHOW FULL COLUMNS FROM wpt_d_shape WHERE `Null` = 'YES'"));
            self::assertNull($wpdb->get_var("SHOW COLUMNS FROM wpt_d_shape LIKE 'nothing'"));

            $indexes = array_map(
                static fn(object $row): array => [$row->Key_name, $row->Non_unique, $row->Column_name, $row->Sub_part],
                $wpdb->get_results('SHOW INDEX FROM wpt_d_shape'),
            );
            self::assertSame([
                ['PRIMARY', '0', 'id', null],
                ['at_flag', '1', 'at', null],
                ['at_flag', '1', 'flag', null],
                ['body', '1', 'body', '50'],
                ['slug', '0', 'slug', null],
            ], $indexes);
            self::assertCount(2, $wpdb->get_results("SHOW INDEXES FROM wpt_d_shape WHERE Key_name = 'at_flag'"));

            self::assertSame('wpt_d_shape', $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like('wpt_d_shape'))), $wpdb->last_error);
            self::assertNull($wpdb->get_var("SHOW TABLES LIKE 'wptXdXshape'"));

            $create = (string) $wpdb->get_var('SHOW CREATE TABLE wpt_d_shape', 1);
            foreach ([\sprintf('`id` %s NOT NULL AUTO_INCREMENT', $described[0][1]), 'PRIMARY KEY (`id`)', 'UNIQUE KEY `slug` (`slug`)', 'KEY `body` (`body`(50))', "DEFAULT 'it''s'"] as $part) {
                self::assertStringContainsString($part, $create);
            }
        });
    }

    #[Test]
    public function swappedTablesKeepTheirKeys(): void
    {
        $definition = 'id int NOT NULL, %s int, PRIMARY KEY (id), KEY k (%1$s)';
        $this->withTables(['x' => \sprintf($definition, 'ax'), 'y' => \sprintf($definition, 'ay')], function (\wpdb $wpdb): void {
            $this->execute($wpdb, 'RENAME TABLE wpt_d_x TO wpt_d_tmp, wpt_d_y TO wpt_d_x, wpt_d_tmp TO wpt_d_y');
            foreach (['x' => 'ay', 'y' => 'ax'] as $table => $column) {
                self::assertSame([$column], array_column($wpdb->get_results("SHOW INDEX FROM wpt_d_$table WHERE Key_name = 'k'"), 'Column_name'));
                $this->execute($wpdb, "ALTER TABLE wpt_d_$table DROP INDEX k");
                self::assertCount(1, $wpdb->get_results("SHOW INDEX FROM wpt_d_$table"));
            }
        });
    }

    #[Test]
    public function autoIncrementIsNotSetBelowTheIdsInUse(): void
    {
        $this->withTables(['ids' => 'id int NOT NULL AUTO_INCREMENT, n int, PRIMARY KEY (id)'], function (\wpdb $wpdb): void {
            $this->execute($wpdb, 'INSERT INTO wpt_d_ids (n) VALUES (1), (2), (3)');
            $this->execute($wpdb, 'ALTER TABLE wpt_d_ids AUTO_INCREMENT = 1');
            $this->execute($wpdb, 'INSERT INTO wpt_d_ids (n) VALUES (4)');
            self::assertSame(4, $wpdb->insert_id);
            $this->execute($wpdb, 'ALTER TABLE wpt_d_ids AUTO_INCREMENT = 100');
            $this->execute($wpdb, 'INSERT INTO wpt_d_ids (n) VALUES (5)');
            self::assertSame(100, $wpdb->insert_id);
            $this->execute($wpdb, 'TRUNCATE TABLE wpt_d_ids');
            $this->execute($wpdb, 'INSERT INTO wpt_d_ids (n) VALUES (1)');
            self::assertSame(1, $wpdb->insert_id);
        });
    }

    /**
     * Creates the tables of WordPress, and creates them again, which is what
     * every update does.
     */
    #[Test]
    public function dbDeltaCreatesAndKeepsTheTablesOfWordPress(): void
    {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $wpdb = $this->getTestWpdb();
        $previous = $GLOBALS['wpdb'];
        $prefix = $wpdb->set_prefix('wpt_core_');
        $GLOBALS['wpdb'] = $wpdb;
        $errors = [];
        $collect = static function (string $sql) use ($wpdb, &$errors): string {
            $errors[] = $wpdb->last_error;

            return $sql;
        };

        try {
            $schema = wp_get_db_schema('all');
            dbDelta($schema);
            $tables = $wpdb->get_col("SHOW TABLES LIKE 'wpt\\_core\\_%'");
            self::assertContains('wpt_core_posts', $tables);
            self::assertContains('wpt_core_options', $tables);

            $before = array_map(static fn(string $table): array => $wpdb->get_results("SHOW INDEX FROM $table", ARRAY_N), $tables);
            add_filter('query', $collect);
            $changes = dbDelta($schema);
            remove_filter('query', $collect);

            self::assertSame([], array_values(array_filter($errors)));
            self::assertSame('', $wpdb->last_error);
            self::assertSame([], preg_grep('/^(?:Added|Created)/', $changes) ?: []);
            self::assertSame($before, array_map(static fn(string $table): array => $wpdb->get_results("SHOW INDEX FROM $table", ARRAY_N), $tables));

            $wpdb->insert($wpdb->options, ['option_name' => 'a', 'option_value' => 'b', 'autoload' => 'off']);
            self::assertGreaterThan(0, $wpdb->insert_id);
        } finally {
            remove_filter('query', $collect);
            foreach ($tables ?? [] as $table) {
                $wpdb->query("DROP TABLE IF EXISTS $table");
            }
            $wpdb->set_prefix(\is_string($prefix) ? $prefix : 'wpt_');
            $GLOBALS['wpdb'] = $previous;
        }
    }

    #[Test]
    public function sizeOfATableIsRead(): void
    {
        $this->withTables(['t' => 'id int NOT NULL, PRIMARY KEY (id)'], function (\wpdb $wpdb): void {
            $row = $wpdb->get_row("SHOW TABLE STATUS LIKE 'wpt\\_d\\_t'", ARRAY_A);
            self::assertSame('', $wpdb->last_error);
            self::assertTrue(is_numeric($row['Data_length'] ?? null) && is_numeric($row['Index_length'] ?? null));
        });
    }

    #[Test]
    public function textIsStoredAsANumberInColumnsOfNumbers(): void
    {
        $this->withTables(['t' => 'id int NOT NULL, n bigint DEFAULT NULL, p decimal(10,2) DEFAULT NULL, name varchar(20) DEFAULT NULL, PRIMARY KEY (id)'], function (\wpdb $wpdb): void {
            // SQLite has no scale for a decimal
            $values = static function () use ($wpdb): array {
                [$n, $p, $name] = $wpdb->get_row('SELECT n, p, name FROM wpt_d_t', ARRAY_N);

                return [$n, (float) $p, $name];
            };

            self::assertSame(1, $wpdb->insert('wpt_d_t', ['id' => '1', 'n' => '', 'p' => '', 'name' => '']), $wpdb->last_error);
            self::assertSame(['0', 0.0, ''], $values());

            self::assertNotFalse($wpdb->replace('wpt_d_t', ['id' => '1', 'n' => '2.000000', 'p' => '1.50', 'name' => '2.000000']), $wpdb->last_error);
            self::assertSame(['2', 1.5, '2.000000'], $values());

            self::assertSame(1, $wpdb->update('wpt_d_t', ['n' => '-2.6', 'name' => ''], ['id' => '1.0']), $wpdb->last_error);
            self::assertSame(['-3', 1.5, ''], $values());

            $this->execute($wpdb, "INSERT INTO wpt_d_t SET `id` = '1', `n` = '4.0', `name` = '' ON DUPLICATE KEY UPDATE `n` = '', `name` = ''");
            self::assertSame(['0', 1.5, ''], $values());

            $this->execute($wpdb, "UPDATE wpt_d_t SET p = '', name = '', n = '7' WHERE id = 1");
            self::assertSame(['7', 0.0, ''], $values());

            self::assertSame(1, $wpdb->update('wpt_d_t', ['n' => null], ['id' => 1]), $wpdb->last_error);
            self::assertSame([null, 0.0, ''], $values());
        });
    }

    #[Test]
    public function columnIsChangedToNotNullWithADefault(): void
    {
        $this->withTables(['t' => 'id int NOT NULL, a tinyint(1) NOT NULL, PRIMARY KEY (id)'], function (\wpdb $wpdb): void {
            $this->execute($wpdb, 'ALTER TABLE wpt_d_t CHANGE COLUMN `a` a tinyint(1) DEFAULT 1 NOT NULL');
            $this->execute($wpdb, 'INSERT INTO wpt_d_t (id) VALUES (1)');
            // As The Events Calendar writes it
            $this->execute($wpdb, 'ALTER TABLE `wpt_d_t`ADD UNIQUE( `a` )');
            $this->execute($wpdb, "ALTER TABLE wpt_d_t ADD COLUMN b varchar(20) DEFAULT 'NOT NULL' NOT NULL COMMENT 'x'");
            self::assertSame(['1', 'NOT NULL'], $wpdb->get_row('SELECT a, b FROM wpt_d_t', ARRAY_N));
        });
    }

    /**
     * As the analytics of WooCommerce read it.
     */
    #[Test]
    public function aColumnOfAJoinedSubqueryNeedsNoGroup(): void
    {
        $this->withTables(self::PAIR, function (\wpdb $wpdb): void {
            $this->fillPair($wpdb);
            self::assertSame(
                [['day' => 'x', 'total' => '10', 'coupons' => '1']],
                $wpdb->get_results("SELECT CONCAT(a.name, '') AS day, SUM(a.n) AS total, COALESCE(used, 0) AS coupons FROM wpt_d_a a LEFT JOIN (SELECT id, COUNT(DISTINCT n) AS used FROM wpt_d_b GROUP BY id) lookup ON lookup.id = a.id WHERE a.id = 1 GROUP BY day", ARRAY_A),
            );
        });
    }

    /**
     * As MailPoet writes them.
     */
    #[Test]
    public function joinsThatNameAColumnByAnotherCase(): void
    {
        $tables = ['w' => 'ID bigint NOT NULL, state varchar(20) DEFAULT NULL, PRIMARY KEY (ID)', 'r' => 'num int NOT NULL, w_id bigint, state varchar(20) DEFAULT NULL, PRIMARY KEY (num)'];
        $this->withTables($tables, function (\wpdb $wpdb): void {
            $this->execute($wpdb, "INSERT INTO wpt_d_w (ID, state) VALUES (7, 'wc-done'), (8, 'wc-new')");
            $this->execute($wpdb, "INSERT INTO wpt_d_r (num, w_id, state) VALUES (1, 7, 'unknown'), (2, 8, 'kept')");
            $this->execute($wpdb, "UPDATE `wpt_d_r` AS rev, `wpt_d_w` AS wc SET rev.state = TRIM(LEADING 'wc-' FROM wc.state) WHERE wc.id = rev.w_id AND rev.state = 'unknown'");

            self::assertSame(['done', 'kept'], $wpdb->get_col('SELECT state FROM wpt_d_r ORDER BY num'));
            self::assertSame(['7'], $wpdb->get_col("SELECT STRAIGHT_JOIN w.id FROM wpt_d_w w LEFT JOIN wpt_d_r r ON w.id = r.w_id WHERE r.state = 'done'"));
        });
    }

    /**
     * An update that uses the tables of the SELECT, as MailPoet writes it.
     */
    #[Test]
    public function upsertFromASelectUsesItsTables(): void
    {
        $tables = [
            'u' => 'ID bigint NOT NULL, mail varchar(50) DEFAULT NULL, PRIMARY KEY (ID)',
            's' => "id int NOT NULL AUTO_INCREMENT, user_id bigint DEFAULT NULL, mail varchar(50) NOT NULL, `source` varchar(20) NOT NULL, deleted_at datetime DEFAULT NULL, note varchar(9) NOT NULL, PRIMARY KEY (id), UNIQUE KEY mail (mail)",
        ];
        $this->withTables($tables, function (\wpdb $wpdb): void {
            $this->execute($wpdb, "INSERT INTO wpt_d_u (ID, mail) VALUES (1, 'a'), (2, 'b'), (3, 'c')");
            $this->execute($wpdb, "INSERT INTO wpt_d_s (user_id, mail, `source`, deleted_at, note) VALUES (NULL, 'b', 'gone', '2024-01-01 00:00:00', 'n'), (9, 'c', 'form', '2024-01-01 00:00:00', 'n')");
            $this->execute($wpdb, "INSERT IGNORE INTO wpt_d_s (user_id, mail, `source`, deleted_at)
                SELECT wu.id, wu.mail, 'user', null FROM wpt_d_u wu LEFT JOIN wpt_d_s existingRow ON wu.mail = existingRow.mail WHERE wu.mail != ''
                ON DUPLICATE KEY UPDATE user_id = IF(existingRow.user_id IS NULL, wu.id, existingRow.user_id),
                deleted_at = IF(existingRow.`source` = 'gone' AND existingRow.deleted_at IS NOT NULL, NULL, existingRow.deleted_at),
                `source` = IF(existingRow.`source` = 'gone', VALUES(`source`), existingRow.`source`)");

            self::assertSame(
                [['1', 'a', 'user', null, ''], ['2', 'b', 'user', null, 'n'], ['9', 'c', 'form', '2024-01-01 00:00:00', 'n']],
                $wpdb->get_results('SELECT user_id, mail, `source`, deleted_at, note FROM wpt_d_s ORDER BY mail', ARRAY_N),
            );
        });
    }

    /**
     * Keys of binary columns, as Wordfence has them.
     */
    #[Test]
    public function binaryColumnsAreKeys(): void
    {
        $zeros = str_repeat('\\0', 4);
        $tables = ['b' => "ip binary(4) NOT NULL DEFAULT '$zeros', kind varchar(9) NOT NULL DEFAULT 'x', hits int NOT NULL DEFAULT 0, body blob, PRIMARY KEY (ip, kind), KEY ip (ip), KEY kind (kind, ip)"];
        $this->withTables($tables, function (\wpdb $wpdb): void {
            foreach ([1, 2] as $hits) {
                $this->execute($wpdb, "INSERT INTO wpt_d_b (ip, kind, hits, body) VALUES (X'7F0000ff', 'x', 1, X'613a007b7d') ON DUPLICATE KEY UPDATE hits = hits + 1");
                self::assertSame((string) $hits, $wpdb->get_var("SELECT hits FROM wpt_d_b WHERE ip = X'7F0000FF' AND kind = 'x'"));
            }
            $this->execute($wpdb, "INSERT IGNORE INTO wpt_d_b (ip, kind) VALUES (X'7F0000FF', 'x'), (X'01020304', 'y')");
            $this->execute($wpdb, "INSERT INTO wpt_d_b (kind) VALUES ('z')");
            $this->execute($wpdb, "REPLACE INTO wpt_d_b (ip, kind, hits) VALUES (X'01020304', 'y', 9)");

            self::assertSame(
                [['00000000', '0'], ['01020304', '9'], ['7F0000FF', '2']],
                $wpdb->get_results('SELECT HEX(ip), hits FROM wpt_d_b ORDER BY ip', ARRAY_N),
            );
            self::assertSame(["\x7f\x00\x00\xff", "a:\0{}"], $wpdb->get_row("SELECT ip, body FROM wpt_d_b WHERE ip IN (X'7F0000FF')", ARRAY_N));
            self::assertContains('PRIMARY', $wpdb->get_col('SHOW INDEX FROM wpt_d_b', 2));

            // The bytes themselves, not UTF-8 and with a backslash
            $bytes = "\xe3\xb0\\\0";
            self::assertSame(1, $wpdb->insert('wpt_d_b', ['ip' => $bytes, 'kind' => 'raw', 'body' => 'C:\\temp\\101']), $wpdb->last_error);
            self::assertSame([$bytes, 'C:\\temp\\101'], $wpdb->get_row($wpdb->prepare('SELECT ip, body FROM wpt_d_b WHERE ip = %s', $bytes), ARRAY_N), $wpdb->last_error);
        });
    }

    /**
     * The statistics and lists of GiveWP.
     */
    #[Test]
    public function subqueriesHaveTheirOwnTables(): void
    {
        $tables = [
            'donor' => 'id int NOT NULL, name varchar(20) DEFAULT NULL, PRIMARY KEY (id)',
            'gift' => "`ID` int NOT NULL, donor varchar(20) NOT NULL DEFAULT '', note text, PRIMARY KEY (`ID`)",
            'about' => 'about_id int NOT NULL, donor_id int NOT NULL, v varchar(20) DEFAULT NULL, PRIMARY KEY (about_id)',
        ];
        $this->withTables($tables, function (\wpdb $wpdb): void {
            $this->execute($wpdb, "INSERT INTO wpt_d_donor VALUES (1, 'a'), (2, 'b')");
            $this->execute($wpdb, "INSERT INTO wpt_d_gift VALUES (7, '1', 'x'), (8, '1', 'SELECT STRAIGHT_JOIN y')");
            $this->execute($wpdb, "INSERT INTO wpt_d_about VALUES (1, 1, 'c')");

            self::assertSame('2', $wpdb->get_var('SELECT (SELECT STRAIGHT_JOIN COUNT(DISTINCT g.ID) FROM wpt_d_gift AS g INNER JOIN wpt_d_donor d ON d.id = g.donor) AS n'), $wpdb->last_error);
            self::assertSame(['7', '8'], $wpdb->get_col('SELECT g.ID FROM wpt_d_gift g INNER JOIN wpt_d_donor d ON g.donor = d.id ORDER BY g.ID'), $wpdb->last_error);
            self::assertSame(
                [['1', 'c']],
                $wpdb->get_results("SELECT id, x.v FROM wpt_d_donor LEFT JOIN wpt_d_about x ON ID = x.donor_id WHERE EXISTS (SELECT 1 FROM wpt_d_gift g WHERE g.ID > 0 AND g.donor = wpt_d_donor.id) ORDER BY id", ARRAY_N),
                $wpdb->last_error,
            );
        });
    }

    #[Test]
    public function anEmptyTextInAListIsZero(): void
    {
        $this->withTables(self::PAIR, function (\wpdb $wpdb): void {
            $this->execute($wpdb, 'INSERT INTO wpt_d_a (id) VALUES (1), (2)');
            self::assertSame(['1', '2'], $wpdb->get_col("SELECT id FROM wpt_d_a WHERE id NOT IN ('') ORDER BY id"), $wpdb->last_error);
            self::assertSame(['2'], $wpdb->get_col("SELECT a.id FROM wpt_d_a a WHERE a.id IN ('', '2')"), $wpdb->last_error);
        });
    }

    #[Test]
    public function theCaseOfAColumnOfWordPressIsIgnored(): void
    {
        $wpdb = $this->getTestWpdb();
        self::assertNotNull($wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.Id AND m.meta_key = 'x'"), $wpdb->last_error);
    }

    #[Test]
    public function sqlWithinATextStays(): void
    {
        self::assertSame('SELECT STRAIGHT_JOIN y', $this->getTestWpdb()->get_var("SELECT CONCAT('SELECT STRAIGHT_JOIN ', 'y')"));
    }

    /**
     * What WP Statistics, Easy Digital Downloads and MailPoet run.
     */
    #[Test]
    public function groupsWithAnOffset(): void
    {
        $this->withTables(self::PAIR, function (\wpdb $wpdb): void {
            $this->execute($wpdb, "INSERT INTO wpt_d_a (id, n, name) VALUES (1, 1, 'x'), (2, 1, 'x'), (3, 2, 'y')");
            self::assertSame(
                [['x', '1', '2'], ['y', '2', '1']],
                $wpdb->get_results('SELECT a.name AS name, a.n, COUNT(a.id) AS `c` FROM wpt_d_a AS a GROUP BY a.n ORDER BY `c` DESC LIMIT 5 OFFSET 0', ARRAY_N),
                $wpdb->last_error,
            );
            // Wordfence
            self::assertSame(
                ['1', '2'],
                array_column($wpdb->get_results('SELECT *, COUNT(name) AS names, SUM(ids) AS total FROM (SELECT *, SUM(id) AS ids FROM wpt_d_a WHERE id > 0 GROUP BY name) t GROUP BY n ORDER BY n LIMIT 10'), 'n'),
                $wpdb->last_error,
            );
            self::assertSame('n', $wpdb->get_var("SELECT 'n' FROM `wpt_d_a` ORDER BY 'id' ASC LIMIT 1"), $wpdb->last_error);
        });
    }

    /**
     * Advanced Custom Fields keeps a date as 20260105.
     */
    #[Test]
    public function aDateWithoutSeparatorsIsADate(): void
    {
        $this->withTables(['d' => 'id int NOT NULL, v longtext, PRIMARY KEY (id)'], function (\wpdb $wpdb): void {
            $this->execute($wpdb, "INSERT INTO wpt_d_d VALUES (1, '20260105'), (2, '2026-02-01'), (3, '20260301103000'), (4, 'none')");
            foreach ([
                "CAST(v AS DATE) >= '20260101'" => ['1', '2', '3'],
                "CAST(v AS DATE) = '2026-01-05'" => ['1'],
                "CAST(v AS DATE) < '2026-02-01'" => ['1'],
                "CAST(v AS DATE) BETWEEN '20260101' AND '20260201'" => ['1', '2'],
                "CAST(v AS DATE) NOT BETWEEN '20260101' AND '20260201'" => ['3'],
                "CAST(v AS DATE) IN ('20260105', '20260201')" => ['1', '2'],
                "CAST(v AS DATETIME) > '2026-03-01 10:00:00'" => ['3'],
                "CAST(v AS DATETIME) <= '20260105'" => ['1'],
            ] as $condition => $ids) {
                self::assertSame($ids, $wpdb->get_col("SELECT id FROM wpt_d_d WHERE $condition ORDER BY id"), $condition . ' ' . $wpdb->last_error);
            }
        });
    }

    /**
     * The markers of WP Go Maps.
     */
    #[Test]
    public function pointsAreStoredAndRead(): void
    {
        $this->withTables(['p' => 'id int NOT NULL, at POINT, PRIMARY KEY (id)'], function (\wpdb $wpdb): void {
            $this->execute($wpdb, $wpdb->prepare('INSERT INTO wpt_d_p (id, at) VALUES (1, ST_GeomFromText(%s))', 'POINT(35.5 -139.25)'));
            $this->execute($wpdb, "INSERT INTO wpt_d_p (id, at) VALUES (2, ST_PointFromText(CONCAT('POINT(', 1.5, ' ', 2, ')')))");
            self::assertSame(['35.5', '-139.25', 'POINT(35.5 -139.25)'], $wpdb->get_row('SELECT ST_X(at), ST_Y(at), ST_AsText(at) FROM wpt_d_p WHERE id = 1', ARRAY_N), $wpdb->last_error);
            self::assertSame('2', $wpdb->get_var('SELECT id FROM wpt_d_p WHERE ST_X(at) < 10'), $wpdb->last_error);
        });
    }

    /**
     * What Smush and WooPayments run.
     */
    #[Test]
    public function anArrayOfJsonGrowsAndAConditionIsANumber(): void
    {
        $this->withTables(['j' => 'id int NOT NULL, v longtext, PRIMARY KEY (id)'], function (\wpdb $wpdb): void {
            $this->execute($wpdb, "INSERT INTO wpt_d_j VALUES (1, '[]')");
            $this->execute($wpdb, "UPDATE wpt_d_j SET v = JSON_ARRAY_APPEND(v, '$', JSON_EXTRACT(CONCAT('[', '{\"a\": 1}', ']'), '$[0]'))");
            self::assertSame([['a' => 1]], json_decode((string) $wpdb->get_var('SELECT v FROM wpt_d_j'), true), $wpdb->last_error);
            self::assertSame('x', $wpdb->get_var("SELECT name FROM (SELECT 'x' AS name, EXISTS(SELECT id FROM wpt_d_j WHERE id = 1 LIMIT 1) AS has_one) AS s WHERE s.has_one = 1"), $wpdb->last_error);
        });
    }

    /**
     * Queries by the fields of Advanced Custom Fields.
     */
    #[Test]
    public function fieldsAreOrderedComparedAndCounted(): void
    {
        $this->withTables(['f' => 'id int NOT NULL, v longtext, t longtext, PRIMARY KEY (id)'], function (\wpdb $wpdb): void {
            $this->execute($wpdb, "INSERT INTO wpt_d_f VALUES (1, '20260105', '09:30:00'), (2, 'none', '23:59:59'), (3, '20251231', '12:00:00'), (4, NULL, NULL)");

            // NULL is before any value
            self::assertSame(['2', '4', '3', '1'], $wpdb->get_col('SELECT id FROM wpt_d_f ORDER BY CAST(v AS DATE) ASC, id'), $wpdb->last_error);
            self::assertSame(['1', '3', '2', '4'], $wpdb->get_col('SELECT id FROM wpt_d_f ORDER BY CAST(v AS DATE) DESC, id'), $wpdb->last_error);
            self::assertSame(['4', '1', '3', '2'], $wpdb->get_col('SELECT f.id FROM wpt_d_f f ORDER BY f.t'), $wpdb->last_error);

            self::assertSame('4', $wpdb->get_var('SELECT COUNT(DISTINCT f.id) FROM wpt_d_f f LEFT JOIN wpt_d_f g ON g.id = f.id ORDER BY g.t DESC'), $wpdb->last_error);

            // The rows of all pages
            self::assertSame(['3'], $wpdb->get_col('SELECT SQL_CALC_FOUND_ROWS id FROM wpt_d_f ORDER BY id LIMIT 2, 1'));
            self::assertSame('4', $wpdb->get_var('SELECT FOUND_ROWS()'));

            self::assertSame(['1'], $wpdb->get_col("SELECT id FROM wpt_d_f WHERE CAST(t AS TIME) < '12:00'"), $wpdb->last_error);
            self::assertSame(['1', '3'], $wpdb->get_col("SELECT id FROM wpt_d_f WHERE CAST(t AS TIME) BETWEEN '09:00:00' AND '12:00' ORDER BY id"), $wpdb->last_error);
            self::assertSame(['2026', '1', '5'], $wpdb->get_row('SELECT YEAR(v), MONTH(v), DAY(v) FROM wpt_d_f WHERE id = 1', ARRAY_N), $wpdb->last_error);
            self::assertSame(['1'], $wpdb->get_col("SELECT id FROM wpt_d_f WHERE id < 2 AND STR_TO_DATE(v, '%Y%m%d') >= '2026-01-01'"), $wpdb->last_error);
            self::assertSame(['2024-03-05', '2024-03-05 14:07:00'], $wpdb->get_row("SELECT STR_TO_DATE('05.03.2024', '%d.%m.%Y'), STR_TO_DATE('Mar 5, 2024 02:07 PM', '%b %e, %Y %h:%i %p')", ARRAY_N), $wpdb->last_error);
            self::assertSame([], $wpdb->get_results($wpdb->prepare('SELECT id FROM wpt_d_f WHERE CAST(v AS SIGNED) = %s AND id = %s', 'abc', 'x')));
            self::assertSame('', $wpdb->last_error);
        });
    }

    /**
     * The numbers of users by role that Wordfence keeps.
     */
    #[Test]
    public function aSelectCountsByDuplicateKeys(): void
    {
        $tables = ['c' => 'role varbinary(50) NOT NULL, off tinyint(1) NOT NULL, n bigint NOT NULL DEFAULT 0, PRIMARY KEY (role, off)', 'u' => 'id int NOT NULL, meta_value longtext, s int, PRIMARY KEY (id)'];
        $this->withTables($tables, function (\wpdb $wpdb): void {
            $this->execute($wpdb, "INSERT INTO wpt_d_u VALUES (1, 'a', NULL), (2, 'a', NULL), (3, 'b', 5)");
            foreach ([1, 2] as $_) {
                $this->execute($wpdb, 'INSERT INTO wpt_d_c SELECT u.meta_value AS role, u.s IS NULL AS off, 1 AS n FROM wpt_d_u u WHERE id > 0 ON DUPLICATE KEY UPDATE n = n + 1;');
            }
            self::assertSame([['a', '1', '4'], ['b', '0', '2']], $wpdb->get_results('SELECT * FROM wpt_d_c ORDER BY role', ARRAY_N), $wpdb->last_error);
        });
    }

    /**
     * What GiveWP joins for its subscriptions.
     */
    #[Test]
    public function aConditionNamesTheTablesJoinedSoFar(): void
    {
        $this->withTables(['m' => 'm_id int NOT NULL, a_id int, v longtext, PRIMARY KEY (m_id)', ...self::PAIR], function (\wpdb $wpdb): void {
            $this->execute($wpdb, "INSERT INTO wpt_d_a (id, name) VALUES (1, 'id')");
            $this->execute($wpdb, 'INSERT INTO wpt_d_b (id) VALUES (7)');
            $this->execute($wpdb, "INSERT INTO wpt_d_m VALUES (1, 1, '7')");
            self::assertSame(['1', '7'], $wpdb->get_row("SELECT wpt_d_a.id, s.id AS s FROM wpt_d_a LEFT JOIN wpt_d_m x ON ID = x.a_id AND wpt_d_a.name = 'id' LEFT JOIN wpt_d_b s ON x.v = s.id", ARRAY_N), $wpdb->last_error);
        });
    }

    /**
     * Wordfence keeps the time of a lock in a column of binary data.
     */
    #[Test]
    public function numbersAreKeptInBinaryColumns(): void
    {
        $this->withTables(['s' => "name varchar(20) NOT NULL, value longblob, autoload varchar(3) NOT NULL DEFAULT 'yes', PRIMARY KEY (name)"], function (\wpdb $wpdb): void {
            $insert = "INSERT IGNORE INTO wpt_d_s (name, value, autoload) VALUES ('lock', 1700000060, 'no')";
            self::assertSame(1, $wpdb->query($insert), $wpdb->last_error);
            self::assertSame(0, $wpdb->query($insert), $wpdb->last_error);
            self::assertSame('1700000060', $wpdb->get_var("SELECT value FROM wpt_d_s WHERE name = 'lock'"));
            self::assertSame(0, $wpdb->query("DELETE FROM wpt_d_s WHERE name = 'lock' AND value < 1700000000"), $wpdb->last_error);
            self::assertSame(0, $wpdb->delete('wpt_d_s', ['name' => 'lock', 'value' => 1], ['%s', '%d']), $wpdb->last_error);
            self::assertSame(1, $wpdb->query("DELETE FROM wpt_d_s WHERE name = 'lock' AND value < 1700000100"), $wpdb->last_error);
            self::assertSame(1, $wpdb->query('INSERT INTO wpt_d_s (value, name) VALUES (5, 1)'), $wpdb->last_error);
            self::assertSame(1, $wpdb->delete('wpt_d_s', ['value' => 5], ['%d']), $wpdb->last_error);
        });
    }

    #[Test]
    public function allInOneWPMigrationGoesThroughWpdb(): void
    {
        class_exists(\Ai1wm_Database::class, false) || require __DIR__ . '/Fixtures/ai1wm-database.php';
        $this->withTables(['m' => 'id int NOT NULL AUTO_INCREMENT, name varchar(50), PRIMARY KEY (id)', 'n' => 'id int NOT NULL'], function (\wpdb $wpdb): void {
            $global = $GLOBALS['wpdb'];
            $GLOBALS['wpdb'] = $wpdb;
            try {
                AllInOneMigration::register();
            } finally {
                $GLOBALS['wpdb'] = $global;
            }

            $client = \Ai1wm_Database_Utility::$client;
            self::assertInstanceOf(AllInOneMigrationDatabase::class, $client);
            self::assertTrue($client->has_auto_increment('wpt_d_m'));
            self::assertFalse($client->has_auto_increment('wpt_d_n'));

            $name = "100% of 'it'\\n\n?";
            self::assertFalse($client->query("INSERT INTO wpt_d_m (name) VALUES ('" . $client->escape($name) . "'), (NULL)"));
            $result = $client->query('SELECT name, id FROM wpt_d_m ORDER BY id');
            self::assertSame(2, $client->num_rows($result));
            self::assertSame(['name' => $name, 'id' => '1'], $client->fetch_assoc($result));
            self::assertSame([null, '2'], $client->fetch_row($result));
            self::assertFalse($client->fetch_row($result));

            $failed = $client->query('SELECT missing FROM wpt_d_m');
            self::assertFalse($client->fetch_assoc($failed));
            self::assertNotSame('', $client->error());
        });
    }

    #[Test]
    public function tablesAreListedByAPattern(): void
    {
        $this->withTables(['l' => 'id int', 'lo' => 'id int'], function (\wpdb $wpdb): void {
            $column = 'Tables_in_' . $wpdb->dbname;
            $show = fn(string $where): array => $wpdb->get_col("SHOW FULL TABLES WHERE `Table_type` = 'BASE TABLE' AND ($where)");
            self::assertSame(['wpt_d_l', 'wpt_d_lo'], $show("`$column` REGEXP '^wpt_d_l'"), $wpdb->last_error);
            self::assertSame(['wpt_d_l'], $show("`$column` REGEXP '^wpt_d_l' AND `$column` NOT REGEXP 'o$'"), $wpdb->last_error);
        });
    }

    /**
     * My Calendar lists the dates of its events this way.
     */
    #[Test]
    public function allColumnsOfJoinedTablesAreGroupedByAKey(): void
    {
        $this->withTables(['o' => 'oid int NOT NULL, event int NOT NULL, begin datetime, PRIMARY KEY (oid)', 'e' => 'eid int NOT NULL, title varchar(9), PRIMARY KEY (eid)'], function (\wpdb $wpdb): void {
            $this->execute($wpdb, "INSERT INTO wpt_d_o VALUES (1, 7, '2026-01-02 10:00:00'), (2, 7, '2026-01-01 10:00:00')");
            $this->execute($wpdb, "INSERT INTO wpt_d_e VALUES (7, 'x')");
            self::assertSame([['2', '7', '2026-01-01 10:00:00', '7', 'x', '2026'], ['1', '7', '2026-01-02 10:00:00', '7', 'x', '2026']], $wpdb->get_results(
                "SELECT *, YEAR(begin) AS y FROM wpt_d_o AS o JOIN wpt_d_e AS e ON (eid = event) WHERE DATE(begin) BETWEEN '2026-01-01' AND '2026-01-03' GROUP BY o.oid ORDER BY begin, title",
                ARRAY_N,
            ), $wpdb->last_error);
        });
    }

    /**
     * Booking Package copies a calendar this way.
     */
    #[Test]
    public function rowsAreCopiedUnderNewIds(): void
    {
        $this->withTables(['r' => 'id int NOT NULL AUTO_INCREMENT, name varchar(9), PRIMARY KEY (id)', 'c' => 'name varchar(9)'], function (\wpdb $wpdb): void {
            $this->execute($wpdb, "INSERT INTO wpt_d_r (name) VALUES ('a')");
            $this->execute($wpdb, "INSERT INTO wpt_d_c VALUES ('b')");
            $this->execute($wpdb, 'INSERT INTO wpt_d_r SELECT 0, wpt_d_c.* FROM wpt_d_c');
            $this->execute($wpdb, 'INSERT INTO wpt_d_r (id, name) SELECT NULL, name FROM wpt_d_c');
            self::assertSame(['a', 'b', 'b'], $wpdb->get_col('SELECT name FROM wpt_d_r ORDER BY id'));
            self::assertSame('0', $wpdb->get_var('SELECT COUNT(*) FROM wpt_d_r WHERE id < 1'));
        });
    }

    #[Test]
    public function timesAreReadAndSubtracted(): void
    {
        $wpdb = $this->getTestWpdb();
        self::assertSame(['26:30:05', '-00:30:00', '01:15:00', null], $wpdb->get_row(
            "SELECT TIMEDIFF('2026-01-02 12:30:05', '2026-01-01 10:00:00'), TIMEDIFF('2026-01-01 10:00:00', '2026-01-01 10:30:00'), TIMEDIFF('10:15:00', '09:00:00'), TIMEDIFF('2026-01-01 10:00:00', NULL)",
            ARRAY_N,
        ), $wpdb->last_error);
        self::assertSame(['1', '1'], $wpdb->get_row('SELECT UTC_TIMESTAMP = UTC_TIMESTAMP(), SYSDATE() > NOW() - INTERVAL 1 HOUR', ARRAY_N), $wpdb->last_error);
    }

    #[Test]
    public function groupConcatOrdersBySeveralColumns(): void
    {
        $this->withTables(['g' => 'id int NOT NULL, a int, b int, v varchar(9), PRIMARY KEY (id)'], function (\wpdb $wpdb): void {
            $this->execute($wpdb, "INSERT INTO wpt_d_g VALUES (1, 1, 2, 'x'), (2, 2, 1, 'y'), (3, 1, 1, 'z')");
            self::assertSame('2y,1z,1x', $wpdb->get_var('SELECT GROUP_CONCAT(a, v ORDER BY a DESC, b) FROM wpt_d_g'), $wpdb->last_error);
            self::assertSame('y|z|x', $wpdb->get_var("SELECT GROUP_CONCAT(v ORDER BY a DESC, b SEPARATOR '|') FROM wpt_d_g"), $wpdb->last_error);
        });
    }

    #[Test]
    public function theTableOfWPActivityLogIsMadeWhenItIsMissing(): void
    {
        class_exists(Occurrences_Entity::class) || require __DIR__ . '/Fixtures/activity-log-entity.php';

        $wpdb = $this->getTestWpdb();
        $table = $wpdb->prefix . 'wsal_occurrences';
        $calls = Occurrences_Entity::$calls;
        $wpdb->query("DROP TABLE IF EXISTS $table");
        ActivityLog::register();
        try {
            self::assertSame(1, $wpdb->insert($table, ['alert_id' => 1000]), $wpdb->last_error);
            self::assertSame(1, $wpdb->insert_id);
            self::assertSame('1000', $wpdb->get_var("SELECT alert_id FROM $table"));
            self::assertSame($calls + 1, Occurrences_Entity::$calls);
        } finally {
            remove_all_filters('wppack_db_retry_query');
            $wpdb->query("DROP TABLE IF EXISTS $table");
        }
    }

    /**
     * update_option('a', null)
     */
    #[Test]
    public function nullInAColumnThatIsNotNullIsItsZero(): void
    {
        $this->withTables(['n' => 'id int NOT NULL, v longtext NOT NULL, n int NOT NULL DEFAULT 5, o int, PRIMARY KEY (id)'], function (\wpdb $wpdb): void {
            $this->execute($wpdb, "INSERT INTO wpt_d_n VALUES (1, 'x', 1, 1)");
            self::assertSame(1, $wpdb->update('wpt_d_n', ['v' => null, 'n' => null, 'o' => null], ['id' => 1]), $wpdb->last_error);
            self::assertSame(['1', '', '0', null], $wpdb->get_row('SELECT * FROM wpt_d_n', ARRAY_N));
        });
    }

    /**
     * What Event Tickets, Smash Balloon and ProfilePress run.
     */
    #[Test]
    public function patternsHintsAndJoinsWithoutAWordBefore(): void
    {
        $this->withTables(['m' => 'id int NOT NULL, a_id int, meta_value longtext, PRIMARY KEY (id)', ...self::PAIR], function (\wpdb $wpdb): void {
            $this->execute($wpdb, "INSERT INTO wpt_d_a (id, name) VALUES (1, 'a_1'), (2, 'ab1')");
            $this->execute($wpdb, "INSERT INTO wpt_d_m VALUES (1, 1, '2')");
            self::assertSame(['1'], $wpdb->get_col("SELECT SQL_NO_CACHE id FROM wpt_d_a WHERE name LIKE ('a\\_%')"), $wpdb->last_error);
            self::assertSame(['1'], $wpdb->get_col("SELECT a.id FROM wpt_d_a a WHERE a.name LIKE CONCAT('%', 'A\\_', '%') AND a.id > 0"), $wpdb->last_error);
            self::assertSame('2', $wpdb->get_var('SELECT x.id FROM wpt_d_a JOIN wpt_d_a x ON wpt_d_a.id != x.id JOIN wpt_d_m m ON wpt_d_a.id = m.a_id WHERE x.id = m.meta_value'), $wpdb->last_error);

            $this->execute($wpdb, 'ALTER TABLE wpt_d_m CHANGE a_id b_id int');
            $this->execute($wpdb, 'CREATE TABLE IF NOT EXISTS wpt_d_m (id int NOT NULL, a_id int, PRIMARY KEY (id), KEY a_id (a_id))');
            self::assertSame(['PRIMARY'], $wpdb->get_col('SHOW INDEX FROM wpt_d_m', 2));
        });
    }

    /**
     * What GiveWP runs.
     */
    #[Test]
    public function textAmongNumbersAndTimes(): void
    {
        $tables = ['m' => 'id int NOT NULL, k varchar(20), meta_value longtext, t datetime NULL, PRIMARY KEY (id)', ...self::PAIR];
        $this->withTables($tables, function (\wpdb $wpdb): void {
            self::assertSame(1, $wpdb->insert('wpt_d_m', ['id' => 1, 'k' => 'rate', 'meta_value' => '4', 't' => '']), $wpdb->last_error);
            $this->execute($wpdb, 'INSERT INTO wpt_d_a (id) VALUES (4)');
            self::assertSame(2.0, (float) $wpdb->get_var('SELECT SUM(IFNULL(m.meta_value, 0) * 2 / IFNULL(m.meta_value, 1)) FROM wpt_d_m m'), $wpdb->last_error);
            self::assertSame('1', $wpdb->get_var("SELECT COUNT(*) FROM (SELECT meta_value AS former FROM wpt_d_m WHERE k = 'rate') AS x WHERE x.former IN (SELECT id FROM wpt_d_a)"), $wpdb->last_error);
            self::assertSame('4', $wpdb->get_var("SELECT id FROM wpt_d_a WHERE id = ( SELECT meta_value FROM wpt_d_m WHERE k = 'rate' )"), $wpdb->last_error);
            $this->execute($wpdb, 'START TRANSACTION');
            self::assertSame([], $wpdb->get_results($wpdb->prepare('SELECT * FROM wpt_d_a WHERE id = %s AND id <> %s', 'new', '9 or so')), $wpdb->last_error);
            self::assertSame('', $wpdb->last_error);
            $this->execute($wpdb, 'COMMIT');
            $this->execute($wpdb, 'COMMIT');
        });
    }

    /**
     * What Everest Forms and Forminator run.
     */
    #[Test]
    public function anOrderNamesTheSelectedColumn(): void
    {
        $this->withTables(self::PAIR, function (\wpdb $wpdb): void {
            $this->execute($wpdb, 'INSERT INTO wpt_d_a (id) VALUES (1), (2)');
            $this->execute($wpdb, 'INSERT INTO wpt_d_b (id) VALUES (1), (2)');
            self::assertSame(['2', '1'], $wpdb->get_col('SELECT DISTINCT wpt_d_a.id FROM wpt_d_a INNER JOIN wpt_d_b WHERE wpt_d_a.id = wpt_d_b.id ORDER BY id DESC'), $wpdb->last_error);
            self::assertSame('1', $wpdb->get_var("SELECT EXISTS ( SELECT 1 FROM information_schema.tables WHERE table_name = 'wpt_d_a' )"), $wpdb->last_error);
        });
    }

    #[Test]
    public function aTableWithSignedNumbersAndAColumnNamedEnd(): void
    {
        $this->withTables(['e' => 'id int NOT NULL, rate decimal(3.2) DEFAULT 0.00, q int signed NOT NULL default 0, name varchar(255), end datetime DEFAULT NULL, PRIMARY KEY (id)'], function (\wpdb $wpdb): void {
            $this->execute($wpdb, 'CREATE INDEX name_q ON wpt_d_e (name(100), q)');
            $this->execute($wpdb, "INSERT INTO wpt_d_e (id, q, name) VALUES (1, -5, 'a')");
            self::assertSame('-5', $wpdb->get_var("SELECT q FROM wpt_d_e WHERE q < 0 AND (end >= '2024-01-01' OR end IS NULL)"), $wpdb->last_error);
            self::assertContains('name_q', $wpdb->get_col('SHOW INDEX FROM wpt_d_e', 2));
        });
    }

    #[Test]
    public function theStartOfATextIsAKey(): void
    {
        $tables = ['k' => "id int NOT NULL AUTO_INCREMENT, url text NOT NULL, `Code` varchar(300) NOT NULL DEFAULT '', n int, PRIMARY KEY (id), UNIQUE KEY u (url(50), `Code`(40))"];
        $this->withTables($tables, function (\wpdb $wpdb): void {
            foreach ([1, 2] as $n) {
                $this->execute($wpdb, "INSERT INTO wpt_d_k (url, `Code`, n) VALUES ('/a', 'c', $n) ON DUPLICATE KEY UPDATE n = VALUES(n)");
            }
            self::assertSame(['2'], $wpdb->get_col('SELECT n FROM wpt_d_k'), $wpdb->last_error);
        });
    }

    #[Test]
    public function aRegularExpressionReplacesWithItsGroups(): void
    {
        self::assertSame(
            ['05.03.2024', 'x x', 'a$1b'],
            $this->getTestWpdb()->get_row("SELECT REGEXP_REPLACE('2024-03-05', '([0-9]+)-([0-9]+)-([0-9]+)', '$3.$2.$1'), REGEXP_REPLACE('Abc abc', 'ABC', 'x'), REGEXP_REPLACE('a/b', '/', '\\\\$1')", ARRAY_N),
        );
    }

    #[Test]
    public function everyRowOfAUnionIsInserted(): void
    {
        $this->withTables(['u' => 'id int NOT NULL AUTO_INCREMENT, name varchar(9), PRIMARY KEY (id)'], function (\wpdb $wpdb): void {
            self::assertSame(3, $this->execute($wpdb, "INSERT INTO wpt_d_u (id, name) SELECT 0, 'a' UNION ALL SELECT 0, 'b' UNION ALL SELECT 0, 'b'"));
            self::assertSame(2, $this->execute($wpdb, "INSERT INTO wpt_d_u (id, name) SELECT 9, 'd' UNION SELECT NULL, 'c' UNION SELECT NULL, 'c'"));
            self::assertSame(['a', 'b', 'b', 'c', 'd'], $wpdb->get_col('SELECT name FROM wpt_d_u ORDER BY name'));
            self::assertSame('5', $wpdb->get_var('SELECT COUNT(DISTINCT id) FROM wpt_d_u WHERE id > 0'));
        });
    }

    #[Test]
    public function binaryColumnsAreFoundInListsAndRanges(): void
    {
        $this->withTables(['h' => 'id int NOT NULL, hash varbinary(16), PRIMARY KEY (id)'], function (\wpdb $wpdb): void {
            $this->execute($wpdb, "INSERT INTO wpt_d_h (id, hash) VALUES (1, 'aa'), (2, 'bb'), (3, 'cc')");
            self::assertSame(['1', '3'], $wpdb->get_col("SELECT id FROM wpt_d_h WHERE hash IN ('aa', 'cc') ORDER BY id"), $wpdb->last_error);
            self::assertSame(['1', '3'], $wpdb->get_col($wpdb->prepare('SELECT id FROM wpt_d_h WHERE hash IN (%s, %s) ORDER BY id', 'aa', 'cc')), $wpdb->last_error);
            self::assertSame(['2'], $wpdb->get_col("SELECT id FROM wpt_d_h h WHERE h.hash NOT IN ('aa', 'cc')"), $wpdb->last_error);
            self::assertSame(['2', '3'], $wpdb->get_col("SELECT id FROM wpt_d_h WHERE hash BETWEEN 'b' AND 'd' ORDER BY id"), $wpdb->last_error);
            self::assertSame(['1'], $wpdb->get_col($wpdb->prepare('SELECT id FROM wpt_d_h WHERE hash NOT BETWEEN %s AND %s', 'b', 'd')), $wpdb->last_error);

            $this->execute($wpdb, "UPDATE wpt_d_h SET hash = CONCAT('d', 'd') WHERE id = 1");
            $this->execute($wpdb, "INSERT INTO wpt_d_h (id, hash) VALUES (4, LOWER('EE'))");
            $this->execute($wpdb, "INSERT INTO wpt_d_h (id, hash) SELECT 5, 'ff'");
            self::assertSame(['1', '4', '5'], $wpdb->get_col("SELECT id FROM wpt_d_h WHERE hash = 'dd' OR hash = 'ee' OR hash = 'ff' ORDER BY id"), $wpdb->last_error);
        });
    }

    #[Test]
    public function aSelectOfDistinctRowsCountsEachOnce(): void
    {
        $this->withTables(['s' => 'name varchar(9) NOT NULL, n int, PRIMARY KEY (name)', 'f' => 'id int NOT NULL, name varchar(9), PRIMARY KEY (id)'], function (\wpdb $wpdb): void {
            $this->execute($wpdb, "INSERT INTO wpt_d_f (id, name) VALUES (1, 'x'), (2, 'x'), (3, 'y')");
            foreach ([1, 2] as $n) {
                $this->execute($wpdb, 'INSERT INTO wpt_d_s (name, n) SELECT DISTINCT name, 1 FROM wpt_d_f ON DUPLICATE KEY UPDATE n = n + 1');
                self::assertSame([(string) $n, (string) $n], $wpdb->get_col('SELECT n FROM wpt_d_s ORDER BY name'));
            }
        });
    }

    #[Test]
    public function aZeroDateIsKeptInAText(): void
    {
        $this->withTables(['z' => 'id int NOT NULL, v longtext, at datetime, PRIMARY KEY (id)'], function (\wpdb $wpdb): void {
            $zero = '0000-00-00 00:00:00';
            self::assertSame(1, $wpdb->insert('wpt_d_z', ['id' => 1, 'v' => $zero, 'at' => $zero]), $wpdb->last_error);
            $this->execute($wpdb, "INSERT INTO wpt_d_z (id, v, at) VALUES (2, '$zero', '$zero')");
            self::assertSame([$zero, $zero], $wpdb->get_col('SELECT v FROM wpt_d_z ORDER BY id'));
            self::assertSame([$zero, $zero], $wpdb->get_col('SELECT at FROM wpt_d_z ORDER BY id'));
            self::assertSame(1, $wpdb->update('wpt_d_z', ['v' => '0000-00-00'], ['v' => $zero, 'id' => 2]), $wpdb->last_error);
            self::assertSame('2', $wpdb->get_var($wpdb->prepare('SELECT id FROM wpt_d_z WHERE v = %s AND at = %s', '0000-00-00', $zero)), $wpdb->last_error);
        });
    }

    #[Test]
    public function anUpsertFromASelectReadsTheRowThatIsThere(): void
    {
        $this->withTables(self::PAIR, function (\wpdb $wpdb): void {
            $this->fillPair($wpdb);
            $this->execute($wpdb, "INSERT INTO wpt_d_b (id, n, name) SELECT s.id, s.n, s.name FROM wpt_d_a s ON DUPLICATE KEY UPDATE n = wpt_d_b.n + s.n, name = CONCAT(wpt_d_b.name, s.name)");
            self::assertSame([['1', '110', 'px'], ['2', '220', 'qy'], ['3', '30', 'z']], $wpdb->get_results('SELECT id, n, name FROM wpt_d_b ORDER BY id', ARRAY_N));
        });
    }

    #[Test]
    public function daysWithASuffixAndLongTimesAreRead(): void
    {
        $wpdb = $this->getTestWpdb();
        self::assertSame('2024-03-05', $wpdb->get_var("SELECT STR_TO_DATE('March 5th, 2024', '%M %D, %Y')"), $wpdb->last_error);
        self::assertSame('26:30:00', $wpdb->get_var("SELECT TIMEDIFF('30:00:00', '03:30:00')"), $wpdb->last_error);
        self::assertSame('-26:30:00', $wpdb->get_var("SELECT TIMEDIFF('03:30:00', '30:00:00')"), $wpdb->last_error);
    }

    #[Test]
    public function aTemporaryTableKeepsTextsOfAFixedLengthAndOtherNames(): void
    {
        $this->withTables(['c' => 'id int NOT NULL, code char(5), tmp int, PRIMARY KEY (id)'], function (\wpdb $wpdb): void {
            $this->execute($wpdb, "INSERT INTO wpt_d_c (id, code, tmp) VALUES (1, 'abc', 7), (2, 'de', 8)");
            $this->execute($wpdb, 'CREATE TEMPORARY TABLE tmp SELECT id, code FROM wpt_d_c');
            try {
                self::assertSame(['abc', 'de'], $wpdb->get_col('SELECT code FROM tmp ORDER BY id'), $wpdb->last_error);
                self::assertSame([['tmp' => '7'], ['tmp' => '8']], $wpdb->get_results('SELECT tmp FROM wpt_d_c WHERE tmp > 1 ORDER BY tmp', ARRAY_A), $wpdb->last_error);
                self::assertSame([['tmp' => '2']], $wpdb->get_results('SELECT COUNT(*) AS tmp FROM tmp', ARRAY_A), $wpdb->last_error);
                self::assertSame('2', $wpdb->get_var('SELECT COUNT(*) FROM wpt_d_c c JOIN tmp ON tmp.id = c.id'), $wpdb->last_error);
            } finally {
                $wpdb->query('DROP TEMPORARY TABLE IF EXISTS tmp');
            }
        });
    }
}
