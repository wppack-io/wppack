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
                // Aurora DSQL has triggers since 2026-12-18; the proxy that
                // stands in for it may not.
                if (str_contains($wpdb->last_error, 'CREATE TRIGGER not supported')) {
                    self::markTestSkipped('The DSQL proxy refuses CREATE TRIGGER.');
                }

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

    protected function unsupportedTopics(): array
    {
        return ['locks (The Events Calendar, MainWP, Duplicator)'];
    }

    protected function getTestWpdb(): \wpdb
    {
        return $this->testWpdb;
    }

    #[Test]
    public function getLockAndReleaseLock(): void
    {
        $this->assertNoLocks("SELECT GET_LOCK('wp_cron_lock', 0)");
        $this->assertNoLocks("SELECT RELEASE_LOCK('wp_cron_lock')");
    }

    #[Test]
    public function getLockIsReentrant(): void
    {
        $this->assertNoLocks("SELECT GET_LOCK('reentrant', 0)");
    }

    #[Test]
    public function multipleDistinctLocks(): void
    {
        $this->assertNoLocks("SELECT GET_LOCK('a', 0), GET_LOCK('b', 0)");
    }

    /**
     * DSQL has no advisory locks, and a lock that is never held must not look
     * like one that is.
     */
    private function assertNoLocks(string $sql): void
    {
        self::assertNull($this->testWpdb->get_var($sql));
        self::assertStringContainsString('advisory locks', $this->testWpdb->last_error);
    }

    private function dropTestTables(): void
    {
        foreach (['term_relationships', 'postmeta', 'usermeta', 'posts', 'users', 'options'] as $table) {
            $this->driver->executeStatement('DROP TABLE IF EXISTS wpt_' . $table);
        }
    }
}
