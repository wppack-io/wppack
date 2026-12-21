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

namespace WPPack\Component\Database\Bridge\PostgreSQL\Tests\Translator;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Database\Bridge\PostgreSQL\Translator\PostgreSQLQueryTranslator;
use WPPack\Component\Database\Driver\DriverInterface;
use WPPack\Component\Database\Exception\UnsupportedFeatureException;
use WPPack\Component\Database\Result;

/**
 * The SQL that comes out, with and without a driver to read tables from. What
 * it does is covered by PostgreSQLWpdbIntegrationTest.
 */
final class StatementTranslationTest extends TestCase
{
    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function statements(): iterable
    {
        yield 'DELETE drops ORDER BY without LIMIT' => [
            'DELETE FROM `t` WHERE ID < 4 ORDER BY ID',
            ['DELETE FROM "t" WHERE "ID" < 4'],
        ];
        yield 'DELETE ... USING of MySQL' => [
            'DELETE FROM a USING a JOIN b USING (id)',
            ['DELETE FROM "a" WHERE ctid IN (SELECT "a".ctid FROM a JOIN b USING (id))'],
        ];
        yield 'DELETE ... USING of PostgreSQL' => [
            'DELETE FROM a USING b WHERE a.id = b.id',
            ['DELETE FROM a USING b WHERE a.id = b.id'],
        ];
        yield 'variable that counts rows in the condition' => [
            'SELECT a FROM (SELECT @n := 0) i JOIN t WHERE b = ? AND (@n := @n + 1) % 2 = 0 ORDER BY c',
            ['SELECT a FROM (SELECT *, ROW_NUMBER() OVER (ORDER BY c) AS _number FROM t WHERE b = ?) AS _counted WHERE _number  % 2 = 0 ORDER BY c'],
        ];
        yield 'variable that counts rows in a column' => [
            "SELECT * FROM (SELECT @n:=@n+1 AS r, b FROM (SELECT @n:=0) x, t WHERE d = 'a)' ORDER BY b) y",
            ["SELECT * FROM (SELECT ROW_NUMBER() OVER (ORDER BY b) AS r, b FROM  t WHERE d = 'a)' ORDER BY b) y"],
        ];
        yield 'variable that counts rows after another column, in a subquery' => [
            "SELECT d FROM (SELECT d, @k := @k + 1 AS k FROM t CROSS JOIN (SELECT @k := 0) AS z WHERE e = 'x, (' ORDER BY d DESC) AS y WHERE (k - 1) % 3 = 0",
            ["SELECT d FROM (SELECT d, ROW_NUMBER() OVER (ORDER BY d DESC) AS k FROM t  WHERE e = 'x, (' ORDER BY d DESC) AS y WHERE (k - 1) % 3 = 0"],
        ];
        yield 'variable that counts rows within a function is left alone' => [
            'SELECT CONCAT(d, @k := @k + 1) FROM (SELECT @k := 0) z, t',
            ['SELECT (d::text || (@k := @k + 1)::text) AS "CONCAT(d, @k := @k + 1)" FROM (SELECT @k := 0) z, t'],
        ];
        yield 'variable that collects the descendants of a row' => [
            "SELECT * FROM (SELECT * FROM `nodes` WHERE 1) `n`,(SELECT @list := 7) AS `start` WHERE FIND_IN_SET(`n`.`up`, @list) AND LENGTH(@list := CONCAT(@list, ',', `n`.`node_id`))",
            ['WITH RECURSIVE _seed AS (SELECT (7::text || \'\') AS _start), _tree AS (SELECT "n".* FROM (SELECT * FROM "nodes" WHERE TRUE) "n" WHERE COALESCE(ARRAY_POSITION(STRING_TO_ARRAY(((SELECT _start FROM _seed)), \',\'), "n"."up"::text), 0) > 0 UNION SELECT "n".* FROM (SELECT * FROM "nodes" WHERE TRUE) "n" JOIN _tree ON "n"."up" = _tree."node_id") SELECT * FROM (SELECT _tree.*, (SELECT _start FROM _seed) AS "@list := 7" FROM _tree) AS "n" WHERE TRUE ORDER BY "n"."node_id"'],
        ];
        yield 'the same from a list, with more conditions' => [
            "SELECT n.node_id FROM nodes AS n, (SELECT @list := '3,4') AS s WHERE FIND_IN_SET(n.up, @list) AND LENGTH(@list := CONCAT(@list, ',', n.node_id)) AND n.kind = 'a' LIMIT 5",
            ['WITH RECURSIVE _seed AS (SELECT (\'3,4\' || \'\') AS _start), _tree AS (SELECT n.* FROM nodes n WHERE COALESCE(ARRAY_POSITION(STRING_TO_ARRAY(((SELECT _start FROM _seed)), \',\'), n.up::text), 0) > 0 UNION SELECT n.* FROM nodes n JOIN _tree ON n.up = _tree.node_id) SELECT n.node_id FROM (SELECT _tree.*, (SELECT _start FROM _seed) AS "@list := \'3,4\'" FROM _tree) AS n WHERE TRUE AND n.kind = \'a\'  LIMIT 5'],
        ];
        yield 'the same from a bound start, in the order of the placeholders' => [
            "SELECT * FROM (SELECT * FROM `nodes` WHERE 1) `n`,(SELECT @list := ?) AS `start` WHERE FIND_IN_SET(`n`.`up`, @list) AND LENGTH(@list := CONCAT(@list, ',', `n`.`node_id`)) AND n.kind = ?",
            ['WITH RECURSIVE _seed AS (SELECT (?::text || \'\') AS _start), _tree AS (SELECT "n".* FROM (SELECT * FROM "nodes" WHERE TRUE) "n" WHERE COALESCE(ARRAY_POSITION(STRING_TO_ARRAY(((SELECT _start FROM _seed)), \',\'), "n"."up"::text), 0) > 0 UNION SELECT "n".* FROM (SELECT * FROM "nodes" WHERE TRUE) "n" JOIN _tree ON "n"."up" = _tree."node_id") SELECT * FROM (SELECT _tree.*, (SELECT _start FROM _seed) AS "@list" FROM _tree) AS "n" WHERE TRUE AND n.kind = ? ORDER BY "n"."node_id"'],
        ];
        yield 'not with a placeholder in the table, which would be read twice' => [
            "SELECT * FROM (SELECT * FROM nodes WHERE kind = ?) n, (SELECT @list := 7) AS s WHERE FIND_IN_SET(n.up, @list) AND LENGTH(@list := CONCAT(@list, ',', n.node_id))",
            ['SELECT * FROM (SELECT * FROM nodes WHERE kind = ?) n, (SELECT @list := 7) AS s WHERE (COALESCE(ARRAY_POSITION(STRING_TO_ARRAY(@list, \',\'), n.up::text), 0))::text ~ \'^(true|[ ]*[-+]{0,1}[0.]*[1-9])\' AND (OCTET_LENGTH((@list := (@list::text || \',\' || n.node_id::text))::text))::text ~ \'^(true|[ ]*[-+]{0,1}[0.]*[1-9])\''],
        ];
        yield 'WITH RECURSIVE' => [
            'WITH RECURSIVE r AS (SELECT 1 AS n UNION ALL SELECT n + 1 FROM r WHERE n < 3) SELECT n FROM r',
            ['WITH RECURSIVE r AS (SELECT 1 AS n UNION ALL SELECT n + 1 FROM r WHERE n < 3) SELECT n FROM r'],
        ];
        yield 'a subquery that selects text and another value' => [
            'SELECT u.id FROM users u WHERE COALESCE((SELECT l.meta_value FROM umeta l WHERE l.uid = u.id LIMIT 1), u.joined) < ?',
            ['SELECT u.id FROM users u WHERE COALESCE(((SELECT l.meta_value FROM umeta l WHERE l.uid = u.id  LIMIT 1))::text, u.joined::text) < ?'],
        ];
        yield 'a subquery that selects something else' => [
            'SELECT COALESCE((SELECT l.uid FROM umeta l LIMIT 1), u.joined) AS x FROM users u',
            ['SELECT COALESCE((SELECT l.uid FROM umeta l  LIMIT 1), u.joined) AS x FROM users u'],
        ];
        yield 'a number and a condition are numbers' => [
            'SELECT SUM(CASE WHEN a = 1 THEN 10 ELSE b = 2 END) AS s FROM t',
            ['SELECT SUM(CASE WHEN a = 1 THEN 10 ELSE (b = 2)::int END) AS s FROM t'],
        ];
        yield 'a column and a condition are numbers' => [
            'SELECT CASE WHEN a = 1 THEN n ELSE b = 2 END AS s FROM t',
            ['SELECT CASE WHEN a = 1 THEN n ELSE (b = 2)::int END AS s FROM t'],
        ];
        yield 'ROLLUP of an alias orders by its expression' => [
            'SELECT YEAR(d) AS y, COUNT(*) AS n FROM t GROUP BY y WITH ROLLUP',
            ['SELECT EXTRACT(YEAR FROM d) AS y, COUNT(*) AS n FROM t GROUP BY ROLLUP (y) ORDER BY GROUPING(EXTRACT(YEAR FROM d)), (EXTRACT(YEAR FROM d)) IS NOT NULL, EXTRACT(YEAR FROM d)'],
        ];
        yield 'ROLLUP of a position orders by its expression' => [
            'SELECT a, COUNT(*) AS n FROM t GROUP BY 1 WITH ROLLUP',
            ['SELECT a, COUNT(*) AS n FROM t GROUP BY ROLLUP (1) ORDER BY GROUPING(a), (a) IS NOT NULL, a'],
        ];
        yield 'ROLLUP of a placeholder is not ordered, not to repeat it' => [
            'SELECT a, COUNT(*) AS n FROM t WHERE b = ? GROUP BY IF(a = ?, \'x\', \'y\') WITH ROLLUP',
            ['SELECT (ARRAY_AGG(a))[1] AS a, COUNT(*) AS n FROM t WHERE b = ? GROUP BY ROLLUP (CASE WHEN a = ? THEN \'x\' ELSE \'y\' END)'],
        ];
        yield 'the host and the port in a list of variables' => [
            'SELECT @@hostname, @@port AS p',
            ['SELECT COALESCE(HOST(INET_SERVER_ADDR()), \'localhost\') AS "@@hostname", COALESCE(INET_SERVER_PORT(), 5432) AS "p"'],
        ];
        yield 'a variable within an expression' => [
            'SELECT @@hostname IS NOT NULL AS h',
            ['SELECT COALESCE(HOST(INET_SERVER_ADDR()), \'localhost\') IS NOT NULL AS h'],
        ];
        yield 'a walk followed by OR is left alone' => [
            'SELECT * FROM nodes n, (SELECT @list := 7) AS s WHERE FIND_IN_SET(n.up, @list) AND LENGTH(@list := CONCAT(@list, \',\', n.node_id)) OR n.up = 0',
            ['SELECT * FROM nodes n, (SELECT @list := 7) AS s WHERE (COALESCE(ARRAY_POSITION(STRING_TO_ARRAY(@list, \',\'), n.up::text), 0))::text ~ \'^(true|[ ]*[-+]{0,1}[0.]*[1-9])\' AND (OCTET_LENGTH((@list := (@list::text || \',\' || n.node_id::text))::text))::text ~ \'^(true|[ ]*[-+]{0,1}[0.]*[1-9])\' OR n.up = 0'],
        ];
        yield 'meta values compared with the time, in the forms MySQL reads' => [
            'SELECT post_id FROM postmeta WHERE meta_value < NOW()',
            ['SELECT post_id FROM postmeta WHERE (CASE WHEN meta_value ~ \'^[0-9]{4}-[0-9]{2}-[0-9]{2}T\' THEN OVERLAY(meta_value PLACING \' \' FROM 11 FOR 1) WHEN meta_value ~ \'^[0-9]{4}-[0-9]{2}-[0-9]{2}\' THEN meta_value WHEN meta_value ~ \'^[0-9]{8}$\' THEN SUBSTR(meta_value, 1, 4) || \'-\' || SUBSTR(meta_value, 5, 2) || \'-\' || SUBSTR(meta_value, 7, 2) ELSE \'0000-00-00\' END) < TO_CHAR(DATE_TRUNC(\'second\', LOCALTIMESTAMP), \'YYYY-MM-DD HH24:MI:SS\')'],
        ];
        yield 'JSON_REMOVE, one path after the other' => [
            'SELECT JSON_REMOVE(doc, \'$.queue[0]\', \'$.owner\') AS rest FROM t',
            ['SELECT (doc::jsonb #- \'{queue,0}\' #- \'{owner}\')::text AS rest FROM t'],
        ];
        yield 'tables in parentheses' => [
            'SELECT a, b FROM ((SELECT COUNT(*) AS a FROM t) AS x, (SELECT COUNT(*) AS b FROM u) AS y) WHERE a > 0',
            ['SELECT a, b FROM (SELECT COUNT(*) AS a FROM t) AS x, (SELECT COUNT(*) AS b FROM u) AS y WHERE a > 0'],
        ];
        yield 'a table in parentheses with an alias is left alone' => [
            'SELECT a FROM ((SELECT 1 AS a) AS x) AS y',
            ['SELECT a FROM ((SELECT 1 AS a) AS x) AS y'],
        ];
        yield 'FOR UPDATE with a LEFT JOIN locks the first table' => [
            'SELECT p.a, m.b FROM t AS p LEFT JOIN u m ON m.id = p.id WHERE p.id = ? FOR UPDATE',
            ['SELECT p.a, m.b FROM t AS p LEFT JOIN u m ON m.id = p.id WHERE p.id = ? FOR UPDATE OF p'],
        ];
        yield 'FOR UPDATE with a RIGHT JOIN is left alone' => [
            'SELECT p.a FROM t p RIGHT JOIN u m ON m.id = p.id FOR UPDATE',
            ['SELECT p.a FROM t p RIGHT JOIN u m ON m.id = p.id FOR UPDATE'],
        ];
        yield 'a counter started on its own' => [
            'SELECT @spot := 0',
            ['SELECT 0 AS "@spot := 0"'],
        ];
        yield 'SHOW PROCESSLIST' => [
            'SHOW FULL PROCESSLIST',
            ['SELECT "ID" AS "Id", "USER" AS "User", "HOST" AS "Host", "DB" AS "db", "COMMAND" AS "Command", "TIME" AS "Time", "STATE" AS "State", "INFO" AS "Info" FROM (SELECT pid::bigint AS "ID", usename::text AS "USER", COALESCE(HOST(client_addr), \'localhost\') AS "HOST", datname::text AS "DB", CASE WHEN state = \'active\' THEN \'Query\' ELSE \'Sleep\' END AS "COMMAND", COALESCE(EXTRACT(EPOCH FROM now() - state_change)::bigint, 0) AS "TIME", CASE WHEN state = \'active\' THEN \'executing\' ELSE \'\' END AS "STATE", CASE WHEN state = \'active\' THEN query END AS "INFO" FROM pg_stat_activity WHERE datname = current_database() AND backend_type = \'client backend\') AS processes ORDER BY "Id"'],
        ];
        yield 'joins without a condition' => [
            'SELECT a FROM t JOIN u JOIN v ON v.id = t.id, w',
            ['SELECT a FROM t JOIN u ON 1=1 JOIN v ON v.id = t.id , w'],
        ];
        yield 'a column without an alias has the name of its expression' => [
            "SELECT a, COUNT( b ), 'x', SUM(c) AS s, 1 FROM t UNION SELECT a, MAX(b), 'y', 2, 3 FROM u",
            ['SELECT a, COUNT( b ) AS "COUNT( b )", \'x\' AS "x", SUM(c) AS s, 1 AS "1" FROM t UNION SELECT a, MAX(b), \'y\', 2, 3 FROM u'],
        ];
        yield 'an alias that is reserved' => [
            'SELECT user.a FROM t AS user WHERE user.b = 1',
            ['SELECT "user".a FROM t AS "user" WHERE "user".b = 1'],
        ];
        yield 'offsets of a time zone' => [
            "SELECT CONVERT_TZ(a, '+00:00', @@session.time_zone) AS x FROM t",
            ['SELECT (a::timestamp AT TIME ZONE INTERVAL \'+00:00\' AT TIME ZONE CURRENT_SETTING(\'TimeZone\')) AS x FROM t'],
        ];
        yield 'nothing is compared in SET' => [
            'UPDATE t SET a_value = 1 WHERE b = 2',
            ['UPDATE t SET a_value = 1 WHERE b = 2'],
        ];
        yield 'rows are locked before they are counted' => [
            'SELECT COUNT(a) FROM t WHERE b = 1 FOR UPDATE',
            ['SELECT COUNT(_v) AS "COUNT(a)"  FROM (SELECT a AS _v FROM t WHERE b = 1 FOR UPDATE) AS _rows'],
        ];
        yield 'every placeholder of a lock is used' => [
            'SELECT GET_LOCK(?, ?)',
            ['SELECT (CASE WHEN PG_TRY_ADVISORY_LOCK(HASHTEXT(?)::bigint) THEN 1 ELSE 0 * ?::int END)'],
        ];
        yield 'strings as names of columns' => [
            "SELECT a 'x y', b + 1 'c', _utf8mb4'd' FROM t",
            ['SELECT a AS "x y", b + 1 AS "c", _utf8mb4\'d\' FROM t'],
        ];
        yield 'UPDATE strips what PostgreSQL does not have' => [
            'UPDATE LOW_PRIORITY IGNORE t SET t.a = TRUE, `b` = `b` + 1 WHERE ID = 1 ORDER BY ID',
            ['UPDATE t SET a = 1, "b" = "b" + 1 WHERE "ID" = 1'],
        ];
        yield 'UPDATE of a joined table by its alias' => [
            'UPDATE a x LEFT JOIN b ON x.id = b.id SET x.n = ? WHERE b.id IS NULL',
            ['UPDATE "a" AS "_target" SET "n" = ? FROM (SELECT "x"."ctid" AS "k0" FROM a x LEFT JOIN b ON x.id = b.id WHERE b.id IS NULL) AS "_source" WHERE "_target"."ctid" = "_source"."k0"'],
        ];
        yield 'ON DUPLICATE KEY UPDATE qualifies the columns of the table' => [
            'INSERT INTO t (k, n) VALUES (1, 2) ON DUPLICATE KEY UPDATE n = n + VALUES(n)',
            ['INSERT INTO t (k, n) VALUES (1, 2) ON CONFLICT ("k") DO UPDATE SET n = t.n + excluded.n'],
        ];
        yield 'INSERT ... SET' => [
            "INSERT INTO t SET a = 'x', `B` = NOW()",
            ["INSERT INTO t (a, \"B\") VALUES ('x', DATE_TRUNC('second', LOCALTIMESTAMP))"],
        ];
        yield 'INSERT without values' => ['INSERT INTO t () VALUES ()', ['INSERT INTO t DEFAULT VALUES']];
        yield 'literals stay as they are' => [
            "SELECT 'x AS ''y'' meta_value + 0 0000-00-00' AS 'z' FROM t",
            ["SELECT 'x AS ''y'' meta_value + 0 0000-00-00' AS \"z\" FROM t"],
        ];
        yield 'COUNT keeps ORDER BY and LIMIT of its groups' => [
            'SELECT COUNT(*) FROM t GROUP BY a ORDER BY a',
            ['SELECT COUNT(*) AS "COUNT(*)" FROM t GROUP BY a ORDER BY a'],
        ];
        yield 'a number as the condition' => [
            'SELECT a FROM t WHERE 1 AND b BETWEEN 0 AND 1 ORDER BY a',
            ['SELECT a FROM t WHERE TRUE AND b BETWEEN 0 AND 1 ORDER BY a'],
        ];
        yield 'a number as the condition of a DELETE' => ['DELETE FROM t WHERE 1', ['DELETE FROM t WHERE TRUE']];
        yield 'temporary table' => [
            'CREATE TEMPORARY TABLE x (id int)',
            ['CREATE TEMPORARY TABLE "x" ("id" INTEGER)'],
        ];
        yield 'dropping a temporary table spares the permanent one' => [
            'DROP TEMPORARY TABLE IF EXISTS x, `y`',
            ['DROP TABLE IF EXISTS pg_temp."x", pg_temp."y"'],
        ];
        yield 'CREATE TABLE ... SELECT' => [
            'CREATE TABLE IF NOT EXISTS `x` ENGINE=InnoDB AS SELECT a FROM y',
            ['CREATE TABLE IF NOT EXISTS "x" AS SELECT a FROM y'],
        ];
        yield 'types and keys' => [
            'CREATE TABLE t (a int unsigned, b smallint unsigned, c bool DEFAULT FALSE, d datetime(6), e year, KEY a (a), UNIQUE b (b), FOREIGN KEY (c) REFERENCES u (id))',
            [
                'CREATE TABLE "t" ("a" BIGINT, "b" INTEGER, "c" SMALLINT DEFAULT 0, "d" TIMESTAMP(6), "e" SMALLINT, CONSTRAINT "t_b" UNIQUE ("b"), FOREIGN KEY ("c") REFERENCES "u" ("id"))',
                'CREATE INDEX IF NOT EXISTS "t_a" ON "t" ("a")',
                'CREATE INDEX IF NOT EXISTS "t_c" ON "t" ("c")',
            ],
        ];
        yield 'every clause of ALTER TABLE' => [
            "ALTER TABLE t ADD INDEX a (a), ADD INDEX b (b), ADD COLUMN c INT NOT NULL AFTER b, MODIFY d VARCHAR(30) NOT NULL DEFAULT 'x', ALGORITHM=INPLACE",
            [
                'CREATE INDEX IF NOT EXISTS "t_a" ON "t" ("a")',
                'CREATE INDEX IF NOT EXISTS "t_b" ON "t" ("b")',
                'ALTER TABLE "t" ADD COLUMN "c" INTEGER DEFAULT 0 NOT NULL',
                'ALTER TABLE "t" ALTER COLUMN "c" DROP DEFAULT',
                'ALTER TABLE "t" ALTER COLUMN "d" DROP DEFAULT, ALTER COLUMN "d" TYPE VARCHAR(30) USING "d"::VARCHAR(30), ALTER COLUMN "d" SET NOT NULL, ALTER COLUMN "d" SET DEFAULT \'x\'',
            ],
        ];
        yield 'primary key' => [
            'ALTER TABLE t DROP PRIMARY KEY, ADD PRIMARY KEY (a, b)',
            ['ALTER TABLE "t" DROP CONSTRAINT "t_pkey", ADD PRIMARY KEY ("a", "b")'],
        ];

        foreach ([
            'CREATE INDEX k ON t USING gin (a)',
            'CREATE INDEX CONCURRENTLY k ON t (a)',
            'CREATE UNIQUE INDEX k ON t (a) WHERE b IS NULL',
            'CREATE OR REPLACE FUNCTION f() RETURNS int AS $$ SELECT 1 $$ LANGUAGE sql',
            'CREATE TRIGGER x BEFORE UPDATE ON t FOR EACH ROW EXECUTE FUNCTION f()',
        ] as $native) {
            yield $native => [$native, [$native]];
        }
    }

