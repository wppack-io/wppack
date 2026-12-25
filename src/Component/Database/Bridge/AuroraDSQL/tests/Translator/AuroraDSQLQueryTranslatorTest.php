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

namespace WPPack\Component\Database\Bridge\AuroraDSQL\Tests\Translator;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Database\Bridge\AuroraDSQL\TemporaryTables;
use WPPack\Component\Database\Bridge\AuroraDSQL\Translator\AuroraDSQLQueryTranslator;
use WPPack\Component\Database\Exception\UnsupportedFeatureException;

final class AuroraDSQLQueryTranslatorTest extends TestCase
{
    // ── TRUNCATE ──

    #[Test]
    public function truncateIsTranslatedToDeleteAndSequenceReset(): void
    {
        $translator = new AuroraDSQLQueryTranslator();

        $result = $translator->translate('TRUNCATE TABLE wp_posts');

        self::assertCount(2, $result);
        self::assertSame('DELETE FROM "wp_posts"', $result[0]);
        self::assertStringContainsString('pg_get_serial_sequence(\'"wp_posts"\', column_name)', $result[1]);
        self::assertStringContainsString("table_name = 'wp_posts'", $result[1]);
    }

    #[Test]
    public function truncateWithoutTableKeywordIsAccepted(): void
    {
        $translator = new AuroraDSQLQueryTranslator();

        $result = $translator->translate('TRUNCATE wp_users');

        self::assertCount(2, $result);
        self::assertSame('DELETE FROM "wp_users"', $result[0]);
    }

    #[Test]
    public function truncateWithBacktickAndDoubleQuoteQuotingIsAccepted(): void
    {
        $translator = new AuroraDSQLQueryTranslator();

        foreach (['TRUNCATE `wp_posts`', 'TRUNCATE "wp_posts"', 'TRUNCATE TABLE `wp_posts`'] as $sql) {
            $result = $translator->translate($sql);

            self::assertCount(2, $result, "Input: {$sql}");
            self::assertSame('DELETE FROM "wp_posts"', $result[0], "Input: {$sql}");
        }
    }

    /**
     * Only a plain table name reaches the generated SQL.
     */
    #[Test]
    #[DataProvider('hostileTruncates')]
    public function truncateOfAnythingButATableNameIsRejected(string $sql): void
    {
        $this->expectException(UnsupportedFeatureException::class);

        (new AuroraDSQLQueryTranslator())->translate($sql);
    }

    /**
     * @return iterable<array{string}>
     */
    public static function hostileTruncates(): iterable
    {
        yield ["TRUNCATE TABLE users'; DROP TABLE admin;--"];
        yield ['TRUNCATE TABLE "users\"; DROP TABLE admin"'];
        yield ['TRUNCATE TABLE users,admin'];
        yield ['TRUNCATE TABLE users admin'];
        yield ['TRUNCATE TABLE (SELECT 1)'];
        yield ['TRUNCATE TABLE --users'];
        yield ['TRUNCATE TABLE "; rm -rf /; --"'];
        yield ['TRUNCATE TABLE ' . str_repeat('a', 120)];
    }

    #[Test]
    public function nonTruncateQueriesDelegateToPostgreSQLTranslator(): void
    {
        $translator = new AuroraDSQLQueryTranslator();

        $result = $translator->translate('SELECT 1');

        self::assertNotEmpty($result);
        self::assertStringContainsString('SELECT', $result[0]);
    }

    #[Test]
    public function trailingSemicolonAndWhitespaceAreTolerated(): void
    {
        $translator = new AuroraDSQLQueryTranslator();

        $result = $translator->translate("  TRUNCATE TABLE wp_posts ;  \n");

        self::assertCount(2, $result);
        self::assertSame('DELETE FROM "wp_posts"', $result[0]);
    }

    // ── CREATE INDEX ASYNC ──

