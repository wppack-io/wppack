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

namespace WPPack\Component\Database\Tests\Compatibility;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Piwik\Config;
use WPPack\Component\Database\Compatibility\Matomo;

#[CoversClass(Matomo::class)]
final class MatomoTest extends TestCase
{
    protected function setUp(): void
    {
        remove_all_filters('query');
        Matomo::register();
    }

    protected function tearDown(): void
    {
        remove_all_filters('query');
    }

    #[Test]
    public function variablesAreReplacedByWhatTheyHold(): void
    {
        $sql = "SELECT name FROM blobs WHERE note = '(@idsubtable' ORDER BY "
            . "IF((@idsubtable := SUBSTRING(name, 1, IF((@secondunderscore := LOCATE('_)', name) - 1) < 0, LENGTH(name), @secondunderscore))) = '', -1, @idsubtable), id";

        $position = "(LOCATE('_)', name) - 1)";
        $id = "(SUBSTRING(name, 1, IF($position < 0, LENGTH(name), $position)))";

        self::assertSame(
            "SELECT name FROM blobs WHERE note = '(@idsubtable' ORDER BY IF($id = '', -1, $id), id",
            apply_filters('query', $sql),
        );
    }

    #[Test]
    public function eachAssignmentHoldsUntilTheNext(): void
    {
        self::assertSame(
            'SELECT IF((a) < 0, 1, (a)), IF((b) < 0, 1, (b))',
            apply_filters('query', 'SELECT IF((@secondunderscore := a) < 0, 1, @secondunderscore), IF((@secondunderscore := b) < 0, 1, @secondunderscore)'),
        );
    }

    #[Test]
    public function rowsAreCountedByAWindow(): void
    {
        self::assertSame(
            'SELECT a, CASE WHEN TRUE THEN LEAST(9, SUM(CASE WHEN TRUE THEN 1 ELSE 0 END) OVER (ORDER BY row_position)) END AS counter '
            . 'FROM (SELECT sorted.*, ROW_NUMBER() OVER () AS row_position FROM ( SELECT a, SUM(b) FROM t GROUP BY a ORDER BY a ) AS sorted) AS actualQuery',
            self::normalized(apply_filters('query', 'SELECT a, CASE WHEN @counter = 9 THEN 9 ELSE @counter:=@counter+1 END AS counter '
            . 'FROM ( SELECT @counter:=0 ) initCounter, ( SELECT a, SUM(b) FROM t GROUP BY a ORDER BY a ) actualQuery')),
        );
    }

