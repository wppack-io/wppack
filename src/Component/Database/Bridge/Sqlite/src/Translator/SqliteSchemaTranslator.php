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

namespace WPPack\Component\Database\Bridge\Sqlite\Translator;

use PhpMyAdmin\SqlParser\Parser;
use PhpMyAdmin\SqlParser\Statements\AlterStatement;
use PhpMyAdmin\SqlParser\Statements\CreateStatement;
use PhpMyAdmin\SqlParser\Statements\TruncateStatement;
use PhpMyAdmin\SqlParser\Token;
use PhpMyAdmin\SqlParser\TokenType;
use WPPack\Component\Database\Bridge\Sqlite\SqliteColumnChange;
use WPPack\Component\Database\Bridge\Sqlite\SqliteConstraintChange;
use WPPack\Component\Database\Bridge\Sqlite\SqliteDriver;
use WPPack\Component\Database\Bridge\Sqlite\SqliteTableDefinition;
use WPPack\Component\Database\Exception\DriverException;
use WPPack\Component\Database\Exception\ParserFailureException;
use WPPack\Component\Database\Exception\UnsupportedFeatureException;
use WPPack\Component\Database\Sql\MySQLStringLiteral;
use WPPack\Component\Database\Translator\LiteralMasker;
use WPPack\Component\Database\Translator\StatementSplitter;

/**
 * Translates the statements that make and change tables: CREATE TABLE, ALTER
 * TABLE, RENAME TABLE and TRUNCATE.
 *
 * What SQLite has no statement for, the driver carries out by making the
 * table again; see SqliteColumnChange and SqliteConstraintChange. The types
 * of MySQL, comments and the names of indexes are kept in a table, from
 * which SHOW and information_schema read them.
 *
 * @internal
 */
final class SqliteSchemaTranslator
{
    /** The parser takes the NOT NULL of `DEFAULT 1 NOT NULL` for a part of the default. */
    private const NULLABILITY = '/\s+(NOT\s+)?NULL$/i';

    public function __construct(
        private readonly SqliteQueryTranslator $expressions,
        private readonly SqliteTableInspector $inspector,
    ) {}

    /**
     * RENAME TABLE a TO b, c TO d
     *
     * @return list<string>
     */
    public function renameTables(string $list): array
    {
        $statements = [];
        foreach (StatementSplitter::list($list) as $pair) {
            if (preg_match('/^((?:`[^`]+`|"[^"]+"|[\w$]+)\s*\.\s*)?(`[^`]+`|"[^"]+"|[\w$]+)\s+TO\s+((?:`[^`]+`|"[^"]+"|[\w$]+)\s*\.\s*)?(`[^`]+`|"[^"]+"|[\w$]+)$/is', $pair, $m) !== 1) {
                throw new UnsupportedFeatureException('RENAME TABLE ' . $list, 'sqlite', [\sprintf('"%s" is not a table renamed to another.', $pair)]);
            }

            $from = trim($m[2], '`"');
            $to = trim($m[4], '`"');
            $statements[] = \sprintf('ALTER TABLE %s RENAME TO %s', self::quoteId($from), self::quoteId($to));
            array_push($statements, ...$this->renameCache($from, $to));
        }

        return $statements;
    }

    /**
     * @return list<string>
     */
    private function renameCache(string $from, string $to): array
    {
        // Comments and the time of creation are kept by the name of the table as well
        $of = '"table" = %1$s OR ("table" IN (\'#comment\', \'#created\') AND substr(column_or_index, 1, length(%1$s) + 1) = %1$s || char(10))';

        // A table dropped under the new name leaves its types behind
        return [\sprintf('DELETE FROM _mysql_data_types_cache WHERE ' . $of, SqliteQueryTranslator::quoteLiteral($to)), \sprintf(
            'UPDATE _mysql_data_types_cache SET "table" = CASE WHEN "table" IN (\'#comment\', \'#created\') THEN "table" ELSE %1$s END, '
            . 'column_or_index = CASE WHEN "table" IN (\'#comment\', \'#created\') THEN %1$s || substr(column_or_index, length(%2$s) + 1) ELSE column_or_index END '
            . 'WHERE ' . str_replace('%1$s', '%2$s', $of),
            SqliteQueryTranslator::quoteLiteral($to),
            SqliteQueryTranslator::quoteLiteral($from),
        )];
    }

    /**
     * The value MySQL gives a column that is left out and has no default.
     */
    public static function zeroOf(string $type): string
    {
        $type = strtolower($type);

        return match (true) {
            str_starts_with($type, 'datetime'), str_starts_with($type, 'timestamp') => "'0000-00-00 00:00:00'",
            str_starts_with($type, 'date') => "'0000-00-00'",
            str_starts_with($type, 'time') => "'00:00:00'",
            str_starts_with($type, 'enum(') => (string) preg_replace("/^enum\\(('(?:[^']|'')*').*$/s", '$1', $type),
            preg_match('/int|dec|numeric|float|double|real|bool|bit|year/', $type) === 1 => '0',
            default => "''",
        };
    }

