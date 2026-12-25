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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Database\Bridge\AuroraDSQL\TemporaryTables;

final class TemporaryTablesTest extends TestCase
{
    /**
     * @return iterable<array{string, string}>
     */
    public static function statements(): iterable
    {
        yield ['SELECT * FROM tmp', 'SELECT * FROM `T`'];
        yield ['SELECT tmp.id, `tmp`.a FROM a LEFT JOIN tmp ON tmp.id = a.id', 'SELECT `T`.id, `T`.a FROM a LEFT JOIN `T` ON `T`.id = a.id'];
        yield ['SELECT t.id FROM a, tmp AS t', 'SELECT t.id FROM a, `T` AS t'];
        yield ['SELECT tmp, COUNT(tmp) AS tmp FROM a WHERE a.tmp = 1 AND tmp > 2 ORDER BY tmp DESC', 'SELECT tmp, COUNT(tmp) AS tmp FROM a WHERE a.tmp = 1 AND tmp > 2 ORDER BY tmp DESC'];
        yield ['SELECT tmp.id FROM a AS tmp WHERE tmp.id = 1', 'SELECT tmp.id FROM a AS tmp WHERE tmp.id = 1'];
        yield ['SELECT id FROM a WHERE id IN (SELECT id FROM tmp)', 'SELECT id FROM a WHERE id IN (SELECT id FROM `T`)'];
        yield ['INSERT INTO tmp (id, tmp) VALUES (1, 2) ON DUPLICATE KEY UPDATE tmp = tmp.tmp + 1', 'INSERT INTO `T` (id, tmp) VALUES (1, 2) ON DUPLICATE KEY UPDATE tmp = `T`.tmp + 1'];
        yield ['INSERT IGNORE tmp SELECT * FROM a', 'INSERT IGNORE `T` SELECT * FROM a'];
        yield ['UPDATE a, tmp SET a.tmp = tmp.id', 'UPDATE a, `T` SET a.tmp = `T`.id'];
        yield ['UPDATE tmp SET tmp = 1', 'UPDATE `T` SET tmp = 1'];
        yield ['DELETE tmp FROM tmp JOIN a ON a.id = tmp.id', 'DELETE `T` FROM `T` JOIN a ON a.id = `T`.id'];
        yield ['TRUNCATE TABLE tmp', 'TRUNCATE TABLE `T`'];
        yield ['DESCRIBE tmp', 'DESCRIBE `T`'];
        yield ['CREATE INDEX i ON tmp (tmp)', 'CREATE INDEX i ON `T` (tmp)'];
        yield ["SELECT 'tmp' FROM a WHERE tmp LIKE 'tmp'", "SELECT 'tmp' FROM a WHERE tmp LIKE 'tmp'"];
    }

    #[Test]
    #[DataProvider('statements')]
    public function onlyTheTableIsRenamed(string $sql, string $expected): void
    {
        $tables = new TemporaryTables(static fn(): array => [], 1);
        $tables->add('tmp', 'T');

        self::assertSame($expected, $tables->rename($sql));
    }
}
