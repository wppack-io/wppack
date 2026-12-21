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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use WPPack\Component\Database\Bridge\Sqlite\SqliteDriver;
use WPPack\Component\Database\Driver\DriverInterface;
use WPPack\Component\Database\Platform\MySQLPlatform;
use WPPack\Component\Database\Result;
use WPPack\Component\Database\Translator\NullQueryTranslator;
use WPPack\Component\Database\Translator\QueryTranslatorInterface;
use WPPack\Component\Database\WPPackWpdb;

final class WPPackWpdbTest extends TestCase
{
    private WPPackWpdb $wpdb;
    private SqliteDriver $driver;
    private ?\wpdb $originalWpdb = null;

    protected function setUp(): void
    {
        $this->originalWpdb = $GLOBALS['wpdb'] ?? null;

        $this->driver = new SqliteDriver(':memory:');
        $this->driver->connect();
        $this->driver->executeStatement(
            'CREATE TABLE wptests_posts (ID INTEGER PRIMARY KEY AUTOINCREMENT, post_title TEXT, post_status TEXT)',
        );

        $GLOBALS['table_prefix'] = 'wptests_';

        $this->wpdb = new WPPackWpdb(
            writer: $this->driver,
            translator: new NullQueryTranslator(),
            dbname: 'test',
        );
        // Several tests run queries that fail
        $this->wpdb->suppress_errors();
    }

    protected function tearDown(): void
    {
        $this->driver->close();

        if ($this->originalWpdb !== null) {
            $GLOBALS['wpdb'] = $this->originalWpdb;
        }
    }

    // ── prepare() ──

    #[Test]
    public function aNumberIsEscapedAsItsString(): void
    {
        self::assertSame('42', $this->wpdb->_real_escape(42));
        self::assertSame('1.5', $this->wpdb->_real_escape(1.5));
        self::assertSame('1', $this->wpdb->_real_escape(true));
        self::assertSame('', $this->wpdb->_real_escape([1]));
        self::assertSame('', $this->wpdb->_real_escape(null));
    }

    #[Test]
    public function aStatementThatChangesTheSchemaAnswersTrue(): void
    {
        self::assertTrue($this->wpdb->query('CREATE TABLE wptests_other (id INTEGER)'));
        self::assertTrue($this->wpdb->query('DROP TABLE wptests_other'));
        self::assertSame(0, $this->wpdb->query("DELETE FROM wptests_posts WHERE post_status = 'none'"));
    }

    #[Test]
    public function thePreparedSqlRunsAsOftenAsItIsGiven(): void
    {
        $this->wpdb->insert('wptests_posts', ['post_title' => 'a', 'post_status' => 'publish']);
        $sql = $this->wpdb->prepare('SELECT post_title FROM wptests_posts WHERE post_status = %s', 'publish');

        self::assertSame('a', $this->wpdb->get_var($sql));
        self::assertSame('a', $this->wpdb->get_var($sql));
    }

    #[Test]
    public function prepareEmitsPlaceholderAndMarker(): void
    {
        $sql = $this->wpdb->prepare('SELECT * FROM posts WHERE id = %d AND status = %s', 1, 'publish');

        self::assertMatchesRegularExpression(
            '#^SELECT \* FROM posts WHERE id = \? AND status = \?/\*WPP:[a-f0-9]{16}\*/$#',
            $sql,
        );
    }

    #[Test]
    public function preparePreservesLiteralPercent(): void
    {
        $sql = $this->wpdb->prepare("SELECT * FROM posts WHERE title LIKE '%%test%%' AND id = %d", 1);

        self::assertMatchesRegularExpression(
            "#^SELECT \* FROM posts WHERE title LIKE '%test%' AND id = \?/\*WPP:[a-f0-9]{16}\*/$#",
            $sql,
        );
    }

    #[Test]
    public function prepareHandlesFloatPlaceholder(): void
    {
        $sql = $this->wpdb->prepare('SELECT * FROM posts WHERE score > %f', 3.14);

        self::assertMatchesRegularExpression(
            '#^SELECT \* FROM posts WHERE score > \?/\*WPP:[a-f0-9]{16}\*/$#',
            $sql,
        );
    }

    // ── prepare(): literal-wrap for '%s' inside '...' ──

    #[Test]
    public function prepareWrapsLikePatternWithPlaceholderAsSingleParam(): void
    {
        // `'%%%s%%'` → '%foo%'. The whole literal is replaced with a single
        // '?' so the bound value carries the LIKE wildcards. This is the only
        // engine-neutral way: splicing the value into '%?%' would be
        // interpreted by MySQL as a literal '?' byte, not a bind position.
        $sql = $this->wpdb->prepare("SELECT * FROM posts WHERE title LIKE '%%%s%%'", 'foo');

        self::assertMatchesRegularExpression(
            '#^SELECT \* FROM posts WHERE title LIKE \?/\*WPP:[a-f0-9]{16}\*/$#',
            $sql,
        );

        $this->wpdb->query($sql);
        self::assertSame(['%foo%'], $this->wpdb->last_params);
    }

    #[Test]
    public function prepareWrapsLiteralWithMixedContentAndPlaceholder(): void
    {
        // The literal has chars BEFORE and AFTER the placeholder.
        // Expect a single '?' bound to the full composite.
        $sql = $this->wpdb->prepare("SELECT * FROM users WHERE login = 'admin_%s'", 'bob');

        self::assertMatchesRegularExpression(
            '#^SELECT \* FROM users WHERE login = \?/\*WPP:[a-f0-9]{16}\*/$#',
            $sql,
        );

        $this->wpdb->query($sql);
        self::assertSame(['admin_bob'], $this->wpdb->last_params);
    }

    #[Test]
    public function prepareLeavesLiteralWithoutPlaceholderVerbatim(): void
    {
        // O''Brien uses a doubled-quote escape inside a literal. No
        // placeholder is present, so the literal is re-emitted as SQL
        // (doubled-quote form).
        $sql = $this->wpdb->prepare("SELECT * FROM users WHERE name = 'O''Brien' AND id = %d", 5);

        self::assertMatchesRegularExpression(
            "#^SELECT \* FROM users WHERE name = 'O''Brien' AND id = \?/\*WPP:[a-f0-9]{16}\*/$#",
            $sql,
        );
    }

    #[Test]
    public function prepareMixesOutsideAndInsideLiteralPlaceholders(): void
    {
        // Outside and inside the literal each become their own '?'.
        $sql = $this->wpdb->prepare(
            "SELECT * FROM t WHERE x = 'a%s' AND y = %s",
            'p',
            'q',
        );

        self::assertMatchesRegularExpression(
            '#^SELECT \* FROM t WHERE x = \? AND y = \?/\*WPP:[a-f0-9]{16}\*/$#',
            $sql,
        );

        $this->wpdb->query($sql);
        self::assertSame(['ap', 'q'], $this->wpdb->last_params);
    }

    #[Test]
    public function prepareWithEmptyLiteral(): void
    {
        // An empty '' literal has no placeholder, so it is re-emitted as '';
        // the only bound '?' comes from the outside %s.
        $sql = $this->wpdb->prepare("SELECT '' AS note, %s AS tag", 'foo');

        self::assertMatchesRegularExpression(
            "#^SELECT '' AS note, \? AS tag/\*WPP:[a-f0-9]{16}\*/$#",
            $sql,
        );

        $this->wpdb->query($sql);
        self::assertSame(['foo'], $this->wpdb->last_params);
    }

