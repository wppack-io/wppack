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

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use WPPack\Component\Database\Bridge\AuroraDSQL\AuroraDSQLDriver;
use WPPack\Component\Database\Exception\DriverException;
use WPPack\Component\Database\Exception\UnsupportedFeatureException;

/**
 * Runs translated schema statements, so that what the translator writes is
 * what DSQL takes.
 */
final class AuroraDSQLSchemaIntegrationTest extends TestCase
{
    use DSQLProxyTrait;

    private AuroraDSQLDriver $driver;

    protected function setUp(): void
    {
        $this->driver = $this->connectToProxy();
        $this->dropTables();
    }

    protected function tearDown(): void
    {
        if (isset($this->driver)) {
            $this->dropTables();
            $this->driver->close();
        }
    }

    #[Test]
    public function wordPressCoreSchemaIsCreatedWithEveryIndex(): void
    {
        require_once ABSPATH . 'wp-admin/includes/schema.php';

        $schema = str_replace($GLOBALS['wpdb']->prefix, 'dsqlt_', wp_get_db_schema('all'));
        $keys = [];
        foreach (array_filter(array_map('trim', explode(';', $schema))) as $statement) {
            $this->execute($statement);

            preg_match('/^CREATE TABLE (\w+)/', $statement, $table);
            preg_match_all('/^\s*(?:UNIQUE )?KEY (\w+)/m', $statement, $names);
            $keys[$table[1]] = $names[1];
        }

        self::assertGreaterThan(10, \count($keys));

        // Several tables have a key of the same name, such as meta_key.
        foreach ($keys as $table => $expected) {
            $found = array_unique(array_column($this->query('SHOW INDEX FROM ' . $table), 'Key_name'));
            self::assertEqualsCanonicalizing(['PRIMARY', ...$expected], $found, $table);
        }
    }

    #[Test]
    public function showIndexListsKeyColumnsOnly(): void
    {
        $this->execute('CREATE TABLE dsqlt_a (id bigint AUTO_INCREMENT, a varchar(20), b longtext, PRIMARY KEY (id), KEY ab (a, id), KEY b (b(50)))');

        $columns = array_map(
            static fn(array $row): array => [$row['Key_name'], (int) $row['Seq_in_index'], $row['Column_name'], $row['Sub_part']],
            $this->query('SHOW INDEX FROM dsqlt_a'),
        );

        self::assertSame([
            ['PRIMARY', 1, 'id', null],
            ['ab', 1, 'a', null],
            ['ab', 2, 'id', null],
            ['b', 1, 'b', '50'],
        ], $columns);
        self::assertCount(2, $this->query("SHOW INDEX FROM dsqlt_a WHERE Key_name = 'ab'"));
        self::assertCount(0, $this->query("SHOW INDEX FROM dsqlt_a WHERE Key_name = 'nope'"));
    }

    #[Test]
    public function alterTableChangesAnExistingTable(): void
    {
        $this->execute('CREATE TABLE dsqlt_a (id bigint AUTO_INCREMENT PRIMARY KEY, a varchar(20), z int, UNIQUE KEY a (a))');
        $this->execute("INSERT INTO dsqlt_a (a, z) VALUES ('one', 1)");

        $this->execute("ALTER TABLE dsqlt_a ADD COLUMN b varchar(9) NOT NULL DEFAULT 'x' AFTER a, ADD INDEX b (b), DROP COLUMN z");
        $this->execute("ALTER TABLE dsqlt_a ALTER COLUMN b SET DEFAULT 'y', DROP INDEX a");
        $this->execute("INSERT INTO dsqlt_a (a) VALUES ('one')");

        self::assertSame(
            [['id' => '1', 'a' => 'one', 'b' => 'x'], ['id' => '2', 'a' => 'one', 'b' => 'y']],
            $this->query('SELECT * FROM dsqlt_a ORDER BY id'),
        );
        self::assertSame(['PRIMARY', 'b'], array_column($this->query('SHOW INDEX FROM dsqlt_a'), 'Key_name'));
    }

