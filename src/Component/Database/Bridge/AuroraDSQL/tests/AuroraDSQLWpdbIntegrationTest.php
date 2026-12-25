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
use WPPack\Component\Database\Bridge\AuroraDSQL\AuroraDSQLDriver;
use WPPack\Component\Database\Tests\MySQLDialectTestTrait;
use WPPack\Component\Database\Tests\WpdbIntegrationTestTrait;
use WPPack\Component\Database\WPPackWpdb;

/**
 * The wpdb contract on Aurora DSQL's SQL dialect.
 */
final class AuroraDSQLWpdbIntegrationTest extends TestCase
{
    use DSQLProxyTrait;
    use MySQLDialectTestTrait;
    use WpdbIntegrationTestTrait;

    private WPPackWpdb $testWpdb;
    private AuroraDSQLDriver $driver;
    private ?\wpdb $originalWpdb = null;
    private ?string $originalTablePrefix = null;

    protected function setUp(): void
    {
        $this->driver = $this->connectToProxy();
        $this->originalWpdb = $GLOBALS['wpdb'] ?? null;
        $this->originalTablePrefix = $GLOBALS['table_prefix'] ?? null;
        $GLOBALS['table_prefix'] = 'wpt_';

        $this->dropTestTables();
        $this->testWpdb = new WPPackWpdb(
            writer: $this->driver,
            translator: $this->driver->getQueryTranslator(),
            dbname: 'wppack_dsql',
        );
        $this->createWordPressTables();
    }

    protected function tearDown(): void
    {
        if (isset($this->driver)) {
            $this->dropTestTables();
            $this->driver->close();
        }

        if ($this->originalWpdb !== null) {
            $GLOBALS['wpdb'] = $this->originalWpdb;
        }

        if ($this->originalTablePrefix !== null) {
            $GLOBALS['table_prefix'] = $this->originalTablePrefix;
        }

        // Entries read from the 'wpt_' tables must not answer for others.
        \wp_cache_flush();
    }

    #[Test]
    public function onUpdateCurrentTimestamp(): void
    {
        $wpdb = $this->testWpdb;
        $wpdb->query('DROP TABLE IF EXISTS wpt_d_u');

        try {
            if ($wpdb->query("CREATE TABLE wpt_d_u (id int NOT NULL, n int, changed timestamp NOT NULL DEFAULT '2000-01-01 00:00:00' ON UPDATE CURRENT_TIMESTAMP, PRIMARY KEY (id))") === false) {
                $this->skipIfTriggersAreRefused($wpdb);
                self::fail($wpdb->last_error);
            }

            $read = static fn(): string => (string) $wpdb->get_var('SELECT changed FROM wpt_d_u');
            self::assertNotFalse($wpdb->query('INSERT INTO wpt_d_u (id, n) VALUES (1, 1)'), $wpdb->last_error);
            self::assertNotFalse($wpdb->query('UPDATE wpt_d_u SET n = 1'), $wpdb->last_error);
            self::assertSame('2000-01-01 00:00:00', $read(), 'nothing changed');
            self::assertNotFalse($wpdb->query("UPDATE wpt_d_u SET n = 2, changed = '2001-01-01 00:00:00'"), $wpdb->last_error);
            self::assertSame('2001-01-01 00:00:00', $read(), 'the column was set');
            self::assertNotFalse($wpdb->query('UPDATE wpt_d_u SET n = 3'), $wpdb->last_error);
            self::assertMatchesRegularExpression('/^20[2-9]\d-\d\d-\d\d \d\d:\d\d:\d\d$/', $read());
        } finally {
            $wpdb->query('DROP TABLE IF EXISTS wpt_d_u');
        }
    }

    #[Test]
    public function aTriggerWrittenForPostgreSQLRuns(): void
    {
        $wpdb = $this->testWpdb;
        $wpdb->query('DROP TABLE IF EXISTS wpt_d_t');

        try {
            self::assertNotFalse($wpdb->query('CREATE TABLE wpt_d_t (id int NOT NULL, n int, doubled int, PRIMARY KEY (id))'), $wpdb->last_error);
            self::assertNotFalse($wpdb->query(
                'CREATE OR REPLACE FUNCTION wpt_d_t_double() RETURNS TRIGGER AS $$ BEGIN NEW.doubled = NEW.n * 2; RETURN NEW; END; $$ LANGUAGE plpgsql',
            ), $wpdb->last_error);

            if ($wpdb->query('CREATE TRIGGER wpt_d_t_double BEFORE INSERT OR UPDATE ON wpt_d_t FOR EACH ROW EXECUTE FUNCTION wpt_d_t_double()') === false) {
                $this->skipIfTriggersAreRefused($wpdb);
                self::fail($wpdb->last_error);
            }

            self::assertNotFalse($wpdb->query('INSERT INTO wpt_d_t (id, n) VALUES (1, 2)'), $wpdb->last_error);
            self::assertSame('4', $wpdb->get_var('SELECT doubled FROM wpt_d_t'));
            self::assertNotFalse($wpdb->query('UPDATE wpt_d_t SET n = 5'), $wpdb->last_error);
            self::assertSame('10', $wpdb->get_var('SELECT doubled FROM wpt_d_t'));
        } finally {
            $wpdb->query('DROP TABLE IF EXISTS wpt_d_t');
            $wpdb->query('DROP FUNCTION IF EXISTS wpt_d_t_double()');
        }
    }