    /**
     * @param string|null $name the name of the constraint, if it is given one
     *
     * @return list<string>
     */
    private function addConstraint(string $sql, string $table, ?string $name, string $constraint): array
    {
        if (preg_match('/^PRIMARY\s+KEY\s*(?:USING\s+\w+\s*)?(\(.+\))(?:\s+USING\s+\w+)?$/is', $constraint, $m) === 1) {
            $columns = array_map(fn(string $column): string => self::quoteId(trim((string) preg_replace('/\s*\(\d+\)|\s+(?:ASC|DESC)$/i', '', $column), '`" ')), StatementSplitter::list(substr($m[1], 1, -1)));

            return [(new SqliteConstraintChange($table, add: 'PRIMARY KEY (' . implode(', ', $columns) . ')'))->toStatement()];
        }

        if (preg_match('/^CHECK\s*(\(.+\))\s*(NOT\s+ENFORCED|ENFORCED)?$/is', $constraint, $m) === 1) {
            return isset($m[2]) && stripos($m[2], 'NOT') === 0
                ? []
                : [(new SqliteConstraintChange($table, add: $this->check($name ?? SqliteConstraintChange::UNNAMED, $m[1], array_map(static fn(array $column): string => $column['type'], $this->inspector->columns($table)))))->toStatement()];
        }

        $field = (new Parser('CREATE TABLE _t (' . $constraint . ')'))->statements[0] ?? null;
        $field = $field instanceof CreateStatement && \is_array($field->fields) ? $field->fields[0] ?? null : null;
        if ($field?->key === null || $field->references === null) {
            throw new UnsupportedFeatureException($sql, 'sqlite', [\sprintf('The constraint "%s" could not be read.', $constraint)]);
        }
        $name ??= $field->key->name;
        $columns = array_column($field->key->columns, 'name');
        $index = $this->inspector->indexesOf($table, $columns[0] ?? '') === [] ? $this->createIndex($table, $name ?? $columns[0] ?? 'index', array_map(self::quoteId(...), $columns), array_fill(0, \count($columns), null), false) : [];

        return [(new SqliteConstraintChange($table, add: $this->foreignKey($field, $name ?? SqliteConstraintChange::UNNAMED)))->toStatement(), ...$index];
    }

    /**
     * @param array<string, string> $types of the columns, by their name in lower case
     */
    private function check(string $name, string $expression, array $types): string
    {
        return \sprintf('CONSTRAINT %s CHECK %s', self::quoteId($name), $this->expressions->translateFragment($expression, $types));
    }

    private function foreignKey(\PhpMyAdmin\SqlParser\Components\CreateDefinition $field, string $name): string
    {
        $columns = array_column($field->key->columns ?? [], 'name');
        $list = fn(array $names): string => implode(', ', array_map(fn(mixed $n): string => self::quoteId((string) $n), $names));

        return rtrim(\sprintf(
            'CONSTRAINT %s FOREIGN KEY (%s) REFERENCES %s (%s) %s',
            self::quoteId($name),
            $list($columns),
            self::quoteId((string) $field->references?->table?->table),
            $list($field->references->columns ?? []),
            $field->references?->options?->build() ?? '',
        ));
    }

    /**
     * The CHECK constraints of a CREATE TABLE statement, which the parser does
     * not know, and the statement without them.
     *
     * @return array{string, list<array{string, string}>} the checks by their name, empty for none, and expression
     */
    private function withoutChecks(string $sql): array
    {
        $start = strpos($sql, '(');
        $end = strrpos($sql, ')');
        if ($start === false || $end === false || preg_match('/\bCHECK\s*\(/i', $sql) !== 1) {
            return [$sql, []];
        }

        // A comment or a value may have the word as well
        [$masked, $masks] = LiteralMasker::mask($sql);
        $start = (int) strpos($masked, '(');
        $end = (int) strrpos($masked, ')');
        $unmask = static fn(string $sql): string => LiteralMasker::unmask($sql, $masks);

        $id = '(?:`[^`]+`|"[^"]+"|[\w$]+)';
        $definitions = $checks = [];
        foreach (StatementSplitter::list(substr($masked, $start + 1, $end - $start - 1)) as $definition) {
            if (preg_match("/^(?:CONSTRAINT\\s+(?:($id)\\s+)?)?CHECK\\s*(\\(.+\\))\\s*(NOT\\s+ENFORCED|ENFORCED)?$/is", $definition, $m) === 1) {
                if (stripos($m[3] ?? '', 'NOT') !== 0) {
                    $checks[] = [trim($unmask($m[1]), '`"'), $unmask($m[2])];
                }

                continue;
            }
            // a int CHECK (a > 0)
            if (preg_match('/^(.+?)\s+(?:CONSTRAINT\s+(' . $id . ')\s+)?CHECK\s*(\((?:[^()]++|(?3))*\))(?:\s+ENFORCED)?(.*)$/is', $definition, $m) === 1) {
                $checks[] = [trim($unmask($m[2]), '`"'), $unmask($m[3])];
                $definition = $m[1] . $m[4];
            }
            $definitions[] = $definition;
        }

        return [$unmask(substr($masked, 0, $start + 1) . implode(', ', $definitions) . substr($masked, $end)), $checks];
    }

    /**
     * @return list<string>
     */
    private function comment(string $table, string $column, ?\PhpMyAdmin\SqlParser\Components\OptionsArray $options): array
    {
        $comment = self::commentOf($options);

        return $comment !== '' || $this->inspector->isAvailable() ? [$this->commentStatement($table, $column, $comment)] : [];
    }

    private static function commentOf(?\PhpMyAdmin\SqlParser\Components\OptionsArray $options): string
    {
        // The parser leaves the quotes of the comment of a table
        $comment = $options?->get('COMMENT');

        return !\is_string($comment) ? '' : (preg_match("/^(['\"]).*\\1$/s", $comment) === 1 ? MySQLStringLiteral::decode($comment) : $comment);
    }

    /**
     * @param string $column empty for the comment of the table
     */
    private function commentStatement(string $table, string $column, string $comment): string
    {
        $key = SqliteQueryTranslator::quoteLiteral($table . "\n" . $column);

        return $comment === ''
            ? "DELETE FROM _mysql_data_types_cache WHERE \"table\" = '#comment' AND column_or_index = $key"
            : \sprintf("INSERT OR REPLACE INTO _mysql_data_types_cache (\"table\", \"column_or_index\", \"mysql_type\") VALUES ('#comment', %s, %s)", $key, SqliteQueryTranslator::quoteLiteral($comment));
    }