    #[Test]
    public function prepareWithBackslashEscapedQuoteAndPlaceholder(): void
    {
        // Backslash-escaped single quote inside the literal is unescaped into
        // the composite value; the %s inside the same literal triggers
        // literal-wrap. Expect one '?' bound to "a'b".
        $sql = $this->wpdb->prepare("SELECT * FROM t WHERE x = 'a\\'%s'", 'b');

        self::assertMatchesRegularExpression(
            '#^SELECT \* FROM t WHERE x = \?/\*WPP:[a-f0-9]{16}\*/$#',
            $sql,
        );

        $this->wpdb->query($sql);
        self::assertSame(["a'b"], $this->wpdb->last_params);
    }

    #[Test]
    public function prepareWithMultiplePlaceholdersInSingleLiteral(): void
    {
        // Three placeholders inside the same '...' collapse into one '?'
        // bound to the full composite string.
        $sql = $this->wpdb->prepare(
            "SELECT * FROM t WHERE label = '%s-%s-%s'",
            'x',
            'y',
            'z',
        );

        self::assertMatchesRegularExpression(
            '#^SELECT \* FROM t WHERE label = \?/\*WPP:[a-f0-9]{16}\*/$#',
            $sql,
        );

        $this->wpdb->query($sql);
        self::assertSame(['x-y-z'], $this->wpdb->last_params);
    }

    #[Test]
    public function prepareWithIntPlaceholderInsideLiteral(): void
    {
        // %d inside a literal is cast via (int) and folded into the composite
        // string — the whole literal still becomes one '?'.
        $sql = $this->wpdb->prepare("SELECT * FROM t WHERE tag = 'id=%d'", 5);

        self::assertMatchesRegularExpression(
            '#^SELECT \* FROM t WHERE tag = \?/\*WPP:[a-f0-9]{16}\*/$#',
            $sql,
        );

        $this->wpdb->query($sql);
        self::assertSame(['id=5'], $this->wpdb->last_params);
    }

    #[Test]
    public function prepareWithDoubledPercentAtLiteralStart(): void
    {
        // `'%%%s'` → `%%` (literal %) + `%s` (placeholder). Inside the
        // literal the doubled percent must collapse to one % without
        // consuming an arg or setting the literal-has-placeholder flag.
        // The %s then folds the whole literal into one '?' bound to `%foo`.
        $sql = $this->wpdb->prepare("SELECT * FROM t WHERE x = '%%%s'", 'foo');

        self::assertMatchesRegularExpression(
            '#^SELECT \* FROM t WHERE x = \?/\*WPP:[a-f0-9]{16}\*/$#',
            $sql,
        );

        $this->wpdb->query($sql);
        self::assertSame(['%foo'], $this->wpdb->last_params);
    }

    #[Test]
    public function prepareWithUnknownSpecInsideLiteralPassesThrough(): void
    {
        // `%x` is not one of %s/%d/%f/%i. The current contract is to pass
        // both bytes through literally without consuming an arg. We
        // explicitly verify that property so a future change that starts
        // interpreting `%x` doesn't silently shift the argument indices of
        // later placeholders.
        $sql = $this->wpdb->prepare("SELECT * FROM t WHERE x = '%x is hex' AND id = %d", 5);

        self::assertMatchesRegularExpression(
            "#^SELECT \* FROM t WHERE x = '%x is hex' AND id = \?/\*WPP:[a-f0-9]{16}\*/$#",
            $sql,
        );

        $this->wpdb->query($sql);
        self::assertSame([5], $this->wpdb->last_params);
    }

    #[Test]
    public function prepareWithLegacyArrayArgsRoutesIntoLiteral(): void
    {
        // The legacy wpdb contract accepts args as a single array:
        // prepare($sql, [$a, $b]) === prepare($sql, $a, $b). We pin that the
        // array form still flows into the literal-wrap path for placeholders
        // inside string literals.
        $sql = $this->wpdb->prepare(
            "SELECT * FROM t WHERE login = 'admin_%s' AND id = %d",
            ['bob', 7],
        );

        self::assertMatchesRegularExpression(
            '#^SELECT \* FROM t WHERE login = \? AND id = \?/\*WPP:[a-f0-9]{16}\*/$#',
            $sql,
        );

        $this->wpdb->query($sql);
        self::assertSame(['admin_bob', 7], $this->wpdb->last_params);
    }

    #[Test]
    public function prepareWithFewerArgsThanPlaceholdersBindsNullForMissing(): void
    {
        // Permissive behaviour matching standard wpdb: arguments that are
        // short of the number of placeholders bind `null` for the missing
        // positions (cast to '' for %s, 0 for %d). A plugin that accidentally
        // drops an arg gets a deterministic value rather than a fatal — we
        // document and pin that behaviour.
        $sql = $this->wpdb->prepare(
            'SELECT * FROM t WHERE a = %s AND b = %s AND c = %d',
            'one',
        );

        self::assertMatchesRegularExpression(
            '#^SELECT \* FROM t WHERE a = \? AND b = \? AND c = \?/\*WPP:[a-f0-9]{16}\*/$#',
            $sql,
        );

        $this->wpdb->query($sql);
        self::assertSame(['one', '', 0], $this->wpdb->last_params);
    }

    #[Test]
    public function prepareWithMoreArgsThanPlaceholdersIgnoresExtras(): void
    {
        // Extra args are silently discarded rather than bound to phantom
        // positions. Matches wpdb's permissive shape.
        $sql = $this->wpdb->prepare(
            'SELECT * FROM t WHERE id = %d',
            42,
            'ignored',
            999,
        );

        self::assertMatchesRegularExpression(
            '#^SELECT \* FROM t WHERE id = \?/\*WPP:[a-f0-9]{16}\*/$#',
            $sql,
        );

        $this->wpdb->query($sql);
        self::assertSame([42], $this->wpdb->last_params);
    }

    #[Test]
    public function prepareKeepsWhatItDoesNotFillIn(): void
    {
        $this->assertPrepared(<<<'SQL'
            SELECT 'c:\\dir\\', 'a\n', "it's", 100 - 5 /* it's  */ FROM t WHERE a = ? -- don't
            AND b = ? AND c LIKE 'x%' # isn't
            SQL, ['A', 2], $this->wpdb->prepare(<<<'SQL'
            SELECT 'c:\\dir\\', 'a\n', "it's", 100 - 5 /* it's %d */ FROM t WHERE a = %s -- don't
            AND b = %d AND c LIKE 'x%%' # isn't
            SQL, 1, 'A', 2));
        $this->assertPrepared('SELECT ?, ?', ["a\nb's A", '\\%A\\_%'], $this->wpdb->prepare("SELECT 'a\\nb\\'s %s', \"\\%%%s\\_%%\"", 'A', 'A'));
    }

    /**
     * @param list<mixed> $args
     * @param list<mixed> $params
     */
    #[Test]
    #[DataProvider('formattedPlaceholders')]
    public function prepareTakesTheFormatsOfSprintf(string $template, array $args, string $sql, array $params): void
    {
        $this->assertPrepared($sql, $params, $this->wpdb->prepare($template, ...$args));
    }

