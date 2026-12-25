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

namespace WPPack\Component\Database\Bridge\AuroraDSQL\Translator;

use WPPack\Component\Database\Bridge\AuroraDSQL\TemporaryTables;
use WPPack\Component\Database\Bridge\AuroraDSQL\TemporaryTableStatement;
use WPPack\Component\Database\Bridge\PostgreSQL\Translator\PostgreSQLQueryTranslator;
use WPPack\Component\Database\Exception\UnsupportedFeatureException;
use WPPack\Component\Database\Translator\StatementSplitter;

/**
 * CREATE TEMPORARY TABLE and the DROP TABLE of one, for the tables that stand
 * in for them.
 *
 * @internal
 */
final readonly class TemporaryTableTranslator
{
    private const IDENTIFIER = '(?:`[^`]+`|[\w$]+)';

    /**
     * @param \Closure(): bool $isInTransaction
     */
    public function __construct(
        private TemporaryTables $tables,
        private PostgreSQLQueryTranslator $expressions,
        private AuroraDSQLSchemaTranslator $schema,
        private \Closure $isInTransaction,
    ) {}

    /**
     * @return list<string>|null null for any other statement
     */
    public function translate(string $sql): ?array
    {
        $id = self::IDENTIFIER;

        return match (true) {
            preg_match("/^CREATE\s+TEMPORARY\s+TABLE\s+(IF\s+NOT\s+EXISTS\s+)?(?:$id\s*\.\s*)?($id)\s*(.+?)[\s;]*$/is", $sql, $m) === 1 => $this->create($sql, trim($m[2], '`'), $m[3], $m[1] !== ''),
            preg_match('/^DROP\s+(TEMPORARY\s+)?TABLE\s+(IF\s+EXISTS\s+)?(.+?)(?:\s+(?:RESTRICT|CASCADE))?[\s;]*$/is', $sql, $m) === 1 => $this->drop($sql, $m[3], $m[1] !== '', $m[2] !== ''),
            default => $this->rejectRename($sql),
        };
    }

    /**
     * @return list<string>
     */
    private function create(string $sql, string $name, string $definition, bool $ifNotExists): array
    {
        $table = $this->tables->find($name);
        if ($table !== null && $ifNotExists) {
            return [];
        }

        // MySQL creates one without ending the transaction. DSQL does not take
        // the statement in one that has changed rows.
        if (($this->isInTransaction)()) {
            throw $this->unsupported($sql, 'Aurora DSQL cannot create a temporary table within a transaction.');
        }

        // One that exists is refused by the server
        $table ??= $this->tables->newTable();
        $definition = $this->tables->rename($definition);

        // [(keys)] [options] [AS] SELECT
        if (preg_match('/^(\((?!\s*(?:SELECT|WITH)\b)((?:[^()]++|(\((?:[^()]++|(?3))*+\)))*+)\))?\s*(?:(?:(?:DEFAULT\s+)?\w+(?:\s+SET)?\s*=\s*\w+|IGNORE|REPLACE)\s+)*(?:AS\s+)?(\(?\s*(?:SELECT|WITH)\b.+)$/is', $definition, $m) === 1) {
            $query = $this->expressions->translate($m[4]);
            if (\count($query) !== 1) {
                throw $this->unsupported($sql, 'The query of this CREATE TEMPORARY TABLE statement could not be translated.');
            }

            return [(new TemporaryTableStatement([$name], $table, $query[0], $this->keys($sql, $m[2])))->toStatement()];
        }

        return [
            ...$this->schema->translate('CREATE TABLE `' . $table . '` ' . $definition) ?? [],
            (new TemporaryTableStatement([$name], $table))->toStatement(),
        ];
    }

    /**
     * The keys that keep rows apart; a table that is gone soon needs no others.
     *
     * @return list<string>
     */
    private function keys(string $sql, string $definitions): array
    {
        $keys = [];
        foreach ($definitions === '' ? [] : StatementSplitter::list($definitions) as $definition) {
            if (preg_match('/^(PRIMARY\s+KEY|UNIQUE)\b[^(]*\((.+)\)$/is', $definition, $m) === 1) {
                $keys[] = \sprintf('%s (%s)', strtoupper((string) preg_replace('/\s+/', ' ', $m[1])), implode(', ', array_map(
                    static fn(string $column): string => '"' . trim((string) preg_replace('/\s*(?:\(\d+\))?(?:\s+(?:ASC|DESC))?$/i', '', $column), '`') . '"',
                    StatementSplitter::list($m[2]),
                )));
            } elseif (preg_match('/^(?:INDEX|KEY)\b/i', $definition) !== 1) {
                throw $this->unsupported($sql, 'On Aurora DSQL, CREATE TEMPORARY TABLE ... SELECT takes keys and no columns.');
            }
        }

        return $keys;
    }

    /**
     * @return list<string>|null
     */
    private function drop(string $sql, string $list, bool $isTemporary, bool $ifExists): ?array
    {
        $temporary = $others = [];
        foreach (StatementSplitter::list($list) as $reference) {
            $name = trim((string) preg_replace('/^.*\.\s*/s', '', $reference), '` ');
            $this->tables->find($name) !== null ? $temporary[] = $name : $others[] = $reference;
        }

        if ($isTemporary && $others !== [] && !$ifExists) {
            throw $this->unsupported($sql, \sprintf('There is no temporary table "%s".', trim($others[0], '`')));
        }
        if ($temporary === []) {
            // MySQL leaves a permanent table alone
            return $isTemporary ? [] : null;
        }

        return [
            (new TemporaryTableStatement($temporary))->toStatement(),
            ...$isTemporary || $others === [] ? [] : $this->expressions->translate('DROP TABLE ' . ($ifExists ? 'IF EXISTS ' : '') . implode(', ', $others)),
        ];
    }

    /**
     * It would become a permanent table.
     */
    private function rejectRename(string $sql): null
    {
        $id = self::IDENTIFIER;
        if (preg_match("/^(?:ALTER\s+TABLE\s+($id)\s.*\bRENAME\s+(?!COLUMN\b|INDEX\b|KEY\b)|RENAME\s+TABLE\s+($id)\s)/is", $sql, $m) === 1 && $this->tables->find(trim($m[2] ?? $m[1], '`')) !== null) {
            throw $this->unsupported($sql, 'A temporary table cannot be renamed on Aurora DSQL.');
        }

        return null;
    }

    private function unsupported(string $sql, string $reason): UnsupportedFeatureException
    {
        return new UnsupportedFeatureException($sql, 'dsql', [$reason . ' See ' . AuroraDSQLQueryTranslator::DOCUMENTATION_URL]);
    }
}