    /**
     * Translate CREATE TABLE using AST CreateDefinition[] directly.
     *
     * Builds SQLite DDL from the parsed field definitions, type mapping,
     * and constraint rewriting. Does not use token rewriting for CREATE TABLE —
     * SQL is constructed entirely from AST components.
     *
     * For CREATE INDEX / CREATE VIEW / other CREATE statements, falls back to
     * token rewriting.
     *
     * @return list<string>
     */
    public function create(CreateStatement $stmt, Parser $parser): array
    {
        // CREATE INDEX, CREATE VIEW, etc. — token rewrite fallback
        if (!$this->isCreateTable($stmt)) {
            return [$this->expressions->rewriteTokens($parser)];
        }

        // Its columns may have been renamed since, and there would be none for the indexes
        if ($stmt->options?->has('IF NOT EXISTS') && $this->inspector->table($stmt->name->table ?? '') !== null) {
            return [];
        }

        $sql = implode('', array_map(static fn(Token $token): string => $token->type === TokenType::Delimiter || $token->type === TokenType::Comment ? '' : $token->token, $parser->list->tokens ?? []));
        [$readable, $checks] = $this->withoutChecks(self::withoutSigned($sql));
        if ($readable !== $sql) {
            $parsed = (new Parser($readable))->statements[0] ?? null;
            $stmt = $parsed instanceof CreateStatement ? $parsed : $stmt;
        }

        // The parser leaves out what follows a word that it does not know
        $definitions = StatementSplitter::list(substr($readable, (int) strpos($readable, '(') + 1, (int) strrpos($readable, ')') - (int) strpos($readable, '(') - 1));
        if (!\is_array($stmt->fields) || \count($stmt->fields) !== \count($definitions)) {
            throw new ParserFailureException($sql, 'sqlite', ['The definitions of the table could not be read.']);
        }

        return $this->buildCreateTable($stmt, $checks);
    }

    /**
     * INT SIGNED is INT, but not known to the parser.
     */
    private static function withoutSigned(string $sql): string
    {
        return stripos($sql, 'SIGNED') === false
            ? $sql
            : LiteralMasker::apply($sql, static fn(string $masked): string => (string) preg_replace('/\b((?:TINY|SMALL|MEDIUM|BIG)?INT(?:EGER)?(?:\s*\(\s*\d+\s*\))?)\s+SIGNED\b/i', '$1', $masked));
    }

    private function isCreateTable(CreateStatement $stmt): bool
    {
        return \is_array($stmt->fields) && $stmt->fields !== [];
    }

    /**
     * Build CREATE TABLE SQL directly from AST fields.
     * Returns multiple statements if ON UPDATE CURRENT_TIMESTAMP triggers are needed.
     *
     * @param list<array{string, string}> $checks their names, empty for none, and expressions
     *
     * @return list<string>
     */
    private function buildCreateTable(CreateStatement $stmt, array $checks = []): array
    {
        $rawTableName = $stmt->name->table ?? '';
        $tableName = self::quoteId($rawTableName);
        $ifNotExists = ($stmt->options?->has('IF NOT EXISTS')) ? 'IF NOT EXISTS ' : '';

        // Scan AST to find PRIMARY KEY column and AUTO_INCREMENT column
        $pkColumnName = null;
        $autoIncrementCol = null;

        $fields = \is_array($stmt->fields) ? $stmt->fields : [];

        foreach ($fields as $field) {
            if ($field->key !== null && $field->key->type === 'PRIMARY KEY' && isset($field->key->columns[0]['name'])) {
                $pkColumnName = $field->key->columns[0]['name'];
            }
            if ($field->type !== null && $field->options?->has('PRIMARY KEY')) {
                $pkColumnName = $field->name;
            }
            if ($field->type !== null && $field->options?->has('AUTO_INCREMENT')) {
                $autoIncrementCol = $field->name;
            }
        }

        // Only the primary key can count up: another one becomes a unique index
        $isOtherKey = $autoIncrementCol !== null && $pkColumnName !== null && $autoIncrementCol !== $pkColumnName;
        $mergePk = $autoIncrementCol !== null;
        $pkColumnName = $autoIncrementCol ?? $pkColumnName;
        $foreignKeys = 0;
        $parts = [];
        $indexStatements = [];
        $triggers = [];
        $cacheInserts = [];

        foreach ($fields as $field) {
            if ($field->type !== null) {
                $parts[] = $this->buildColumnDef($field, $mergePk ? $pkColumnName : null);

                // Detect ON UPDATE CURRENT_TIMESTAMP → generate trigger
                if (self::isUpdatedToNow($field)) {
                    $triggers[] = $this->buildOnUpdateTrigger($rawTableName, $field->name ?? '');
                }

                // Cache MySQL data type for SHOW CREATE TABLE reconstruction
                $mysqlType = $this->buildMySQLTypeString($field);
                if ($mysqlType !== '' && $field->name !== null) {
                    $cacheInserts[] = $this->buildCacheInsert($rawTableName, $field->name, $mysqlType);
                }
            } elseif ($field->key !== null) {
                if ($mergePk && $field->key->type === 'PRIMARY KEY') {
                    if ($isOtherKey) {
                        $names = array_map(strval(...), array_column($field->key->columns, 'name'));
                        array_push($indexStatements, ...$this->createIndex($rawTableName, 'primary_' . implode('_', $names), array_map(self::quoteId(...), $names), array_fill(0, \count($names), null), true));
                    }

                    continue;
                }

                // PRIMARY KEY stays inline; other keys are indexes named
                // after their table, as SQLite names indexes in the schema.
                if ($field->key->type === 'PRIMARY KEY') {
                    $parts[] = $this->buildKeyDef($field->key);
                } else {
                    if ($field->key->type === 'FOREIGN KEY' && $field->references !== null) {
                        $parts[] = $this->foreignKey($field, $field->name ?? $field->key->name ?? $rawTableName . '_ibfk_' . ++$foreignKeys);
                    }
                    array_push($indexStatements, ...$this->buildCreateIndex($rawTableName, $field->key));
                }
            }
        }

        $types = [];
        foreach ($fields as $field) {
            if ($field->type !== null) {
                $types[strtolower((string) $field->name)] = $this->buildMySQLTypeString($field);
            }
        }
        foreach ($checks as $i => [$name, $expression]) {
            $parts[] = $this->check($name !== '' ? $name : $rawTableName . '_chk_' . ($i + 1), $expression, $types);
        }

        // Of a table that is new
        if ($this->inspector->isAvailable() && $this->inspector->table($rawTableName) === null) {
            // It is there from now on
            $this->inspector->forget();
            $cacheInserts[] = \sprintf("DELETE FROM _mysql_data_types_cache WHERE \"table\" = '#comment' AND substr(column_or_index, 1, length(%1\$s)) = %1\$s", SqliteQueryTranslator::quoteLiteral($rawTableName . "\n"));
            $cacheInserts[] = \sprintf("INSERT OR REPLACE INTO _mysql_data_types_cache (\"table\", \"column_or_index\", \"mysql_type\") VALUES ('#created', %s, datetime('now'))", SqliteQueryTranslator::quoteLiteral($rawTableName . "\n"));
            foreach ([['', $stmt->entityOptions], ...array_map(static fn($field): array => [(string) $field->name, $field->type !== null ? $field->options : null], $fields)] as [$column, $options]) {
                $comment = self::commentOf($options);
                if ($comment !== '') {
                    $cacheInserts[] = $this->commentStatement($rawTableName, $column, $comment);
                }
            }
        }

        $results = [\sprintf("CREATE TABLE %s%s (%s)", $ifNotExists, $tableName, implode(', ', $parts))];

        // AUTO_INCREMENT = n
        $start = $stmt->entityOptions?->get('AUTO_INCREMENT');
        if ($autoIncrementCol !== null && is_numeric($start) && (int) $start > 1) {
            array_push($cacheInserts, ...$this->autoIncrementFrom($rawTableName, (int) $start));
        }

        return [...$results, ...$indexStatements, ...$triggers, ...$cacheInserts];
    }