    /**
     * @return iterable<string, array{string, list<mixed>, string, list<mixed>}>
     */
    public static function formattedPlaceholders(): iterable
    {
        yield 'numbered, in quotes' => ["a = '%1\$s' OR b = \"%2\$s and %1\$s\"", ['x', "y's"], 'a = ? OR b = ?', ['x', "y's and x"]];
        yield 'numbered name, then value' => ['SELECT * FROM `%1$s` WHERE id = %2$d AND p = %2$d', ['t', '7'], 'SELECT * FROM `t` WHERE id = ? AND p = ?', [7, 7]];
        yield 'sequential ones do not count the numbered' => ['a = %2$d AND b = %s AND c = %d', [1, 2], 'a = ? AND b = ? AND c = ?', [2, '1', 2]];
        yield 'unquoted %1$s is escaped only' => ['a = %1$s', ["1'"], "a = 1''", []];
        yield 'precision' => ['price > %.2f AND x = %1$.1F', [3.14159], 'price > ? AND x = ?', [3.14, 3.1]];
        yield 'padding' => ["a = '%05d' AND b = '%-5s|' AND c = \"%'#5s\"", [42, 'ab', 'cd'], 'a = ? AND b = ? AND c = ?', ['00042', 'ab   |', '###cd']];
        yield 'quote after a percent sign closes the string' => ["a LIKE 'x%' AND b = %s", ['s'], "a LIKE 'x%' AND b = ?", ['s']];
        yield 'number in a name' => ['SELECT * FROM wp_%d_posts JOIN `t_%1$d` ON x = %1$d', [3], 'SELECT * FROM wp_3_posts JOIN `t_3` ON x = ?', [3]];
        yield 'identifier' => ['%2$i = %1$s0', [1, 'c'], '`c` = 10', []];
        yield 'percent signs' => ["a LIKE '%%%1\$s%%' AND b = %d%%", ['m', 5], 'a LIKE ? AND b = ?%', ['%m%', 0]];
        yield 'comment' => ['a = %s /* %1$s %d */ AND b = %d', [1, 2, 3], 'a = ? /*   */ AND b = ?', ['1', 3]];
    }

    #[Test]
    public function valuesComeBackAsStringsLikeWpdb(): void
    {
        // wpdb reads over MySQL's text protocol; core compares strictly
        // ('1' === $user->spam)
        $row = $this->wpdb->get_row("SELECT 1 AS one, 1.5 AS half, NULL AS missing, 't' AS title");

        self::assertSame("", $this->wpdb->last_error);
        self::assertIsObject($row);
        self::assertSame('1', $row->one);
        self::assertSame('1.5', $row->half);
        self::assertNull($row->missing);
        self::assertSame('t', $row->title);
        self::assertSame('0', $this->wpdb->get_var('SELECT COUNT(*) FROM wptests_posts'));
    }

    #[Test]
    public function rowsAreReadFromEveryKindOfQuery(): void
    {
        foreach ([
            "/* first */ SELECT 'a' AS x",
            "-- first\nSELECT 'a' AS x",
            "WITH t AS (SELECT 'a' AS x) SELECT x FROM t",
            'SELECT "a" AS x',
        ] as $sql) {
            self::assertSame('a', $this->wpdb->get_var($sql), $sql);
        }
    }

    #[Test]
    public function prepareRestoresPercentSignsOfEscapedValues(): void
    {
        $this->assertPrepared('a LIKE ?', ['50%x%'], $this->wpdb->prepare("a LIKE '" . $this->wpdb->_real_escape('50%') . "%s%%'", 'x'));
    }

    /**
     * @param list<mixed> $params
     */
    private function assertPrepared(string $sql, array $params, string $prepared): void
    {
        self::assertSame($sql, preg_replace('~/\*WPP:.*?\*/~', '', $prepared));
        $this->wpdb->suppress_errors();
        $this->wpdb->query($prepared);
        self::assertSame($params, $this->wpdb->last_params);
    }

    #[Test]
    public function prepareRejectsUnterminatedLiteral(): void
    {
        // Missing close quote: prepare() must fail fast so the broken
        // template string is attributed to the caller, not to the driver's
        // eventual syntax error at execute() time.
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/unterminated quoted literal/i');

        $this->wpdb->prepare("SELECT * FROM t WHERE x = 'abc AND y = %d", 1);
    }

    #[Test]
    public function prepareWithIdentifierInsideLiteralConsumesArg(): void
    {
        // %i inside a literal is semantic nonsense but must still consume its
        // argument — otherwise later placeholders silently shift to the wrong
        // binds. The identifier is folded into the composite value.
        $sql = $this->wpdb->prepare(
            "SELECT FROM '%i' WHERE y = %s",
            'tbl',
            'val',
        );

        self::assertMatchesRegularExpression(
            '#^SELECT FROM \? WHERE y = \?/\*WPP:[a-f0-9]{16}\*/$#',
            $sql,
        );

        $this->wpdb->query($sql);
        $params = $this->wpdb->last_params;

        self::assertCount(2, $params);
        self::assertSame('val', $params[1]);
        // The identifier was quoted by Platform::quoteIdentifier() before
        // being folded into the literal composite. We only assert it contains
        // the raw name, because the quoting style is platform-dependent
        // (backticks on MySQL, double quotes on PostgreSQL/SQLite).
        self::assertStringContainsString('tbl', $params[0]);
    }

    // ── prepare() + query() prepared statement ──

    #[Test]
    public function prepareAndQueryUsePreparedStatement(): void
    {
        $this->wpdb->query("INSERT INTO wptests_posts (post_title, post_status) VALUES ('Hello', 'publish')");

        $sql = $this->wpdb->prepare('SELECT * FROM wptests_posts WHERE post_status = %s', 'publish');
        $this->wpdb->query($sql);

        self::assertSame(1, $this->wpdb->num_rows);
        self::assertSame('Hello', $this->wpdb->last_result[0]->post_title);
    }

    #[Test]
    public function preparedParamsAreUsedOnlyWhenSqlMatches(): void
    {
        $this->wpdb->query("INSERT INTO wptests_posts (post_title, post_status) VALUES ('Test', 'draft')");

        // prepare() stores params
        $this->wpdb->prepare('SELECT * FROM wptests_posts WHERE post_status = %s', 'publish');

        // But query() is called with a DIFFERENT SQL — params should NOT be used
        $this->wpdb->query('SELECT * FROM wptests_posts');

        // Should return all rows (not filtered by 'publish')
        self::assertSame(1, $this->wpdb->num_rows);
        self::assertSame('Test', $this->wpdb->last_result[0]->post_title);
    }

    #[Test]
    public function preparedParamsClearedAfterQuery(): void
    {
        $this->wpdb->query("INSERT INTO wptests_posts (post_title, post_status) VALUES ('A', 'publish')");
        $this->wpdb->query("INSERT INTO wptests_posts (post_title, post_status) VALUES ('B', 'draft')");

        // First query with params
        $sql = $this->wpdb->prepare('SELECT * FROM wptests_posts WHERE post_status = %s', 'publish');
        $this->wpdb->query($sql);
        self::assertSame(1, $this->wpdb->num_rows);

        // Second query without prepare — params should be null
        $this->wpdb->query('SELECT * FROM wptests_posts');
        self::assertSame(2, $this->wpdb->num_rows);
    }

