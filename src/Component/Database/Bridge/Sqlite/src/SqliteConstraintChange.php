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

namespace WPPack\Component\Database\Bridge\Sqlite;

use WPPack\Component\Database\Exception\DriverException;
use WPPack\Component\Database\Translator\DriverInstruction;

/**
 * Adds a primary key, foreign key or check to a table, or drops one, for
 * which SQLite has no statement: the table is made again.
 *
 * It is a value that the translator writes into a statement and the driver
 * carries out, as SqliteColumnChange.
 *
 * @internal
 */
final readonly class SqliteConstraintChange
{
    /** Takes the place of a name that is not given. */
    public const UNNAMED = '_wppack_unnamed';

    /**
     * @param string|null $add      the definition to add
     * @param string|null $drop     the name of the constraint to drop, or PRIMARY
     * @param bool        $ifExists whether it may be missing
     */
    public function __construct(
        private string $table,
        private ?string $add = null,
        private ?string $drop = null,
        private bool $ifExists = false,
    ) {}

    public function toStatement(): string
    {
        return DriverInstruction::encode('constraint', get_object_vars($this));
    }

    public static function fromStatement(string $sql): ?self
    {
        $arguments = DriverInstruction::decode('constraint', $sql);

        return $arguments !== null ? new self(...$arguments) : null;
    }

    public function apply(\PDO $pdo, bool $inTransaction): void
    {
        $definition = SqliteTableDefinition::of($pdo, $this->table);

        if ($this->drop !== null) {
            $this->drop($definition, $this->drop);
        }
        if ($this->add !== null) {
            if (stripos($this->add, 'PRIMARY KEY') === 0 && self::hasPrimaryKey($definition)) {
                throw new DriverException('Multiple primary key defined');
            }
            $definition->definitions = [...$definition->definitions, $this->named($definition, $this->add)];
        }

        $definition->save($inTransaction);
    }

    /**
     * Numbers a constraint without a name as MySQL does: table_ibfk_1, table_chk_1.
     */
    private function named(SqliteTableDefinition $definition, string $add): string
    {
        $prefix = $definition->table . (str_contains($add, ' FOREIGN KEY ') ? '_ibfk_' : '_chk_');
        $numbers = array_map(
            static fn(string $item): int => preg_match('/^CONSTRAINT "' . preg_quote($prefix, '/') . '(\d+)"/', $item, $m) === 1 ? (int) $m[1] : 0,
            $definition->definitions,
        );

        return str_replace('CONSTRAINT "' . self::UNNAMED . '" ', \sprintf('CONSTRAINT %s ', SqliteTableDefinition::quote($prefix . (max([0, ...$numbers]) + 1))), $add);
    }

    private function drop(SqliteTableDefinition $definition, string $name): void
    {
        $changed = [];
        foreach ($definition->definitions as $item) {
            if ($name === 'PRIMARY') {
                if (preg_match('/^(?:CONSTRAINT\s+\S+\s+)?PRIMARY\s+KEY\b/i', $item) === 1) {
                    continue;
                }
                // The key of an AUTO_INCREMENT column is part of the column
                $changed[] = SqliteTableDefinition::columnOf($item) !== null
                    ? (string) preg_replace('/\s+PRIMARY\s+KEY(?:\s+AUTOINCREMENT)?(?=(?:[^\']*\'[^\']*\')*[^\']*$)/i', '', $item)
                    : $item;
            } elseif (preg_match('/^CONSTRAINT\s+"?' . preg_quote(str_replace('"', '""', $name), '/') . '"?\s/i', $item) !== 1) {
                $changed[] = $item;
            }
        }

        if ($changed === $definition->definitions && $this->ifExists) {
            return;
        }
        if ($changed === $definition->definitions) {
            throw new DriverException(\sprintf("Can't DROP '%s'; check that column/key exists", $name));
        }
        $definition->definitions = $changed;
    }

    private static function hasPrimaryKey(SqliteTableDefinition $definition): bool
    {
        return preg_grep('/\bPRIMARY\s+KEY\b/i', preg_replace("/'(?:[^']|'')*'/", '', $definition->definitions)) !== [];
    }
}