    private static function isUpdatedToNow(\PhpMyAdmin\SqlParser\Components\CreateDefinition $field): bool
    {
        return stripos($field->options?->build() ?? '', 'ON UPDATE CURRENT_TIMESTAMP') !== false;
    }

    private static function onUpdateTrigger(string $table, string $column): string
    {
        return "__{$table}_{$column}_on_update__";
    }

    /**
     * Build a CREATE TRIGGER for ON UPDATE CURRENT_TIMESTAMP emulation.
     */
    private function buildOnUpdateTrigger(string $table, string $column): string
    {
        $triggerName = self::quoteId(self::onUpdateTrigger($table, $column));
        $quotedTable = self::quoteId($table);
        $quotedColumn = self::quoteId($column);

        return \sprintf(
            'CREATE TRIGGER %s AFTER UPDATE ON %s FOR EACH ROW BEGIN UPDATE %s SET %s = datetime(\'now\') WHERE rowid = NEW.rowid; END',
            $triggerName,
            $quotedTable,
            $quotedTable,
            $quotedColumn,
        );
    }

    /**
     * Build a column definition from AST CreateDefinition.
     *
     * @param string|null $mergedPkColumn Column name that should get PRIMARY KEY AUTOINCREMENT
     */
    private function buildColumnDef(\PhpMyAdmin\SqlParser\Components\CreateDefinition $field, ?string $mergedPkColumn): string
    {
        $name = self::quoteId($field->name ?? '');
        $type = $this->mapSqliteType($field->type !== null ? ($field->type->name ?? '') : '');

        $clauses = [$name, $type];

        // WordPress's tables are of a _ci collation: 'Foo' = 'foo', as a key
        // as well, and the order puts them together.
        if (self::ignoresCase($field->type)) {
            $clauses[] = 'COLLATE NOCASE';
        }

        // NOT NULL
        if (self::isNotNull($field)) {
            $clauses[] = 'NOT NULL';
        }

        // PRIMARY KEY AUTOINCREMENT handling:
        // - mergedPkColumn set: PK was separate constraint, merge into column
        // - Inline PRIMARY KEY + AUTO_INCREMENT: combine both
        $hasPk = ($mergedPkColumn !== null && $field->name === $mergedPkColumn)
            || $field->options?->has('PRIMARY KEY');
        $hasAi = $field->options?->has('AUTO_INCREMENT') ?? false;

        if ($hasPk && $hasAi) {
            $clauses[] = 'PRIMARY KEY AUTOINCREMENT';
        } elseif ($hasPk) {
            $clauses[] = 'PRIMARY KEY';
        } elseif ($hasAi) {
            $clauses[] = 'AUTOINCREMENT';
        }

        // DEFAULT
        $defaultExpr = $field->options?->get('DEFAULT', true);
        if ($defaultExpr instanceof \PhpMyAdmin\SqlParser\Components\Expression && $defaultExpr->expr !== null && $defaultExpr->expr !== '') {
            $default = (string) preg_replace(self::NULLABILITY, '', $defaultExpr->expr);
            $clauses[] = 'DEFAULT ' . ($type === 'BLOB' && preg_match("/^'.*'$/s", $default) === 1 ? self::binaryDefault($default, $field->type) : self::defaultOf($default));
        }

        return implode(' ', $clauses);
    }