    // ── Direct query (no prepare) ──

    #[Test]
    public function queryWithoutPrepare(): void
    {
        $this->wpdb->query("INSERT INTO wptests_posts (post_title, post_status) VALUES ('Direct', 'publish')");
        $this->wpdb->query('SELECT * FROM wptests_posts');

        self::assertSame(1, $this->wpdb->num_rows);
    }

    #[Test]
    public function queryReturnsAffectedRows(): void
    {
        $this->wpdb->query("INSERT INTO wptests_posts (post_title, post_status) VALUES ('A', 'draft')");
        $this->wpdb->query("INSERT INTO wptests_posts (post_title, post_status) VALUES ('B', 'draft')");

        $result = $this->wpdb->query("UPDATE wptests_posts SET post_status = 'publish' WHERE post_status = 'draft'");

        self::assertSame(2, $result);
    }

    // ── insert() / update() / delete() direct prepared statements ──

    #[Test]
    public function insertUsesDirectPreparedStatement(): void
    {
        $result = $this->wpdb->insert('wptests_posts', [
            'post_title' => 'Inserted',
            'post_status' => 'publish',
        ]);

        self::assertSame(1, $result);
        self::assertSame(1, $this->wpdb->insert_id);

        $this->wpdb->query('SELECT * FROM wptests_posts WHERE post_title = ?');
        // Without params this returns all — use prepare
        $sql = $this->wpdb->prepare('SELECT * FROM wptests_posts WHERE post_title = %s', 'Inserted');
        $this->wpdb->query($sql);
        self::assertSame(1, $this->wpdb->num_rows);
    }

    #[Test]
    public function updateUsesDirectPreparedStatement(): void
    {
        $this->wpdb->insert('wptests_posts', ['post_title' => 'Old', 'post_status' => 'draft']);

        $result = $this->wpdb->update(
            'wptests_posts',
            ['post_title' => 'New'],
            ['post_status' => 'draft'],
        );

        self::assertSame(1, $result);

        $sql = $this->wpdb->prepare('SELECT post_title FROM wptests_posts WHERE post_status = %s', 'draft');
        $this->wpdb->query($sql);
        self::assertSame('New', $this->wpdb->last_result[0]->post_title);
    }

    #[Test]
    public function deleteUsesDirectPreparedStatement(): void
    {
        $this->wpdb->insert('wptests_posts', ['post_title' => 'ToDelete', 'post_status' => 'trash']);

        $result = $this->wpdb->delete('wptests_posts', ['post_status' => 'trash']);

        self::assertSame(1, $result);

        $this->wpdb->query('SELECT COUNT(*) AS cnt FROM wptests_posts');
        self::assertSame(0, (int) $this->wpdb->last_result[0]->cnt);
    }

    // ── Reader/Writer split ──

    #[Test]
    public function selectUsesReaderDriver(): void
    {
        $writerDriver = $this->createMock(DriverInterface::class);
        $writerDriver->method('getPlatform')->willReturn(new MySQLPlatform());
        $writerDriver->method('getQueryTranslator')->willReturn(new NullQueryTranslator());
        $writerDriver->expects(self::never())->method('executeQuery');

        $readerDriver = $this->createMock(DriverInterface::class);
        $readerDriver->method('executeQuery')
            ->willReturn(new Result([['id' => 1]]));
        $readerDriver->method('lastInsertId')->willReturn(0);

        $wpdb = new WPPackWpdb(
            writer: $writerDriver,
            translator: new NullQueryTranslator(),
            dbname: 'test',
            reader: $readerDriver,
        );

        $wpdb->query('SELECT * FROM posts');

        self::assertSame(1, $wpdb->num_rows);
    }

    #[Test]
    public function insertUsesWriterDriver(): void
    {
        $writerDriver = $this->createMock(DriverInterface::class);
        $writerDriver->method('getPlatform')->willReturn(new MySQLPlatform());
        $writerDriver->method('getQueryTranslator')->willReturn(new NullQueryTranslator());
        $writerDriver->expects(self::once())->method('executeStatement')
            ->willReturn(1);
        $writerDriver->method('lastInsertId')->willReturn(1);

        $readerDriver = $this->createMock(DriverInterface::class);
        $readerDriver->expects(self::never())->method('executeStatement');
        $readerDriver->expects(self::never())->method('executeQuery');

        $wpdb = new WPPackWpdb(
            writer: $writerDriver,
            translator: new NullQueryTranslator(),
            dbname: 'test',
            reader: $readerDriver,
        );

        $wpdb->query("INSERT INTO posts (title) VALUES ('test')");
    }

    #[Test]
    public function allQueriesUseWriterWhenNoReader(): void
    {
        $writerDriver = $this->createMock(DriverInterface::class);
        $writerDriver->method('getPlatform')->willReturn(new MySQLPlatform());
        $writerDriver->method('getQueryTranslator')->willReturn(new NullQueryTranslator());
        $writerDriver->expects(self::once())->method('executeQuery')
            ->willReturn(new Result([['id' => 1]]));
        $writerDriver->method('lastInsertId')->willReturn(0);

        $wpdb = new WPPackWpdb(
            writer: $writerDriver,
            translator: new NullQueryTranslator(),
            dbname: 'test',
        );

        $wpdb->query('SELECT * FROM posts');
    }

    // ── Ignored queries ──

    #[Test]
    public function ignoredQueryReturnsTrue(): void
    {
        // NullQueryTranslator passes through, so SET won't be ignored.
        // Use a translator that ignores SET statements.
        $translator = $this->createMock(\WPPack\Component\Database\Translator\QueryTranslatorInterface::class);
        $translator->method('translate')->willReturn([]);

        $driver = $this->createMock(DriverInterface::class);
        $driver->method('getPlatform')->willReturn(new MySQLPlatform());
        $driver->expects(self::never())->method('executeQuery');

        $wpdb = new WPPackWpdb(
            writer: $driver,
            translator: $translator,
            dbname: 'test',
        );

        $result = $wpdb->query('SET NAMES utf8mb4');

        self::assertTrue($result);
    }

    // ── No MySQL connection ──

    #[Test]
    public function noMySQLConnectionCreated(): void
    {
        // WPPackWpdb does not call parent::__construct()
        // so no mysqli connection is attempted
        $driver = new SqliteDriver(':memory:');

        $wpdb = new WPPackWpdb(
            writer: $driver,
            translator: new NullQueryTranslator(),
            dbname: 'test',
        );

        // dbh should be null until db_connect() is called
        // But wpdb is ready
        self::assertTrue($wpdb->check_connection());
        self::assertNotInstanceOf(\mysqli::class, $wpdb->dbh ?? null);
    }

    // ── Misc ──

    #[Test]
    public function replaceUsesDirectPreparedStatement(): void
    {
        $this->wpdb->query("CREATE TABLE IF NOT EXISTS wptests_options (option_id INTEGER PRIMARY KEY, option_name TEXT UNIQUE, option_value TEXT)");
        $this->wpdb->replace('wptests_options', ['option_name' => 'test', 'option_value' => 'value1']);
        $this->wpdb->replace('wptests_options', ['option_name' => 'test', 'option_value' => 'value2']);

        $sql = $this->wpdb->prepare('SELECT option_value FROM wptests_options WHERE option_name = %s', 'test');
        $this->wpdb->query($sql);

        self::assertSame('value2', $this->wpdb->last_result[0]->option_value);
    }