    #[Test]
    public function createIndexIsRewrittenToAsync(): void
    {
        $translator = new AuroraDSQLQueryTranslator();

        $result = $translator->translate('CREATE INDEX idx_slug ON wp_posts (post_name)');

        self::assertCount(1, $result);
        self::assertStringStartsWith('CREATE INDEX ASYNC ', $result[0]);
        self::assertStringContainsString('idx_slug', $result[0]);
    }

    #[Test]
    public function createUniqueIndexIsRewrittenToAsync(): void
    {
        $translator = new AuroraDSQLQueryTranslator();

        $result = $translator->translate('CREATE UNIQUE INDEX idx_u ON wp_users (user_email)');

        self::assertCount(1, $result);
        self::assertStringStartsWith('CREATE UNIQUE INDEX ASYNC ', $result[0]);
    }

    #[Test]
    public function createIndexIfNotExistsIsRewrittenToAsync(): void
    {
        $translator = new AuroraDSQLQueryTranslator();

        $result = $translator->translate('CREATE INDEX IF NOT EXISTS idx_slug ON wp_posts (post_name)');

        self::assertCount(1, $result);
        self::assertStringContainsString('CREATE INDEX ASYNC IF NOT EXISTS ', $result[0]);
    }

    #[Test]
    public function alreadyAsyncIndexIsNotDoubleRewritten(): void
    {
        $translator = new AuroraDSQLQueryTranslator();

        // Passthrough behaviour: if the caller already wrote ASYNC we don't
        // add a second one.
        $result = $translator->translate('CREATE INDEX ASYNC idx_slug ON wp_posts (post_name)');

        self::assertCount(1, $result);
        self::assertStringNotContainsString('ASYNC ASYNC', $result[0]);
    }

    #[Test]
    public function createTableRegularKeyEmitsAsyncCreateIndex(): void
    {
        $translator = new AuroraDSQLQueryTranslator();

        // Regular KEY inside CREATE TABLE → PG translator hoists it to a
        // separate CREATE INDEX statement; DSQL translator must inject ASYNC.
        $result = $translator->translate(
            'CREATE TABLE wp_posts (id BIGINT, post_name VARCHAR(200), KEY idx_slug (post_name))',
        );

        self::assertGreaterThanOrEqual(2, \count($result));
        $indexStatements = array_values(array_filter(
            $result,
            static fn(string $s): bool => stripos($s, 'CREATE INDEX') === 0
                || stripos($s, 'CREATE UNIQUE INDEX') === 0,
        ));
        self::assertNotSame([], $indexStatements, 'Expected at least one CREATE INDEX statement.');
        foreach ($indexStatements as $stmt) {
            self::assertMatchesRegularExpression(
                '/^CREATE\s+(?:UNIQUE\s+)?INDEX\s+ASYNC\b/i',
                $stmt,
                "Expected ASYNC keyword: {$stmt}",
            );
        }
    }

    // ── SERIAL → GENERATED BY DEFAULT AS IDENTITY ──

    // ── Reject unsupported CREATE ──

    #[Test]
    public function temporaryTableIsAnOrdinaryOneOfAnotherName(): void
    {
        $tables = new TemporaryTables(static fn(): array => [], 7);
        $translator = new AuroraDSQLQueryTranslator(temporaryTables: $tables);

        $statements = $translator->translate('CREATE TEMPORARY TABLE tmp (id INT NOT NULL, PRIMARY KEY (id))');
        self::assertCount(2, $statements);
        self::assertMatchesRegularExpression('/^CREATE TABLE "_wppack_tmp_\d+_7_1" \("id" INTEGER NOT NULL, PRIMARY KEY \("id"\)\)$/', $statements[0]);

        $tables->add('tmp', '_wppack_tmp_1_7_1');
        self::assertSame([], $translator->translate('CREATE TEMPORARY TABLE IF NOT EXISTS tmp (id INT)'));
        self::assertSame(
            ['SELECT "_wppack_tmp_1_7_1".id, t.tmp FROM "_wppack_tmp_1_7_1" JOIN t ON t.a = \'tmp\''],
            $translator->translate("SELECT tmp.id, t.tmp FROM `TMP` JOIN t ON t.a = 'tmp'"),
        );
        self::assertSame(['SELECT * FROM tmp2'], $translator->translate('SELECT * FROM tmp2'));
    }

