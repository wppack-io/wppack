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

namespace WPPack\Component\Database\Bridge\Sqlite\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Database\Bridge\Sqlite\SqliteColumnChange;
use WPPack\Component\Database\Bridge\Sqlite\SqliteDriver;
use WPPack\Component\Database\Exception\DriverException;
use WPPack\Component\Database\Translator\QueryTranslatorInterface;

#[CoversClass(SqliteColumnChange::class)]
final class SqliteColumnChangeTest extends TestCase
{
    private SqliteDriver $driver;
    private QueryTranslatorInterface $translator;

    protected function setUp(): void
    {
        $this->driver = new SqliteDriver(':memory:');
        $this->translator = $this->driver->getQueryTranslator();
        $this->execute('CREATE TABLE t (id bigint NOT NULL AUTO_INCREMENT, a varchar(20), n int DEFAULT 5, changed datetime DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP, PRIMARY KEY (id), UNIQUE KEY a (a), KEY n (n))');
        $this->execute("INSERT INTO t (id, a, n) VALUES (1, 'x', NULL), (7, 'y', 2), (9, 'z', 3)");
        $this->execute('DELETE FROM t WHERE id = 9');
    }

    #[Test]
    public function rowsKeysTriggersAndTheNextIdAreKept(): void
    {
        $indexes = $this->rows("SELECT name, sql FROM sqlite_master WHERE type IN ('index', 'trigger') ORDER BY name");
        $this->execute("ALTER TABLE t MODIFY n int DEFAULT 1 NOT NULL, CHANGE a b varchar(30) NOT NULL DEFAULT 'it''s, (new)'");

        self::assertSame([['id' => '1', 'b' => 'x', 'n' => '0'], ['id' => '7', 'b' => 'y', 'n' => '2']], $this->rows('SELECT id, b, n FROM t ORDER BY id'));
        self::assertSame(array_column($indexes, 'name'), array_column($this->rows("SELECT name FROM sqlite_master WHERE type IN ('index', 'trigger') ORDER BY name"), 'name'));

        $this->execute('INSERT INTO t (changed) VALUES (NULL)');
        self::assertSame([['id' => '10', 'b' => "it's, (new)", 'n' => '1']], $this->rows('SELECT id, b, n FROM t WHERE id > 7'));

        $this->execute('UPDATE t SET n = 4 WHERE id = 1');
        self::assertNotNull($this->rows('SELECT changed FROM t WHERE id = 1')[0]['changed']);
    }

    #[Test]
    public function defaultAloneIsChanged(): void
    {
        $this->execute("ALTER TABLE t ALTER COLUMN a SET DEFAULT 'd', ALTER n DROP DEFAULT");
        $this->execute('INSERT INTO t (changed) VALUES (NULL)');

        self::assertSame([['a' => 'd', 'n' => null]], $this->rows('SELECT a, n FROM t WHERE id > 7'));
    }

    #[Test]
    public function sameDefinitionLeavesTheTableAlone(): void
    {
        $root = $this->rows("SELECT rootpage, sql FROM sqlite_master WHERE name = 't'");
        $this->execute('ALTER TABLE t MODIFY a varchar(191), MODIFY id bigint(20) unsigned NOT NULL AUTO_INCREMENT');

        self::assertSame($root, $this->rows("SELECT rootpage, sql FROM sqlite_master WHERE name = 't'"));
    }

    #[Test]
    public function aDroppedColumnLeavesItsIndexes(): void
    {
        $this->execute('CREATE TABLE d (id int NOT NULL, x int, y int, PRIMARY KEY (id), KEY x (x), KEY xy (x, y))');
        $this->execute('ALTER TABLE d DROP COLUMN x');

        self::assertSame(['PRIMARY', 'xy'], array_column($this->rows($this->translator->translate('SHOW INDEX FROM d')[0]), 'Key_name'));

        $this->execute('CREATE TABLE e (id int)');
        $this->execute('DROP TABLE IF EXISTS d, `e`');
        self::assertSame([], $this->rows("SELECT name FROM sqlite_master WHERE name IN ('d', 'e')"));
    }

    #[Test]
    public function failureLeavesTheTableAsItWas(): void
    {
        $this->execute('CREATE TABLE u (id int, a varchar(9), UNIQUE KEY a (a))');
        $this->execute("INSERT INTO u VALUES (1, NULL), (2, NULL)");

        try {
            $this->execute('ALTER TABLE u MODIFY a varchar(9) NOT NULL');
            self::fail('Both rows would get the same value in a unique key.');
        } catch (DriverException) {
        }

        self::assertSame([['id' => '1', 'a' => null], ['id' => '2', 'a' => null]], $this->rows('SELECT id, a FROM u'));
    }

    #[Test]
    public function rowsThatReferToTheTableAreKept(): void
    {
        $this->driver->getNativeConnection()?->exec('CREATE TABLE c (t_id INTEGER REFERENCES t (id) ON DELETE CASCADE)');
        $this->execute('INSERT INTO c (t_id) VALUES (7)');
        $this->execute('ALTER TABLE t MODIFY n int NOT NULL DEFAULT 1');
        self::assertSame([['t_id' => '7']], $this->rows('SELECT t_id FROM c'));

        $this->driver->beginTransaction();
        $this->expectException(DriverException::class);
        $this->execute('ALTER TABLE t MODIFY n int NOT NULL DEFAULT 2');
    }

    private function execute(string $sql): void
    {
        foreach ($this->translator->translate($sql) as $statement) {
            $this->driver->executeStatement($statement);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(string $sql): array
    {
        return $this->driver->executeQuery($sql)->fetchAllAssociative();
    }
}