    #[Test]
    public function lastErrorIsSetOnFailure(): void
    {
        $result = $this->wpdb->query('SELECT * FROM nonexistent_table');

        self::assertFalse($result);
        self::assertNotSame('', $this->wpdb->last_error);
    }

    // ── %i identifier placeholder ──

    #[Test]
    public function prepareExpandsIdentifierPlaceholder(): void
    {
        $sql = $this->wpdb->prepare('SELECT * FROM %i WHERE id = %d', 'wptests_posts', 1);

        // Backticks on every engine: what prepare() returns is MySQL's SQL.
        self::assertStringContainsString('`wptests_posts`', $sql);
        // %d becomes a '?' placeholder with a trailing bank marker
        self::assertStringContainsString('= ?', $sql);
        self::assertMatchesRegularExpression('#/\*WPP:[a-f0-9]{16}\*/$#', $sql);
        // No raw placeholders should remain
        self::assertStringNotContainsString('%i', $sql);
        self::assertStringNotContainsString('%d', $sql);
    }

    #[Test]
    public function prepareWithIdentifierAndValueParams(): void
    {
        $this->wpdb->query("INSERT INTO wptests_posts (post_title, post_status) VALUES ('Test', 'publish')");

        $sql = $this->wpdb->prepare('SELECT * FROM %i WHERE post_status = %s', 'wptests_posts', 'publish');
        $this->wpdb->query($sql);

        self::assertSame(1, $this->wpdb->num_rows);
    }

    // ── Edge cases ──

    #[Test]
    public function prepareWithEmptyStringParam(): void
    {
        $sql = $this->wpdb->prepare('SELECT * FROM wptests_posts WHERE post_title = %s', '');

        self::assertStringContainsString('= ?', $sql);

        // Execute with empty string param
        $this->wpdb->query($sql);
        self::assertSame(0, $this->wpdb->num_rows);
        self::assertSame([''], $this->wpdb->last_params);
    }

    #[Test]
    public function prepareWithNullParam(): void
    {
        $sql = $this->wpdb->prepare('SELECT * FROM wptests_posts WHERE post_title = %s', null);

        self::assertStringContainsString('= ?', $sql);
        // null coerces to empty string at execute time
        $this->wpdb->query($sql);
        self::assertSame([''], $this->wpdb->last_params);
    }

    #[Test]
    public function insertWithEmptyDataReturnsFalse(): void
    {
        $result = $this->wpdb->insert('wptests_posts', []);

        self::assertFalse($result);
    }

    #[Test]
    public function queryReturnsFalseWhenNotReady(): void
    {
        $driver = new SqliteDriver(':memory:');

        $wpdb = new WPPackWpdb(
            writer: $driver,
            translator: new NullQueryTranslator(),
            dbname: 'test',
        );

        // Force not ready
        $wpdb->ready = false;

        self::assertFalse($wpdb->query('SELECT 1'));
    }

    #[Test]
    public function prepareWithLegacyArrayArgs(): void
    {
        // WordPress legacy: prepare($query, array_of_args)
        $sql = $this->wpdb->prepare('SELECT * FROM wptests_posts WHERE id = %d AND status = %s', [1, 'publish']);

        self::assertMatchesRegularExpression(
            '#^SELECT \* FROM wptests_posts WHERE id = \? AND status = \?/\*WPP:[a-f0-9]{16}\*/$#',
            $sql,
        );

        $this->wpdb->query($sql);
        self::assertSame([1, 'publish'], $this->wpdb->last_params);
    }

    // ── SQL_CALC_FOUND_ROWS tail normalisation ──

    #[Test]
    public function foundRowsStripsTrailingLimitVariants(): void
    {
        // stripTrailingLimitClause is private; reach it via reflection so we
        // can pin the tail-normalisation contract without spinning up a
        // full query round-trip for each case.
        $method = new \ReflectionMethod($this->wpdb, 'stripTrailingLimitClause');

        $cases = [
            'SELECT * FROM t LIMIT 10'                                          => 'SELECT * FROM t',
            'SELECT * FROM t LIMIT 10 OFFSET 5'                                 => 'SELECT * FROM t',
            'SELECT * FROM t LIMIT 10, 20'                                      => 'SELECT * FROM t',
            'SELECT * FROM t LIMIT 10;'                                         => 'SELECT * FROM t',
            'SELECT * FROM t LIMIT 10 -- trailing comment'                      => 'SELECT * FROM t',
            'SELECT * FROM t LIMIT 10 /* block */'                              => 'SELECT * FROM t',
            'SELECT * FROM (SELECT id FROM t LIMIT 5) sub LIMIT 10'             => 'SELECT * FROM (SELECT id FROM t LIMIT 5) sub',
            'SELECT * FROM t'                                                   => 'SELECT * FROM t',
        ];

        foreach ($cases as $input => $expected) {
            self::assertSame($expected, rtrim((string) $method->invoke($this->wpdb, $input)), "Input: {$input}");
        }
    }

    #[Test]
    public function foundRowsPreservesInnerSubqueryLimit(): void
    {
        // Critical regression: the previous `\bLIMIT\s+\S+\s*$` regex would
        // still only strip the trailing LIMIT, but we want to confirm that
        // LIMIT inside a subquery / derived table is never touched.
        $method = new \ReflectionMethod($this->wpdb, 'stripTrailingLimitClause');

        $input = 'SELECT * FROM t WHERE id IN (SELECT max_id FROM u LIMIT 3)';

        self::assertSame($input, (string) $method->invoke($this->wpdb, $input));
    }

    // ── Reader/Writer affinity ──

    #[Test]
    public function readsUseReaderWhenNoWriteHasHappened(): void
    {
        // writer and reader point at separate :memory: databases so we can
        // assert routing by seeding each with different data.
        $writer = new SqliteDriver(':memory:');
        $writer->connect();
        $writer->executeStatement('CREATE TABLE t (tag TEXT)');
        $writer->executeStatement("INSERT INTO t (tag) VALUES ('writer')");

        $reader = new SqliteDriver(':memory:');
        $reader->connect();
        $reader->executeStatement('CREATE TABLE t (tag TEXT)');
        $reader->executeStatement("INSERT INTO t (tag) VALUES ('reader')");

        $wpdb = new WPPackWpdb(
            writer: $writer,
            translator: new NullQueryTranslator(),
            dbname: 'test',
            reader: $reader,
        );

        $value = $wpdb->get_var('SELECT tag FROM t');

        self::assertSame('reader', $value, 'Plain SELECT without a prior write must route to the reader.');
    }