    #[Test]
    public function changeColumnAppliesWhatDsqlCan(): void
    {
        $this->execute("CREATE TABLE dsqlt_a (id bigint AUTO_INCREMENT PRIMARY KEY, a varchar(20) NOT NULL DEFAULT '', n int NOT NULL DEFAULT 0, p decimal(10,2), d datetime NOT NULL DEFAULT '0000-00-00 00:00:00')");

        // The same column once more, as dbDelta() sends it.
        foreach ([
            'id id bigint(20) unsigned NOT NULL auto_increment',
            "a a varchar(20) NOT NULL DEFAULT ''",
            "n n int(11) NOT NULL DEFAULT '0'",
            'p p decimal(10,2) NULL',
            "d d datetime NOT NULL DEFAULT '0000-00-00 00:00:00'",
        ] as $definition) {
            self::assertSame([], $this->driver->getQueryTranslator()->translate('ALTER TABLE dsqlt_a CHANGE COLUMN ' . $definition));
        }

        $this->execute("ALTER TABLE dsqlt_a CHANGE a c varchar(20) NULL DEFAULT 'q'");
        $this->execute('INSERT INTO dsqlt_a (n) VALUES (1)');
        self::assertSame('q', $this->query('SELECT c FROM dsqlt_a')[0]['c']);

        $this->expectException(UnsupportedFeatureException::class);
        $this->execute('ALTER TABLE dsqlt_a MODIFY id varchar(9) NOT NULL');
    }

    #[Test]
    public function aNewTypeKeepsValuesDefaultsAndIndexes(): void
    {
        $this->execute("CREATE TABLE dsqlt_a (id bigint AUTO_INCREMENT PRIMARY KEY, a varchar(5) DEFAULT 'q', n varchar(9), b int, UNIQUE KEY a (a), KEY ab (a, b))");
        $this->execute("INSERT INTO dsqlt_a (a, n, b) SELECT 'v' || g, CASE WHEN g % 2 = 0 THEN g::text END, g FROM generate_series(1, 3500) AS g");
        $indexes = $this->query('SHOW INDEX FROM dsqlt_a');

        // An index that the same statement adds is kept as well
        $this->execute("ALTER TABLE dsqlt_a ADD INDEX late (a), MODIFY a text, CHANGE n number bigint NOT NULL DEFAULT 7");

        self::assertSame(['a' => 'longtext', 'number' => 'bigint(20)'], array_intersect_key(array_column($this->query('SHOW COLUMNS FROM dsqlt_a'), 'Type', 'Field'), ['a' => 1, 'number' => 1]));
        self::assertSame(
            [['a' => 'v3499', 'number' => '0'], ['a' => 'v3500', 'number' => '3500']],
            $this->query('SELECT a, number FROM dsqlt_a WHERE b > 3498 ORDER BY b'),
        );
        $keys = array_unique(array_column($this->query('SHOW INDEX FROM dsqlt_a'), 'Key_name'));
        sort($keys);
        self::assertSame(['PRIMARY', 'a', 'ab', 'late'], $keys);
        self::assertCount(\count($indexes) + 1, $this->query('SHOW INDEX FROM dsqlt_a'));

        $this->execute("INSERT INTO dsqlt_a (a) VALUES ('longer than five')");
        self::assertSame([['number' => '7']], $this->query("SELECT number FROM dsqlt_a WHERE a = 'longer than five'"));
        $this->expectExceptionMessage('duplicate key');
        $this->execute("INSERT INTO dsqlt_a (a) VALUES ('v1')");
    }

    #[Test]
    public function aNewTypeThatDoesNotFitLeavesTheTableAsItWas(): void
    {
        $this->execute('CREATE TABLE dsqlt_a (id bigint AUTO_INCREMENT PRIMARY KEY, a varchar(9), c varchar(9), CONSTRAINT c_c CHECK (c <> \'\'))');
        $this->execute("INSERT INTO dsqlt_a (a, c) VALUES ('x', '1')");
        $columns = $this->query('SHOW COLUMNS FROM dsqlt_a');

        foreach (['a int' => 'invalid input syntax', 'c text' => 'constraint'] as $definition => $message) {
            try {
                $this->execute('ALTER TABLE dsqlt_a MODIFY ' . $definition);
                self::fail($definition);
            } catch (DriverException $e) {
                self::assertStringContainsString($message, $e->getMessage());
            }
        }

        self::assertSame($columns, $this->query('SHOW COLUMNS FROM dsqlt_a'));
    }

