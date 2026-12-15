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

use PhpMyAdmin\SqlParser\Components\CreateDefinition;
use PhpMyAdmin\SqlParser\Components\Expression;
use PhpMyAdmin\SqlParser\Components\Key;
use PhpMyAdmin\SqlParser\Lexer;
use PhpMyAdmin\SqlParser\Parser;
use PhpMyAdmin\SqlParser\Statements\CreateStatement;
use PhpMyAdmin\SqlParser\TokenType;
use WPPack\Component\Database\Bridge\PostgreSQL\Translator\PostgreSQLQueryTranslator;
use WPPack\Component\Database\Bridge\PostgreSQL\TypeMapper\PostgreSQLTypeMapper;
use WPPack\Component\Database\Driver\DriverInterface;
use WPPack\Component\Database\Exception\UnsupportedFeatureException;

/**
 * Translates MySQL schema statements to the DDL Aurora DSQL accepts.
 *
 * DSQL runs one DDL statement per transaction, builds every index
 * asynchronously and takes most ALTER TABLE actions, but no type change and
 * no new NOT NULL on an existing table. Each returned statement is meant to
 * run on its own, in order.
 *
 * Index names are unique per schema in PostgreSQL and per table in MySQL
 * (`meta_key` exists on four WordPress tables), so indexes are named
 * `<table>_<key>`; SHOW INDEX takes the prefix off again.
 */
final class AuroraDSQLSchemaTranslator
{
    private const IDENTIFIER = '(?:`[^`]+`|"[^"]+"|[\w$]+)';

    /** Longest identifier PostgreSQL keeps, in bytes. */
    private const MAX_IDENTIFIER_LENGTH = 63;

    /** A CHECK constraint of a table, with its name and its expression. */
    private const CHECK = '(?:CONSTRAINT\s+(?:(' . self::IDENTIFIER . ')\s+)?)?CHECK\s*(\(.+\))(\s*(?:NOT\s+)?ENFORCED)?$';

    private const NO_TABLE_AS_SELECT = 'Aurora DSQL does not support CREATE TABLE ... AS SELECT. Create the table, then INSERT ... SELECT.';

    private const TYPE_CHANGE_GUIDANCE = 'Aurora DSQL cannot change the type of a column. '
        . 'Add a column of the new type, copy the values, drop the old column and rename the new one.';

    private readonly PostgreSQLQueryTranslator $expressions;

    /**
     * @param int $identityCache CACHE of AUTO_INCREMENT columns: 1 keeps IDs in
     *                           insertion order, 65536 or more scales concurrent
     *                           inserts at the cost of gaps and ordering
     */
    public function __construct(
        private readonly ?DriverInterface $driver = null,
        private readonly int $identityCache = 1,
    ) {
        if ($identityCache !== 1 && $identityCache < 65536) {
            throw new \InvalidArgumentException('The identity cache of Aurora DSQL must be 1 or at least 65536.');
        }

        $this->expressions = new PostgreSQLQueryTranslator();
    }

    /**
     * @return list<string>|null the statements to run, or null when $sql is
     *                           not a schema statement this class handles
     */
    public function translate(string $sql): ?array
    {
        $sql = rtrim(trim($sql), "; \t\r\n");

        return match (true) {
            preg_match('/^CREATE\s+TABLE\b/i', $sql) === 1 => $this->createTable($sql),
            preg_match('/^ALTER\s+(?:IGNORE\s+)?TABLE\b/i', $sql) === 1 => $this->alterTable($sql),
            preg_match('/^RENAME\s+TABLE\b/i', $sql) === 1 => $this->renameTables($sql),
            preg_match('/^CREATE\b(?:(?!\bAS\b|\().)*\bVIEW\b/is', $sql) === 1 => $this->createView($sql),
            preg_match('/^CREATE\s+(?:(?:UNIQUE|FULLTEXT|SPATIAL)\s+)?INDEX\b/i', $sql) === 1 => $this->createIndex($sql),
            preg_match('/^DROP\s+INDEX\b.*\bON\b/is', $sql) === 1 => $this->dropIndex($sql),
            preg_match('/^TRUNCATE\b/i', $sql) === 1 => $this->truncate($sql),
            preg_match('/^SHOW\s+(?:INDEX|INDEXES|KEYS)\b/i', $sql) === 1 => $this->showIndex($sql),
            default => null,
        };
    }

    // ── CREATE TABLE ──