    #[Test]
    public function readsStickToWriterAfterTransactionBegin(): void
    {
        $writer = new SqliteDriver(':memory:');
        $writer->connect();
        $writer->executeStatement('CREATE TABLE t (tag TEXT)');
        $writer->executeStatement("INSERT INTO t (tag) VALUES ('writer')");

        $reader = new SqliteDriver(':memory:');
        $reader->connect();
        $reader->executeStatement('CREATE TABLE t (tag TEXT)');
        $reader->executeStatement("INSERT INTO t (tag) VALUES ('reader')");

        $wpdb = new WPPackWpdb(
            writer: $writer,
            translator: new NullQueryTranslator(),
            dbname: 'test',
            reader: $reader,
        );

        $wpdb->query('BEGIN');

        $value = $wpdb->get_var('SELECT tag FROM t');

        // Inside a transaction the SELECT must hit the writer, even though
        // the default routing would send it to the reader. Otherwise a
        // transaction that reads-after-write would observe stale data.
        self::assertSame('writer', $value);

        $wpdb->query('COMMIT');
    }

    #[Test]
    public function readsStickToWriterAfterAnyInsert(): void
    {
        $writer = new SqliteDriver(':memory:');
        $writer->connect();
        $writer->executeStatement('CREATE TABLE t (tag TEXT)');
        $writer->executeStatement("INSERT INTO t (tag) VALUES ('writer')");

        $reader = new SqliteDriver(':memory:');
        $reader->connect();
        $reader->executeStatement('CREATE TABLE t (tag TEXT)');
        $reader->executeStatement("INSERT INTO t (tag) VALUES ('reader')");

        $wpdb = new WPPackWpdb(
            writer: $writer,
            translator: new NullQueryTranslator(),
            dbname: 'test',
            reader: $reader,
        );

        $wpdb->insert('t', ['tag' => 'fresh']);

        $value = $wpdb->get_var("SELECT tag FROM t WHERE tag = 'fresh'");

        // The fresh row exists only in the writer database. If routing
        // had leaked to the reader, this would be null.
        self::assertSame('fresh', $value);
    }

    #[Test]
    public function resetReaderStickinessRestoresReaderRouting(): void
    {
        $writer = new SqliteDriver(':memory:');
        $writer->connect();
        $writer->executeStatement('CREATE TABLE t (tag TEXT)');
        $writer->executeStatement("INSERT INTO t (tag) VALUES ('writer')");

        $reader = new SqliteDriver(':memory:');
        $reader->connect();
        $reader->executeStatement('CREATE TABLE t (tag TEXT)');
        $reader->executeStatement("INSERT INTO t (tag) VALUES ('reader')");

        $wpdb = new WPPackWpdb(
            writer: $writer,
            translator: new NullQueryTranslator(),
            dbname: 'test',
            reader: $reader,
        );

        $wpdb->insert('t', ['tag' => 'fresh']);
        $wpdb->resetReaderStickiness();

        // After the reset, SELECTs are reader-eligible again.
        $value = $wpdb->get_var('SELECT tag FROM t LIMIT 1');

        self::assertSame('reader', $value);
    }

    // ── Logger ──

    #[Test]
    public function loggerReceivesDebugOnQuery(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('debug')
            ->with('Query executed', self::callback(function (array $context): bool {
                return isset($context['sql'], $context['time_ms'], $context['driver'])
                    && $context['driver'] === 'writer';
            }));

        $driver = new SqliteDriver(':memory:');
        $driver->connect();
        $driver->executeStatement('CREATE TABLE t (id INTEGER)');

        $wpdb = new WPPackWpdb(
            writer: $driver,
            translator: new NullQueryTranslator(),
            dbname: 'test',
            logger: $logger,
        );

        $wpdb->query('SELECT * FROM t');
    }

    #[Test]
    public function loggerReceivesErrorOnFailure(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')
            ->with('Query failed', self::callback(function (array $context): bool {
                return isset($context['sql'], $context['error']);
            }));

        $driver = new SqliteDriver(':memory:');

        $wpdb = new WPPackWpdb(
            writer: $driver,
            translator: new NullQueryTranslator(),
            dbname: 'test',
            logger: $logger,
        );

        $wpdb->query('SELECT * FROM nonexistent');
    }

    #[Test]
    public function setLoggerInjectsLater(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('debug');

        $driver = new SqliteDriver(':memory:');
        $driver->connect();
        $driver->executeStatement('CREATE TABLE t (id INTEGER)');

        $wpdb = new WPPackWpdb(
            writer: $driver,
            translator: new NullQueryTranslator(),
            dbname: 'test',
        );

        // Logger injected after construction
        $wpdb->setLogger($logger);
        $wpdb->query('SELECT * FROM t');
    }

    // ── Legacy wpdb API compat ──

    #[Test]
    public function realEscapeDoublesEmbeddedQuotesOnSqlite(): void
    {
        // The SQL is MySQL's, which the translator reads: a quote is doubled
        $driver = new SqliteDriver(':memory:');
        $driver->connect();

        $wpdb = new WPPackWpdb(
            writer: $driver,
            translator: new NullQueryTranslator(),
            dbname: 'test',
        );

        self::assertSame("O''Brien", $wpdb->_real_escape("O'Brien"));
        // A backslash too: MySQL would read \' as a quote and end the string
        self::assertSame("a\\\\'' OR 1=1", $wpdb->_real_escape("a\\' OR 1=1"));
    }

    #[Test]
    public function realEscapeProtectsEmbeddedPercentFromLaterPrepare(): void
    {
        // add_placeholder_escape must run so a caller doing
        // "INSERT ... VALUES ('" . $wpdb->_real_escape($x) . "')" and later
        // feeding that string into prepare() doesn't trip a spurious %s.
        $driver = new SqliteDriver(':memory:');
        $driver->connect();

        $wpdb = new WPPackWpdb(
            writer: $driver,
            translator: new NullQueryTranslator(),
            dbname: 'test',
        );

        $escaped = $wpdb->_real_escape('hello %s world');

        // Should not equal the raw input — placeholder escape must have
        // rewritten the percent sign. Exact form depends on wpdb internals.
        self::assertNotSame('hello %s world', $escaped);
    }

    #[Test]
    public function getVarAndGetResultsWorkOnSqlite(): void
    {
        // Standard wpdb::get_var / get_row / get_results read $last_result.
        // WPPackWpdb populates last_result as an array of stdClass from
        // the driver's associative rows, so the inherited helpers should
        // Just Work. Regression test in case we ever stop.
        $driver = new SqliteDriver(':memory:');
        $driver->connect();
        $driver->executeStatement('CREATE TABLE t (id INTEGER, name TEXT)');
        $driver->executeStatement("INSERT INTO t (id, name) VALUES (1, 'alice')");
        $driver->executeStatement("INSERT INTO t (id, name) VALUES (2, 'bob')");

        $wpdb = new WPPackWpdb(
            writer: $driver,
            translator: new NullQueryTranslator(),
            dbname: 'test',
        );

        self::assertSame('alice', $wpdb->get_var('SELECT name FROM t ORDER BY id'));

        $row = $wpdb->get_row('SELECT id, name FROM t ORDER BY id DESC');
        self::assertIsObject($row);
        self::assertSame('bob', $row->name);

        $rows = $wpdb->get_results('SELECT id, name FROM t ORDER BY id', ARRAY_A);
        self::assertIsArray($rows);
        self::assertCount(2, $rows);
        // Values are texts, as mysqli returns them.
        self::assertSame(['id' => '1', 'name' => 'alice'], $rows[0]);
    }