    private static function isNotNull(\PhpMyAdmin\SqlParser\Components\CreateDefinition $field): bool
    {
        $default = $field->options?->get('DEFAULT', true);

        return $field->options?->has('NOT NULL')
            || $default instanceof \PhpMyAdmin\SqlParser\Components\Expression
                && preg_match(self::NULLABILITY, (string) $default->expr, $m) === 1 && isset($m[1]);
    }

    /**
     * Whether MySQL compares the text of a column of this type without its
     * case: one of text, not binary nor of a _bin collation. NOCASE folds
     * the letters of ASCII only.
     */
    private static function ignoresCase(?\PhpMyAdmin\SqlParser\Components\DataType $type): bool
    {
        if ($type === null || !\in_array(strtoupper($type->name ?? ''), ['CHAR', 'VARCHAR', 'TINYTEXT', 'TEXT', 'MEDIUMTEXT', 'LONGTEXT', 'ENUM', 'SET'], true)
            || $type->options?->has('BINARY')) {
            return false;
        }

        $collation = strtolower((string) $type->options?->get('COLLATE'));
        $charset = strtolower((string) ($type->options?->get('CHARACTER SET') ?: $type->options?->get('CHARSET')));

        return !str_ends_with($collation, '_bin') && $collation !== 'binary' && $charset !== 'binary';
    }

    /**
     * Build an inline key/constraint definition (PRIMARY KEY, UNIQUE only).
     */
    private function buildKeyDef(\PhpMyAdmin\SqlParser\Components\Key $key): string
    {
        $columns = [];

        foreach ($key->columns as $col) {
            if (isset($col['name'])) {
                $columns[] = self::quoteId($col['name']);
            }
        }

        $colList = implode(', ', $columns);

        return match ($key->type) {
            'PRIMARY KEY' => 'PRIMARY KEY (' . $colList . ')',
            'UNIQUE KEY' => 'UNIQUE (' . $colList . ')',
            default => 'PRIMARY KEY (' . $colList . ')',
        };
    }

    /**
     * BINARY(4) DEFAULT '\0\0\0\0', which MySQL fills up to the length.
     */
    private static function binaryDefault(string $literal, ?\PhpMyAdmin\SqlParser\Components\DataType $type): string
    {
        $length = strcasecmp((string) $type?->name, 'BINARY') === 0 ? (int) ($type->parameters[0] ?? 1) : 0;

        return "x'" . bin2hex(str_pad(MySQLStringLiteral::decode($literal), $length, "\0")) . "'";
    }

    /**
     * The default of a column, as SQLite reads it.
     */
    private static function defaultOf(string $expression): string
    {
        return match (true) {
            preg_match('/^"((?:[^"]|"")*)"$/s', $expression, $m) === 1 => "'" . str_replace(['""', "'"], ['"', "''"], $m[1]) . "'",
            preg_match("/^b'([01]+)'$/i", $expression, $m) === 1 => (string) bindec($m[1]),
            strcasecmp($expression, 'TRUE') === 0 => '1',
            strcasecmp($expression, 'FALSE') === 0 => '0',
            preg_match('/^(?:CURRENT_TIMESTAMP|NOW|LOCALTIME|LOCALTIMESTAMP)\s*(?:\(\s*\d*\s*\))?$/i', $expression) === 1 => 'CURRENT_TIMESTAMP',
            default => $expression,
        };
    }

    /**
     * A KEY, UNIQUE KEY or INDEX: CREATE INDEX, with the name and the prefix
     * lengths MySQL knows it by kept in the type cache.
     *
     * @return list<string>
     */
    private function buildCreateIndex(string $table, \PhpMyAdmin\SqlParser\Components\Key $key): array
    {
        $columns = [];
        $sub = [];
        foreach ($key->columns as $col) {
            if (isset($col['name'])) {
                $columns[] = self::quoteId($col['name']);
                $sub[] = isset($col['length']) ? (string) $col['length'] : null;
            }
        }

        $name = $key->name ?? ($key->columns[0]['name'] ?? 'index');

        return $this->createIndex($table, $name, $columns, $sub, str_contains(strtoupper($key->type ?? ''), 'UNIQUE'));
    }

    /**
     * @param list<string>      $columns quoted
     * @param list<string|null> $sub     the prefix lengths
     *
     * @return list<string>
     */
    private function createIndex(string $table, string $name, array $columns, array $sub, bool $unique): array
    {
        $index = $table . '__' . $name;
        $json = json_encode(['name' => $name, 'sub' => $sub], \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR);

        return [
            \sprintf(
                'CREATE %sINDEX IF NOT EXISTS %s ON %s (%s)',
                $unique ? 'UNIQUE ' : '',
                self::quoteId($index),
                self::quoteId($table),
                implode(', ', $columns),
            ),
            \sprintf(
                "INSERT OR REPLACE INTO _mysql_data_types_cache (\"table\", \"column_or_index\", \"mysql_type\") VALUES ('#index', %s, %s)",
                SqliteQueryTranslator::quoteLiteral($index),
                SqliteQueryTranslator::quoteLiteral($json),
            ),
        ];
    }

    /**
     * IDs given after AUTO_INCREMENT = $start, or after the highest in use.
     *
     * @return list<string>
     */
    private function autoIncrementFrom(string $table, int $start): array
    {
        $name = SqliteQueryTranslator::quoteLiteral($table);

        return [
            "INSERT INTO sqlite_sequence (name, seq) SELECT $name, 0 WHERE NOT EXISTS (SELECT 1 FROM sqlite_sequence WHERE name = $name)",
            \sprintf(
                'UPDATE sqlite_sequence SET seq = MAX(%d, COALESCE((SELECT MAX(rowid) FROM %s), 0)) WHERE name = %s',
                $start - 1,
                self::quoteId($table),
                $name,
            ),
        ];
    }