    /**
     * @return list<string>
     */
    private function createTable(string $sql): array
    {
        [$definitions, $checks, $parsable] = $this->tableDefinitions($sql);
        $stmt = (new Parser($parsable))->statements[0] ?? null;

        if (!$stmt instanceof CreateStatement || $stmt->name?->table === null) {
            throw $this->unsupported($sql, 'This CREATE TABLE statement could not be parsed.');
        }

        $table = $stmt->name->table;
        $create = 'CREATE TABLE ' . ($stmt->options?->has('IF NOT EXISTS') ? 'IF NOT EXISTS ' : '') . $this->quote($table);

        if ($stmt->like?->table !== null) {
            return [\sprintf('%s (LIKE %s INCLUDING ALL)', $create, $this->quote($stmt->like->table))];
        }

        if ($definitions === []) {
            throw $this->unsupported($sql, self::NO_TABLE_AS_SELECT);
        }

        // One at a time: the parser skips what it does not know, which must not
        // cost a table its primary key.
        $fields = array_map(fn(string $definition): CreateDefinition => $this->definition($sql, $definition), $definitions);

        $types = [];
        foreach ($fields as $field) {
            if ($field->type !== null && $field->name !== null) {
                $types[$field->name] = strtoupper((string) $field->type->name);
            }
        }

        $parts = [];
        $indexes = [];
        $indexedColumns = [];
        $foreignKeys = [];

        foreach ($fields as $position => $field) {
            if ($field->type !== null) {
                $parts[] = $this->columnDefinition($sql, $field);
            } elseif ($field->key === null) {
                throw $this->unsupported($sql, 'A table constraint could not be parsed.');
            } elseif ($field->key->type === 'PRIMARY KEY') {
                $parts[] = \sprintf('PRIMARY KEY (%s)', $this->columnList($field->key));
                $indexedColumns[] = $field->key->columns[0]['name'] ?? null;
            } elseif ($field->key->type === 'FOREIGN KEY') {
                $name = $field->name ?? $field->key->name;
                $parts[] = ($name !== null ? 'CONSTRAINT ' . $this->quote($name) . ' ' : '') . $this->foreignKey($sql, $field);
                $foreignKeys[] = $field->key;
            } else {
                $indexedColumns[] = $field->key->columns[0]['name'] ?? null;

                if ($this->isUnique($field->key)
                    && !$this->needsPrefixExpression($field->key, $types)
                    && !$this->hasExpression($definitions[$position])) {
                    // Inline, so that it exists before the first INSERT ...
                    // ON CONFLICT; an index of its own is built in the
                    // background.
                    $parts[] = \sprintf(
                        'CONSTRAINT %s UNIQUE (%s)',
                        $this->quote($this->indexName($table, $this->keyName($field))),
                        $this->columnList($field->key),
                    );
                } else {
                    $indexes = [...$indexes, ...$this->keyIndex($sql, $table, $field, $definitions[$position], $types)];
                }
            }
        }

        // MySQL indexes the columns of a foreign key when nothing else does.
        foreach ($foreignKeys as $key) {
            $first = $key->columns[0]['name'] ?? null;
            if ($first !== null && !\in_array($first, $indexedColumns, true)) {
                $indexes[] = $this->indexStatement($table, $first, $this->columnList($key));
                $indexedColumns[] = $first;
            }
        }

        return [\sprintf('%s (%s)', $create, implode(', ', [...$parts, ...$checks])), ...$indexes];
    }

    /**
     * The definitions between the parentheses of CREATE TABLE. CHECK
     * constraints are taken out, because the parser drops them together with
     * the definitions that follow.
     *
     * @return array{list<string>, list<string>, string} the other definitions, the translated
     *                                                   constraints and the statement without them
     */
    private function tableDefinitions(string $sql): array
    {
        $head = $body = $tail = '';
        $depth = 0;
        $closed = false;

        foreach ((new Lexer($sql))->list->tokens as $token) {
            if ($token->type === TokenType::Comment || $token->type === TokenType::Delimiter) {
                continue;
            }

            $isOperator = $token->type === TokenType::Operator;
            if ($isOperator && $token->token === ')' && --$depth === 0 && !$closed) {
                $closed = true;
            }

            if ($closed && $token->type === TokenType::Keyword && $token->keyword === 'SELECT') {
                throw $this->unsupported($sql, self::NO_TABLE_AS_SELECT);
            }

            if ($closed) {
                $tail .= $token->token;
            } elseif ($depth > 0) {
                $body .= $token->token;
            } else {
                $head .= $token->token;
            }

            if ($isOperator && $token->token === '(') {
                ++$depth;
            }
        }

        if (!$closed) {
            return [[], [], $sql];
        }

        $definitions = $checks = [];
        foreach ($this->split($body) as $definition) {
            if (preg_match('/^' . self::CHECK . '/is', $definition, $m) !== 1) {
                $definitions[] = $definition;
            } elseif (stripos($m[3] ?? '', 'NOT') === false) {
                $checks[] = ($m[1] !== '' ? 'CONSTRAINT ' . $this->quote($this->unquote($m[1])) . ' ' : '')
                    . 'CHECK ' . $this->expression($sql, $m[2]);
            }
        }

        return [$definitions, $checks, $head . implode(', ', $definitions) . $tail];
    }

    private function columnDefinition(string $sql, CreateDefinition $field): string
    {
        $options = $field->options;

        if ($options?->has('AUTO_INCREMENT')) {
            // DSQL has identity on bigint only, with an explicit CACHE.
            $parts = [
                $this->quote((string) $field->name),
                \sprintf('BIGINT GENERATED BY DEFAULT AS IDENTITY (CACHE %d)', $this->identityCache),
            ];
        } else {
            $parts = [$this->quote((string) $field->name), $this->columnType($field)];

            if ($options?->has('NOT NULL')) {
                $parts[] = 'NOT NULL';
            }

            $default = $this->defaultExpression($field);
            $generated = $this->option($field, 'AS');
            if ($generated !== null) {
                // DSQL stores every generated column; a VIRTUAL one reads the same.
                $parts[] = \sprintf('GENERATED ALWAYS AS %s STORED', $this->expression($sql, $generated));
            } elseif ($default !== null) {
                $parts[] = 'DEFAULT ' . $default;
            }
        }

        $check = $this->option($field, 'CHECK');
        if ($check !== null) {
            $parts[] = 'CHECK ' . $this->expression($sql, $check);
        }

        if ($options?->has('PRIMARY KEY')) {
            $parts[] = 'PRIMARY KEY';
        } elseif ($options?->has('UNIQUE') || $options?->has('UNIQUE KEY')) {
            $parts[] = 'UNIQUE';
        }

        return implode(' ', $parts);
    }

    private function columnType(CreateDefinition $field): string
    {
        $name = strtoupper((string) $field->type?->name);
        $type = PostgreSQLTypeMapper::fromMySQLType($name);
        $parameters = $field->type->parameters ?? [];

        if ($parameters !== [] && \in_array($name, ['VARCHAR', 'CHAR', 'DECIMAL', 'NUMERIC'], true)) {
            $type .= '(' . implode(', ', $parameters) . ')';
        }

        return $type;
    }