    // ── Multisite — inherited set_blog_id ──

    #[Test]
    public function setBlogIdFromParentWpdbIsCallable(): void
    {
        // Parent wpdb::set_blog_id mutates $this->blogid, refreshes
        // $this->prefix via get_blog_prefix(), and remaps table names.
        // WPPackWpdb doesn't override any of those methods so the
        // inherited behaviour works for multisite callers. In a single-
        // site test env is_multisite() is false so the prefix doesn't
        // change, but we at least verify the call succeeds and blogid
        // is moved — regression guard for a future override that might
        // break it entirely.
        $wpdb = new WPPackWpdb(
            writer: $this->driver,
            translator: new NullQueryTranslator(),
            dbname: 'test',
        );

        $wpdb->set_prefix('wpt_');
        self::assertSame('wpt_', $wpdb->base_prefix);
        if (!is_multisite()) {
            // On a multisite the prefix waits for a blog id.
            self::assertSame('wpt_', $wpdb->prefix);
        }

        $old = $wpdb->set_blog_id(5);

        self::assertIsInt($old);
        self::assertSame(5, $wpdb->blogid);
        self::assertSame(is_multisite() ? 'wpt_5_' : 'wpt_', $wpdb->prefix);

        // Switching back preserves the previous blog id.
        $wpdb->set_blog_id($old);
        self::assertSame($old, $wpdb->blogid);
    }

    // ── has_cap engine-aware ──

    #[Test]
    public function hasCapReportsUtf8Mb4TrueForSqlite(): void
    {
        // Regression: before engine-awareness was added, has_cap returned
        // false for any capability not in the MySQL allowlist, so plugins
        // checking has_cap('utf8mb4') on SQLite skipped UTF-8 features
        // even though SQLite stores UTF-8 natively.
        self::assertTrue($this->wpdb->has_cap('utf8mb4'));
        self::assertTrue($this->wpdb->has_cap('utf8'));
        self::assertTrue($this->wpdb->has_cap('collation'));
    }

    #[Test]
    public function hasCapReturnsFalseForMySQLOnlyCapsOnSqlite(): void
    {
        // set_charset is a MySQL concept (mysqli::set_charset); SQLite
        // doesn't have it, so we should report false.
        self::assertFalse($this->wpdb->has_cap('set_charset'));
    }

    #[Test]
    public function hasCapReturnsFalseForUnknownCaps(): void
    {
        self::assertFalse($this->wpdb->has_cap('this_cap_does_not_exist'));
    }

    // ── Transaction depth diagnostics ──

    #[Test]
    public function transactionDepthTracksBeginAndCommit(): void
    {
        self::assertSame(0, $this->wpdb->getTransactionDepth());

        $this->wpdb->query('BEGIN');
        self::assertSame(1, $this->wpdb->getTransactionDepth());

        $this->wpdb->query('SAVEPOINT sp1');
        self::assertSame(2, $this->wpdb->getTransactionDepth());

        $this->wpdb->query('RELEASE SAVEPOINT sp1');
        self::assertSame(1, $this->wpdb->getTransactionDepth());

        $this->wpdb->query('COMMIT');
        self::assertSame(0, $this->wpdb->getTransactionDepth());
    }

    #[Test]
    public function transactionDepthClampsAtZero(): void
    {
        // Stray COMMIT / ROLLBACK without a matching BEGIN must never drive
        // the depth negative — otherwise a subsequent nested BEGIN check
        // could wrap into the warning path incorrectly.
        $this->wpdb->query('COMMIT');
        $this->wpdb->query('ROLLBACK');

        self::assertSame(0, $this->wpdb->getTransactionDepth());
    }

    #[Test]
    public function rollbackToSavepointDoesNotDecrementDepth(): void
    {
        // Regression: the old depth regex matched `ROLLBACK TO SAVEPOINT sp1`
        // as a plain ROLLBACK, decrementing the outer transaction depth
        // erroneously. ROLLBACK TO rewinds to a savepoint but keeps the
        // outer transaction alive, so depth must stay put.
        $this->wpdb->query('BEGIN');
        $this->wpdb->query('SAVEPOINT sp1');
        self::assertSame(2, $this->wpdb->getTransactionDepth());

        $this->wpdb->query('ROLLBACK TO SAVEPOINT sp1');
        self::assertSame(2, $this->wpdb->getTransactionDepth(), 'ROLLBACK TO must not end the outer transaction.');

        $this->wpdb->query('RELEASE SAVEPOINT sp1');
        self::assertSame(1, $this->wpdb->getTransactionDepth());

        $this->wpdb->query('ROLLBACK');
        self::assertSame(0, $this->wpdb->getTransactionDepth());
    }

    #[Test]
    public function savepointsDoNotLogWarnings(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('warning');

        $wpdb = new WPPackWpdb(
            writer: new SqliteDriver(':memory:'),
            translator: new NullQueryTranslator(),
            dbname: 'test',
            logger: $logger,
        );

        // The second transaction follows one that ended with its savepoint open.
        foreach (['BEGIN', 'SAVEPOINT a', 'SAVEPOINT b', 'ROLLBACK TO a', 'COMMIT', 'BEGIN', 'SAVEPOINT a', 'ROLLBACK', 'BEGIN', 'COMMIT'] as $sql) {
            self::assertNotFalse($wpdb->query($sql), $sql);
        }

        self::assertSame(0, $wpdb->getTransactionDepth());
    }

    #[Test]
    public function nestedBeginLogsWarning(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::atLeastOnce())->method('warning')
            ->with(self::stringContains('Nested transaction BEGIN'), self::anything());

        $driver = new SqliteDriver(':memory:');
        $driver->connect();

        $wpdb = new WPPackWpdb(
            writer: $driver,
            translator: new NullQueryTranslator(),
            dbname: 'test',
            logger: $logger,
        );