    private function mapSqliteType(string $mysqlType): string
    {
        return match (strtoupper($mysqlType)) {
            'BIGINT', 'INT', 'INTEGER', 'TINYINT', 'SMALLINT', 'MEDIUMINT', 'BOOLEAN', 'BIT' => 'INTEGER',
            'VARCHAR', 'CHAR', 'TEXT', 'TINYTEXT', 'MEDIUMTEXT', 'LONGTEXT', 'ENUM', 'SET' => 'TEXT',
            'DATETIME', 'TIMESTAMP', 'DATE', 'TIME' => 'TEXT',
            'JSON' => 'TEXT',
            'FLOAT', 'DOUBLE', 'DECIMAL', 'NUMERIC', 'REAL' => 'REAL',
            'BLOB', 'TINYBLOB', 'MEDIUMBLOB', 'LONGBLOB', 'VARBINARY', 'BINARY' => 'BLOB',
            default => 'TEXT',
        };
    }

    /**
     * Build original MySQL type string from AST for data type cache.
     */
    private function buildMySQLTypeString(\PhpMyAdmin\SqlParser\Components\CreateDefinition $field): string
    {
        if ($field->type === null) {
            return '';
        }

        $type = $field->type->name ?? '';
        $params = $field->type->parameters;

        if ($params !== []) {
            $type .= '(' . implode(',', $params) . ')';
        }

        $typeOptions = $field->type->options !== null ? $field->type->options->options : [];
        if (\in_array('UNSIGNED', $typeOptions, true)) {
            $type .= ' unsigned';
        }

        return strtolower($type);
    }

    /**
     * Build INSERT INTO _mysql_data_types_cache statement.
     */
    private function buildCacheInsert(string $table, string $column, string $mysqlType): string
    {
        return \sprintf(
            "INSERT OR REPLACE INTO _mysql_data_types_cache (\"table\", \"column_or_index\", \"mysql_type\") VALUES ('%s', '%s', '%s')",
            str_replace("'", "''", $table),
            str_replace("'", "''", $column),
            str_replace("'", "''", $mysqlType),
        );
    }

    /**
     * @return list<string>
     */
    public function alter(AlterStatement $stmt, Parser $parser): array
    {
        $sql = '';
        foreach ($parser->list->tokens ?? [] as $token) {
            $sql .= $token->type === TokenType::Delimiter ? '' : $token->token;
        }
        $sql = rtrim(trim($sql), '; ');
        $id = '(?:`[^`]+`|"[^"]+"|[\w$]+)';

        if (preg_match("/^ALTER\\s+(?:ONLINE\\s+|IGNORE\\s+)*TABLE\\s+(?:$id\\s*\\.\\s*)?($id)(?:\\s+|(?<=[`\"]))(.+)$/is", $sql, $m) !== 1) {
            return [$this->expressions->rewriteTokens($parser)];
        }

        $table = trim($m[1], '`"');
        $statements = [];
        foreach (StatementSplitter::list($m[2]) as $operation) {
            array_push($statements, ...$this->alterOperation($sql, $table, $operation));
        }
        // What was read is of before the change
        $this->inspector->forget();

        return $statements;
    }