    #[Test]
    public function addedAndChangedColumnsKeepWhatMySqlWouldKeep(): void
    {
        $this->execute('CREATE TABLE dsqlt_a (id bigint AUTO_INCREMENT PRIMARY KEY, a int, s varchar(9))');
        $this->execute('INSERT INTO dsqlt_a (a) VALUES (1), (2)');
        $this->execute('CREATE TABLE dsqlt_b (code varchar(20) NOT NULL PRIMARY KEY)');

        // NOT NULL without a default: the rows get what MySQL puts there
        $this->execute('ALTER TABLE dsqlt_a ADD COLUMN n int NOT NULL, ADD COLUMN t varchar(9) NOT NULL');
        self::assertSame([['n' => '0', 't' => ''], ['n' => '0', 't' => '']], $this->query('SELECT n, t FROM dsqlt_a ORDER BY id'));

        // A key column stays NOT NULL
        $this->execute('ALTER TABLE dsqlt_b CHANGE code code2 varchar(20) PRIMARY KEY');
        self::assertSame(['code2'], array_column($this->query('SHOW COLUMNS FROM dsqlt_b'), 'Field'));

        $update = implode(';', $this->driver->getQueryTranslator()->translate('ALTER TABLE dsqlt_a MODIFY s varchar(9) ON UPDATE CURRENT_TIMESTAMP'));
        self::assertStringContainsString('CREATE OR REPLACE TRIGGER', $update);

        $this->expectException(UnsupportedFeatureException::class);
        $this->expectExceptionMessage('"missing" of "dsqlt_a" was not found');
        $this->execute('ALTER TABLE dsqlt_a MODIFY missing int');
    }

    #[Test]
    public function primaryKeyIsAddedToATableWithoutOne(): void
    {
        $this->execute('CREATE TABLE dsqlt_a (id bigint NOT NULL, k varchar(9) NOT NULL, n int)');
        $this->execute('ALTER TABLE dsqlt_a ADD PRIMARY KEY (id, k)');

        self::assertSame(['PRI', 'PRI', ''], array_column($this->query('SHOW COLUMNS FROM dsqlt_a'), 'Key'));
        self::assertSame(['PRIMARY', 'PRIMARY'], array_column($this->query('SHOW INDEX FROM dsqlt_a'), 'Key_name'));

        $this->execute("INSERT INTO dsqlt_a VALUES (1, 'a', 1)");
        $this->execute("INSERT INTO dsqlt_a VALUES (1, 'a', 2) ON DUPLICATE KEY UPDATE n = VALUES(n)");
        self::assertSame([['n' => '2']], $this->query('SELECT n FROM dsqlt_a'));

        try {
            $this->execute('ALTER TABLE dsqlt_a ADD PRIMARY KEY (n)');
            self::fail('A second primary key should have been refused.');
        } catch (UnsupportedFeatureException $e) {
            self::assertStringContainsString('cannot change the primary key', $e->getMessage());
        }

        $this->execute('ALTER TABLE dsqlt_a DROP PRIMARY KEY');
        self::assertSame([], $this->query('SHOW INDEX FROM dsqlt_a'));
    }

    #[Test]
    public function addedColumnIsFilledInBatches(): void
    {
        $this->execute('CREATE TABLE dsqlt_a (id bigint, k varchar(9), PRIMARY KEY (id, k))');
        foreach ([1, 3001, 6001] as $first) {
            $this->driver->executeStatement(\sprintf("INSERT INTO dsqlt_a SELECT n, 'k' FROM generate_series(%d, %d) AS n", $first, min($first + 2999, 6500)));
        }

        $this->execute("ALTER TABLE dsqlt_a ADD COLUMN n varchar(9) NOT NULL DEFAULT '5%d'");
        self::assertSame([['n' => '5%d', 'c' => '6500']], $this->query('SELECT n, COUNT(*) AS c FROM dsqlt_a GROUP BY n'));

        // One that stopped half way is continued
        $this->driver->executeStatement('UPDATE dsqlt_a SET n = NULL WHERE id > 6000');
        $this->execute("ALTER TABLE dsqlt_a ADD COLUMN IF NOT EXISTS n varchar(9) NOT NULL DEFAULT '5%d'");
        self::assertSame([['n' => '5%d', 'c' => '6500']], $this->query('SELECT n, COUNT(*) AS c FROM dsqlt_a GROUP BY n'));

        // A default that is NULL leaves nothing to fill
        $this->execute('ALTER TABLE dsqlt_a ADD COLUMN m int DEFAULT (NULLIF(1, 1))');
        self::assertSame([['c' => '6500']], $this->query('SELECT COUNT(*) AS c FROM dsqlt_a WHERE m IS NULL'));
    }