    private function defaultExpression(CreateDefinition $field): ?string
    {
        $expression = $this->option($field, 'DEFAULT');

        if ($expression === null) {
            return null;
        }

        // MySQL also quotes strings with "; here that is an identifier.
        if (preg_match('/^"(.*)"$/s', $expression, $m)) {
            $expression = "'" . str_replace(['""', "'"], ['"', "''"], $m[1]) . "'";
        }

        return str_replace(
            ["'0000-00-00 00:00:00'", "'0000-00-00'"],
            ["'0001-01-01 00:00:00'", "'0001-01-01'"],
            $expression,
        );
    }

    private function option(CreateDefinition $field, string $name): ?string
    {
        $value = $field->options?->get($name, true);
        $expression = $value instanceof Expression ? (string) $value->expr : '';

        return $expression === '' ? null : $expression;
    }

    /**
     * Translates an expression in parentheses. DSQL itself checks that the
     * functions of an index or generated column are immutable.
     */
    private function expression(string $sql, string $expression): string
    {
        $query = 'SELECT ';
        foreach ((new Lexer($expression))->list->tokens as $token) {
            // MySQL also quotes strings with "; here that is an identifier.
            $query .= $token->type === TokenType::String && str_starts_with($token->token, '"')
                ? $this->literal((string) $token->value)
                : $token->token;
        }

        $translated = $this->expressions->translate($query);
        if (\count($translated) !== 1 || !str_starts_with($translated[0], 'SELECT (')) {
            throw $this->unsupported($sql, \sprintf('The expression "%s" could not be translated.', $expression));
        }

        return substr($translated[0], \strlen('SELECT '));
    }

    private function foreignKey(string $sql, CreateDefinition $field): string
    {
        $target = $field->references?->table?->table;
        if ($field->key === null || $target === null) {
            throw $this->unsupported($sql, 'The referenced table of a foreign key could not be parsed.');
        }

        $columns = implode(', ', array_map($this->quote(...), $field->references->columns ?? []));
        $actions = $field->references->options?->build() ?? '';

        return rtrim(\sprintf(
            'FOREIGN KEY (%s) REFERENCES %s%s %s',
            $this->columnList($field->key),
            $this->quote($target),
            $columns !== '' ? ' (' . $columns . ')' : '',
            $actions,
        ));
    }

    // ── Indexes ──

    /**
     * @param array<string, string> $types upper-case MySQL types by column,
     *                                     as far as they are known
     *
     * @return list<string>
     */
    private function keyIndex(string $sql, string $table, CreateDefinition $field, string $definition, array $types = []): array
    {
        $key = $field->key;

        // A full-text index is of no use without MATCH ... AGAINST, which the
        // PostgreSQL translator refuses, and a plain index on its columns
        // would reject rows with keys over 1 KiB.
        if ($key === null || preg_match('/^(?:FULLTEXT|SPATIAL)/', (string) $key->type)) {
            return [];
        }

        if ($this->hasExpression($definition)) {
            $columns = array_map(
                fn(string $part): string => $this->keyPart($sql, $part, $types),
                $this->keyParts($definition),
            );
        } else {
            $columns = array_map(fn(array $column): string => $this->keyColumn($column, $types), $key->columns);
        }

        if ($columns === []) {
            throw $this->unsupported($sql, 'The columns of a key could not be parsed.');
        }

        return [$this->indexStatement($table, $this->keyName($field), implode(', ', $columns), $this->isUnique($key))];
    }

    /**
     * @param array{name?: string, length?: int, order?: string} $column
     * @param array<string, string> $types
     */
    private function keyColumn(array $column, array $types): string
    {
        return $this->isPrefixOfText($column, $types)
            ? \sprintf('left(%s, %d)', $this->quote($column['name'] ?? ''), $column['length'] ?? 0)
            : $this->quote($column['name'] ?? '');
    }

    /**
     * One part of a key that the parser cannot read as a whole, because
     * another part, or this one, is an expression.
     *
     * @param array<string, string> $types
     */
    private function keyPart(string $sql, string $part, array $types): string
    {
        $part = (string) preg_replace('/\s+(?:ASC|DESC)$/i', '', $part);

        if (str_starts_with($part, '(')) {
            return $this->expression($sql, $part);
        }

        if (!preg_match('/^(' . self::IDENTIFIER . ')\s*(?:\(\s*(\d+)\s*\))?$/', $part, $m)) {
            throw $this->unsupported($sql, \sprintf('The key part "%s" could not be parsed.', $part));
        }

        $column = ['name' => $this->unquote($m[1])];
        if (isset($m[2])) {
            $column['length'] = (int) $m[2];
        }

        return $this->keyColumn($column, $types);
    }