    /**
     * The first rows of a report keep their number, the others share the last
     * one, and what is excluded or adds up others is not counted.
     */
    #[Test]
    #[DataProvider('counters')]
    public function countsAsTheVariablesDo(string $case, string $init, string $expected): void
    {
        $rows = "SELECT 'a' AS name, 1 AS type, 5 AS hits, 0 AS excluded UNION ALL SELECT 'b', 2, 4, 0 UNION ALL SELECT 'c', 1, 3, 2 "
            . "UNION ALL SELECT 'd', 1, 2, 0 UNION ALL SELECT NULL, 2, 9, 0 UNION ALL SELECT 'e', 1, 1, 0 UNION ALL SELECT 'f', 2, 0, 0";
        $sql = "SELECT GROUP_CONCAT(counter ORDER BY hits DESC) FROM (SELECT hits, $case AS counter FROM $init ( SELECT * FROM ($rows) AS r ORDER BY hits DESC ) actualQuery) AS c";

        global $wpdb;
        self::assertSame($expected, $wpdb->get_var((string) apply_filters('query', $sql)), $wpdb->last_error);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function counters(): iterable
    {
        yield 'one counter' => ['CASE WHEN @counter = 3 THEN 3 ELSE @counter:=@counter+1 END', '( SELECT @counter:=0 ) initCounter,', '1,2,3,3,3,3,3'];
        yield 'excluded rows' => ['CASE WHEN excluded != 0 THEN -1 * excluded WHEN `name` IS NULL THEN -1 WHEN @counter = 3 THEN 3 ELSE @counter:=@counter+1 END', '( SELECT @counter:=0 ) initCounter,', '-1,1,2,-2,3,3,3'];
        yield 'a counter of each type' => [
            'CASE WHEN `type` = 1 AND @counter1 = 2 THEN 2 WHEN `type` = 1 THEN @counter1:=@counter1+1 WHEN `type` = 2 AND @counter2 = 2 THEN 2 WHEN `type` = 2 THEN @counter2:=@counter2+1 ELSE 0 END',
            '( SELECT @counter1:=0 ) initCounter1, ( SELECT @counter2:=0 ) initCounter2, ',
            '1,1,2,2,2,2,2',
        ];
    }

    #[Test]
    public function aNameThatTwoTablesHaveIsThatOfTheAction(): void
    {
        $sql = (string) apply_filters('query', 'SELECT CASE WHEN @counter = 9 THEN 9 ELSE @counter:=@counter+1 END AS counter FROM ( SELECT @counter:=0 ) initCounter, '
            . '( SELECT log_action.name, COUNT(*) AS `12` FROM a AS log_action JOIN a AS log_action_ref ON 1 GROUP BY log_action.name ORDER BY `12` DESC, name ASC ) actualQuery');

        self::assertStringContainsString('ORDER BY `12` DESC, log_action.name ASC )', $sql);
    }

    /**
     * SQLite has no WITH ROLLUP.
     */
    #[Test]
    public function subtotalsAreGroupsOfFewerColumns(): void
    {
        global $wpdb;
        $visits = "SELECT 'x' AS referrer, 'p' AS page, 2 AS hits UNION ALL SELECT 'x', 'q', 3 UNION ALL SELECT 'y', 'p', 4";
        $sql = "SELECT GROUP_CONCAT(CONCAT_WS('-', IFNULL(referrer, 'all'), IFNULL(label, 'all'), hits, counter) ORDER BY hits DESC, counter) FROM ("
            . 'SELECT referrer, label, hits, CASE WHEN `label` IS NULL THEN -1 WHEN @counter = 9 THEN 9 ELSE @counter:=@counter+1 END AS counter FROM ( SELECT @counter:=0 ) initCounter, '
            . "( SELECT * FROM ( SELECT v.referrer, COALESCE(v.page, '(none)') as label, SUM(v.hits) AS hits FROM ($visits) AS v WHERE v.hits > 0 GROUP BY v.referrer, label WITH ROLLUP ) AS rollupQuery ORDER BY hits DESC, label ) actualQuery) AS c";

        self::assertSame('all-all-9--1,x-all-5--1,y-all-4--1,y-p-4-1,x-q-3-2,x-p-2-3', $wpdb->get_var((string) apply_filters('query', $sql)), $wpdb->last_error);
    }

    #[Test]
    public function noTemporaryTablesAreMadeOnAuroraDsql(): void
    {
        class_exists(Config::class) || require \dirname(__DIR__) . '/Fixtures/matomo-config.php';

        $wpdb = $GLOBALS['wpdb'];
        $GLOBALS['wpdb'] = $this->createStub(\wpdb::class);
        $GLOBALS['wpdb']->method('db_server_info')->willReturn('dsql');

        try {
            Matomo::register();
        } finally {
            $GLOBALS['wpdb'] = $wpdb;
        }

        apply_filters('query', 'SELECT 1 FROM wp_posts');
        self::assertSame(1, Config::getInstance()->General['enable_segments_cache']);

        apply_filters('query', 'SELECT idarchive FROM wp_matomo_archive_numeric_2026_11');
        self::assertSame(['enable_segments_cache' => 0, 'other' => 2], Config::getInstance()->General);
    }

    #[Test]
    public function otherVariablesAreLeftAlone(): void
    {
        $sql = 'SELECT (@n := @n + 1) FROM t';

        self::assertSame($sql, apply_filters('query', $sql));
    }

    private static function normalized(string $sql): string
    {
        return (string) preg_replace('/\s+/', ' ', $sql);
    }
}