    #[Test]
    #[DataProvider('unsupportedTemporaryTables')]
    public function temporaryTableThatCannotStandInIsRejected(string $sql): void
    {
        $tables = new TemporaryTables(static fn(): array => [], 7);
        $tables->add('tmp', '_wppack_tmp_1_7_1');

        $this->expectException(UnsupportedFeatureException::class);

        (new AuroraDSQLQueryTranslator(temporaryTables: $tables))->translate($sql);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsupportedTemporaryTables(): iterable
    {
        yield 'renamed' => ['ALTER TABLE tmp RENAME TO permanent'];
        yield 'renamed with RENAME TABLE' => ['RENAME TABLE tmp TO permanent'];
        yield 'a query with columns of its own' => ['CREATE TEMPORARY TABLE other (id int) SELECT 1 AS a'];
        yield 'dropping one that is not there' => ['DROP TEMPORARY TABLE permanent'];
    }

    #[Test]
    public function tempTableAbbreviationIsRejected(): void
    {
        $translator = new AuroraDSQLQueryTranslator();

        $this->expectException(UnsupportedFeatureException::class);

        $translator->translate('CREATE TEMP TABLE tmp (id INT)');
    }

    #[Test]
    public function aTriggerWrittenForPostgreSQLRunsAsWritten(): void
    {
        $sql = 'CREATE TRIGGER trg_update BEFORE UPDATE ON t FOR EACH ROW EXECUTE FUNCTION fn()';

        self::assertSame([$sql], (new AuroraDSQLQueryTranslator())->translate($sql));
    }

    #[Test]
    public function aTriggerWithAMySQLBodyIsRejected(): void
    {
        $translator = new AuroraDSQLQueryTranslator();

        $this->expectException(UnsupportedFeatureException::class);
        $this->expectExceptionMessageMatches('/trigger/i');

        $translator->translate('CREATE TRIGGER trg_update BEFORE UPDATE ON t FOR EACH ROW SET NEW.changed = NOW()');
    }

    #[Test]
    public function anAddedColumnKeepsOnUpdateCurrentTimestamp(): void
    {
        $statements = (new AuroraDSQLQueryTranslator())->translate('ALTER TABLE t ADD COLUMN m timestamp NULL ON UPDATE CURRENT_TIMESTAMP');

        self::assertStringContainsString('CREATE OR REPLACE TRIGGER', implode(';', $statements));
    }

    #[Test]
    public function createProcedureIsRejected(): void
    {
        $translator = new AuroraDSQLQueryTranslator();

        $this->expectException(UnsupportedFeatureException::class);

        $translator->translate('CREATE PROCEDURE p() BEGIN END');
    }

    #[Test]
    public function columnLevelReferencesInCreateTableIsAccepted(): void
    {
        $translator = new AuroraDSQLQueryTranslator();

        $result = $translator->translate(
            'CREATE TABLE wp_comments (id BIGINT, post_id BIGINT REFERENCES wp_posts(id))',
        );

        self::assertNotEmpty($result);
        foreach ($result as $stmt) {
            self::assertStringNotContainsStringIgnoringCase('REFERENCES', $stmt);
        }
    }

    #[Test]
    public function onUpdateCurrentTimestampIsKeptByATrigger(): void
    {
        $result = (new AuroraDSQLQueryTranslator())->translate(
            'CREATE TABLE wp_posts (id BIGINT, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)',
        );

        self::assertCount(3, $result);
        self::assertStringStartsWith('CREATE TABLE', $result[0]);
        self::assertMatchesRegularExpression('/^CREATE OR REPLACE FUNCTION "_wppack_wp_posts_updated_at_update"\(\) RETURNS TRIGGER AS .* LANGUAGE plpgsql$/', $result[1]);
        self::assertSame('CREATE OR REPLACE TRIGGER "_wppack_wp_posts_updated_at_update" BEFORE UPDATE ON "wp_posts" FOR EACH ROW EXECUTE FUNCTION "_wppack_wp_posts_updated_at_update"()', $result[2]);
    }

    // ── Keys of more than 8 columns ──

    #[Test]
    #[DataProvider('keysOfNineColumns')]
    public function aKeyOfNineColumnsIsRejected(string $sql, string $key): void
    {
        $this->expectException(UnsupportedFeatureException::class);
        $this->expectExceptionMessage($key . ' has 9 columns. Aurora DSQL takes at most 8.');

        (new AuroraDSQLQueryTranslator())->translate($sql);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function keysOfNineColumns(): iterable
    {
        $columns = 'a INT, b INT, c INT, d INT, e INT, f INT, g INT, h INT, i INT';

        yield 'primary key' => ["CREATE TABLE t ($columns, PRIMARY KEY (a, b, c, d, e, f, g, h, i))", 'The primary key'];
        yield 'key' => ["CREATE TABLE t ($columns, KEY k (a, b, c, d, e, f, g, h, i))", 'The key "k"'];
        yield 'unique key' => ["CREATE TABLE t ($columns, UNIQUE KEY k (a, b, c, d, e, f, g, h, i))", 'The key "k"'];
        yield 'key with an expression' => ["CREATE TABLE t ($columns, KEY k (a, b, c, d, e, f, g, h, (a + i)))", 'The key "k"'];
        yield 'ADD KEY' => ['ALTER TABLE t ADD KEY k (a, b, c, d, e, f, g, h, i)', 'The key "k"'];
        yield 'CREATE INDEX' => ['CREATE INDEX k ON t (a, b, c, d, e, f, g, h, i)', 'The key "k"'];
    }

    #[Test]
    public function keysOfEightColumnsAreAccepted(): void
    {
        $result = (new AuroraDSQLQueryTranslator())->translate(
            'CREATE TABLE t (a INT, b INT, c INT, d INT, e INT, f INT, g INT, h INT, '
            . 'PRIMARY KEY (a, b, c, d, e, f, g, h), KEY k (h, g, f, e, d, c, b, a))',
        );

        self::assertCount(2, $result);
        self::assertStringStartsWith('CREATE INDEX ASYNC', $result[1]);
    }

    /**
     * It is left out, whatever its length.
     */
    #[Test]
    public function aFullTextKeyOfNineColumnsIsNotRejected(): void
    {
        $result = (new AuroraDSQLQueryTranslator())->translate(
            'CREATE TABLE t (a TEXT, b TEXT, c TEXT, d TEXT, e TEXT, f TEXT, g TEXT, h TEXT, i TEXT, FULLTEXT KEY k (a, b, c, d, e, f, g, h, i))',
        );

        self::assertCount(1, $result);
    }

    // ── Reject unsupported ALTER TABLE ──

    #[Test]
    public function alterTableAlterColumnTypeIsRejected(): void
    {
        $translator = new AuroraDSQLQueryTranslator();

        $this->expectException(UnsupportedFeatureException::class);

        $translator->translate('ALTER TABLE wp_posts ALTER COLUMN title TYPE TEXT');
    }

    #[Test]
    public function alterTableAlterColumnSetDataTypeIsRejected(): void
    {
        $translator = new AuroraDSQLQueryTranslator();

        $this->expectException(UnsupportedFeatureException::class);

        $translator->translate('ALTER TABLE wp_posts ALTER COLUMN title SET DATA TYPE TEXT');
    }

    #[Test]
    public function alterTableAlterColumnSetNotNullIsRejected(): void
    {
        $translator = new AuroraDSQLQueryTranslator();

        $this->expectException(UnsupportedFeatureException::class);

        $translator->translate('ALTER TABLE wp_posts ALTER COLUMN post_status SET NOT NULL');
    }

    #[Test]
    public function alterTableModifyColumnIsRejected(): void
    {
        $translator = new AuroraDSQLQueryTranslator();

        $this->expectException(UnsupportedFeatureException::class);

        $translator->translate('ALTER TABLE wp_posts MODIFY COLUMN title TEXT');
    }

    #[Test]
    public function alterTableChangeColumnIsRejected(): void
    {
        $translator = new AuroraDSQLQueryTranslator();

        $this->expectException(UnsupportedFeatureException::class);

        $translator->translate('ALTER TABLE wp_posts CHANGE COLUMN title post_title TEXT');
    }

    // ── Schema statements, as a whole ──

    /**
     * @param list<string> $expected
     */
    #[Test]
    #[DataProvider('schemaStatements')]
    public function schemaStatementIsTranslated(string $sql, array $expected): void
    {
        self::assertSame($expected, (new AuroraDSQLQueryTranslator())->translate($sql));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function schemaStatements(): iterable
    {
        yield 'AUTO_INCREMENT of any integer type is a bigint identity with a cache' => [
            'CREATE TABLE t (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY)',
            ['CREATE TABLE "t" ("id" BIGINT GENERATED BY DEFAULT AS IDENTITY (CACHE 1) PRIMARY KEY)'],
        ];
        yield 'keys are named after the table; unique ones are inline' => [
            "CREATE TABLE t (a varchar(20) NOT NULL DEFAULT '', b datetime DEFAULT '0000-00-00 00:00:00', UNIQUE u (a), KEY k (a(10), b))",
            [
                'CREATE TABLE "t" ("a" VARCHAR(20) NOT NULL DEFAULT \'\', "b" TIMESTAMP(0) DEFAULT \'0001-01-01 00:00:00\', CONSTRAINT "t_u" UNIQUE ("a"))',
                'CREATE INDEX ASYNC IF NOT EXISTS "t_k" ON "t" ("a", "b")',
            ],
        ];
        yield 'a prefix of a TEXT column stays a prefix' => [
            'CREATE TABLE t (a longtext, KEY a (a(191)), FULLTEXT KEY f (a))',
            ['CREATE TABLE "t" ("a" TEXT)', 'CREATE INDEX ASYNC IF NOT EXISTS "t_a" ON "t" (left("a", 191))'],
        ];
        yield 'foreign keys are kept, with the index MySQL adds' => [
            'CREATE TABLE c (p bigint, CONSTRAINT fk FOREIGN KEY (p) REFERENCES t (id) ON DELETE CASCADE)',
            [
                'CREATE TABLE "c" ("p" BIGINT, CONSTRAINT "fk" FOREIGN KEY ("p") REFERENCES "t" ("id") ON DELETE CASCADE)',
                'CREATE INDEX ASYNC IF NOT EXISTS "c_p" ON "c" ("p")',
            ],
        ];
        yield 'CREATE TABLE LIKE' => ['CREATE TABLE a LIKE b', ['CREATE TABLE "a" (LIKE "b" INCLUDING ALL)']];
        yield 'ADD COLUMN sets the default separately and fills the rows' => [
            "ALTER TABLE t ADD COLUMN a varchar(9) NOT NULL DEFAULT 'x' AFTER b",
            [
                'ALTER TABLE "t" ADD COLUMN "a" VARCHAR(9), ALTER COLUMN "a" SET DEFAULT \'x\'',
                'UPDATE "t" SET "a" = \'x\' WHERE "a" IS NULL',
            ],
        ];
        yield 'a NOT NULL column without a default fills the rows as MySQL does' => [
            'ALTER TABLE t ADD COLUMN n int NOT NULL',
            ['ALTER TABLE "t" ADD COLUMN "n" INTEGER', 'UPDATE "t" SET "n" = 0 WHERE "n" IS NULL'],
        ];
        yield 'every clause is carried out, in order' => [
            'ALTER TABLE t ADD a int, ADD b decimal(10,2), ADD INDEX i (a, b), DROP COLUMN c, DROP d, ENGINE=InnoDB',
            [
                'ALTER TABLE "t" ADD COLUMN "a" INTEGER, ADD COLUMN "b" DECIMAL(10, 2)',
                'CREATE INDEX ASYNC IF NOT EXISTS "t_i" ON "t" ("a", "b")',
                'ALTER TABLE "t" DROP COLUMN "c", DROP COLUMN "d"',
            ],
        ];
        yield 'defaults and NOT NULL' => [
            'ALTER TABLE t ALTER COLUMN a SET DEFAULT 1, ALTER b DROP DEFAULT, ALTER COLUMN c DROP NOT NULL',
            ['ALTER TABLE "t" ALTER COLUMN "a" SET DEFAULT 1, ALTER COLUMN "b" DROP DEFAULT, ALTER COLUMN "c" DROP NOT NULL'],
        ];
        yield 'an added foreign key is validated in the background' => [
            'ALTER TABLE t ADD CONSTRAINT fk FOREIGN KEY (a) REFERENCES p (id)',
            [
                'ALTER TABLE "t" ADD CONSTRAINT "fk" FOREIGN KEY ("a") REFERENCES "p" ("id") NOT VALID',
                'ALTER TABLE ASYNC "t" VALIDATE CONSTRAINT "fk"',
            ],
        ];
        yield 'DROP INDEX drops a unique constraint as well' => [
            'DROP INDEX u ON t',
            ['ALTER TABLE "t" DROP CONSTRAINT IF EXISTS "t_u"', 'DROP INDEX IF EXISTS "t_u"'],
        ];
        yield 'CHECK constraints are kept, and so is what follows them' => [
            'CREATE TABLE t (id bigint NOT NULL, n int CHECK (n < 9), CHECK (n > 0 AND `s` <> "x"), CONSTRAINT c CHECK (IFNULL(n, 1) > 0), PRIMARY KEY (id)) COMMENT=\'a (b\'',
            ['CREATE TABLE "t" ("id" BIGINT NOT NULL, "n" INTEGER CHECK (n < 9), PRIMARY KEY ("id"), CHECK (n > 0 AND "s" <> \'x\'), CONSTRAINT "c" CHECK (COALESCE(n, 1) > 0))'],
        ];
        yield 'an added CHECK is validated in the background' => [
            'ALTER TABLE t ADD CONSTRAINT c CHECK (`n` > 0)',
            ['ALTER TABLE "t" ADD CONSTRAINT "c" CHECK ("n" > 0) NOT VALID', 'ALTER TABLE ASYNC "t" VALIDATE CONSTRAINT "c"'],
        ];
        yield 'a generated column is stored' => [
            'CREATE TABLE t (n int, d int AS (`n` * 2) VIRTUAL)',
            ['CREATE TABLE "t" ("n" INTEGER, "d" INTEGER GENERATED ALWAYS AS ("n" * 2) STORED)'],
        ];
        yield 'keys on expressions' => [
            'CREATE TABLE t (a varchar(20), b text, KEY k (a, (lower(`a`)) DESC, b(9)), UNIQUE KEY u ((upper(a))))',
            [
                'CREATE TABLE "t" ("a" VARCHAR(20), "b" TEXT)',
                'CREATE INDEX ASYNC IF NOT EXISTS "t_k" ON "t" ("a", (lower("a")), left("b", 9))',
                'CREATE UNIQUE INDEX ASYNC IF NOT EXISTS "t_u" ON "t" ((upper(a)))',
            ],
        ];
        yield 'CREATE INDEX on an expression' => [
            'CREATE INDEX i ON t ((lower(a)))',
            ['CREATE INDEX ASYNC IF NOT EXISTS "t_i" ON "t" ((lower(a)))'],
        ];
        yield 'RENAME TABLE takes one statement for each table' => [
            'RENAME TABLE a TO b, `c` TO `d`',
            ['ALTER TABLE "a" RENAME TO "b"', 'ALTER TABLE "c" RENAME TO "d"'],
        ];
        yield 'a view loses what only MySQL has' => [
            'CREATE OR REPLACE ALGORITHM=MERGE DEFINER=`r`@`%` SQL SECURITY INVOKER VIEW `v` AS SELECT IFNULL(`a`, 0) FROM `t`',
            ['CREATE OR REPLACE VIEW "v" WITH (security_invoker = true) AS SELECT COALESCE("a", 0) AS "IFNULL(`a`, 0)" FROM "t"'],
        ];
        yield 'actions only DSQL has' => [
            'ALTER TABLE t ALTER COLUMN a SET STORAGE EXTERNAL, ALTER COLUMN b DROP IDENTITY',
            ['ALTER TABLE "t" ALTER COLUMN a SET STORAGE EXTERNAL, ALTER COLUMN b DROP IDENTITY'],
        ];
        foreach (['CREATE SEQUENCE s CACHE 1', 'CREATE STATISTICS s ON a, b FROM t', 'SET CONSTRAINTS ALL DEFERRED', 'DO $$ BEGIN PERFORM 1; END $$'] as $native) {
            yield $native => [$native, [$native]];
        }
        yield 'storage options' => ['ALTER TABLE t CONVERT TO CHARACTER SET utf8mb4', []];
        yield 'a routine written for PostgreSQL' => [
            'CREATE OR REPLACE FUNCTION f() RETURNS INT AS $$ BEGIN RETURN 1; END; $$ LANGUAGE plpgsql',
            ['CREATE OR REPLACE FUNCTION f() RETURNS INT AS $$ BEGIN RETURN 1; END; $$ LANGUAGE plpgsql'],
        ];
        yield 'dropping a temporary table leaves a permanent one alone' => ['DROP TEMPORARY TABLE IF EXISTS t', []];
    }

    #[Test]
    #[DataProvider('unsupportedStatements')]
    public function unsupportedStatementIsRejected(string $sql): void
    {
        $this->expectException(UnsupportedFeatureException::class);

        (new AuroraDSQLQueryTranslator())->translate($sql);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsupportedStatements(): iterable
    {
        yield 'MODIFY without COLUMN' => ['ALTER TABLE t MODIFY a varchar(30)'];
        yield 'one bad clause among others' => ['ALTER TABLE t ADD a int, ADD d int AS (a * 2)'];
        yield 'AUTO_INCREMENT on an added column' => ['ALTER TABLE t ADD id int NOT NULL AUTO_INCREMENT'];
        yield 'CREATE TABLE AS SELECT' => ['CREATE TABLE a AS SELECT * FROM b'];
        yield 'CREATE TABLE with columns AS SELECT' => ['CREATE TABLE a (id int) AS SELECT * FROM b'];
        yield 'a definition that is not understood' => ['CREATE TABLE a (id int, NOT A COLUMN (x), PRIMARY KEY (id))'];
        yield 'a generated column on an existing table' => ['ALTER TABLE t ADD d int AS (a * 2)'];
        yield 'a lock named by an expression' => ["SELECT GET_LOCK(CONCAT('a', DATABASE()), 1)"];
        yield 'a MySQL function' => ['CREATE FUNCTION f() RETURNS INT RETURN 1'];
    }

    #[Test]
    public function aKeyThatWouldBeTooLargeTakesThePrefix(): void
    {
        $translator = new AuroraDSQLQueryTranslator();

        self::assertSame(
            'CREATE INDEX ASYNC IF NOT EXISTS "t_url" ON "t" (left("url", 100))',
            $translator->translate('CREATE TABLE t (id int NOT NULL, url varchar(2083) NOT NULL, PRIMARY KEY (id), KEY url (url(100)))')[1],
        );
        self::assertSame(
            'CREATE INDEX ASYNC IF NOT EXISTS "t_url" ON "t" ("url")',
            $translator->translate('CREATE TABLE t (id int NOT NULL, url varchar(2000) NOT NULL, PRIMARY KEY (id), KEY url (url(100)))')[1],
        );
    }

    #[Test]
    public function aKeyOfABinaryColumnIsAnIndexOfItsText(): void
    {
        self::assertSame(
            [
                'CREATE TABLE "t" ("ip" BYTEA NOT NULL, "day" INTEGER NOT NULL, "n" INTEGER)',
                'CREATE UNIQUE INDEX ASYNC IF NOT EXISTS "t_PRIMARY" ON "t" (encode("ip", \'hex\'), "day")',
                'CREATE INDEX ASYNC IF NOT EXISTS "t_day" ON "t" ("day")',
            ],
            (new AuroraDSQLQueryTranslator())->translate('CREATE TABLE t (ip binary(16) NOT NULL, day int NOT NULL, n int, PRIMARY KEY (ip, day), KEY ip (ip), KEY day (day, ip))'),
        );
    }

    #[Test]
    public function savepointsAreAccepted(): void
    {
        $translator = new AuroraDSQLQueryTranslator();

        self::assertSame(['SAVEPOINT "s"'], $translator->translate('SAVEPOINT s'));
        self::assertSame(['ROLLBACK TO SAVEPOINT "s"'], $translator->translate('ROLLBACK TO s'));
    }

    #[Test]
    public function lockNameInsideAStringIsNotALock(): void
    {
        self::assertCount(1, (new AuroraDSQLQueryTranslator())->translate("SELECT * FROM t WHERE a = 'GET_LOCK'"));
    }

    #[Test]
    #[DataProvider('lockingReads')]
    public function lockingReadUsesWhatDsqlHas(string $clause, string $expected): void
    {
        self::assertSame(['SELECT * FROM t ' . $expected], (new AuroraDSQLQueryTranslator())->translate('SELECT * FROM t ' . $clause));
    }

    /**
     * @return iterable<array{string, string}>
     */
    public static function lockingReads(): iterable
    {
        yield ['LOCK IN SHARE MODE', 'FOR UPDATE'];
        yield ['FOR SHARE SKIP LOCKED', 'FOR UPDATE'];
        yield ['FOR UPDATE', 'FOR UPDATE'];
        yield ['FOR UPDATE SKIP LOCKED', 'FOR UPDATE'];
        yield ['FOR UPDATE NOWAIT;', 'FOR UPDATE'];
        yield ['FOR KEY SHARE', 'FOR KEY SHARE'];
    }

    #[Test]
    public function identityCacheIsConfigurable(): void
    {
        $result = (new AuroraDSQLQueryTranslator(identityCache: 65536))->translate('CREATE TABLE t (id bigint AUTO_INCREMENT PRIMARY KEY)');

        self::assertStringContainsString('(CACHE 65536)', $result[0]);
    }

    #[Test]
    public function identityCacheMustBeOneDsqlAccepts(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new AuroraDSQLQueryTranslator(identityCache: 100);
    }

    /**
     * Real clusters refuse pg_table_size() and pg_indexes_size(); the emulator has them.
     */
    #[Test]
    #[DataProvider('tableSizes')]
    public function tableSizesAreReadWithoutTheFunctionsThatDsqlLacks(string $sql): void
    {
        $result = (new AuroraDSQLQueryTranslator())->translate($sql)[0];

        self::assertStringNotContainsString('_size(', $result);
        self::assertStringContainsString('c.relpages', $result);
    }

    /**
     * @return iterable<array{string}>
     */
    public static function tableSizes(): iterable
    {
        yield ["SHOW TABLE STATUS LIKE 'wp\\_posts'"];
        yield ["SELECT TABLE_NAME, SUM(DATA_LENGTH + INDEX_LENGTH) AS size FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'postgres' GROUP BY TABLE_NAME"];
    }

    #[Test]
    public function addedColumnWithNotNullAfterItsDefaultIsGivenTheDefault(): void
    {
        self::assertSame(
            'ALTER TABLE "t" ADD COLUMN "a" SMALLINT, ALTER COLUMN "a" SET DEFAULT 1',
            (new AuroraDSQLQueryTranslator())->translate('ALTER TABLE t ADD a tinyint(1) DEFAULT 1 NOT NULL')[0],
        );
    }
}