    /**
     * @return list<string>
     */
    private function alterOperation(string $sql, string $table, string $operation): array
    {
        $id = '(?:`[^`]+`|"[^"]+"|[\w$]+)';
        $quoted = self::quoteId($table);
        $unquote = static fn(string $name): string => trim($name, '`"');

        // ADD and DROP of a primary key, foreign key or check
        if (preg_match("/^ADD\\s+(?:CONSTRAINT\\s+(?:($id)\\s+)?)?((?:PRIMARY\\s+KEY|FOREIGN\\s+KEY|CHECK)\\b.+)$/is", $operation, $m) === 1) {
            return $this->addConstraint($sql, $table, $m[1] !== '' && strcasecmp($m[1], 'CONSTRAINT') !== 0 ? $unquote($m[1]) : null, $m[2]);
        }
        if (preg_match('/^DROP\s+PRIMARY\s+KEY$/i', $operation) === 1) {
            return [(new SqliteConstraintChange($table, drop: 'PRIMARY'))->toStatement()];
        }
        if (preg_match("/^DROP\\s+(FOREIGN\\s+KEY|CONSTRAINT|CHECK)\\s+(IF\\s+EXISTS\\s+)?($id)$/i", $operation, $m) === 1) {
            // CONSTRAINT names a unique key as well
            return strcasecmp($m[1], 'CONSTRAINT') === 0 && $this->inspector->indexName($table, $unquote($m[3])) !== null && !$this->inspector->hasConstraint($table, $unquote($m[3]))
                ? $this->alterOperation($sql, $table, 'DROP INDEX ' . $m[3])
                : [(new SqliteConstraintChange($table, drop: $unquote($m[3]), ifExists: $m[2] !== ''))->toStatement()];
        }

        // ADD [UNIQUE|FULLTEXT|SPATIAL] {INDEX|KEY} [name] (columns), ADD [CONSTRAINT [name]] UNIQUE [KEY] [name] (columns)
        if (preg_match("/^ADD\\s+(?:CONSTRAINT\\s+(?:$id\\s+)?)?(UNIQUE|FULLTEXT|SPATIAL)?\\s*(?:INDEX|KEY)?\\s*($id)?\\s*(?:USING\\s+\\w+\\s*)?\\((.+)\\)(?:\\s+USING\\s+\\w+)?$/is", $operation, $m) === 1
            && preg_match('/^ADD\s+(?:CONSTRAINT\b|UNIQUE\b|FULLTEXT\b|SPATIAL\b|INDEX\b|KEY\b)/i', $operation) === 1) {
            $columns = $sub = [];
            foreach (StatementSplitter::list($m[3]) as $column) {
                if (preg_match("/^($id)\\s*(?:\\(\\s*(\\d+)\\s*\\))?(?:\\s+(?:ASC|DESC))?$/i", $column, $c) !== 1) {
                    throw new UnsupportedFeatureException($sql, 'sqlite', [\sprintf('The column "%s" of an index could not be read.', $column)]);
                }
                // SQLite indexes the text "x" where there is no column x, but not `x`
                $columns[] = '`' . str_replace('`', '``', $unquote($c[1])) . '`';
                $sub[] = ($c[2] ?? '') !== '' ? $c[2] : null;
            }
            $name = $m[2] !== '' && !preg_match('/^(?:INDEX|KEY)$/i', $m[2]) ? $unquote($m[2]) : $unquote($columns[0]);

            return $this->createIndex($table, $name, $columns, $sub, strcasecmp($m[1], 'UNIQUE') === 0);
        }

        // ADD [COLUMN] name definition [FIRST | AFTER col]
        if (preg_match("/^ADD\\s+(?:COLUMN\\s+)?(?!\\()($id)\\s+(.+?)(?:\\s+(?:FIRST|AFTER\\s+$id))?$/is", $operation, $m) === 1) {
            $field = $this->columnDefinition($unquote($m[1]), $m[2]);
            $definition = $this->buildColumnDef($field, null);
            // MySQL gives the rows a column has the zero of its type.
            if (self::isNotNull($field) && !$field->options?->has('DEFAULT')) {
                $definition .= ' DEFAULT ' . self::zeroOf($this->buildMySQLTypeString($field));
            }

            return [
                \sprintf('ALTER TABLE %s ADD COLUMN %s', $quoted, $definition),
                $this->buildCacheInsert($table, $unquote($m[1]), $this->buildMySQLTypeString($field)),
                ...$this->comment($table, $unquote($m[1]), $field->options),
            ];
        }

        // DROP {INDEX|KEY} name
        if (preg_match("/^DROP\\s+(?:INDEX|KEY)\\s+($id)$/i", $operation, $m) === 1) {
            $index = $this->inspector->indexName($table, $unquote($m[1])) ?? $table . '__' . $unquote($m[1]);

            return [
                'DROP INDEX IF EXISTS ' . self::quoteId($index),
                \sprintf('DELETE FROM _mysql_data_types_cache WHERE "table" = \'#index\' AND column_or_index = %s', SqliteQueryTranslator::quoteLiteral($index)),
            ];
        }

        // DROP [COLUMN] name
        if (preg_match("/^DROP\\s+(?:COLUMN\\s+)?($id)$/i", $operation, $m) === 1) {
            // MySQL takes the column out of its indexes, and drops those of no other column
            $statements = [];
            foreach ($this->inspector->indexesOf($table, $unquote($m[1])) as $index => $sql) {
                $statements[] = 'DROP INDEX IF EXISTS ' . self::quoteId($index);
                if ($sql !== null) {
                    $statements[] = $sql;
                }
            }

            $statements[] = \sprintf('ALTER TABLE %s DROP COLUMN %s', $quoted, self::quoteId($unquote($m[1])));
            $forget = \sprintf('DELETE FROM _mysql_data_types_cache WHERE "table" = %s AND column_or_index = %s', SqliteQueryTranslator::quoteLiteral($table), SqliteQueryTranslator::quoteLiteral($unquote($m[1])));

            // The indexes stay when the column cannot be dropped. The driver runs a script as one, and the last of it in any case.
            return \count($statements) === 1
                ? [...$statements, $forget]
                : [SqliteDriver::scriptMarker() . ' ' . implode(";\n", [...$statements, \sprintf('%s AND NOT EXISTS (SELECT 1 FROM pragma_table_info(%s) WHERE name = %s)', $forget, SqliteQueryTranslator::quoteLiteral($table), SqliteQueryTranslator::quoteLiteral($unquote($m[1])))])];
        }

        // CHANGE [COLUMN] old new definition, MODIFY [COLUMN] name definition
        if (preg_match("/^(?:CHANGE\\s+(?:COLUMN\\s+)?($id)\\s+|MODIFY\\s+(?:COLUMN\\s+)?)($id)\\s+(.+?)(?:\\s+(?:FIRST|AFTER\\s+$id))?$/is", $operation, $m) === 1) {
            $old = $unquote($m[1] !== '' ? $m[1] : $m[2]);
            $new = $unquote($m[2]);
            $field = $this->columnDefinition($new, $m[3]);
            $type = $this->buildMySQLTypeString($field);
            $statements = [(new SqliteColumnChange(
                $table,
                $new,
                definition: $this->buildColumnDef($field, $field->options?->has('AUTO_INCREMENT') ? $new : null),
                fill: self::isNotNull($field) ? self::zeroOf($type) : null,
                from: $old !== $new ? $old : null,
            ))->toStatement()];
            if ($old !== $new) {
                $statements[] = \sprintf('DELETE FROM _mysql_data_types_cache WHERE "table" = %s AND column_or_index = %s', SqliteQueryTranslator::quoteLiteral($table), SqliteQueryTranslator::quoteLiteral($old));
            }
            $statements[] = $this->buildCacheInsert($table, $new, $type);
            array_push($statements, ...$this->changeOnUpdate($table, $old, $new, $field));
            array_push($statements, ...$this->comment($table, $new, $field->options));

            return $statements;
        }

        // RENAME COLUMN a TO b
        if (preg_match("/^RENAME\\s+COLUMN\\s+($id)\\s+TO\\s+($id)$/i", $operation, $m) === 1) {
            return [
                \sprintf('ALTER TABLE %s RENAME COLUMN %s TO %s', $quoted, self::quoteId($unquote($m[1])), self::quoteId($unquote($m[2]))),
                \sprintf('UPDATE _mysql_data_types_cache SET column_or_index = %s WHERE "table" = %s AND column_or_index = %s', SqliteQueryTranslator::quoteLiteral($unquote($m[2])), SqliteQueryTranslator::quoteLiteral($table), SqliteQueryTranslator::quoteLiteral($unquote($m[1]))),
            ];
        }

        // RENAME [TO|AS] name
        if (preg_match("/^RENAME\\s+(?:TO\\s+|AS\\s+)?(?:$id\\s*\\.\\s*)?($id)$/i", $operation, $m) === 1) {
            return [
                \sprintf('ALTER TABLE %s RENAME TO %s', $quoted, self::quoteId($unquote($m[1]))),
                ...$this->renameCache($table, $unquote($m[1])),
            ];
        }

        // AUTO_INCREMENT = n
        if (preg_match('/^AUTO_INCREMENT\s*=?\s*(\d+)$/i', $operation, $m) === 1) {
            return $this->autoIncrementFrom($table, (int) $m[1]);
        }

        // ALTER [COLUMN] name SET DEFAULT value, ALTER [COLUMN] name DROP DEFAULT
        if (preg_match("/^ALTER\\s+(?:COLUMN\\s+)?($id)\\s+(?:SET\\s+DEFAULT\\s+(.+)|DROP\\s+DEFAULT)$/is", $operation, $m) === 1) {
            return [(new SqliteColumnChange($table, $unquote($m[1]), default: isset($m[2]) ? self::defaultOf($m[2]) : null))->toStatement()];
        }

        if (preg_match("/^COMMENT\\s*=?\\s*('.*')$/is", $operation, $m) === 1) {
            return [$this->commentStatement($table, '', MySQLStringLiteral::decode($m[1]))];
        }

        // What SQLite has no equivalent for, and which changes no data:
        // the engine, the character set.
        if (preg_match('/^(?:ENGINE|(?:DEFAULT\s+)?(?:CHARACTER\s+SET|CHARSET|COLLATE)|CONVERT\s+TO|COMMENT|ROW_FORMAT|ALGORITHM|LOCK|FORCE|ORDER\s+BY|(?:ENABLE|DISABLE)\s+KEYS)\b/i', $operation) === 1) {
            return [];
        }

        throw new UnsupportedFeatureException($sql, 'sqlite', [\sprintf('ALTER TABLE ... %s is not supported on SQLite.', $operation)]);
    }

