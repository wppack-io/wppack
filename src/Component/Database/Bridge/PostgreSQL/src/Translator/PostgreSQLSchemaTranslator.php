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

namespace WPPack\Component\Database\Bridge\PostgreSQL\Translator;

use PhpMyAdmin\SqlParser\Components\CreateDefinition;
use PhpMyAdmin\SqlParser\Components\Expression;
use PhpMyAdmin\SqlParser\Components\Key;
use PhpMyAdmin\SqlParser\Lexer;
use PhpMyAdmin\SqlParser\Parser;
use PhpMyAdmin\SqlParser\Statements\CreateStatement;
use PhpMyAdmin\SqlParser\TokenType;
use WPPack\Component\Database\Bridge\PostgreSQL\TypeMapper\PostgreSQLTypeMapper;
use WPPack\Component\Database\Exception\UnsupportedFeatureException;
use WPPack\Component\Database\Sql\MySQLStringLiteral;
use WPPack\Component\Database\Translator\StatementSplitter;

/**
 * Translates MySQL schema statements to the DDL of PostgreSQL.
 *
 * Index names are unique per schema in PostgreSQL and per table in MySQL
 * (`meta_key` exists on four WordPress tables), so indexes are named
 * `<table>_<key>`; SHOW INDEX takes the prefix off again.
 *
 * What a table looks like now is read through TableInspector. Without a
 * driver behind it, MODIFY and CHANGE restate the whole column and indexes
 * keep their names when a table is renamed.
 *
 * @phpstan-import-type Column from TableInspector
 */
class PostgreSQLSchemaTranslator
{
    protected const IDENTIFIER = '(?:`[^`]+`|"[^"]+"|[\w$]+)';

    /** Longest identifier PostgreSQL keeps, in bytes. */
    private const MAX_IDENTIFIER_LENGTH = 63;

    /** A CHECK constraint of a table, with its name and its expression. */
    private const CHECK = '(?:CONSTRAINT\s+(?:(' . self::IDENTIFIER . ')\s+)?)?CHECK\s*(\(.+\))(\s*(?:NOT\s+)?ENFORCED)?$';

    /** The current time, as MySQL accepts it for DEFAULT and ON UPDATE. */
    private const NOW = '/^(?:CURRENT_TIMESTAMP|NOW|LOCALTIME|LOCALTIMESTAMP)\s*(?:\(\s*\d*\s*\))?$/i';

    /** The parser takes the NOT NULL of `DEFAULT 1 NOT NULL` for a part of the default. */
    private const NULLABILITY = '/\s+(NOT\s+)?NULL$/i';

    /**
     * @param PostgreSQLQueryTranslator $expressions translates queries and expressions inside the statements
     */
    public function __construct(
        private readonly PostgreSQLQueryTranslator $expressions,
        protected readonly TableInspector $inspector = new TableInspector(),
    ) {}

    /**
     * @return list<string>|null the statements to run, in order, or null when
     *                           $sql is not a schema statement this class handles
     */
    public function translate(string $sql): ?array
    {
        $sql = rtrim(trim($sql), "; \t\r\n");

        return match (true) {
            preg_match('/^CREATE\s+(?:TEMPORARY\s+)?TABLE\b/i', $sql) === 1 => $this->createTable($sql),
            preg_match('/^DROP\s+TEMPORARY\s+TABLE\b/i', $sql) === 1 => $this->dropTemporaryTable($sql),
            preg_match('/^ALTER\s+(?:IGNORE\s+)?TABLE\b/i', $sql) === 1 => $this->alterTable($sql),
            preg_match('/^RENAME\s+TABLE\b/i', $sql) === 1 => $this->renameTables($sql),
            preg_match('/^CREATE\b(?:(?!\bAS\b|\().)*\bVIEW\b/is', $sql) === 1 => $this->createView($sql),
            preg_match('/^CREATE\s+(?:(?:UNIQUE|FULLTEXT|SPATIAL)\s+)?INDEX\b/i', $sql) === 1 => $this->createIndex($sql),
            preg_match('/^DROP\s+INDEX\b.*\bON\b/is', $sql) === 1 => $this->dropIndex($sql),
            preg_match('/^TRUNCATE\b/i', $sql) === 1 => $this->truncate($sql),
            default => null,
        };
    }

    // ── CREATE TABLE ──