    #[Test]
    public function aLargeTableWithoutAPrimaryKeyIsRefusedFirst(): void
    {
        $this->execute('CREATE TABLE dsqlt_a (id bigint)');
        $this->driver->executeStatement('INSERT INTO dsqlt_a SELECT generate_series(1, 3000)');
        $this->driver->executeStatement('INSERT INTO dsqlt_a VALUES (3001)');

        try {
            $this->execute('ALTER TABLE dsqlt_a ADD COLUMN n int NOT NULL DEFAULT 1');
            self::fail('The ALTER should have been refused.');
        } catch (UnsupportedFeatureException $e) {
            self::assertStringContainsString('3000', $e->getMessage());
        }

        // Nothing was changed
        self::assertSame(['id'], array_column($this->query('SHOW COLUMNS FROM dsqlt_a'), 'Field'));
    }

    #[Test]
    public function autoIncrementIsGivenToAndTakenFromAColumn(): void
    {
        $this->execute('CREATE TABLE dsqlt_a (id bigint NOT NULL PRIMARY KEY, n int)');
        $this->execute('INSERT INTO dsqlt_a (id, n) VALUES (7, 1)');

        $this->execute('ALTER TABLE dsqlt_a MODIFY id bigint NOT NULL AUTO_INCREMENT');
        $this->execute('INSERT INTO dsqlt_a (n) VALUES (2)');
        self::assertSame('8', $this->query('SELECT id FROM dsqlt_a WHERE n = 2')[0]['id']);

        $this->execute('ALTER TABLE dsqlt_a MODIFY id bigint NOT NULL');

        // What MySQL stores in a column that is left out.
        $this->execute('INSERT INTO dsqlt_a (n) VALUES (3)');
        self::assertSame('0', $this->query('SELECT id FROM dsqlt_a WHERE n = 3')[0]['id']);
    }

    #[Test]
    public function checksGeneratedColumnsAndExpressionKeysWork(): void
    {
        $this->execute('CREATE TABLE dsqlt_a (id bigint NOT NULL, n int, d int AS (n * 2), a varchar(20), CHECK (n > 0), PRIMARY KEY (id), KEY k ((lower(a)), n))');
        $this->execute("INSERT INTO dsqlt_a (id, n, a) VALUES (1, 3, 'X')");

        self::assertSame('6', $this->query("SELECT d FROM dsqlt_a WHERE lower(a) = 'x' FOR UPDATE SKIP LOCKED")[0]['d']);
        self::assertSame(['PRIMARY', 'k', 'k'], array_column($this->query('SHOW INDEX FROM dsqlt_a'), 'Key_name'));

        $this->expectExceptionMessage('violates check constraint');
        $this->execute('INSERT INTO dsqlt_a (id, n) VALUES (2, 0)');
    }

    #[Test]
    public function viewsRenamesAndAddedChecksWork(): void
    {
        $this->execute('CREATE TABLE dsqlt_a (id bigint NOT NULL PRIMARY KEY, n int)');
        $this->execute('RENAME TABLE dsqlt_a TO dsqlt_b');
        $this->execute('INSERT INTO dsqlt_b (id) VALUES (1)');
        $this->execute('CREATE OR REPLACE ALGORITHM=MERGE DEFINER=`root`@`%` SQL SECURITY INVOKER VIEW `dsqlt_v` AS SELECT IFNULL(`n`, 5) AS n FROM `dsqlt_b`');

        try {
            self::assertSame('5', $this->query('SELECT n FROM dsqlt_v')[0]['n']);
        } finally {
            $this->execute('DROP VIEW dsqlt_v');
        }

        $this->execute('ALTER TABLE dsqlt_b ADD COLUMN m int DEFAULT 1 CHECK (m > 0)');
        $this->expectExceptionMessage('violates check constraint');
        $this->execute('INSERT INTO dsqlt_b (id, m) VALUES (2, 0)');
    }