    /**
     * Aurora DSQL has triggers since 2026-12-18; the proxy that stands in for
     * it in the tests may refuse them. The test then runs once it accepts.
     */
    private function skipIfTriggersAreRefused(\wpdb $wpdb): void
    {
        if (str_contains($wpdb->last_error, 'CREATE TRIGGER not supported')) {
            self::markTestSkipped('The DSQL proxy refuses CREATE TRIGGER.');
        }
    }

    protected function getTestWpdb(): \wpdb
    {
        return $this->testWpdb;
    }

    #[Test]
    public function aLockIsHeldByOneConnection(): void
    {
        $wpdb = $this->testWpdb;
        $other = clone $this->driver;
        $translator = $other->getQueryTranslator();
        $ask = static fn(string $sql): mixed => $other->executeQuery($translator->translate($sql)[0])->fetchOne();

        self::assertSame('1', $wpdb->get_var("SELECT IS_FREE_LOCK('job')"));
        self::assertSame('1', $wpdb->get_var("SELECT GET_LOCK('Job', 0)"));
        self::assertSame(0, (int) $ask("SELECT GET_LOCK('job', 0)"));
        self::assertSame(0, (int) $ask("SELECT RELEASE_LOCK('job')"));
        self::assertSame('1', $wpdb->get_var("SELECT IS_USED_LOCK('job') = CONNECTION_ID()"));

        // Held twice, released twice
        self::assertSame('1', $wpdb->get_var("SELECT GET_LOCK('job', 0)"));
        self::assertSame('1', $wpdb->get_var("SELECT RELEASE_LOCK('job')"));
        self::assertSame(0, (int) $ask("SELECT IS_FREE_LOCK('job')"));
        self::assertSame('1', $wpdb->get_var("SELECT RELEASE_LOCK('job')"));
        self::assertNull($wpdb->get_var("SELECT RELEASE_LOCK('job')"));

        // Released with the connection
        self::assertSame(1, (int) $ask("SELECT GET_LOCK('job', 0)"));
        self::assertSame('0', $wpdb->get_var("SELECT GET_LOCK('job', 0)"));
        $other->close();
        self::assertSame(['a' => '1', 'b' => '1'], $wpdb->get_row("SELECT GET_LOCK('job', 0) AS a, GET_LOCK('two', 0) AS b", ARRAY_A));
        self::assertSame('2', $wpdb->get_var('SELECT RELEASE_ALL_LOCKS()'));
        self::assertNotContains('_wppack_locks', $wpdb->get_col('SHOW TABLES'));
    }

    #[Test]
    public function aLockOutlivesTheTransactionItIsTakenIn(): void
    {
        $wpdb = $this->testWpdb;
        $wpdb->query('START TRANSACTION');
        self::assertSame('1', $wpdb->get_var("SELECT GET_LOCK('tx', 0)"));
        $wpdb->query('ROLLBACK');

        self::assertSame('0', $wpdb->get_var("SELECT IS_FREE_LOCK('tx')"));
        self::assertSame('1', $wpdb->get_var("SELECT RELEASE_LOCK('tx')"));
    }

    #[Test]
    public function aSchemaChangeCommitsTheOpenTransaction(): void
    {
        $wpdb = $this->testWpdb;

        try {
            $wpdb->query('START TRANSACTION');
            $wpdb->insert('wpt_options', ['option_name' => 'before', 'option_value' => '1']);
            self::assertTrue($wpdb->query('CREATE TABLE wpt_new (id int NOT NULL, PRIMARY KEY (id))'), $wpdb->last_error);
            self::assertTrue($wpdb->query('CREATE TABLE wpt_new2 (id int NOT NULL, PRIMARY KEY (id))'), $wpdb->last_error);
            self::assertSame(1, $wpdb->query('INSERT INTO wpt_new (id) VALUES (1)'), $wpdb->last_error);
            self::assertNotFalse($wpdb->query('COMMIT'), $wpdb->last_error);
            $wpdb->query('ROLLBACK');

            self::assertSame('1', $wpdb->get_var("SELECT option_value FROM wpt_options WHERE option_name = 'before'"));
            self::assertSame('1', $wpdb->get_var('SELECT COUNT(*) FROM wpt_new'));
        } finally {
            $wpdb->query('DROP TABLE IF EXISTS wpt_new, wpt_new2');
        }
    }

    private function dropTestTables(): void
    {
        foreach (['term_relationships', 'postmeta', 'usermeta', 'posts', 'users', 'options'] as $table) {
            $this->driver->executeStatement('DROP TABLE IF EXISTS wpt_' . $table);
        }
    }
}