        $wpdb->query('BEGIN');
        $wpdb->query('BEGIN'); // nested — should trigger warning
    }

    // ── wpdb contract: $errno ──

    #[Test]
    public function errnoIsZeroOnSuccessfulQuery(): void
    {
        $this->wpdb->query("INSERT INTO wptests_posts (post_title, post_status) VALUES ('ok', 'publish')");

        self::assertSame(0, $this->wpdb->errno);
        self::assertSame('', $this->wpdb->last_error);
    }

    #[Test]
    public function errnoCarriesDriverErrorCodeOnFailure(): void
    {
        // Hand-craft a DriverException with an explicit driver errno, feed
        // it through executeWithDriver via a writer mock. This pins the
        // contract for plugins that check '$wpdb->errno === 2006' to
        // trigger a reconnect — they now see the real code, not 0.
        $writer = $this->createMock(DriverInterface::class);
        $writer->method('getPlatform')->willReturn(new MySQLPlatform());
        $writer->method('executeQuery')->willThrowException(
            new \WPPack\Component\Database\Exception\DriverException('server has gone away', 0, null, 2006),
        );
        $writer->method('executeStatement')->willThrowException(
            new \WPPack\Component\Database\Exception\DriverException('server has gone away', 0, null, 2006),
        );
        $writer->method('lastInsertId')->willReturn(0);

        $wpdb = new WPPackWpdb(
            writer: $writer,
            translator: new NullQueryTranslator(),
            dbname: 'test',
        );

        $result = $wpdb->query('UPDATE t SET x = 1');

        self::assertFalse($result);
        self::assertSame(2006, $wpdb->errno);
        self::assertStringContainsString('server has gone away', $wpdb->last_error);
    }

    #[Test]
    public function errnoIsZeroOnTranslationFailure(): void
    {
        // Translation errors are not driver errors — errno stays 0 so
        // plugins checking for MySQL-specific codes don't misfire on a
        // parser failure.
        $driver = new SqliteDriver(':memory:');
        $driver->connect();

        $translator = $this->createMock(QueryTranslatorInterface::class);
        $translator->method('translate')
            ->willThrowException(new \WPPack\Component\Database\Exception\TranslationException('bad', 'sqlite'));

        $wpdb = new WPPackWpdb(
            writer: $driver,
            translator: $translator,
            dbname: 'test',
        );

        $wpdb->query('BAD SQL');

        self::assertSame(0, $wpdb->errno);
        self::assertStringContainsString('[Translation]', $wpdb->last_error);
    }

    // ── Event dispatcher ──

    #[Test]
    public function completedEventCarriesElapsedAndRowCount(): void
    {
        $captured = null;
        $dispatcher = new class ($captured) implements \Psr\EventDispatcher\EventDispatcherInterface {
            /** @param mixed $captured */
            public function __construct(public mixed &$captured) {}
            public function dispatch(object $event): object
            {
                $this->captured = $event;
                return $event;
            }
        };

        $driver = new SqliteDriver(':memory:');
        $driver->connect();
        $driver->executeStatement('CREATE TABLE t (id INTEGER)');
        $driver->executeStatement('INSERT INTO t VALUES (1)');
        $driver->executeStatement('INSERT INTO t VALUES (2)');

        $wpdb = new WPPackWpdb(
            writer: $driver,
            translator: new NullQueryTranslator(),
            dbname: 'test',
            eventDispatcher: $dispatcher,
        );

        $wpdb->query('SELECT * FROM t');

        self::assertInstanceOf(\WPPack\Component\Database\Event\DatabaseQueryCompletedEvent::class, $captured);
        self::assertSame('SELECT * FROM t', $captured->sql);
        self::assertSame(2, $captured->rowCount);
        self::assertSame('writer', $captured->driverName);
        self::assertGreaterThanOrEqual(0, $captured->elapsedMs);
        // paramsSummary never contains raw values — same redaction policy as
        // the PSR logger context.
        self::assertSame([], $captured->paramsSummary);
    }

    #[Test]
    public function failedEventFiresOnTranslationError(): void
    {
        // A translator failure never reaches the driver, but APM listeners
        // should still see a failure event so the trace doesn't silently
        // drop the query. The error message is [Translation]-prefixed to
        // distinguish it from a real driver error.
        $captured = null;
        $dispatcher = new class ($captured) implements \Psr\EventDispatcher\EventDispatcherInterface {
            public function __construct(public mixed &$captured) {}
            public function dispatch(object $event): object
            {
                $this->captured = $event;
                return $event;
            }
        };

        $driver = new SqliteDriver(':memory:');
        $driver->connect();

        $translator = $this->createMock(QueryTranslatorInterface::class);
        $translator->method('translate')
            ->willThrowException(new \WPPack\Component\Database\Exception\TranslationException('parse failed', 'sqlite'));

        $wpdb = new WPPackWpdb(
            writer: $driver,
            translator: $translator,
            dbname: 'test',
            eventDispatcher: $dispatcher,
        );

        $wpdb->query('BAD SQL');

        self::assertInstanceOf(\WPPack\Component\Database\Event\DatabaseQueryFailedEvent::class, $captured);
        self::assertStringContainsString('[Translation]', $captured->errorMessage);
    }

    #[Test]
    public function failedEventCarriesErrorMessage(): void
    {
        $captured = null;
        $dispatcher = new class ($captured) implements \Psr\EventDispatcher\EventDispatcherInterface {
            /** @param mixed $captured */
            public function __construct(public mixed &$captured) {}
            public function dispatch(object $event): object
            {
                $this->captured = $event;
                return $event;
            }
        };

        $driver = new SqliteDriver(':memory:');

        $wpdb = new WPPackWpdb(
            writer: $driver,
            translator: new NullQueryTranslator(),
            dbname: 'test',
            eventDispatcher: $dispatcher,
        );

        $wpdb->query('SELECT * FROM nonexistent_table');

        self::assertInstanceOf(\WPPack\Component\Database\Event\DatabaseQueryFailedEvent::class, $captured);
        self::assertSame('SELECT * FROM nonexistent_table', $captured->sql);
        self::assertNotSame('', $captured->errorMessage);
        self::assertSame('writer', $captured->driverName);
    }

    #[Test]
    public function failedEventOnlyReceivesParamsSummary(): void
    {
        // Regression guard: the event payload must redact bound values just
        // like the logger, so listeners that forward to APM don't leak PII.
        $captured = null;
        $dispatcher = new class ($captured) implements \Psr\EventDispatcher\EventDispatcherInterface {
            /** @param mixed $captured */
            public function __construct(public mixed &$captured) {}
            public function dispatch(object $event): object
            {
                $this->captured = $event;
                return $event;
            }
        };

        $driver = new SqliteDriver(':memory:');
        $driver->connect();

        $wpdb = new WPPackWpdb(
            writer: $driver,
            translator: new NullQueryTranslator(),
            dbname: 'test',
            eventDispatcher: $dispatcher,
        );

        $sql = $wpdb->prepare('INSERT INTO missing (pw) VALUES (%s)', 'super-secret-password');
        $wpdb->query($sql);

        self::assertInstanceOf(\WPPack\Component\Database\Event\DatabaseQueryFailedEvent::class, $captured);
        self::assertSame(['#0' => 'string(21)'], $captured->paramsSummary);
        self::assertStringNotContainsString('super-secret-password', var_export($captured, true));
    }

    #[Test]
    public function loggerDoesNotLeakBoundValues(): void
    {
        // PII protection: the PSR logger context must never embed raw param
        // values by default. Only a type/length summary is safe to ship to
        // external APM / log aggregators.
        $capturedContext = null;
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')
            ->willReturnCallback(function (string $message, array $context) use (&$capturedContext): void {
                $capturedContext = $context;
            });

        $driver = new SqliteDriver(':memory:');
        $driver->connect();

        $wpdb = new WPPackWpdb(
            writer: $driver,
            translator: new NullQueryTranslator(),
            dbname: 'test',
            logger: $logger,
        );

        // Failing query carrying a "password-like" value. We bind via prepare()
        // so it flows through the normal param pipeline.
        $sql = $wpdb->prepare('INSERT INTO missing_table (pw) VALUES (%s)', 'super-secret-password');
        $wpdb->query($sql);

        self::assertIsArray($capturedContext);
        self::assertArrayHasKey('params', $capturedContext);
        self::assertSame(['#0' => 'string(21)'], $capturedContext['params']);
        self::assertArrayNotHasKey('raw_params', $capturedContext);
        self::assertArrayNotHasKey('interpolated_sql', $capturedContext);

        $serialized = var_export($capturedContext, true);
        self::assertStringNotContainsString('super-secret-password', $serialized);
    }
}