    #[Test]
    public function foreignKeysAreEnforced(): void
    {
        $this->execute('CREATE TABLE dsqlt_a (id bigint AUTO_INCREMENT PRIMARY KEY)');
        $this->execute('CREATE TABLE dsqlt_b (id bigint AUTO_INCREMENT PRIMARY KEY, a_id bigint, FOREIGN KEY (a_id) REFERENCES dsqlt_a (id) ON DELETE CASCADE)');
        $this->execute('CREATE TABLE dsqlt_c (id bigint AUTO_INCREMENT PRIMARY KEY, a_id bigint)');
        $this->execute('ALTER TABLE dsqlt_c ADD CONSTRAINT c_a FOREIGN KEY (a_id) REFERENCES dsqlt_a (id)');
        $this->execute('INSERT INTO dsqlt_a (id) VALUES (1)');
        $this->execute('INSERT INTO dsqlt_b (a_id) VALUES (1)');
        $this->execute('DELETE FROM dsqlt_a');
        self::assertSame([], $this->query('SELECT * FROM dsqlt_b'));

        $this->expectException(DriverException::class);
        $this->execute('INSERT INTO dsqlt_c (a_id) VALUES (9)');
    }

    #[Test]
    public function truncateAndAutoIncrementSetTheNextId(): void
    {
        $this->execute('CREATE TABLE dsqlt_a (id bigint AUTO_INCREMENT PRIMARY KEY, a int)');
        $this->execute('INSERT INTO dsqlt_a (a) VALUES (1), (2)');
        $this->execute('TRUNCATE TABLE dsqlt_a');
        $this->execute('INSERT INTO dsqlt_a (a) VALUES (3)');
        $this->execute('ALTER TABLE dsqlt_a AUTO_INCREMENT = 100');
        $this->execute('INSERT INTO dsqlt_a (a) VALUES (4)');

        self::assertSame(['1', '100'], array_column($this->query('SELECT id FROM dsqlt_a ORDER BY id'), 'id'));
    }

    #[Test]
    public function conflictIsRetriedOutsideATransactionOnly(): void
    {
        $logger = new class extends AbstractLogger {
            public int $retries = 0;

            public function log(mixed $level, string|\Stringable $message, array $context = []): void
            {
                $this->retries += (int) str_contains((string) $message, 'OCC conflict');
            }
        };
        $driver = $this->connectToProxy($logger);
        $conflict = "DO $$ BEGIN RAISE EXCEPTION 'change conflicts with another transaction (OC000)'; END $$";

        try {
            $this->assertFails($driver, $conflict);
            self::assertSame(3, $logger->retries);

            // $wpdb->query('START TRANSACTION') does not go through beginTransaction().
            $driver->executeStatement('BEGIN');
            $this->assertFails($driver, $conflict);
            self::assertSame(3, $logger->retries);
            $driver->executeStatement('ROLLBACK');
        } finally {
            $driver->close();
        }
    }

    private function assertFails(AuroraDSQLDriver $driver, string $sql): void
    {
        try {
            $driver->executeStatement($sql);
        } catch (DriverException $e) {
            self::assertStringContainsString('OC000', $e->getMessage());

            return;
        }

        self::fail('The statement should have failed.');
    }

    private function execute(string $sql): void
    {
        foreach ($this->driver->getQueryTranslator()->translate($sql) as $statement) {
            $this->driver->executeStatement($statement);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function query(string $sql): array
    {
        return $this->driver->executeQuery($this->driver->getQueryTranslator()->translate($sql)[0])->fetchAllAssociative();
    }

    private function dropTables(): void
    {
        $tables = array_column($this->query("SHOW TABLES LIKE 'dsqlt_%'"), 'table_name');
        foreach (array_reverse($tables) as $table) {
            $this->driver->executeStatement('DROP TABLE IF EXISTS "' . $table . '" CASCADE');
        }
    }

    #[Test]
    public function valuesLeftByAnInterruptedTypeChangeAreKept(): void
    {
        $this->execute('CREATE TABLE dsqlt_a (id int NOT NULL, n int, _wppack_old_column int, _wppack_new_column bigint, PRIMARY KEY (id))');
        $this->execute('INSERT INTO dsqlt_a (id, _wppack_old_column) VALUES (1, 7)');

        try {
            $this->execute('ALTER TABLE dsqlt_a MODIFY n bigint');
            self::fail('The values are gone.');
        } catch (DriverException $e) {
            self::assertStringContainsString('_wppack_old_column', $e->getMessage());
        }
        self::assertSame('7', (string) $this->driver->executeQuery('SELECT _wppack_old_column FROM dsqlt_a')->fetchOne());

        // Interrupted before the last step: the column is complete
        $this->driver->executeStatement('ALTER TABLE dsqlt_a DROP COLUMN _wppack_new_column');
        $this->execute('ALTER TABLE dsqlt_a MODIFY n bigint');
    }
}