    /**
     * Gives a changed column its trigger of ON UPDATE CURRENT_TIMESTAMP, and
     * takes away the one it had.
     *
     * @return list<string>
     */
    private function changeOnUpdate(string $table, string $old, string $new, \PhpMyAdmin\SqlParser\Components\CreateDefinition $field): array
    {
        $statements = $this->inspector->hasTrigger(self::onUpdateTrigger($table, $old)) ? ['DROP TRIGGER ' . self::quoteId(self::onUpdateTrigger($table, $old))] : [];

        return self::isUpdatedToNow($field) ? [...$statements, $this->buildOnUpdateTrigger($table, $new)] : $statements;
    }

    /**
     * SQLite deletes the rows of a table that is dropped, and with them those
     * that refer to them. MySQL refuses it.
     *
     * @param list<string> $dropped the tables that go along with it
     */
    public function assertNotReferenced(string $table, array $dropped): void
    {
        $others = array_diff($this->inspector->referencedBy($table), array_map(strtolower(...), $dropped));
        if ($others !== []) {
            throw new DriverException(\sprintf("Cannot drop or truncate the table '%s': a foreign key of the table '%s' refers to it.", $table, reset($others)));
        }
    }

    /**
     * Reads `name definition` as CREATE TABLE reads it.
     */
    private function columnDefinition(string $name, string $definition): \PhpMyAdmin\SqlParser\Components\CreateDefinition
    {
        $parser = new Parser(\sprintf('CREATE TABLE _t (`%s` %s)', str_replace('`', '``', $name), self::withoutSigned($definition)));
        $stmt = $parser->statements[0] ?? null;
        $fields = $stmt instanceof CreateStatement && \is_array($stmt->fields) ? $stmt->fields : [];
        if (!isset($fields[0]) || $fields[0]->type === null) {
            throw new ParserFailureException($definition, 'sqlite', ['The definition of the column could not be read.']);
        }

        return $fields[0];
    }

    /**
     * TRUNCATE TABLE → DELETE FROM + reset AUTOINCREMENT counter.
     *
     * MySQL TRUNCATE resets AUTO_INCREMENT to 1. SQLite's DELETE FROM
     * does not reset the AUTOINCREMENT counter, so we also delete
     * from sqlite_sequence to achieve MySQL-compatible behavior.
     *
     * @return list<string>
     */
    public function truncate(TruncateStatement $stmt): array
    {
        if ($stmt->table === null) {
            return [];
        }

        $name = $stmt->table->table ?? '';
        $this->assertNotReferenced($name, [$name]);
        $quoted = '"' . str_replace('"', '""', $name) . '"';

        return [
            'DELETE FROM ' . $quoted,
            "DELETE FROM sqlite_sequence WHERE name = '" . str_replace("'", "''", $name) . "'",
        ];
    }

    private static function quoteId(string $identifier): string
    {
        return SqliteTableDefinition::quote($identifier);
    }
}