    private function hasExpression(string $definition): bool
    {
        foreach ($this->keyParts($definition) as $part) {
            if (str_starts_with($part, '(')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string> what stands between the outer parentheses of a key
     */
    private function keyParts(string $definition): array
    {
        return preg_match('/^(?:`[^`]*`|"[^"]*"|[^(`"])*\((.+)\)/s', $definition, $m) ? $this->split($m[1]) : [];
    }

    private function indexStatement(string $table, string $key, string $columns, bool $unique = false): string
    {
        return \sprintf(
            'CREATE %sINDEX ASYNC IF NOT EXISTS %s ON %s (%s)',
            $unique ? 'UNIQUE ' : '',
            $this->quote($this->indexName($table, $key)),
            $this->quote($table),
            $columns,
        );
    }

    /**
     * @return list<string>
     */
    private function createIndex(string $sql): array
    {
        // DSQL's own form, which MySQL does not have.
        if (preg_match('/^CREATE\s+(?:UNIQUE\s+)?INDEX\s+ASYNC\b/i', $sql)) {
            return [$sql];
        }

        $pattern = '/^CREATE\s+(?:(UNIQUE|FULLTEXT|SPATIAL)\s+)?INDEX\s+(?:IF\s+NOT\s+EXISTS\s+)?(' . self::IDENTIFIER . ')'
            . '\s+(?:USING\s+\w+\s+)?ON\s+(' . self::IDENTIFIER . ')\s*(\(.*\))(?:\s+USING\s+\w+)?$/is';

        if (!preg_match($pattern, $sql, $m)) {
            throw $this->unsupported($sql, 'This CREATE INDEX statement could not be parsed.');
        }

        $definition = $m[1] . ' INDEX ' . $m[2] . ' ' . $m[4];

        return $this->keyIndex($sql, $this->unquote($m[3]), $this->definition($sql, $definition), $definition);
    }

    /**
     * @return list<string>
     */
    private function dropIndex(string $sql): array
    {
        if (!preg_match('/^DROP\s+INDEX\s+(?:IF\s+EXISTS\s+)?(' . self::IDENTIFIER . ')\s+ON\s+(' . self::IDENTIFIER . ')/i', $sql, $m)) {
            throw $this->unsupported($sql, 'This DROP INDEX statement could not be parsed.');
        }

        return $this->dropKey($this->unquote($m[2]), $this->unquote($m[1]));
    }

    /**
     * A MySQL key is a constraint when CREATE TABLE declared it UNIQUE, and an
     * index otherwise.
     *
     * @return list<string>
     */
    private function dropKey(string $table, string $key): array
    {
        $name = $this->quote($this->indexName($table, $key));

        return [
            \sprintf('ALTER TABLE %s DROP CONSTRAINT IF EXISTS %s', $this->quote($table), $name),
            'DROP INDEX IF EXISTS ' . $name,
        ];
    }

    /**
     * SHOW INDEX in the shape dbDelta() reads. A primary key on DSQL includes
     * every other column, so only the key columns are listed.
     *
     * @return list<string>
     */
    private function showIndex(string $sql): array
    {
        if (!preg_match('/^SHOW\s+(?:INDEX|INDEXES|KEYS)\s+(?:FROM|IN)\s+(' . self::IDENTIFIER . ')(?:\s+WHERE\s+`?Key_name`?\s*=\s*([\'"])([^\'"]+)\2)?$/i', $sql, $m)) {
            throw $this->unsupported($sql, 'SHOW INDEX is translated with no condition or with WHERE Key_name = \'...\' only.');
        }

        $query = \sprintf(
            <<<'SQL'
                SELECT t.relname AS "Table", CASE WHEN i.indisunique THEN 0 ELSE 1 END AS "Non_unique",
                CASE WHEN i.indisprimary THEN 'PRIMARY'
                WHEN starts_with(c.relname::text, t.relname::text || '_') THEN substr(c.relname::text, length(t.relname::text) + 2)
                ELSE c.relname::text END AS "Key_name",
                k.ord AS "Seq_in_index",
                COALESCE(a.attname::text, substring(pg_get_indexdef(i.indexrelid, k.ord, true) from '\("?([^",]+)"?, \d+\)$')) AS "Column_name",
                'A' AS "Collation", 0 AS "Cardinality",
                substring(pg_get_indexdef(i.indexrelid, k.ord, true) from ', (\d+)\)$') AS "Sub_part",
                NULL AS "Packed", CASE WHEN a.attnotnull THEN '' ELSE 'YES' END AS "Null",
                'BTREE' AS "Index_type", '' AS "Comment", '' AS "Index_comment", 'YES' AS "Visible", NULL AS "Expression"
                FROM pg_index i
                JOIN pg_class t ON t.oid = i.indrelid
                JOIN pg_class c ON c.oid = i.indexrelid
                CROSS JOIN LATERAL generate_series(1, i.indnkeyatts::int) AS k(ord)
                LEFT JOIN pg_attribute a ON a.attrelid = t.oid AND a.attnum = i.indkey[k.ord - 1]
                WHERE t.relname = %s AND t.relnamespace = (SELECT oid FROM pg_namespace WHERE nspname = current_schema())
                ORDER BY i.indisprimary DESC, c.relname, k.ord
                SQL,
            $this->literal($this->unquote($m[1])),
        );

        return isset($m[3])
            ? [\sprintf('SELECT * FROM (%s) AS indexes WHERE "Key_name" = %s', $query, $this->literal($m[3]))]
            : [$query];
    }

    // ── ALTER TABLE ──

    /**
     * @return list<string>
     */
    private function alterTable(string $sql): array
    {
        // DSQL's own form, which MySQL does not have.
        if (preg_match('/^ALTER\s+TABLE\s+ASYNC\s+' . self::IDENTIFIER . '\s+VALIDATE\b/i', $sql)) {
            return [$sql];
        }

        if (!preg_match('/^ALTER\s+(?:IGNORE\s+)?TABLE\s+(?:IF\s+EXISTS\s+)?(?:' . self::IDENTIFIER . '\s*\.\s*)?(' . self::IDENTIFIER . ')\s+(.+)$/is', $sql, $m)) {
            throw $this->unsupported($sql, 'This ALTER TABLE statement could not be parsed.');
        }

        $table = $this->unquote($m[1]);
        $prefix = 'ALTER TABLE ' . $this->quote($table) . ' ';
        $statements = [];
        $actions = [];

        // Actions of ALTER TABLE itself go into one statement, and so apply
        // together; anything else is a statement of its own.
        foreach ($this->split($m[2]) as $clause) {
            [$clauseActions, $clauseStatements] = $this->alterClause($sql, $table, $clause);
            $actions = [...$actions, ...$clauseActions];

            if ($clauseStatements !== []) {
                if ($actions !== []) {
                    $statements[] = $prefix . implode(', ', $actions);
                    $actions = [];
                }
                $statements = [...$statements, ...$clauseStatements];
            }
        }

        if ($actions !== []) {
            $statements[] = $prefix . implode(', ', $actions);
        }

        return $statements;
    }

    /**
     * @return array{list<string>, list<string>} actions of ALTER TABLE, and statements to run after them
     */
    private function alterClause(string $sql, string $table, string $clause): array
    {
        $id = self::IDENTIFIER;
        $prefix = 'ALTER TABLE ' . $this->quote($table) . ' ';

        if (preg_match('/^ADD\s+(?:COLUMN\s+)?\((.+)\)$/is', $clause, $m)) {
            $actions = $statements = [];
            foreach ($this->split($m[1]) as $definition) {
                [$a, $s] = $this->alterClause($sql, $table, 'ADD ' . $definition);
                $actions = [...$actions, ...$a];
                $statements = [...$statements, ...$s];
            }

            return [$actions, $statements];
        }

        // DSQL's own form, which MySQL does not have.
        if (preg_match('/\bUSING\s+INDEX\s+' . $id . '$/i', $clause)) {
            return [[$clause], []];
        }

        // Actions of DSQL that MySQL has no statement for.
        if (preg_match("/^ALTER\s+(?:CONSTRAINT\s+$id\s|(?:COLUMN\s+)?$id\s+(?:DROP\s+(?:EXPRESSION|IDENTITY)|(?:ADD|SET)\s+GENERATED|SET\s+STORAGE|RESTART)\b)/i", $clause)) {
            return [[$clause], []];
        }

        if (preg_match('/^(?:RENAME\s+CONSTRAINT|SET\s+SCHEMA|OWNER\s+TO)\s/i', $clause)) {
            return [[], [$prefix . $clause]];
        }

        if (preg_match('/^ADD\s+' . self::CHECK . '/is', $clause, $m)) {
            return [[], stripos($m[3] ?? '', 'NOT') === false
                ? $this->addCheck($sql, $table, $m[2], $m[1] !== '' ? $this->unquote($m[1]) : null)
                : []];
        }

        if (preg_match('/^ADD\s+((?:CONSTRAINT|PRIMARY\s+KEY|UNIQUE|FULLTEXT|SPATIAL|INDEX|KEY|FOREIGN\s+KEY)\b.*)$/is', $clause, $m)) {
            return [[], $this->addKey($sql, $table, $this->definition($sql, $m[1]), $m[1])];
        }

        if (preg_match("/^ADD\s+(?:COLUMN\s+)?(IF\s+NOT\s+EXISTS\s+)?(.+?)(?:\s+FIRST|\s+AFTER\s+$id)?$/is", $clause, $m)) {
            return $this->addColumn($sql, $table, $this->definition($sql, $m[2]), $m[1] !== '');
        }

        if (preg_match('/^DROP\s+PRIMARY\s+KEY$/i', $clause)) {
            throw $this->unsupported($sql, 'Aurora DSQL cannot change the primary key of an existing table.');
        }

        if (preg_match("/^DROP\s+(?:INDEX|KEY)\s+(?:IF\s+EXISTS\s+)?($id)$/i", $clause, $m)) {
            return [[], $this->dropKey($table, $this->unquote($m[1]))];
        }

        if (preg_match("/^DROP\s+(?:FOREIGN\s+KEY|CONSTRAINT|CHECK)\s+(IF\s+EXISTS\s+)?($id)$/i", $clause, $m)) {
            return [['DROP CONSTRAINT ' . ($m[1] !== '' ? 'IF EXISTS ' : '') . $this->quote($this->unquote($m[2]))], []];
        }

        if (preg_match("/^DROP\s+(?:COLUMN\s+)?(IF\s+EXISTS\s+)?($id)(?:\s+(?:RESTRICT|CASCADE))?$/i", $clause, $m)) {
            return [['DROP COLUMN ' . ($m[1] !== '' ? 'IF EXISTS ' : '') . $this->quote($this->unquote($m[2]))], []];
        }

        if (preg_match("/^ALTER\s+(?:COLUMN\s+)?($id)\s+(SET\s+DEFAULT\s+.+|DROP\s+DEFAULT|DROP\s+NOT\s+NULL)$/is", $clause, $m)) {
            return [[\sprintf('ALTER COLUMN %s %s', $this->quote($this->unquote($m[1])), $m[2])], []];
        }

        if (preg_match("/^MODIFY\s+(?:COLUMN\s+)?(.+?)(?:\s+FIRST|\s+AFTER\s+$id)?$/is", $clause, $m)) {
            $definition = $this->definition($sql, $m[1]);

            return $this->changeColumn($sql, $table, (string) $definition->name, $definition);
        }

        if (preg_match("/^CHANGE\s+(?:COLUMN\s+)?($id)\s+(.+?)(?:\s+FIRST|\s+AFTER\s+$id)?$/is", $clause, $m)) {
            return $this->changeColumn($sql, $table, $this->unquote($m[1]), $this->definition($sql, $m[2]));
        }

        if (preg_match("/^RENAME\s+COLUMN\s+($id)\s+TO\s+($id)$/i", $clause, $m)) {
            return [[], [\sprintf('%sRENAME COLUMN %s TO %s', $prefix, $this->quote($this->unquote($m[1])), $this->quote($this->unquote($m[2])))]];
        }

        if (preg_match("/^RENAME\s+(?:INDEX|KEY)\s+($id)\s+TO\s+($id)$/i", $clause, $m)) {
            return [[], [\sprintf(
                'ALTER INDEX %s RENAME TO %s',
                $this->quote($this->indexName($table, $this->unquote($m[1]))),
                $this->quote($this->indexName($table, $this->unquote($m[2]))),
            )]];
        }

        if (preg_match("/^RENAME\s+(?:TO\s+|AS\s+)?($id)$/i", $clause, $m)) {
            return [[], [$prefix . 'RENAME TO ' . $this->quote($this->unquote($m[1]))]];
        }

        if (preg_match('/^AUTO_INCREMENT\s*=?\s*(\d+)$/i', $clause, $m)) {
            return [[], [$this->resetIdentity($table, max(1, (int) $m[1]))]];
        }

        // Storage options of MySQL, which have no counterpart.
        if (preg_match('/^(?:ENGINE|ROW_FORMAT|KEY_BLOCK_SIZE|COMMENT|CONVERT\s+TO|(?:DEFAULT\s+)?(?:CHARACTER\s+SET|CHARSET|COLLATE)|(?:DIS|EN)ABLE\s+KEYS)\b/i', $clause)) {
            return [[], []];
        }

        if (preg_match('/^ALTER\b.*\bTYPE\b/is', $clause)) {
            throw $this->unsupported($sql, self::TYPE_CHANGE_GUIDANCE);
        }

        throw $this->unsupported($sql, \sprintf('Aurora DSQL has no equivalent of "%s" on an existing table.', $clause));
    }

    /**
     * @return list<string>
     */
    private function addCheck(string $sql, string $table, string $expression, ?string $name = null): array
    {
        $name = $this->quote($name ?? $this->indexName($table, 'check_' . substr(sha1($expression), 0, 8)));

        return [
            \sprintf('ALTER TABLE %s ADD CONSTRAINT %s CHECK %s NOT VALID', $this->quote($table), $name, $this->expression($sql, $expression)),
            \sprintf('ALTER TABLE ASYNC %s VALIDATE CONSTRAINT %s', $this->quote($table), $name),
        ];
    }

    /**
     * @return list<string>
     */
    private function addKey(string $sql, string $table, CreateDefinition $field, string $definition): array
    {
        $key = $field->key;

        if ($key === null || $key->type === 'PRIMARY KEY') {
            throw $this->unsupported($sql, 'Aurora DSQL cannot add a primary key to an existing table.');
        }

        if ($key->type !== 'FOREIGN KEY') {
            return $this->keyIndex($sql, $table, $field, $definition);
        }

        $name = $this->quote($field->name ?? $key->name ?? $this->indexName($table, ($key->columns[0]['name'] ?? '') . '_fkey'));

        return [
            \sprintf('ALTER TABLE %s ADD CONSTRAINT %s %s NOT VALID', $this->quote($table), $name, $this->foreignKey($sql, $field)),
            \sprintf('ALTER TABLE ASYNC %s VALIDATE CONSTRAINT %s', $this->quote($table), $name),
        ];
    }

    /**
     * ADD COLUMN takes neither DEFAULT nor NOT NULL on DSQL: the default is
     * set by a second action of the same statement and written to the rows
     * that exist. NOT NULL is left out; DSQL cannot add it to a table.
     *
     * @return array{list<string>, list<string>}
     */
    private function addColumn(string $sql, string $table, CreateDefinition $field, bool $ifNotExists): array
    {
        $options = $field->options;

        if ($options?->has('AUTO_INCREMENT') || $options?->has('PRIMARY KEY')) {
            throw $this->unsupported($sql, 'Aurora DSQL cannot add an AUTO_INCREMENT or primary key column to an existing table.');
        }

        if ($this->option($field, 'AS') !== null) {
            throw $this->unsupported($sql, 'Aurora DSQL cannot add a generated column to an existing table.');
        }

        $name = (string) $field->name;
        $column = $this->quote($name);
        $actions = ['ADD COLUMN ' . ($ifNotExists ? 'IF NOT EXISTS ' : '') . $column . ' ' . $this->columnType($field)];
        $statements = [];

        $default = $this->defaultExpression($field);
        if ($default !== null && strtoupper($default) !== 'NULL') {
            $actions[] = \sprintf('ALTER COLUMN %s SET DEFAULT %s', $column, $default);
            $statements[] = \sprintf('UPDATE %s SET %s = %s WHERE %s IS NULL', $this->quote($table), $column, $default, $column);
        }

        if ($options?->has('UNIQUE') || $options?->has('UNIQUE KEY')) {
            $statements[] = $this->indexStatement($table, $name, $column, true);
        }

        $check = $this->option($field, 'CHECK');
        if ($check !== null) {
            $statements = [...$statements, ...$this->addCheck($sql, $table, $check)];
        }

        return [$actions, $statements];
    }

    /**
     * MODIFY and CHANGE restate the whole column, and dbDelta() sends them for
     * columns that only look different, so what differs is found by reading
     * the column: a rename, a new default and AUTO_INCREMENT are applied, a
     * new type is refused.
     *
     * @return array{list<string>, list<string>}
     */
    private function changeColumn(string $sql, string $table, string $from, CreateDefinition $field): array
    {
        $current = $this->readColumn($table, $from);
        $to = (string) $field->name;
        $type = $field->options?->has('AUTO_INCREMENT') ? 'BIGINT' : $this->columnType($field);

        if ($current === null || $current['type'] !== $this->canonicalType($type)) {
            throw $this->unsupported($sql, self::TYPE_CHANGE_GUIDANCE);
        }

        if ($this->option($field, 'AS') !== null || $this->option($field, 'CHECK') !== null) {
            throw $this->unsupported($sql, 'A column cannot be given an expression here. Add CHECK constraints with ADD CONSTRAINT.');
        }

        $column = $this->quote($from);
        $identity = (bool) $field->options?->has('AUTO_INCREMENT');
        $actions = $statements = [];

        if ($current['identity'] && !$identity) {
            $actions[] = \sprintf('ALTER COLUMN %s DROP IDENTITY', $column);
        }

        if ($identity && !$current['identity']) {
            if (!$current['notNull']) {
                throw $this->unsupported($sql, 'Aurora DSQL gives AUTO_INCREMENT to NOT NULL columns only, and cannot add NOT NULL to an existing one.');
            }

            if ($current['default'] !== null) {
                $actions[] = \sprintf('ALTER COLUMN %s DROP DEFAULT', $column);
            }
            $actions[] = \sprintf('ALTER COLUMN %s ADD GENERATED BY DEFAULT AS IDENTITY (CACHE %d)', $column, $this->identityCache);

            // As in MySQL, the next ID follows the highest one there is.
            $statements[] = \sprintf(
                'SELECT setval(pg_get_serial_sequence(%s, %s), COALESCE(MAX(%s), 0) + 1, false) FROM %s',
                $this->literal($this->quote($table)),
                $this->literal($from),
                $column,
                $this->quote($table),
            );
        } elseif (!$identity) {
            $default = $this->defaultExpression($field);
            $default = $default !== null && strtoupper($default) === 'NULL' ? null : $default;

            if ($this->canonicalDefault($default) !== $this->canonicalDefault($current['default'])) {
                $actions[] = \sprintf('ALTER COLUMN %s %s', $column, $default === null ? 'DROP DEFAULT' : 'SET DEFAULT ' . $default);
            }

            if ($current['notNull'] && !$field->options?->has('NOT NULL')) {
                $actions[] = \sprintf('ALTER COLUMN %s DROP NOT NULL', $column);
            }
        }

        if ($from !== $to) {
            $statements[] = \sprintf('ALTER TABLE %s RENAME COLUMN %s TO %s', $this->quote($table), $column, $this->quote($to));
        }

        return [$actions, $statements];
    }

    /**
     * @return array{type: string, default: ?string, notNull: bool, identity: bool}|null
     */
    private function readColumn(string $table, string $column): ?array
    {
        $row = $this->driver?->executeQuery(
            'SELECT format_type(a.atttypid, a.atttypmod) AS type, pg_get_expr(d.adbin, d.adrelid) AS "default", '
            . 'a.attnotnull::int AS not_null, (a.attidentity <> \'\')::int AS identity '
            . 'FROM pg_attribute a JOIN pg_class t ON t.oid = a.attrelid '
            . 'LEFT JOIN pg_attrdef d ON d.adrelid = a.attrelid AND d.adnum = a.attnum '
            . 'WHERE t.relnamespace = (SELECT oid FROM pg_namespace WHERE nspname = current_schema()) '
            . 'AND t.relname = ? AND a.attname = ? AND NOT a.attisdropped',
            [$table, $column],
        )->fetchAssociative();

        if (!\is_array($row)) {
            return null;
        }

        return [
            'type' => (string) $row['type'],
            'default' => $row['default'] === null ? null : (string) $row['default'],
            'notNull' => (bool) (int) $row['not_null'],
            'identity' => (bool) (int) $row['identity'],
        ];
    }

    /**
     * The name format_type() gives a type this class writes.
     */
    private function canonicalType(string $type): string
    {
        [$name, $parameters] = [...explode('(', $type, 2), ''];
        $parameters = str_replace(' ', '', $parameters);

        return match ($name) {
            'VARCHAR' => 'character varying',
            'CHAR' => 'character',
            'DECIMAL' => 'numeric',
            'TIMESTAMP' => 'timestamp without time zone',
            'TIME' => 'time without time zone',
            default => strtolower($name),
        } . ($parameters !== '' ? '(' . (\in_array($name, ['DECIMAL', 'NUMERIC'], true) && !str_contains($parameters, ',') ? rtrim($parameters, ')') . ',0)' : $parameters) : ($name === 'CHAR' ? '(1)' : ''));
    }

    private function canonicalDefault(?string $default): ?string
    {
        if ($default === null) {
            return null;
        }

        $default = (string) preg_replace('/::[a-z ]+(?:\(\d+(?:,\d+)?\))?$/i', '', $default);

        return strtoupper($default) === 'CURRENT_TIMESTAMP' ? 'CURRENT_TIMESTAMP' : trim($default, "'()");
    }

    // ── RENAME TABLE and CREATE VIEW ──

    /**
     * @return list<string>
     */
    private function renameTables(string $sql): array
    {
        $id = '(?:' . self::IDENTIFIER . '\s*\.\s*)?(' . self::IDENTIFIER . ')';

        return array_map(function (string $rename) use ($sql, $id): string {
            if (!preg_match("/^$id\s+TO\s+$id$/i", $rename, $m)) {
                throw $this->unsupported($sql, 'This RENAME TABLE statement could not be parsed.');
            }

            return \sprintf('ALTER TABLE %s RENAME TO %s', $this->quote($this->unquote($m[1])), $this->quote($this->unquote($m[2])));
        }, $this->split((string) preg_replace('/^RENAME\s+TABLE\s+/i', '', $sql)));
    }

    /**
     * Leaves out ALGORITHM and DEFINER, which DSQL does not have, and
     * translates the query.
     *
     * @return list<string>
     */
    private function createView(string $sql): array
    {
        $id = self::IDENTIFIER;
        $pattern = "/^CREATE\s+(OR\s+REPLACE\s+)?(?:ALGORITHM\s*=\s*\w+\s+)?(?:DEFINER\s*=\s*(?:(?:`[^`]*`|'[^']*'|[\w.%-]+)(?:@(?:`[^`]*`|'[^']*'|[\w.%-]+))?|CURRENT_USER\(\))\s+)?"
            . "(?:SQL\s+SECURITY\s+(DEFINER|INVOKER)\s+)?VIEW\s+((?:$id\s*\.\s*)?$id)\s*(\([^)]*\))?\s*AS\s+(.+?)(\s+WITH\s+(?:(?:CASCADED|LOCAL)\s+)?CHECK\s+OPTION)?$/is";

        // RECURSIVE and WITH (...) are PostgreSQL's own.
        if (!preg_match($pattern, $sql, $m)) {
            return [$sql];
        }

        $query = $this->expressions->translate($m[5]);
        if (\count($query) !== 1) {
            throw $this->unsupported($sql, 'The query of this view could not be translated.');
        }

        return [\sprintf(
            'CREATE %sVIEW %s%s%s AS %s%s',
            $m[1] !== '' ? 'OR REPLACE ' : '',
            str_replace('`', '"', $m[3]),
            $m[4] !== '' ? ' ' . str_replace('`', '"', $m[4]) : '',
            strcasecmp($m[2], 'INVOKER') === 0 ? ' WITH (security_invoker = true)' : '',
            $query[0],
            $m[6] ?? '',
        )];
    }

    // ── TRUNCATE and AUTO_INCREMENT ──

    /**
     * @return list<string>
     */
    private function truncate(string $sql): array
    {
        if (!preg_match('/^TRUNCATE\s+(?:TABLE\s+)?(?|`(\w{1,63})`|"(\w{1,63})"|(\w{1,63}))$/i', $sql, $m)) {
            throw $this->unsupported($sql, 'This TRUNCATE statement could not be parsed.');
        }

        return ['DELETE FROM ' . $this->quote($m[1]), $this->resetIdentity($m[1], 1)];
    }

    private function resetIdentity(string $table, int $next): string
    {
        return \sprintf(
            'SELECT setval(pg_get_serial_sequence(%s, column_name), %d, false) FROM information_schema.columns '
            . "WHERE table_schema = current_schema() AND table_name = %s AND is_identity = 'YES'",
            $this->literal($this->quote($table)),
            $next,
            $this->literal($table),
        );
    }

    // ── Helpers ──

    /**
     * Parses one column or key definition, as CREATE TABLE would hold it.
     */
    private function definition(string $sql, string $definition): CreateDefinition
    {
        $stmt = (new Parser('CREATE TABLE `t` (' . $definition . ')'))->statements[0] ?? null;
        $fields = $stmt instanceof CreateStatement && \is_array($stmt->fields) ? $stmt->fields : [];
        $field = $fields[0] ?? null;

        // What is left over of a key is an expression, which keyParts() reads.
        if ($field === null || ($field->type === null && $field->key === null) || ($field->key === null && \count($fields) > 1)) {
            throw $this->unsupported($sql, \sprintf('The definition "%s" could not be parsed.', $definition));
        }

        return $field;
    }

    /**
     * Splits at the commas outside parentheses, dropping comments.
     *
     * @return list<string>
     */
    private function split(string $list): array
    {
        $parts = [''];
        $depth = 0;

        foreach ((new Lexer($list))->list->tokens as $token) {
            if ($token->type === TokenType::Comment || $token->type === TokenType::Delimiter) {
                continue;
            }

            if ($token->type === TokenType::Operator) {
                $depth += match ($token->token) {
                    '(' => 1,
                    ')' => -1,
                    default => 0,
                };

                if ($token->token === ',' && $depth === 0) {
                    $parts[] = '';

                    continue;
                }
            }

            $parts[array_key_last($parts)] .= $token->token;
        }

        return array_values(array_filter(array_map('trim', $parts), static fn(string $part): bool => $part !== ''));
    }

    private function isUnique(Key $key): bool
    {
        return str_starts_with((string) $key->type, 'UNIQUE');
    }

    /**
     * @param array<string, string> $types
     */
    private function needsPrefixExpression(Key $key, array $types): bool
    {
        foreach ($key->columns as $column) {
            if ($this->isPrefixOfText($column, $types)) {
                return true;
            }
        }

        return false;
    }

    /**
     * `KEY k (column(191))` on a TEXT column: a DSQL key holds at most 1 KiB,
     * so the prefix is kept there. On a VARCHAR the column itself is indexed,
     * which equality conditions can use.
     *
     * @param array{name?: string, length?: int, order?: string} $column
     * @param array<string, string> $types
     */
    private function isPrefixOfText(array $column, array $types): bool
    {
        return isset($column['length']) && str_ends_with($types[$column['name'] ?? ''] ?? '', 'TEXT');
    }

    private function columnList(Key $key): string
    {
        return implode(', ', array_map(fn(array $column): string => $this->quote($column['name'] ?? ''), $key->columns));
    }

    private function keyName(CreateDefinition $field): string
    {
        return $field->key->name ?? $field->name ?? $field->key->columns[0]['name'] ?? 'functional_index';
    }

    private function indexName(string $table, string $key): string
    {
        $name = $table . '_' . $key;

        return \strlen($name) <= self::MAX_IDENTIFIER_LENGTH
            ? $name
            : substr($name, 0, self::MAX_IDENTIFIER_LENGTH - 9) . '_' . substr(sha1($name), 0, 8);
    }

    private function quote(string $identifier): string
    {
        return '"' . str_replace('"', '""', $identifier) . '"';
    }

    private function unquote(string $identifier): string
    {
        return trim($identifier, '`"');
    }

    private function literal(string $value): string
    {
        return "'" . str_replace("'", "''", $value) . "'";
    }

    private function unsupported(string $sql, string $reason): UnsupportedFeatureException
    {
        return new UnsupportedFeatureException($sql, 'dsql', [$reason . ' See ' . AuroraDSQLQueryTranslator::DOCUMENTATION_URL]);
    }
}
