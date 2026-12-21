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
                    $query = $arguments === [] ? str_replace('%%', '%', $sql) : $wpdb->prepare($sql, ...$arguments);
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
    public function aZeroDateInTextIsText(): void
    {
        $this->withTables(['x' => "id int NOT NULL, at datetime NOT NULL DEFAULT '0000-00-00 00:00:00', v longtext, PRIMARY KEY (id)"], function (\wpdb $wpdb): void {
            $wpdb->insert('wpt_d_x', ['id' => 1, 'at' => '0000-00-00 00:00:00', 'v' => '0000-00-00 00:00:00']);
            $this->execute($wpdb, "INSERT INTO wpt_d_x (id, v) VALUES (2, '0000-00-00')");
            $this->execute($wpdb, $wpdb->prepare('UPDATE wpt_d_x SET v = %s, at = %s WHERE id = 2', '0000-00-00', '0000-00-00 00:00:00'));

            self::assertSame(
                [['1', '0000-00-00 00:00:00', '0000-00-00 00:00:00'], ['2', '0000-00-00 00:00:00', '0000-00-00']],
                $wpdb->get_results($wpdb->prepare('SELECT * FROM wpt_d_x WHERE v LIKE %s AND at = %s ORDER BY id', '0000%', '0000-00-00 00:00:00'), ARRAY_N),
                $wpdb->last_error,
            );
        });
    }

    #[Test]
    public function anUpsertWithAPlaceholderForTheIdMeetsTheOtherKey(): void
    {
        $this->withTables(['o' => 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT, name varchar(64) NOT NULL, v longtext, PRIMARY KEY (id), UNIQUE KEY name (name)'], function (\wpdb $wpdb): void {
            $this->execute($wpdb, "INSERT INTO wpt_d_o (name, v) VALUES ('a', 'old')");
            $this->execute($wpdb, $wpdb->prepare('INSERT INTO wpt_d_o (id, name, v) VALUES (%d, %s, %s) ON DUPLICATE KEY UPDATE v = VALUES(v)', 0, 'a', 'new'));
            $this->execute($wpdb, $wpdb->prepare('REPLACE INTO wpt_d_o (id, name, v) VALUES (%d, %s, %s)', 0, 'a', 'newer'));

            self::assertSame([['a', 'newer']], $wpdb->get_results('SELECT name, v FROM wpt_d_o', ARRAY_N), $wpdb->last_error);
        });
    }

    #[Test]
    public function aZeroDateIsADateWhereverItMeetsOne(): void
    {
        $this->withTables(['x' => "id int NOT NULL, at datetime NOT NULL DEFAULT '0000-00-00 00:00:00', PRIMARY KEY (id)"], function (\wpdb $wpdb): void {
            $this->execute($wpdb, $wpdb->prepare("INSERT INTO wpt_d_x (id, at) VALUES (1, NULLIF(%s, '')), (2, '2020-01-02 03:04:05')", '0000-00-00 00:00:00'));
            $this->execute($wpdb, "INSERT INTO wpt_d_x (id, at) SELECT 3, '0000-00-00 00:00:00'");

            foreach ([
                "SELECT id FROM wpt_d_x WHERE at IN ('0000-00-00 00:00:00') ORDER BY id",
                "SELECT id FROM wpt_d_x WHERE '0000-00-00 00:00:00' = at ORDER BY id",
                "SELECT id FROM wpt_d_x WHERE at BETWEEN '0000-00-00 00:00:00' AND '2000-01-01 00:00:00' ORDER BY id",
                $wpdb->prepare('SELECT id FROM wpt_d_x WHERE at IN (%s, %s) ORDER BY id', '0000-00-00 00:00:00', '1999-01-01 00:00:00'),
                $wpdb->prepare('SELECT id FROM wpt_d_x WHERE at BETWEEN %s AND %s ORDER BY id', '0000-00-00 00:00:00', '2000-01-01 00:00:00'),
            ] as $query) {
                self::assertSame(['1', '3'], $wpdb->get_col($query), $query . ': ' . $wpdb->last_error);
            }
        });
    }

    /**
     * Whether a statement that fails in a transaction aborts it, as on
     * PostgreSQL, so that COMMIT saves nothing. MySQL undoes the statement
     * only, and the transaction goes on.
     */
    protected function failedStatementAbortsTransaction(): bool
    {
        return true;
    }

    #[Test]
    public function aCommitAfterAFailedStatement(): void
    {
        $this->withTables(self::PAIR, function (\wpdb $wpdb): void {
            $this->execute($wpdb, 'START TRANSACTION');
            $this->execute($wpdb, 'INSERT INTO wpt_d_a (id) VALUES (1)');
            $suppressed = $wpdb->suppress_errors();
            self::assertFalse($wpdb->query('INSERT INTO wpt_d_a (id) VALUES (1)'));
            $committed = $wpdb->query('COMMIT');
            $wpdb->suppress_errors($suppressed);

            if ($this->failedStatementAbortsTransaction()) {
                self::assertFalse($committed);
                self::assertSame('0', $wpdb->get_var('SELECT COUNT(*) FROM wpt_d_a'));
            } else {
                self::assertNotFalse($committed, $wpdb->last_error);
                self::assertSame('1', $wpdb->get_var('SELECT COUNT(*) FROM wpt_d_a'));
            }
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
}
