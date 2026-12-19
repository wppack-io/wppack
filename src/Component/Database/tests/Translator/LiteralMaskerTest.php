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

namespace WPPack\Component\Database\Tests\Translator;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Database\Translator\LiteralMasker;
use WPPack\Component\Database\Translator\RowCounter;
use WPPack\Component\Database\Translator\TreeWalker;

final class LiteralMaskerTest extends TestCase
{
    #[Test]
    public function hidesStringsNamesAndCommentsInTheirQuotes(): void
    {
        [$masked, $masks] = LiteralMasker::mask("SELECT 'a\\'b', \"c\", `d e` /* f */ -- g\n# h\nFROM t");

        self::assertSame("SELECT '__wppack_q0__', \"__wppack_q1__\", `__wppack_q2__` /*__wppack_q3__*/ /*__wppack_q4__*/\n/*__wppack_q5__*/\nFROM t", $masked);
        self::assertSame("SELECT 'a\\'b', \"c\", `d e` /* f */ -- g\n\n# h\n\nFROM t", LiteralMasker::unmask($masked, $masks));
    }

    #[Test]
    public function aNameThatIsAlreadyInTheQueryIsNotUsed(): void
    {
        [$masked] = LiteralMasker::mask("SELECT '__wppack_q0__', 'x'");

        self::assertSame("SELECT '__wppack_qq0__', '__wppack_qq1__'", $masked);
    }

    #[Test]
    public function aQueryTheRewriteLeavesComesBackAsItWas(): void
    {
        $sql = "SELECT 1 -- a\nFROM t";

        self::assertSame($sql, LiteralMasker::apply($sql, static fn(string $masked): string => $masked));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function rewrites(): iterable
    {
        yield 'a counter written in a string' => [
            "INSERT INTO wp_posts (post_content) VALUES ('SELECT @n := @n + 1 AS rn, t.* FROM (SELECT @n := 0) AS init, t')",
            "INSERT INTO wp_posts (post_content) VALUES ('SELECT @n := @n + 1 AS rn, t.* FROM (SELECT @n := 0) AS init, t')",
        ];
        yield 'a counter written in a comment' => [
            "UPDATE t SET a = 1 /* SELECT @n := @n + 1 FROM (SELECT @n := 0) i, t */ WHERE id = 2",
            "UPDATE t SET a = 1 /* SELECT @n := @n + 1 FROM (SELECT @n := 0) i, t */ WHERE id = 2",
        ];
        yield 'a counter beside a string that looks like one' => [
            "SELECT @n := @n + 1 AS r, b FROM (SELECT @n := 0) x, t WHERE d = '@n := @n + 1, (SELECT @m := 0) y'",
            "SELECT ROW_NUMBER() OVER () AS r, b FROM  t WHERE d = '@n := @n + 1, (SELECT @m := 0) y'",
        ];
        yield 'a walk with ORDER in a string' => [
            "SELECT * FROM t c, (SELECT @pv := 5) AS init WHERE FIND_IN_SET(c.parent, @pv) AND LENGTH(@pv := CONCAT(@pv, ',', c.id)) AND c.t = 'x ORDER y'",
            "WITH RECURSIVE _seed AS (SELECT CONCAT(5, '') AS _start), _tree AS (SELECT c.* FROM t c WHERE FIND_IN_SET(c.parent, (SELECT _start FROM _seed)) > 0 UNION SELECT c.* FROM t c JOIN _tree ON c.parent = _tree.id) SELECT * FROM (SELECT _tree.*, (SELECT _start FROM _seed) AS `@pv := 5` FROM _tree) AS c WHERE 1 AND c.t = 'x ORDER y' ORDER BY c.id",
        ];
        yield 'a walk with @ and an escaped quote in strings' => [
            "SELECT * FROM (SELECT * FROM t WHERE x = 'it\\'s )') c, (SELECT @pv := '3,4') AS init WHERE FIND_IN_SET(c.parent, @pv) AND LENGTH(@pv := CONCAT(@pv, ',', c.id)) AND c.m = 'a@b' -- last\n",
            "WITH RECURSIVE _seed AS (SELECT CONCAT('3,4', '') AS _start), _tree AS (SELECT c.* FROM (SELECT * FROM t WHERE x = 'it\\'s )') c WHERE FIND_IN_SET(c.parent, (SELECT _start FROM _seed)) > 0 UNION SELECT c.* FROM (SELECT * FROM t WHERE x = 'it\\'s )') c JOIN _tree ON c.parent = _tree.id) SELECT * FROM (SELECT _tree.*, (SELECT _start FROM _seed) AS `@pv := '3,4'` FROM _tree) AS c WHERE 1 AND c.m = 'a@b' -- last\n ORDER BY c.id",
        ];
        yield 'a walk that does not join with a comma' => [
            "SELECT * FROM t c, (SELECT @pv := 5) AS init WHERE FIND_IN_SET(c.parent, @pv) AND LENGTH(@pv := CONCAT(@pv, ';', c.id))",
            "SELECT * FROM t c, (SELECT @pv := 5) AS init WHERE FIND_IN_SET(c.parent, @pv) AND LENGTH(@pv := CONCAT(@pv, ';', c.id))",
        ];
        yield 'a walk that starts from a string that is not a list' => [
            "SELECT * FROM t c, (SELECT @pv := 'a') AS init WHERE FIND_IN_SET(c.parent, @pv) AND LENGTH(@pv := CONCAT(@pv, ',', c.id))",
            "SELECT * FROM t c, (SELECT @pv := 'a') AS init WHERE FIND_IN_SET(c.parent, @pv) AND LENGTH(@pv := CONCAT(@pv, ',', c.id))",
        ];
    }

    #[Test]
    #[DataProvider('rewrites')]
    public function aRewriteReadsOnlyTheSqlOutsideStringsAndComments(string $sql, string $expected): void
    {
        self::assertSame($expected, RowCounter::rewrite(TreeWalker::rewrite($sql)));
    }
}