    /**
     * @param list<string> $expected
     */
    #[Test]
    #[DataProvider('statements')]
    public function translatesWithoutADriver(string $sql, array $expected): void
    {
        self::assertSame($expected, (new PostgreSQLQueryTranslator())->translate($sql));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function statementsOnAKnownTable(): iterable
    {
        yield 'the ID is returned' => [
            'INSERT INTO t (slug) VALUES (?)',
            ['INSERT INTO t (slug) VALUES (CAST(? AS TEXT)) RETURNING "t"."id" AS "_wppack_insert_id"'],
        ];
        yield 'NULL and 0 ask for an ID' => [
            'INSERT INTO t (id, slug) VALUES (NULL, ?), (0, ?)',
            ['INSERT INTO t (id, slug) VALUES (DEFAULT, CAST(? AS TEXT)), (DEFAULT, CAST(? AS TEXT)) RETURNING "t"."id" AS "_wppack_insert_id"'],
        ];
        yield 'an ID that is given moves the sequence' => [
            'INSERT INTO t (id) VALUES (5)',
            [
                'INSERT INTO t (id, "slug") VALUES (5, \'\') RETURNING "t"."id" AS "_wppack_insert_id"',
                'SELECT setval(pg_get_serial_sequence(\'"t"\', \'id\'), GREATEST(COALESCE((SELECT MAX("id") FROM "t"), 0) + 1, nextval(pg_get_serial_sequence(\'"t"\', \'id\'))), false)',
            ],
        ];
        yield 'a placeholder for the ID may ask for one' => [
            'INSERT INTO t (id, slug) VALUES (?, ?)',
            [
                'INSERT INTO t (id, slug) VALUES (COALESCE(NULLIF(CAST(? AS BIGINT), 0), nextval(pg_get_serial_sequence(\'"t"\', \'id\'))), CAST(? AS TEXT)) RETURNING "t"."id" AS "_wppack_insert_id"',
                'SELECT setval(pg_get_serial_sequence(\'"t"\', \'id\'), GREATEST(COALESCE((SELECT MAX("id") FROM "t"), 0) + 1, nextval(pg_get_serial_sequence(\'"t"\', \'id\'))), false)',
            ],
        ];
        yield 'a column that is left out has the value of its type' => [
            'INSERT INTO t (n) VALUES (1), (2)',
            ['INSERT INTO t (n, "slug") VALUES (1, \'\'), (2, \'\') RETURNING "t"."id" AS "_wppack_insert_id"'],
        ];
        yield 'the same of a query' => [
            'INSERT INTO t (n) SELECT a FROM u WHERE b = 1',
            ['INSERT INTO t (n, "slug") SELECT a, \'\' FROM u WHERE b = 1 RETURNING "t"."id" AS "_wppack_insert_id"'],
        ];
        yield 'a variable that numbers the rows' => [
            'UPDATE t SET n = (@i := @i + 1) WHERE slug = ? ORDER BY n',
            ['UPDATE "t" AS "_target" SET "n" = "_source"."v0"::integer FROM (SELECT "t"."id" AS "k0", "_values".* FROM t INNER JOIN (SELECT "id" AS _key, ROW_NUMBER() OVER (ORDER BY n) * 1 AS _number FROM t WHERE slug = ?::text) AS _counted ON t."id" = _counted._key CROSS JOIN LATERAL (SELECT _counted._number AS "v0") AS "_values") AS "_source" WHERE "_target"."id" = "_source"."k0"'],
        ];
        yield 'what a function gives has the type of its column' => [
            "INSERT INTO t (slug, n) VALUES (?, NULLIF(?, ''))",
            ['INSERT INTO t (slug, n) VALUES (CAST(? AS TEXT), CAST(NULLIF(?, \'\') AS BIGINT)) RETURNING "t"."id" AS "_wppack_insert_id"'],
        ];
        yield 'a counter ordered by placeholders keeps them in their order' => [
            'UPDATE t SET t.n = (@i := @i + 1) WHERE t.id IN (?, ?) ORDER BY FIELD(t.id, ?, ?)',
            ['UPDATE "t" AS "_target" SET "n" = "_source"."v0"::integer FROM (SELECT "t"."id" AS "k0", "_values".* FROM t INNER JOIN (SELECT t."id" AS _key, ROW_NUMBER() OVER (ORDER BY _o._o0) * 1 AS _number FROM (SELECT * FROM t WHERE t.id IN (?, ?)) AS t CROSS JOIN LATERAL (SELECT CASE WHEN t.id = ? THEN 1 WHEN t.id = ? THEN 2 ELSE 0 END AS _o0) AS _o) AS _counted ON t."id" = _counted._key CROSS JOIN LATERAL (SELECT _counted._number AS "v0") AS "_values") AS "_source" WHERE "_target"."id" = "_source"."k0"'],
        ];
        yield 'a placeholder for the ID leaves the conflict to the other key' => [
            'INSERT INTO t (id, slug) VALUES (?, ?) ON DUPLICATE KEY UPDATE slug = VALUES(slug)',
            [
                'INSERT INTO t (id, slug) VALUES (COALESCE(NULLIF(CAST(? AS BIGINT), 0), nextval(pg_get_serial_sequence(\'"t"\', \'id\'))), CAST(? AS TEXT)) ON CONFLICT ("slug") DO UPDATE SET slug = excluded.slug RETURNING "t"."id" AS "_wppack_insert_id"',
                'SELECT setval(pg_get_serial_sequence(\'"t"\', \'id\'), GREATEST(COALESCE((SELECT MAX("id") FROM "t"), 0) + 1, nextval(pg_get_serial_sequence(\'"t"\', \'id\'))), false)',
            ],
        ];
        yield 'the unique key is the target, although it is updated' => [
            'INSERT INTO t (slug, n) VALUES (?, ?) ON DUPLICATE KEY UPDATE slug = VALUES(slug), n = VALUES(n)',
            ['INSERT INTO t (slug, n) VALUES (CAST(? AS TEXT), ?) ON CONFLICT ("slug") DO UPDATE SET slug = excluded.slug, n = excluded.n RETURNING "t"."id" AS "_wppack_insert_id"'],
        ];
        yield 'REPLACE resets the other columns' => [
            'REPLACE INTO t (slug) VALUES (?)',
            ['INSERT INTO t (slug) VALUES (CAST(? AS TEXT)) ON CONFLICT ("slug") DO UPDATE SET "id" = DEFAULT, "n" = DEFAULT RETURNING "t"."id" AS "_wppack_insert_id"'],
        ];
        yield 'rows are told apart by the primary key' => [
            'DELETE FROM t ORDER BY n LIMIT 2',
            ['DELETE FROM t WHERE "id" IN (SELECT "id" FROM t ORDER BY n LIMIT 2)'],
        ];
        yield 'a joined UPDATE casts to the type of the column' => [
            'UPDATE t JOIN u ON u.id = t.id AND u.a = ? SET t.n = ? WHERE u.b = ?',
            ['UPDATE "t" AS "_target" SET "n" = "_source"."v0"::integer FROM (SELECT "t"."id" AS "k0", "_values".* FROM t JOIN u ON u.id = t.id AND u.a = ? CROSS JOIN LATERAL (SELECT ? AS "v0") AS "_values" WHERE u.b = ?) AS "_source" WHERE "_target"."id" = "_source"."k0"'],
        ];
        yield 'what a column already is, is left alone' => [
            "ALTER TABLE t CHANGE COLUMN n n int(11) DEFAULT '3'",
            [],
        ];
        yield 'only the difference is changed' => [
            "ALTER TABLE t MODIFY n bigint(20) DEFAULT '3'",
            ['ALTER TABLE "t" ALTER COLUMN "n" DROP DEFAULT, ALTER COLUMN "n" TYPE BIGINT USING "n"::BIGINT, ALTER COLUMN "n" SET DEFAULT \'3\''],
        ];
        yield 'renaming takes the indexes along' => [
            'RENAME TABLE t TO v',
            ['ALTER TABLE "t" RENAME TO "v"', 'ALTER TABLE "v" RENAME CONSTRAINT "t_slug" TO "v_slug"', 'ALTER INDEX "t_n" RENAME TO "v_n"'],
        ];
        yield 'a zero date is changed in a column of dates only' => [
            "UPDATE d SET at = '0000-00-00 00:00:00', note = '0000-00-00 00:00:00' WHERE day = ? AND note = ? AND at <> ?",
            ["UPDATE d SET at = '0001-01-01 00:00:00', note = '0000-00-00 00:00:00' WHERE day = ?::date AND note = ?::text AND at <> ?::timestamp"],
        ];
        yield 'the same in the rows of an INSERT' => [
            "INSERT INTO d (at, day, note) VALUES (?, '0000-00-00', ?), ('0000-00-00 00:00:00', ?, '0000-00-00')",
            ["INSERT INTO d (at, day, note) VALUES (CAST(? AS TIMESTAMP(0)), '0001-01-01', CAST(? AS TEXT)), ('0001-01-01 00:00:00', CAST(? AS DATE), CAST('0000-00-00' AS TEXT)) RETURNING 0 AS \"_wppack_insert_id\""],
        ];
        yield 'AUTO_INCREMENT does not go below the IDs in use' => [
            'ALTER TABLE t AUTO_INCREMENT = 5',
            ['SELECT setval(pg_get_serial_sequence(\'"t"\', \'id\'), GREATEST(COALESCE(MAX("id"), 0) + 1, 5), false) FROM "t"'],
        ];
    }

    /**
     * @param list<string> $expected
     */
    #[Test]
    #[DataProvider('statementsOnAKnownTable')]
    public function translatesWithADriver(string $sql, array $expected): void
    {
        self::assertSame($expected, (new PostgreSQLQueryTranslator($this->driver()))->translate($sql));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refused(): iterable
    {
        yield 'placeholders that would change places' => ['UPDATE t JOIN u ON u.a = ? SET t.n = ?'];
        yield 'updating two tables at once' => ['UPDATE t JOIN u ON u.id = t.id SET t.n = 1, u.n = 2'];
        yield 'a target that is not joined' => ['DELETE x FROM t JOIN u ON u.id = t.id'];
        yield 'an unknown column of SHOW' => ["SHOW COLUMNS FROM t WHERE Feild = 'a'"];
        yield 'columns and a query' => ['CREATE TABLE t (a int) SELECT 1 AS a'];
    }

    #[Test]
    #[DataProvider('refused')]
    public function refusesWhatWouldGoWrong(string $sql): void
    {
        $this->expectException(UnsupportedFeatureException::class);

        (new PostgreSQLQueryTranslator())->translate($sql);
    }

    #[Test]
    public function idsOfWordPressTablesAreNotLookedUp(): void
    {
        $read = [];
        $translator = new PostgreSQLQueryTranslator($this->textColumns($read));
        $translator->translate('SELECT * FROM wp_posts WHERE ID = 5');
        $translator->translate("SELECT ID FROM wp_posts WHERE ID = 5 AND EXTRACT(YEAR FROM NOW()) > 2000");
        $translator->translate("SELECT ID FROM wp_2_posts WHERE post_parent = 3 AND post_title <> 'from x'");
        $translator->translate('SELECT option_value FROM wp_options WHERE option_id = 2 FOR UPDATE');

        self::assertSame([], $read);
    }

    #[Test]
    public function aPluginTableNamedLikeOneOfWordPressIsLookedUp(): void
    {
        $read = [];
        $sql = (new PostgreSQLQueryTranslator($this->textColumns($read)))
            ->translate('SELECT media_id FROM wp_sbi_instagram_posts WHERE feed_id = 12')[0];

        self::assertSame(['wp_sbi_instagram_posts'], $read);
        self::assertStringNotContainsString('"feed_id" = 12', $sql);
    }

    #[Test]
    public function theAuthorOfACommentIsComparedAsText(): void
    {
        $read = [];
        $sql = (new PostgreSQLQueryTranslator($this->textColumns($read)))
            ->translate('SELECT comment_ID FROM wp_comments WHERE comment_author = 0')[0];

        self::assertSame(['wp_comments'], $read);
        self::assertStringNotContainsString('"comment_author" = 0', $sql);
    }

    /**
     * Tables whose columns are all text.
     *
     * @param list<string> $read the tables looked up
     */
    private function textColumns(array &$read): DriverInterface
    {
        $driver = $this->createStub(DriverInterface::class);
        $driver->method('executeQuery')->willReturnCallback(static function (string $sql, array $params) use (&$read): Result {
            if (!str_contains($sql, 'pg_attribute')) {
                return new Result([]);
            }

            $read[] = (string) $params[0];

            return new Result(array_map(static fn(string $name): array => [
                'name' => $name, 'type' => 'character varying(1000)', 'default' => null, 'not_null' => 1, 'identity' => 0, 'generated' => 0,
            ], ['feed_id', 'media_id', 'comment_ID', 'comment_author']));
        });

        return $driver;
    }

    #[Test]
    public function theDefinitionIsReadAgainAfterASchemaChange(): void
    {
        $reads = 0;
        $translator = new PostgreSQLQueryTranslator($this->driver($reads));
        $translator->translate('INSERT INTO t (n) VALUES (1)');
        $translator->translate('INSERT INTO t (n) VALUES (2)');
        self::assertSame(1, $reads);

        $translator->translate('ALTER TABLE t ADD INDEX x (n)');
        $before = $reads;
        $translator->translate('INSERT INTO t (n) VALUES (3)');
        self::assertSame($before + 1, $reads);
    }

    /**
     * A table t (id AUTO_INCREMENT, slug UNIQUE, n DEFAULT 3 KEY).
     */
    private function driver(int &$reads = 0): DriverInterface
    {
        $driver = $this->createStub(DriverInterface::class);
        $driver->method('executeQuery')->willReturnCallback(static function (string $sql, array $params) use (&$reads): Result {
            ++$reads;
            $column = static fn(string $name, string $type, ?string $default, int $notNull, int $identity): array => [
                'name' => $name, 'type' => $type, 'default' => $default, 'not_null' => $notNull, 'identity' => $identity, 'generated' => 0,
            ];

            return new Result(match (true) {
                $params === ['d'] => str_contains($sql, 'is_constraint') || str_contains($sql, 'is_primary') ? [] : [
                    $column('at', 'timestamp without time zone', null, 0, 0),
                    $column('day', 'date', null, 0, 0),
                    $column('note', 'text', null, 0, 0),
                ],
                $params !== ['t'] => [],
                str_contains($sql, 'is_constraint') => [['name' => 't_slug', 'is_constraint' => 1], ['name' => 't_n', 'is_constraint' => 0]],
                str_contains($sql, 'is_primary') => [
                    ['name' => 't_slug', 'is_primary' => 0, 'column_name' => 'slug'],
                    ['name' => 't_pkey', 'is_primary' => 1, 'column_name' => 'id'],
                ],
                default => [
                    $column('id', 'bigint', null, 1, 1),
                    $column('slug', 'character varying(20)', null, 1, 0),
                    $column('n', 'integer', '3', 0, 0),
                ],
            });
        });

        return $driver;
    }
}