    /**
     * @return list<string>
     */
    private function createTable(string $sql): array
    {
        $id = self::IDENTIFIER;
        if (preg_match("/^(CREATE\s+(?:TEMPORARY\s+)?TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?)(?:$id\s*\.\s*)?($id)\s+"
            . '(?:(?:(?:DEFAULT\s+)?\w+(?:\s+SET)?\s*=\s*\w+|IGNORE|REPLACE)\s+)*(?:AS\s+)?(\(?\s*(?:SELECT|WITH)\b.+)$/is', $sql, $m)) {
            return $this->createTableAs($sql, preg_replace('/\s+/', ' ', $m[1]) . $this->quote($this->unquote($m[2])), $m[3]);
        }

        [$definitions, $checks, $parsable] = $this->tableDefinitions($sql);
        $stmt = (new Parser($parsable))->statements[0] ?? null;

        if (!$stmt instanceof CreateStatement || $stmt->name?->table === null) {
            throw $this->unsupported($sql, 'This CREATE TABLE statement could not be parsed.');
        }

        $table = $stmt->name->table;
        // Its columns may have been renamed since, and there would be none for the indexes
        if ($stmt->options?->has('IF NOT EXISTS') && !$stmt->options->has('TEMPORARY') && $this->inspector->columns($table) !== []) {
            return [];
        }
        $create = 'CREATE ' . ($stmt->options?->has('TEMPORARY') ? 'TEMPORARY ' : '') . 'TABLE ' . ($stmt->options?->has('IF NOT EXISTS') ? 'IF NOT EXISTS ' : '') . $this->quote($table);

        if ($stmt->like?->table !== null) {
            return $this->createTableLike($create, $table, $stmt->like->table, !$stmt->options?->has('IF NOT EXISTS'));
        }

        if ($definitions === []) {
            throw $this->unsupported($sql, 'This CREATE TABLE statement has no columns.');
        }

        // One at a time: the parser skips what it does not know, which must not
        // cost a table its primary key.
        $fields = array_map(fn(string $definition): CreateDefinition => $this->definition($sql, $definition), $definitions);

        $types = [];
        foreach ($fields as $field) {
            if ($field->type !== null && $field->name !== null) {
                $types[$field->name] = strtoupper((string) $field->type->name) . (isset($field->type->parameters[0]) ? '(' . $field->type->parameters[0] . ')' : '');
            }
        }

        $parts = [];
        $indexes = [];
        $indexedColumns = [];
        $foreignKeys = [];
        $triggers = [];

        foreach ($fields as $position => $field) {
            if ($field->type !== null) {
                $parts[] = $this->columnDefinition($sql, $table, $field);
                $triggers = [...$triggers, ...$this->updateTrigger($table, $field)];
            } elseif ($field->key === null) {
                throw $this->unsupported($sql, 'A table constraint could not be parsed.');
            } elseif ($field->key->type === 'PRIMARY KEY' && $this->isKeyByIndex($field->key, $types)) {
                $this->checkKeyLength($sql, 'The primary key', \count($field->key->columns));
                $indexes[] = $this->indexStatement($table, 'PRIMARY', implode(', ', array_map(fn(array $column): string => $this->keyColumn($column, $types), $field->key->columns)), true);
                $indexedColumns[] = $field->key->columns[0]['name'] ?? null;
            } elseif ($field->key->type === 'PRIMARY KEY') {
                $this->checkKeyLength($sql, 'The primary key', \count($field->key->columns));
                $parts[] = \sprintf('PRIMARY KEY (%s)', $this->columnList($field->key));
                $indexedColumns[] = $field->key->columns[0]['name'] ?? null;
            } elseif ($field->key->type === 'FOREIGN KEY') {
                $name = $field->name ?? $field->key->name;
                $parts[] = ($name !== null ? 'CONSTRAINT ' . $this->quote($name) . ' ' : '') . $this->foreignKey($sql, $field);
                $foreignKeys[] = $field->key;
            } else {
                $indexedColumns[] = $field->key->columns[0]['name'] ?? null;

                if ($this->isUnique($field->key)
                    && !$this->needsPrefixExpression($field->key, $this->keyTypes($field->key, $types))
                    && !$this->hasExpression($definitions[$position])) {
                    // Inline, so that it exists before the first INSERT ...
                    // ON CONFLICT; an index of its own is built in the
                    // background.
                    $this->checkKeyLength($sql, \sprintf('The key "%s"', $this->keyName($field)), \count($field->key->columns));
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

        return [\sprintf('%s (%s)', $create, implode(', ', [...$parts, ...$checks])), ...$indexes, ...$triggers];
    }

    /**
     * @param string $create the statement up to the name of the table
     *
     * @return list<string>
     */
    protected function createTableAs(string $sql, string $create, string $query): array
    {
        $select = $this->expressions->translate($query);
        if (\count($select) !== 1) {
            throw $this->unsupported($sql, 'The query of this CREATE TABLE statement could not be translated.');
        }

        return [$create . ' AS ' . $select[0]];
    }

    /**
     * @return list<string>
     */
    private function createTableLike(string $create, string $table, string $source, bool $isNew): array
    {
        $statements = [\sprintf('%s (LIKE %s INCLUDING ALL)', $create, $this->quote($source))];

        // An identity column gets a sequence of its own. A serial column would
        // go on taking its IDs from the source table.
        $column = $this->inspector->autoIncrementColumn($source);
        if ($isNew && $column !== null && $this->inspector->columns($source)[$column]['serial']) {
            $statements[] = \sprintf('ALTER TABLE %s ALTER COLUMN %s DROP DEFAULT', $this->quote($table), $this->quote($column));
            $statements[] = \sprintf('ALTER TABLE %s ALTER COLUMN %s ADD %s', $this->quote($table), $this->quote($column), $this->identity());
        }

        return $statements;
    }

    /**
     * As in MySQL, a permanent table of the same name is left alone.
     *
     * @return list<string>
     */
    protected function dropTemporaryTable(string $sql): array
    {
        if (!preg_match('/^DROP\s+TEMPORARY\s+TABLE\s+(IF\s+EXISTS\s+)?(.+?)(?:\s+(?:RESTRICT|CASCADE))?$/is', $sql, $m)) {
            throw $this->unsupported($sql, 'This DROP TEMPORARY TABLE statement could not be parsed.');
        }

        return ['DROP TABLE ' . ($m[1] !== '' ? 'IF EXISTS ' : '') . implode(', ', array_map(
            fn(string $table): string => 'pg_temp.' . $this->quote($this->unquote($table)),
            StatementSplitter::list($m[2]),
        ))];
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
                throw $this->unsupported($sql, 'CREATE TABLE with both columns and a SELECT is not supported. Create the table, then INSERT ... SELECT.');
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
        foreach (StatementSplitter::list($body) as $definition) {
            if (preg_match('/^' . self::CHECK . '/is', $definition, $m) !== 1) {
                $definitions[] = $definition;
            } elseif (stripos($m[3] ?? '', 'NOT') === false) {
                $checks[] = ($m[1] !== '' ? 'CONSTRAINT ' . $this->quote($this->unquote($m[1])) . ' ' : '')
                    . 'CHECK ' . $this->expression($sql, $m[2]);
            }
        }

        return [$definitions, $checks, $head . implode(', ', $definitions) . $tail];
    }

    private function columnDefinition(string $sql, string $table, CreateDefinition $field): string
    {
        $options = $field->options;
        $parts = [$this->quote((string) $field->name), $this->columnType($field)];

        if ($this->isAutoIncrement($field)) {
            $parts[] = $this->identity();
        } else {
            if ($this->isNotNull($field)) {
                $parts[] = 'NOT NULL';
            }

            $default = $this->defaultExpression($sql, $field);
            $generated = $this->option($field, 'AS');
            if ($generated !== null) {
                // A VIRTUAL column is stored as well; it reads the same.
                $parts[] = \sprintf('GENERATED ALWAYS AS %s STORED', $this->expression($sql, $generated));
            } elseif ($default !== null) {
                $parts[] = 'DEFAULT ' . $default;
            }
        }

        $check = $this->option($field, 'CHECK');
        if ($check !== null) {
            $parts[] = 'CHECK ' . $this->expression($sql, $check);
        }

        if ($options?->has('PRIMARY KEY') || $options?->has('KEY')) {
            $parts[] = 'PRIMARY KEY';
        } elseif ($options?->has('UNIQUE') || $options?->has('UNIQUE KEY')) {
            $parts[] = \sprintf('CONSTRAINT %s UNIQUE', $this->quote($this->indexName($table, (string) $field->name)));
        }

        return implode(' ', $parts);
    }

    protected function isNotNull(CreateDefinition $field): bool
    {
        return $field->options?->has('NOT NULL')
            || preg_match(self::NULLABILITY, (string) $this->option($field, 'DEFAULT'), $m) === 1 && isset($m[1]);
    }

    protected function isAutoIncrement(CreateDefinition $field): bool
    {
        return $field->options?->has('AUTO_INCREMENT')
            || \in_array(strtoupper((string) $field->type?->name), ['SERIAL', 'BIGSERIAL', 'SMALLSERIAL'], true);
    }

    protected function identity(): string
    {
        return 'GENERATED BY DEFAULT AS IDENTITY';
    }

    /**
     * ON UPDATE CURRENT_TIMESTAMP. The time is set when the statement changed
     * the row and left the column alone.
     *
     * @return list<string>
     */
    protected function updateTrigger(string $table, CreateDefinition $field): array
    {
        $value = $this->option($field, 'ON UPDATE');
        if ($value === null || preg_match(self::NOW, $value) !== 1) {
            return [];
        }

        $column = $this->quote((string) $field->name);
        $name = $this->quote($this->indexName('_wppack_' . $table, $field->name . '_update'));

        return [
            \sprintf(
                'CREATE OR REPLACE FUNCTION %1$s() RETURNS TRIGGER AS $$ BEGIN IF NEW.%2$s IS NOT DISTINCT FROM OLD.%2$s AND NEW *<> OLD '
                . 'THEN NEW.%2$s = NOW(); END IF; RETURN NEW; END; $$ LANGUAGE plpgsql',
                $name,
                $column,
            ),
            \sprintf('CREATE OR REPLACE TRIGGER %1$s BEFORE UPDATE ON %2$s FOR EACH ROW EXECUTE FUNCTION %1$s()', $name, $this->quote($table)),
        ];
    }

    protected function columnType(CreateDefinition $field): string
    {
        $name = strtoupper((string) $field->type?->name);
        // MySQL reads DECIMAL(3.2) as DECIMAL(3)
        $parameters = array_map(static fn(mixed $parameter): string => (string) preg_replace('/^(\d+)\.\d*$/', '$1', (string) $parameter), $field->type->parameters ?? []);
        $type = PostgreSQLTypeMapper::fromMySQLType($name, (bool) $field->type?->options?->has('UNSIGNED'));

        if (\in_array($type, ['TIMESTAMP', 'TIME', 'TIMESTAMPTZ'], true)) {
            // MySQL keeps whole seconds unless told otherwise.
            return \sprintf('%s(%d)', $type, $parameters[0] ?? 0);
        }

        return $parameters !== [] && \in_array($type, ['VARCHAR', 'CHAR', 'DECIMAL', 'NUMERIC'], true)
            ? $type . '(' . implode(', ', $parameters) . ')'
            : $type;
    }

    /**
     * What MySQL stores in the existing rows when a NOT NULL column without a
     * default is added.
     */
    protected function implicitDefault(string $type): ?string
    {
        return match (explode('(', $type)[0]) {
            'SMALLINT', 'INTEGER', 'BIGINT', 'REAL', 'DOUBLE PRECISION', 'DECIMAL', 'NUMERIC' => '0',
            'VARCHAR', 'CHAR', 'TEXT', 'BYTEA' => "''",
            'TIMESTAMP', 'TIMESTAMPTZ' => "'0001-01-01 00:00:00'",
            'DATE' => "'0001-01-01'",
            'TIME' => "'00:00:00'",
            'JSONB' => "'null'",
            default => null,
        };
    }

    protected function defaultExpression(string $sql, CreateDefinition $field): ?string
    {
        $expression = $this->option($field, 'DEFAULT');

        if ($expression === null) {
            return null;
        }

        $expression = (string) preg_replace(self::NULLABILITY, '', $expression);

        if (preg_match(self::NOW, $expression)) {
            return 'CURRENT_TIMESTAMP';
        }

        if (preg_match('/^(?:TRUE|FALSE)$/i', $expression)) {
            return strcasecmp($expression, 'TRUE') === 0 ? '1' : '0';
        }

        if (preg_match("/^b'([01]+)'$/i", $expression, $m)) {
            return (string) bindec($m[1]);
        }

        if (str_starts_with($expression, '(')) {
            return $this->expression($sql, $expression);
        }

        // MySQL also quotes strings with "; here that is an identifier.
        if (preg_match('/^"((?:[^"]|"")*)"$/s', $expression, $m)) {
            $expression = "'" . str_replace(['""', "'"], ['"', "''"], $m[1]) . "'";
        }

        // BINARY(4) DEFAULT '\0\0\0\0', which MySQL fills up to the length
        if ($this->columnType($field) === 'BYTEA' && preg_match("/^'.*'$/s", $expression) === 1) {
            $length = strcasecmp((string) $field->type?->name, 'BINARY') === 0 ? (int) ($field->type->parameters[0] ?? 1) : 0;

            return \sprintf("'\\x%s'::bytea", bin2hex(str_pad(MySQLStringLiteral::decode($expression), $length, "\0")));
        }

        return str_replace(
            ["'0000-00-00 00:00:00'", "'0000-00-00'"],
            ["'0001-01-01 00:00:00'", "'0001-01-01'"],
            $expression,
        );
    }

    protected function option(CreateDefinition $field, string $name): ?string
    {
        $value = $field->options?->get($name, true);
        $expression = $value instanceof Expression ? (string) $value->expr : '';

        return $expression === '' ? null : $expression;
    }

    /**
     * Translates an expression in parentheses. The server checks that the
     * functions of an index or generated column are immutable.
     */
    protected function expression(string $sql, string $expression): string
    {
        $query = 'SELECT ';
        foreach ((new Lexer($expression))->list->tokens as $token) {
            // MySQL also quotes strings with "; here that is an identifier.
            $query .= $token->type === TokenType::String && str_starts_with($token->token, '"')
                ? $this->literal((string) $token->value)
                : $token->token;
        }

        // With an alias, so that the expression gets no name.
        $translated = $this->expressions->translate($query . ' AS _expression');
        if (\count($translated) !== 1 || !preg_match('/^SELECT (\(.*\)) AS "?_expression"?$/s', $translated[0], $m)) {
            throw $this->unsupported($sql, \sprintf('The expression "%s" could not be translated.', $expression));
        }

        return $m[1];
    }

    protected function foreignKey(string $sql, CreateDefinition $field): string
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
    protected function keyIndex(string $sql, string $table, CreateDefinition $field, string $definition, array $types = []): array
    {
        $key = $field->key;

        // A full-text index is of no use without MATCH ... AGAINST, which the
        // PostgreSQL translator refuses, and a plain index on its columns
        // would reject rows with long values.
        if ($key === null || preg_match('/^(?:FULLTEXT|SPATIAL)/', (string) $key->type)) {
            return [];
        }

        $types = $this->keyTypes($key, $types + $this->textColumns($table));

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

        $this->checkKeyLength($sql, \sprintf('The key "%s"', $this->keyName($field)), \count($columns));

        return [$this->indexStatement($table, $this->keyName($field), implode(', ', $columns), $this->isUnique($key))];
    }

    /**
     * @param array{name?: string, length?: int, order?: string} $column
     * @param array<string, string> $types
     */
    protected function keyColumn(array $column, array $types): string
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
        return preg_match('/^(?:`[^`]*`|"[^"]*"|[^(`"])*\((.+)\)/s', $definition, $m) ? StatementSplitter::list($m[1]) : [];
    }

    /**
     * @return array<string, string>
     */
    protected function textColumns(string $table): array
    {
        return array_map(
            static fn(array $column): string => str_replace('CHARACTER VARYING', 'VARCHAR', strtoupper($column['type'])),
            array_filter($this->inspector->columns($table), static fn(array $column): bool => preg_match('/^(?:text$|bytea$|character varying\()/', $column['type']) === 1),
        );
    }

    /**
     * The types that decide whether `a(100)` indexes a part of the column, as
     * for a TEXT, or all of it.
     *
     * @param array<string, string> $types
     *
     * @return array<string, string>
     */
    protected function keyTypes(Key $key, array $types): array
    {
        return $types;
    }

    /**
     * Whether the primary key has to be a unique index instead.
     *
     * @param array<string, string> $types
     */
    protected function isKeyByIndex(Key $key, array $types): bool
    {
        return false;
    }

    /**
     * PostgreSQL takes 32 columns, twice as many as MySQL.
     *
     * @param string $key the key as the subject of a sentence
     */
    protected function checkKeyLength(string $sql, string $key, int $columns): void {}

    protected function indexStatement(string $table, string $key, string $columns, bool $unique = false): string
    {
        return \sprintf(
            'CREATE %sINDEX IF NOT EXISTS %s ON %s (%s)',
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
        $pattern = '/^CREATE\s+(?:(UNIQUE|FULLTEXT|SPATIAL)\s+)?INDEX\s+(?:IF\s+NOT\s+EXISTS\s+)?(' . self::IDENTIFIER . ')'
            . '\s+(?:USING\s+\w+\s+)?ON\s+(' . self::IDENTIFIER . ')\s*(\(.*\))(?:\s+USING\s+\w+)?$/is';

        if (!preg_match($pattern, $sql, $m)) {
            return $this->nativeIndex($sql);
        }

        $definition = $m[1] . ' INDEX ' . $m[2] . ' ' . $m[4];

        try {
            return $this->keyIndex($sql, $this->unquote($m[3]), $this->definition($sql, $definition), $definition);
        } catch (UnsupportedFeatureException $e) {
            return $this->nativeIndex($sql, $e);
        }
    }

    /**
     * CREATE INDEX as only PostgreSQL has it: USING gin, WHERE, INCLUDE,
     * CONCURRENTLY, operator classes.
     *
     * @param UnsupportedFeatureException|null $reason why a statement in the form of MySQL was not translated
     *
     * @return list<string>
     */
    protected function nativeIndex(string $sql, ?UnsupportedFeatureException $reason = null): array
    {
        return [$sql];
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

    // ── ALTER TABLE ──

    /**
     * @return list<string>
     */
    private function alterTable(string $sql): array
    {
        // ALTER TABLE `t`ADD ...: a quoted name needs no space after it
        if (!preg_match('/^ALTER\s+(?:IGNORE\s+)?TABLE\s+(?:IF\s+EXISTS\s+)?(?:' . self::IDENTIFIER . '\s*\.\s*)?(' . self::IDENTIFIER . ')(?:\s+|(?<=[`"]))(.+)$/is', $sql, $m)) {
            return [$sql];
        }

        $table = $this->unquote($m[1]);
        $prefix = 'ALTER TABLE ' . $this->quote($table) . ' ';
        $statements = [];
        $actions = [];

        // Actions of ALTER TABLE itself go into one statement, and so apply
        // together; anything else is a statement of its own.
        foreach (StatementSplitter::list($m[2]) as $clause) {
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
            foreach (StatementSplitter::list($m[1]) as $definition) {
                [$a, $s] = $this->alterClause($sql, $table, 'ADD ' . $definition);
                $actions = [...$actions, ...$a];
                $statements = [...$statements, ...$s];
            }

            return [$actions, $statements];
        }

        // PostgreSQL's own form, which MySQL does not have.
        if (preg_match('/\bUSING\s+INDEX\s+' . $id . '$/i', $clause)) {
            return [[$clause], []];
        }

        // Actions that MySQL has no statement for.
        if (preg_match("/^ALTER\s+(?:CONSTRAINT\s+$id\s|(?:COLUMN\s+)?$id\s+(?:DROP\s+(?:EXPRESSION|IDENTITY)|(?:ADD|SET)\s+GENERATED|SET\s+STORAGE|RESTART)\b)/i", $clause)) {
            return [[$clause], []];
        }

        if (preg_match('/^(?:RENAME\s+CONSTRAINT|SET\s+SCHEMA|OWNER\s+TO)\s/i', $clause)) {
            return [[], [$prefix . $clause]];
        }

        if (preg_match('/^ADD\s+' . self::CHECK . '/is', $clause, $m)) {
            return stripos($m[3] ?? '', 'NOT') === false
                ? $this->addCheck($sql, $table, $m[2], $m[1] !== '' ? $this->unquote($m[1]) : null)
                : [[], []];
        }

        if (preg_match('/^ADD\s+((?:CONSTRAINT|PRIMARY\s+KEY|UNIQUE|FULLTEXT|SPATIAL|INDEX|KEY|FOREIGN\s+KEY)\b.*)$/is', $clause, $m)) {
            $field = $this->definition($sql, $m[1]);

            return match ($field->key?->type) {
                'PRIMARY KEY' => $this->addPrimaryKey($sql, $table, $field->key),
                'FOREIGN KEY' => $this->addForeignKey($sql, $table, $field, $field->key),
                default => [[], $this->keyIndex($sql, $table, $field, $m[1])],
            };
        }

        if (preg_match("/^ADD\s+(?:COLUMN\s+)?(IF\s+NOT\s+EXISTS\s+)?(.+?)(?:\s+FIRST|\s+AFTER\s+$id)?$/is", $clause, $m)) {
            return $this->addColumn($sql, $table, $this->definition($sql, $m[2]), $m[1] !== '');
        }

        if (preg_match('/^DROP\s+PRIMARY\s+KEY$/i', $clause)) {
            return $this->dropPrimaryKey($sql, $table);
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
            $column = $this->quote($this->unquote($m[1]));
            $default = preg_match('/^SET\s+DEFAULT\s+(.+)$/is', $m[2], $n)
                ? $this->defaultExpression($sql, $this->definition($sql, '`c` TEXT DEFAULT ' . $n[1])) ?? $n[1]
                : null;

            return [['ALTER COLUMN ' . $column . ' ' . ($default !== null ? 'SET DEFAULT ' . $default : strtoupper($m[2]))], []];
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
            return [[], $this->renameTable($table, $this->unquote($m[1]), $this->inspector->prefixedIndexes($table))];
        }

        if (preg_match('/^AUTO_INCREMENT\s*=?\s*(\d+)$/i', $clause, $m)) {
            return [[], [$this->resetIdentity($table, max(1, (int) $m[1]), true)]];
        }

        // Storage options of MySQL, which have no counterpart.
        if (preg_match('/^(?:ENGINE|FORCE|ALGORITHM|LOCK|ORDER\s+BY|AVG_ROW_LENGTH|CHECKSUM|MAX_ROWS|MIN_ROWS|PACK_KEYS|STATS_\w+|ROW_FORMAT|KEY_BLOCK_SIZE|COMMENT|CONVERT\s+TO|(?:DEFAULT\s+)?(?:CHARACTER\s+SET|CHARSET|COLLATE)|(?:DIS|EN)ABLE\s+KEYS)\b/i', $clause)) {
            return [[], []];
        }

        return $this->nativeClause($sql, $table, $clause);
    }

    /**
     * Any other clause: one that only PostgreSQL has, or none at all, which
     * the server then says.
     *
     * @return array{list<string>, list<string>}
     */
    protected function nativeClause(string $sql, string $table, string $clause): array
    {
        return [[], [\sprintf('ALTER TABLE %s %s', $this->quote($table), str_replace('`', '"', $clause))]];
    }

    /**
     * @return array{list<string>, list<string>} as alterClause()
     */
    protected function addCheck(string $sql, string $table, string $expression, ?string $name = null): array
    {
        return [[\sprintf('ADD CONSTRAINT %s CHECK %s', $this->checkName($table, $expression, $name), $this->expression($sql, $expression))], []];
    }

    protected function checkName(string $table, string $expression, ?string $name): string
    {
        return $this->quote($name ?? $this->indexName($table, 'check_' . substr(sha1($expression), 0, 8)));
    }

    /**
     * @return array{list<string>, list<string>} as alterClause()
     */
    protected function addForeignKey(string $sql, string $table, CreateDefinition $field, Key $key): array
    {
        return [[\sprintf('ADD CONSTRAINT %s %s', $this->foreignKeyName($table, $field, $key), $this->foreignKey($sql, $field))], []];
    }

    protected function foreignKeyName(string $table, CreateDefinition $field, Key $key): string
    {
        return $this->quote($field->name ?? $key->name ?? $this->indexName($table, ($key->columns[0]['name'] ?? '') . '_fkey'));
    }

    /**
     * @return array{list<string>, list<string>} as alterClause()
     */
    protected function addPrimaryKey(string $sql, string $table, Key $key): array
    {
        return [[\sprintf('ADD PRIMARY KEY (%s)', $this->columnList($key))], []];
    }

    /**
     * @return array{list<string>, list<string>} as alterClause()
     */
    protected function dropPrimaryKey(string $sql, string $table): array
    {
        $name = array_key_first(array_filter($this->inspector->uniqueKeys($table), static fn(array $key): bool => $key['primary']));

        return [['DROP CONSTRAINT ' . $this->quote($name ?? $this->indexName($table, 'pkey'))], []];
    }

    /**
     * @return array{list<string>, list<string>} as alterClause()
     */
    protected function addColumn(string $sql, string $table, CreateDefinition $field, bool $ifNotExists): array
    {
        $type = $this->columnType($field);
        $definition = $this->columnDefinition($sql, $table, $field);
        $statements = [];

        if ($this->isNotNull($field) && !$this->isAutoIncrement($field)
            && $this->option($field, 'DEFAULT') === null && $this->option($field, 'AS') === null) {
            $implicit = $this->implicitDefault($type);
            if ($implicit !== null) {
                $definition = \sprintf('%s %s DEFAULT %s%s', $this->quote((string) $field->name), $type, $implicit, substr($definition, \strlen($this->quote((string) $field->name) . ' ' . $type)));
                $statements[] = \sprintf('ALTER TABLE %s ALTER COLUMN %s DROP DEFAULT', $this->quote($table), $this->quote((string) $field->name));
            }
        }

        return [
            ['ADD COLUMN ' . ($ifNotExists ? 'IF NOT EXISTS ' : '') . $definition],
            [...$statements, ...$this->updateTrigger($table, $field)],
        ];
    }

    /**
     * The value of a column as another type. A cast writes the bytes of a
     * binary column in hexadecimal.
     */
    protected static function converted(string $column, ?string $from, string $to): string
    {
        $isText = static fn(string $type): bool => preg_match('/^(?:text|varchar|char)/i', $type) === 1;

        return match (true) {
            $from === 'bytea' && $isText($to) => \sprintf("convert_from(%s, 'UTF8')::%s", $column, $to),
            $from !== null && $isText($from) && strcasecmp($to, 'bytea') === 0 => \sprintf("convert_to(%s::text, 'UTF8')", $column),
            default => \sprintf('%s::%s', $column, $to),
        };
    }

    /**
     * MODIFY and CHANGE restate the whole column, and dbDelta() sends them for
     * columns that only look different. What the column already is, is left
     * out when it can be read: a new type rewrites the table.
     *
     * @return array{list<string>, list<string>}
     */
    protected function changeColumn(string $sql, string $table, string $from, CreateDefinition $field): array
    {
        $current = $this->inspector->columns($table)[$from] ?? null;
        $column = $this->quote($from);
        $type = $this->columnType($field);
        $identity = $this->isAutoIncrement($field);
        $notNull = $identity || $this->isNotNull($field) || $field->options?->has('PRIMARY KEY');
        $default = $identity ? null : $this->defaultExpression($sql, $field);
        $default = $default !== null && strtoupper($default) === 'NULL' ? null : $default;

        if ($this->option($field, 'AS') !== null) {
            throw $this->unsupported($sql, 'A column cannot be given an expression here. Drop it and add it again.');
        }

        $actions = $statements = [];
        $typeChanges = $current === null || $current['type'] !== $this->canonicalType($type);
        $defaultChanges = $current === null || $current['serial'] !== $identity && $current['serial']
            || $this->canonicalDefault($default) !== $this->canonicalDefault($current['serial'] ? null : $current['default']);

        if ($current !== null && $current['identity'] && !$identity) {
            $actions[] = \sprintf('ALTER COLUMN %s DROP IDENTITY', $column);
        }

        if ($typeChanges) {
            // The old default may not convert to the new type.
            if ($current === null ? !$identity : $current['default'] !== null && !$current['serial']) {
                $actions[] = \sprintf('ALTER COLUMN %s DROP DEFAULT', $column);
                $defaultChanges = $default !== null;
            }
            $actions[] = \sprintf('ALTER COLUMN %s TYPE %s USING %s', $column, $type, self::converted($column, $current['type'] ?? null, $type));
        }

        if ($current === null || $current['notNull'] !== $notNull) {
            $actions[] = \sprintf('ALTER COLUMN %s %s NOT NULL', $column, $notNull ? 'SET' : 'DROP');
        }

        if (!$identity && $defaultChanges) {
            $actions[] = \sprintf('ALTER COLUMN %s %s', $column, $default === null ? 'DROP DEFAULT' : 'SET DEFAULT ' . $default);
        }

        if ($identity && $current !== null && !$current['identity'] && !$current['serial']) {
            $statements = $this->addIdentity($table, $from, $current);
        }

        if ($field->options?->has('UNIQUE') || $field->options?->has('UNIQUE KEY')) {
            $statements[] = $this->indexStatement($table, $from, $column, true);
        }

        $check = $this->option($field, 'CHECK');
        if ($check !== null) {
            $actions = [...$actions, ...$this->addCheck($sql, $table, $check)[0]];
        }

        $to = (string) $field->name;
        if ($from !== $to) {
            $statements[] = \sprintf('ALTER TABLE %s RENAME COLUMN %s TO %s', $this->quote($table), $column, $this->quote($to));
        }

        return [$actions, [...$statements, ...$this->updateTrigger($table, $field)]];
    }

    /**
     * Gives AUTO_INCREMENT to a column. As in MySQL, the next ID follows the
     * highest one there is.
     *
     * @param Column $current
     *
     * @return list<string>
     */
    protected function addIdentity(string $table, string $column, array $current): array
    {
        $actions = $current['default'] !== null ? [\sprintf('ALTER COLUMN %s DROP DEFAULT', $this->quote($column))] : [];
        $actions[] = \sprintf('ALTER COLUMN %s ADD %s', $this->quote($column), $this->identity());

        return [
            \sprintf('ALTER TABLE %s %s', $this->quote($table), implode(', ', $actions)),
            $this->nextId($table, $column, 1),
        ];
    }

    private function nextId(string $table, string $column, int $atLeast): string
    {
        return \sprintf(
            'SELECT setval(pg_get_serial_sequence(%s, %s), GREATEST(COALESCE(MAX(%s), 0) + 1, %d), false) FROM %s',
            $this->literal($this->quote($table)),
            $this->literal($column),
            $this->quote($column),
            $atLeast,
            $this->quote($table),
        );
    }

    /**
     * The name format_type() gives a type this class writes.
     */
    protected function canonicalType(string $type): string
    {
        [$name, $parameters] = [...explode('(', $type, 2), ''];
        $parameters = $parameters !== '' ? '(' . str_replace(' ', '', $parameters) : '';

        return match ($name) {
            'VARCHAR' => 'character varying' . $parameters,
            'CHAR' => 'character' . ($parameters !== '' ? $parameters : '(1)'),
            'DECIMAL', 'NUMERIC' => 'numeric' . ($parameters === '' || str_contains($parameters, ',') ? $parameters : rtrim($parameters, ')') . ',0)'),
            'TIMESTAMP', 'TIME' => strtolower($name) . $parameters . ' without time zone',
            'TIMESTAMPTZ' => 'timestamp' . $parameters . ' with time zone',
            default => strtolower($name),
        };
    }

    protected function canonicalDefault(?string $default): ?string
    {
        if ($default === null) {
            return null;
        }

        $default = (string) preg_replace('/::[a-z ]+(?:\(\d+(?:,\d+)?\))?(?: with(?:out)? time zone)?$/i', '', $default);

        return strtoupper($default) === 'CURRENT_TIMESTAMP' ? 'CURRENT_TIMESTAMP' : trim($default, "'()");
    }

    // ── RENAME TABLE and CREATE VIEW ──

    /**
     * @return list<string>
     */
    private function renameTables(string $sql): array
    {
        $id = '(?:' . self::IDENTIFIER . '\s*\.\s*)?(' . self::IDENTIFIER . ')';
        $statements = [];
        $indexes = [];

        foreach (StatementSplitter::list((string) preg_replace('/^RENAME\s+TABLE\s+/i', '', $sql)) as $rename) {
            if (!preg_match("/^$id\s+TO\s+$id$/i", $rename, $m)) {
                throw $this->unsupported($sql, 'This RENAME TABLE statement could not be parsed.');
            }

            // Swapping two tables goes through a third name, under which the
            // indexes cannot be read yet.
            [$from, $to] = [$this->unquote($m[1]), $this->unquote($m[2])];
            $renamed = $indexes[$from] ?? $this->inspector->prefixedIndexes($from);
            $statements = [...$statements, ...$this->renameTable($from, $to, $renamed)];

            $indexes[$from] = $indexes[$to] = [];
            foreach ($renamed as $name => $isConstraint) {
                $indexes[$to][$this->indexName($to, substr($name, \strlen($from) + 1))] = $isConstraint;
            }
        }

        return $statements;
    }

    /**
     * @param array<string, bool> $indexes as TableInspector::prefixedIndexes()
     *
     * @return list<string>
     */
    private function renameTable(string $from, string $to, array $indexes): array
    {
        $statements = [\sprintf('ALTER TABLE %s RENAME TO %s', $this->quote($from), $this->quote($to))];

        foreach ($indexes as $name => $isConstraint) {
            $statements[] = \sprintf(
                $isConstraint ? 'ALTER TABLE %s RENAME CONSTRAINT %s TO %s' : 'ALTER INDEX %2$s RENAME TO %3$s',
                $this->quote($to),
                $this->quote($name),
                $this->quote($this->indexName($to, substr($name, \strlen($from) + 1))),
            );
        }

        return $statements;
    }

    /**
     * Leaves out ALGORITHM and DEFINER, which PostgreSQL does not have, and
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
        // PostgreSQL also takes several tables, ONLY, CASCADE and the like.
        return preg_match('/^TRUNCATE\s+(?:TABLE\s+)?(?:' . self::IDENTIFIER . '\s*\.\s*)?(' . self::IDENTIFIER . ')$/i', $sql, $m)
            ? $this->truncateTable($this->unquote($m[1]))
            : $this->nativeTruncate($sql);
    }

    /**
     * @return list<string>
     */
    protected function truncateTable(string $table): array
    {
        return [\sprintf('TRUNCATE TABLE %s RESTART IDENTITY', $this->quote($table))];
    }

    /**
     * @return list<string>
     */
    protected function nativeTruncate(string $sql): array
    {
        return [str_replace('`', '"', $sql)];
    }

    /**
     * @param bool $hasRows whether IDs in use have to be skipped, as MySQL does
     */
    protected function resetIdentity(string $table, int $next, bool $hasRows = false): string
    {
        $column = $hasRows ? $this->inspector->autoIncrementColumn($table) : null;
        if ($column !== null) {
            return $this->nextId($table, $column, $next);
        }

        return \sprintf(
            'SELECT setval(pg_get_serial_sequence(%s, column_name), %d, false) FROM information_schema.columns '
            . "WHERE table_schema = current_schema() AND table_name = %s AND (is_identity = 'YES' OR starts_with(column_default, 'nextval('))",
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

    protected function isUnique(Key $key): bool
    {
        return str_starts_with((string) $key->type, 'UNIQUE');
    }

    /**
     * @param array<string, string> $types
     */
    protected function needsPrefixExpression(Key $key, array $types): bool
    {
        foreach ($key->columns as $column) {
            if ($this->isPrefixOfText($column, $types)) {
                return true;
            }
        }

        return false;
    }

    /**
     * `KEY k (column(191))` on a TEXT column: the size of a key is limited, so
     * the prefix is kept there. On a VARCHAR the column itself is indexed,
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

    protected function indexName(string $table, string $key): string
    {
        $name = $table . '_' . $key;

        return \strlen($name) <= self::MAX_IDENTIFIER_LENGTH
            ? $name
            : substr($name, 0, self::MAX_IDENTIFIER_LENGTH - 9) . '_' . substr(sha1($name), 0, 8);
    }

    protected function quote(string $identifier): string
    {
        return '"' . str_replace('"', '""', $identifier) . '"';
    }

    protected function unquote(string $identifier): string
    {
        return trim($identifier, '`"');
    }

    protected function literal(string $value): string
    {
        return "'" . str_replace("'", "''", $value) . "'";
    }

    protected function unsupported(string $sql, string $reason): UnsupportedFeatureException
    {
        return new UnsupportedFeatureException($sql, 'pgsql', [$reason]);
    }
}
