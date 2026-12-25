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

use PhpMyAdmin\SqlParser\Components\Expression;
use PhpMyAdmin\SqlParser\Lexer;
use PhpMyAdmin\SqlParser\Parser;
use PhpMyAdmin\SqlParser\Statements\AlterStatement;
use PhpMyAdmin\SqlParser\Statements\CreateStatement;
use PhpMyAdmin\SqlParser\Statements\InsertStatement;
use PhpMyAdmin\SqlParser\Statements\ReplaceStatement;
use PhpMyAdmin\SqlParser\Statements\SelectStatement;
use PhpMyAdmin\SqlParser\Statements\SetStatement;
use PhpMyAdmin\SqlParser\Statements\TruncateStatement;
use PhpMyAdmin\SqlParser\Token;
use PhpMyAdmin\SqlParser\TokenType;
use Psr\Log\LoggerInterface;
use WPPack\Component\Database\Bridge\Sqlite\PointFunctions;
use WPPack\Component\Database\Bridge\Sqlite\SqliteDriver;
use WPPack\Component\Database\Bridge\Sqlite\SqliteTableDefinition;
use WPPack\Component\Database\Driver\DriverInterface;
use WPPack\Component\Database\Exception\ParserFailureException;
use WPPack\Component\Database\Exception\UnsupportedFeatureException;
use WPPack\Component\Database\Sql\MySQLStringLiteral;
use WPPack\Component\Database\Sql\QueryRewriter;
use WPPack\Component\Database\Translator\LiteralMasker;
use WPPack\Component\Database\Translator\OptimizerModifier;
use WPPack\Component\Database\Translator\QueryTranslatorHelpersTrait;
use WPPack\Component\Database\Translator\QueryTranslatorInterface;
use WPPack\Component\Database\Translator\RowCounter;
use WPPack\Component\Database\Translator\SelectUpsert;
use WPPack\Component\Database\Translator\StatementSplitter;
use WPPack\Component\Database\Translator\TreeWalker;

/**
 * Translates MySQL SQL to SQLite SQL using AST-guided token rewriting.
 *
 * Uses phpmyadmin/sql-parser's Parser for AST (structural understanding) and
 * QueryRewriter for token-level manipulation (expression transformation).
 *
 * The value of a string literal is never transformed.
 */
final class SqliteQueryTranslator implements QueryTranslatorInterface
{
    use QueryTranslatorHelpersTrait;

    private const AFTER_SELECT_LIST = ['FROM', 'WHERE', 'UNION', 'UNION ALL', 'UNION DISTINCT', 'ORDER BY', 'LIMIT', 'INTO', 'FOR UPDATE', 'GROUP BY', 'HAVING', 'WINDOW'];

    private readonly SqliteTableInspector $inspector;

    private readonly SqliteShowTranslator $show;

    private readonly SqliteWriteTranslator $write;

    private readonly SqliteSchemaTranslator $schema;

    /** Within ON DUPLICATE KEY UPDATE, where VALUES(col) is the new row. */
    private bool $inUpsert = false;

    /** Within the columns of a SELECT, where a date is shown as a date. */
    private bool $inSelectList = false;

    /** The name of the new row in ON DUPLICATE KEY UPDATE. */
    private ?string $rowAlias = null;

    /** Within a function whose JSON is written as MySQL writes it. */
    private bool $inJson = false;

    /**
     * The types of the columns of the tables of the statement, by their name
     * in lower case; null when they are not known.
     *
     * @var array<string, string>|null
     */
    private ?array $columnTypes = null;

    /** Numbers the calls of RAND(seed), of which each has a sequence of its own. */
    private int $seededCalls = 0;

    /**
     * The names of those columns as their tables declare them.
     *
     * @var array<string, string>|null
     */
    private ?array $columnNames = null;

    /** Functions that return JSON, written as MySQL writes it. */
    private const JSON_RESULTS = ['JSON_SET', 'JSON_INSERT', 'JSON_REPLACE', 'JSON_REMOVE', 'JSON_ARRAY', 'JSON_OBJECT', 'JSON_MERGE_PATCH', 'JSON_ARRAYAGG'];

    /** Functions whose value is a number. */
    private const NUMBER_FUNCTIONS = ['UNIX_TIMESTAMP', 'FLOOR', 'CEIL', 'CEILING', 'ROUND', 'ABS', 'LENGTH', 'CHAR_LENGTH', 'TIMESTAMPDIFF', 'DATEDIFF', 'CRC32', 'COUNT', 'TIME_TO_SEC', 'TO_DAYS'];

    /** Functions whose value is a time. */
    private const TIME_FUNCTIONS = ['NOW', 'CURDATE', 'CURRENT_DATE', 'CURRENT_TIMESTAMP', 'UTC_TIMESTAMP', 'UTC_DATE', 'SYSDATE', 'LOCALTIME', 'LOCALTIMESTAMP', 'DATE_SUB', 'DATE_ADD'];

    /**
     * @param DriverInterface|null $driver the connection whose tables translations depend on:
     *                                     the columns an INSERT leaves out, the names of indexes
     */
    public function __construct(
        private readonly ?LoggerInterface $logger = null,
        ?DriverInterface $driver = null,
    ) {
        $this->inspector = new SqliteTableInspector($driver);
        $this->show = new SqliteShowTranslator();
        $this->write = new SqliteWriteTranslator($this);
        $this->schema = new SqliteSchemaTranslator($this, $this->inspector);
    }

    /**
     * @internal
     */
    public function inspector(): SqliteTableInspector
    {
        return $this->inspector;
    }

    /** @var list<string> */
    private const IGNORED_PATTERNS = [
        '/^\s*SET\s+(SESSION\s+|GLOBAL\s+)?/i',
        '/^\s*LOCK\s+TABLES?\s+/i',
        '/^\s*UNLOCK\s+TABLES?\s*/i',
        '/^\s*USE\s+/i',
        '/^\s*CREATE\s+DATABASE\b/i',
        '/^\s*DROP\s+DATABASE\b/i',
    ];

    /**
     * Zero-argument functions: keyword → full replacement (replaces FUNC()).
     *
     * @var array<string, string>
     */
    private const ZERO_ARG_MAP = [
        'NOW' => "datetime('now')",
        'CURDATE' => "date('now')",
        'CURTIME' => "time('now')",
        'UNIX_TIMESTAMP' => "strftime('%s','now')",
        'SYSDATE' => "datetime('now')",
        'UTC_TIMESTAMP' => "datetime('now')",
        'UTC_DATE' => "date('now')",
        'UTC_TIME' => "time('now')",
        'LOCALTIME' => "datetime('now')",
        'LOCALTIMESTAMP' => "datetime('now')",
        'CURRENT_TIMESTAMP' => "datetime('now')",
        'CURRENT_DATE' => "date('now')",
        'CURRENT_TIME' => "time('now')",
        'VERSION' => "'10.0.0-wppack'",
        'DATABASE' => "'main'",
        'SCHEMA' => "'main'",
        'FOUND_ROWS' => '-1',
    ];

    /**
     * Standalone keyword replacements (no parens).
     *
     * @var array<string, string>
     */
    private const KEYWORD_MAP = [
        'UTC_TIMESTAMP' => "datetime('now')",
        'UTC_DATE' => "date('now')",
        'UTC_TIME' => "time('now')",
        'CURRENT_TIMESTAMP' => "datetime('now')",
        'LOCALTIME' => "datetime('now')",
        'LOCALTIMESTAMP' => "datetime('now')",
    ];

    /**
     * Function rename map: just the name is replaced.
     *
     * @var array<string, string>
     */
    private const RENAME_MAP = [
        'SUBSTRING' => 'SUBSTR',
        'TIMEDIFF' => '_WPPACK_TIMEDIFF',
        'CHAR_LENGTH' => 'LENGTH',
        'CHARACTER_LENGTH' => 'LENGTH',
        'MID' => 'SUBSTR',
        'LCASE' => 'lower',
        'UCASE' => 'upper',
        // LOCATE is handled via structural transform (arg swap)
    ];

    public function translate(string $sql): array
    {
        $sql = $this->normalizeLiterals($sql);
        $trimmed = rtrim(trim($sql), "; \t\r\n");
        // MySQL lets INTO be left out.
        $trimmed = (string) preg_replace('/^(?:INSERT|REPLACE)\s++(?:(?:LOW_PRIORITY|HIGH_PRIORITY|DELAYED|IGNORE)\s++)*+(?!INTO\b)/i', '$0INTO ', $trimmed);

        $trimmed = OptimizerModifier::remove($trimmed);

        // SQLite's own, for the export
        if (preg_match('/^PRAGMA\s/i', $trimmed)) {
            return [$trimmed];
        }

        // DO expr → SELECT expr (MySQL no-op / connection ping)
        if (preg_match('/^DO\s+/i', $trimmed)) {
            return $this->translate((string) preg_replace('/^DO\s+/i', 'SELECT ', $trimmed));
        }

        if (preg_match('/^(?:CREATE|ALTER|DROP|RENAME|TRUNCATE)\b/i', $trimmed)) {
            $this->inspector->forget();
        }

        // DROP TEMPORARY TABLE → DROP TABLE — SQLite has no TEMPORARY
        // keyword on DROP (temp tables just use plain DROP TABLE).
        if (preg_match('/^DROP\s+TEMPORARY\s+TABLE\b/i', $trimmed)) {
            return [(string) preg_replace('/^DROP\s+TEMPORARY\s+TABLE\b/i', 'DROP TABLE', $trimmed)];
        }

        // DROP TABLE a, b: SQLite drops one at a time
        if (preg_match('/^(DROP\s+(?:TABLE|VIEW)\s+(?:IF\s+EXISTS\s+)?)(.+?)(?:\s+(?:RESTRICT|CASCADE))?$/is', $trimmed, $m) === 1) {
            $names = StatementSplitter::list($m[2]);
            $tables = array_map(static fn(string $name): string => trim($name, '`" '), $names);
            array_walk($tables, fn(string $table) => $this->schema->assertNotReferenced($table, $tables));
            if (\count($names) > 1) {
                // The tables that refer to another one first
                usort($names, fn(string $a, string $b): int => \in_array(strtolower(trim($b, '`" ')), $this->inspector->referencedBy(trim($a, '`" ')), true) ? 1 : 0);

                return array_map(static fn(string $name): string => $m[1] . $name, $names);
            }
        }

        // CREATE TABLE a LIKE b
        if (preg_match('/^(CREATE\s+(?:TEMPORARY\s+)?TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?)[`"]?([\w$]+)[`"]?\s+\(?\s*LIKE\s+[`"]?([\w$]+)[`"]?\s*\)?$/i', $trimmed, $m) === 1) {
            $create = $this->inspector->createStatement($m[3], $this->show->translate('SHOW CREATE TABLE `' . $m[3] . '`')[0] ?? '');
            if ($create !== null) {
                // MySQL copies no foreign keys
                $create = (string) preg_replace('/,\n  CONSTRAINT `[^`]+` FOREIGN KEY .+?(?=,\n|\n\))/s', '', $create);

                return $this->translate((string) preg_replace('/^CREATE TABLE `[^`]+`/', $m[1] . '`' . $m[2] . '`', $create));
            }
        }

        // CREATE TABLE a SELECT ...
        if (preg_match('/^(CREATE\s+(?:TEMPORARY\s+)?TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?(?:`[^`]+`|[\w$]+))\s+(SELECT\b.+)$/is', $trimmed, $m) === 1) {
            return $this->translate($m[1] . ' AS ' . $m[2]);
        }

        // CREATE INDEX a ON t (b(10))
        if (preg_match('/^CREATE\s+((?:UNIQUE|FULLTEXT|SPATIAL)\s+)?INDEX\s+(`[^`]+`|[\w$]+)\s+(USING\s+\w+\s+)?ON\s+(\S+?)\s*(\(.+\))$/is', $trimmed, $m) === 1) {
            return $this->translate(\sprintf('ALTER TABLE %s ADD %sINDEX %s %s%s', $m[4], $m[1], $m[2], $m[3], $m[5]));
        }

        // DROP INDEX a ON t
        if (preg_match('/^DROP\s+INDEX\s+(\S+)\s+ON\s+(\S+)$/i', $trimmed, $m) === 1) {
            return $this->translate(\sprintf('ALTER TABLE %s DROP INDEX %s', $m[2], $m[1]));
        }

        if (preg_match('/^SET\s+(?:SESSION\s+|GLOBAL\s+)?(.+)$/is', $trimmed, $m) === 1 && ($set = $this->translateSet($m[1])) !== []) {
            return $set;
        }

        foreach (self::IGNORED_PATTERNS as $pattern) {
            if (preg_match($pattern, $trimmed)) {
                return [];
            }
        }

        if ($result = $this->translateMetaCommand($trimmed)) {
            return $result;
        }

        $shown = $this->show->translate($trimmed);
        if ($shown !== null) {
            return $shown;
        }

        if (preg_match('/^\s*(SAVEPOINT|RELEASE\s+SAVEPOINT|ROLLBACK\s+TO\s+SAVEPOINT)\b/i', $trimmed)) {
            return [$trimmed];
        }

        // MySQL FULLTEXT indexes + MATCH(...) AGAINST(...) have no native
        // equivalent on SQLite. A best-effort pass-through would reach the
        // engine as unknown syntax and return zero rows silently, which
        // looks to the plugin like "search returned nothing" — failing
        // loudly is the safe production default. Operators who need full-
        // text search on SQLite should migrate to FTS5 virtual tables at
        // the schema level; that rewrite is out of scope for this
        // translator.
        // Read without strings and comments: a post may quote such SQL.
        [$code] = LiteralMasker::mask($trimmed);
        if (preg_match('/\bMATCH\s*\(.*?\)\s*AGAINST\b/is', $code)) {
            throw new UnsupportedFeatureException(
                $sql,
                'sqlite',
                ['FULLTEXT MATCH ... AGAINST is not supported on SQLite — use FTS5 virtual tables instead'],
            );
        }

        // GIS / spatial functions (ST_*, POINT(), GeomFromText) have no
        // native SQLite equivalent without the SpatiaLite extension. Plugins
        // that genuinely need them (WooCommerce Shipping zones for complex
        // geo-restrictions) must migrate to SpatiaLite explicitly; until
        // then, refuse the query so operators see a clear error rather than
        // a runtime 'no such function' deep inside a storefront query.
        // Points alone are stored as text; see PointFunctions.
        if (preg_match_all('/\b(ST_[A-Z_]+|GeomFromText|GeomFromWKB|AsText|AsBinary)\s*\(/i', $code, $m) > 0
            && array_diff(array_map(static fn(string $name): string => (string) preg_replace('/^ST_/', '', strtoupper($name)), $m[1]), PointFunctions::NAMES) !== []) {
            throw new UnsupportedFeatureException(
                $sql,
                'sqlite',
                ['Spatial functions (ST_*, GeomFromText, etc.) are not supported on SQLite without the SpatiaLite extension'],
            );
        }

        if (preg_match('/^RENAME\s+TABLES?\s+(.+)$/is', $trimmed, $m)) {
            return $this->schema->renameTables($m[1]);
        }

        // Rewrites within MySQL's SQL, of what SQLite has another form for.
        $sql = RowCounter::rewrite(TreeWalker::rewrite($trimmed));
        // SELECT @n := 0 is named as it is written.
        $initial = $sql !== $trimmed && preg_match('/^SELECT\s+\S+$/i', $sql) === 1 ? self::labels($trimmed, false) : null;
        $sql = $this->rewriteIntervals($sql);
        $sql = $this->rewriteRollup($sql);
        $sql = self::unparenthesizeUnion($sql);
        $schemaViews = [];
        $named = $sql;
        $sql = $this->replaceInformationSchema($sql, $schemaViews);
        $this->columnTypes = $this->columnTypesOf($sql);
        $labels = $initial ?? self::labels($named, $schemaViews !== [], $this->columnNames);

        $statements = $this->write->translate(StatementSplitter::completeJoins($sql));
        $sql = $this->qualifyConditions($sql);
        if ($statements !== null) {
            return $this->restoreInformationSchema($statements, $schemaViews);
        }

        $parser = new Parser($sql);

        // The phpmyadmin/sql-parser library records context-sensitive warnings
        // as $parser->errors even when a statement is produced (e.g. stand-
        // alone `ROLLBACK` triggers "No transaction was previously started"
        // despite the SQL itself being valid at runtime). Only treat the
        // combination of "errors AND no statement produced" as a hard
        // translation failure: anything else is a hint we log but continue.
        if ($parser->errors !== []) {
            $messages = array_values(array_map(
                static fn(\Throwable $e): string => $e->getMessage(),
                $parser->errors,
            ));

            if ($parser->statements === []) {
                $this->logger?->error('SQLite query translation failed', [
                    'sql' => $sql,
                    'errors' => $messages,
                ]);

                throw new ParserFailureException($sql, 'sqlite', $messages);
            }

            $this->logger?->warning('SQLite query translation: parser reported warnings', [
                'sql' => $sql,
                'errors' => $messages,
            ]);
        }

        $stmt = $parser->statements[0] ?? null;

        if ($stmt === null) {
            // Well-formed but unrecognised statement type (SAVEPOINT-like
            // shapes are handled above). We still rewrite tokens to catch
            // expression-level fixes, but log a warning so operators can
            // spot traffic that bypasses structural translation.
            $this->logger?->warning('SQLite query translation: unrecognised statement, falling back to token rewrite', [
                'sql' => $sql,
            ]);

            return $this->restoreInformationSchema([$this->rewriteTokens($parser)], $schemaViews);
        }

        $statements = match (true) {
            $stmt instanceof SelectStatement => [$this->translateSelect($stmt, $parser, $labels)],
            $stmt instanceof InsertStatement => $this->translateInsert($stmt, $parser, $sql),
            $stmt instanceof ReplaceStatement => $this->translateInsert($stmt, $parser, $sql),
            $stmt instanceof CreateStatement => $this->schema->create($stmt, $parser),
            $stmt instanceof AlterStatement => $this->schema->alter($stmt, $parser),
            $stmt instanceof TruncateStatement => $this->schema->truncate($stmt),
            $stmt instanceof SetStatement => [],
            default => [$this->rewriteTokens($parser)],
        };

        return $this->restoreInformationSchema($statements, $schemaViews);
    }

    /**
     * Translates a part of a statement: a list of expressions, a condition,
     * table references.
     *
     * @internal
     *
     * @param array<string, string>|null $columnTypes the types of the columns in it, by their name in lower case, when they are not of a table that exists
     */
    public function translateFragment(string $sql, ?array $columnTypes = null): string
    {
        $this->columnTypes = $columnTypes ?? $this->columnTypes;
        $parser = new Parser();
        $parser->list = (new Lexer($sql))->list;

        return trim($this->rewriteTokens($parser));
    }

    /**
     * The names that MySQL gives to the columns of a result without an alias:
     * a column as it is named in the query, an expression as it is written.
     * SQLite names a column as its table declares it, an expression as it
     * reads after translation.
     *
     * @param array<string, string>|null $columnNames the columns of the tables, by their name in lower case
     *
     * @return array<int, string> by the position of the column
     */
    private static function labels(string $sql, bool $informationSchema, ?array $columnNames = null): array
    {
        if (preg_match('/^SELECT\b/i', $sql) !== 1) {
            return [];
        }

        $list = StatementSplitter::clauses($sql, self::AFTER_SELECT_LIST)[''];
        $list = (string) preg_replace('/^SELECT\s+(?:(?:DISTINCT|DISTINCTROW|ALL|HIGH_PRIORITY|STRAIGHT_JOIN|SQL_\w+)\b\s*)*/i', '', $list);
        $labels = [];
        foreach (StatementSplitter::list($list) as $i => $item) {
            // What is bound is not known here.
            if (str_contains($item, '?') || is_numeric($item) || preg_match('/^(?:NULL|TRUE|FALSE)$/i', $item) === 1) {
                continue;
            }

            if (preg_match("/^'((?:[^'\\\\]|'')*)'$/", $item, $m) === 1) {
                $labels[$i] = str_replace("''", "'", $m[1]);
            } elseif (preg_match('/^[(\s]*(?:(?:`[^`]+`|[\w$]+)\s*\.\s*)*(`[^`]+`|[\w$]+)[)\s]*$/', $item, $m) === 1 && substr_count($item, '(') === substr_count($item, ')')) {
                // SQLite names a column as its table declares it.
                $name = trim($m[1], '`');
                $declared = $columnNames === null ? $name : $columnNames[strtolower($name)] ?? null;
                if ($informationSchema || str_starts_with($item, '(') || $declared !== $name) {
                    $labels[$i] = $informationSchema ? strtoupper($name) : $name;
                }
            } elseif (!str_starts_with($item, "'") && !str_starts_with($item, '"')) {
                $labels[$i] = $item;
            }
        }

        return $labels;
    }

    /**
     * @internal
     */
    public static function quoteLiteral(string $value): string
    {
        return "'" . str_replace("'", "''", $value) . "'";
    }

    /**
     * Puts a name in place of each quoted text, identifier and comment, so
     * that a pattern finds nothing within them.
     *
     * @param string $quotes the quotes to look for: of literals, of identifiers
     *
     * @return array{string, array<string, string>} the SQL, and what each name stands for
     */
    private static function mask(string $sql, string $quotes = "'\"`"): array
    {
        $prefix = '__wppack_q';
        while (str_contains($sql, $prefix)) {
            $prefix .= 'q';
        }

        $patterns = ['/\\*.*?\\*/', '--(?:\\s|$)[^\\n]*', '#[^\\n]*'];
        foreach (str_split($quotes) as $quote) {
            $patterns[] = $quote === '`' ? '`(?:[^`]|``)*`' : $quote . '(?:[^' . $quote . '\\\\]|' . $quote . $quote . '|\\\\.)*' . $quote;
        }

        $masks = [];
        $masked = preg_replace_callback(
            '~' . implode('|', $patterns) . '~s',
            static function (array $m) use (&$masks, $prefix): string {
                $name = $prefix . \count($masks) . '__';
                $masks[$name] = $m[0];

                return $name;
            },
            $sql,
        );

        return [(string) $masked, $masks];
    }

    /**
     * `x + INTERVAL n unit` → DATE_ADD(x, INTERVAL n unit)
     */
    private function rewriteIntervals(string $sql): string
    {
        if (stripos($sql, 'INTERVAL') === false) {
            return $sql;
        }

        // An operand or a value that is quoted is a name in its place.
        [$sql, $masks] = self::mask($sql);

        $operand = "(?<operand>(?:[\\w$]+\\s*)?(?<p>\\((?:[^()']++|'(?:[^'\\\\]|''|\\\\.)*'|(?&p))*\\))|'(?:[^'\\\\]|''|\\\\.)*'|\\?|(?:`[^`]+`|[\\w$]+)(?:\\s*\\.\\s*(?:`[^`]+`|[\\w$]+))*)";
        $value = "(?<value>-?\\d+(?:\\.\\d+)?|\\?|'[^']*'|(?:`[^`]+`|[\\w$]+)(?:\\s*\\.\\s*(?:`[^`]+`|[\\w$]+))*|(?<q>\\((?:[^()]++|(?&q))*\\)))";
        $pattern = "/$operand\\s*(?<sign>[-+])\\s*INTERVAL\\s+$value\\s+(?<unit>[A-Z_]+)\\b/i";

        do {
            $previous = $sql;
            $sql = (string) preg_replace_callback(
                $pattern,
                static function (array $m): string {
                    if (preg_match('/^(?:WHERE|AND|OR|ON|SELECT|BY|THEN|ELSE|WHEN|NOT|SET)$/i', $m['operand']) === 1) {
                        return $m[0];
                    }

                    return \sprintf('%s(%s, INTERVAL %s %s)', $m['sign'] === '+' ? 'DATE_ADD' : 'DATE_SUB', $m['operand'], $m['value'], $m['unit']);
                },
                $sql,
                1,
            );
        } while ($sql !== $previous);

        return strtr($sql, $masks);
    }

    /**
     * GROUP BY a single expression WITH ROLLUP: the groups, then the row of
     * all of them, in which the expression is NULL.
     */
    private function rewriteRollup(string $sql): string
    {
        if (preg_match('/\bWITH\s+ROLLUP\s*$/i', $sql) !== 1) {
            return $sql;
        }

        $sql = SqliteWriteTranslator::numberPlaceholders((string) preg_replace('/\s*\bWITH\s+ROLLUP\s*$/i', '', $sql));
        $clauses = StatementSplitter::clauses($sql, ['FROM', 'WHERE', 'GROUP BY', 'HAVING', 'ORDER BY', 'LIMIT']);
        $groups = StatementSplitter::list($clauses['GROUP BY'] ?? '');
        if (\count($groups) !== 1 || isset($clauses['HAVING']) || isset($clauses['ORDER BY']) || isset($clauses['LIMIT'])) {
            throw new UnsupportedFeatureException($sql, 'sqlite', ['WITH ROLLUP is supported for a single expression of GROUP BY, without HAVING, ORDER BY or LIMIT.']);
        }

        $group = $groups[0];
        $list = (string) preg_replace('/^SELECT\s+/i', '', $clauses['']);
        $items = StatementSplitter::list($list);
        $totals = [];
        $name = preg_quote(trim($group, '`'), '/');
        foreach ($items as $item) {
            if (preg_match('/^(.+?)\s+(?:AS\s+)?(`[^`]+`|[\w$]+)$/is', $item, $m) === 1 && strcasecmp(trim($m[2], '`'), trim($group, '`')) === 0) {
                $totals[] = 'NULL AS ' . $m[2];
            } else {
                [$masked, $masks] = self::mask($item, "'\"");
                $totals[] = strtr((string) preg_replace("/(?<![\\w$.`'])`?$name`?(?![\\w$`'(])/i", 'NULL', $masked), $masks);
            }
        }

        $from = isset($clauses['FROM']) ? ' FROM ' . $clauses['FROM'] : '';
        $where = isset($clauses['WHERE']) ? ' WHERE ' . $clauses['WHERE'] : '';

        return \sprintf(
            'SELECT * FROM (SELECT %s%s%s GROUP BY %s ORDER BY %s) UNION ALL SELECT * FROM (SELECT %s%s%s)',
            $list,
            $from,
            $where,
            $group,
            $group,
            implode(', ', $totals),
            $from,
            $where,
        );
    }

    /**
     * (SELECT ...) UNION (SELECT ...): SQLite has no parentheses around the
     * parts of a compound query.
     */
    private static function unparenthesizeUnion(string $sql): string
    {
        if (!str_starts_with($sql, '(') || stripos($sql, 'UNION') === false) {
            return $sql;
        }

        $result = '';
        $depth = 0;
        $part = '';
        foreach ((new Lexer($sql))->list->tokens as $token) {
            if ($token->type === TokenType::Delimiter) {
                continue;
            }

            if ($token->token === '(' && $token->type === TokenType::Operator) {
                if ($depth++ === 0) {
                    $part = '';

                    continue;
                }
            } elseif ($token->token === ')' && $token->type === TokenType::Operator) {
                if (--$depth === 0) {
                    $result .= preg_match('/^\s*SELECT\b/i', $part) === 1 ? 'SELECT * FROM (' . $part . ')' : '(' . $part . ')';

                    continue;
                }
            }

            if ($depth > 0) {
                $part .= $token->token;
            } else {
                $result .= $token->token;
            }
        }

        return $result;
    }

    /**
     * Replaces each view of information_schema with a name that the parser
     * reads as a table.
     *
     * @param array<string, string> $views views by the name put in their place
     */
    private function replaceInformationSchema(string $sql, array &$views): string
    {
        if (stripos($sql, 'information_schema') === false) {
            return $sql;
        }

        $result = '';
        $tokens = (new Lexer($sql))->list->tokens;
        $count = \count($tokens);
        for ($i = 0; $i < $count; ++$i) {
            $token = $tokens[$i];
            if ($token->type !== TokenType::String && strcasecmp(trim($token->token, '`'), 'information_schema') === 0
                && ($tokens[$i + 1]->token ?? '') === '.' && isset($tokens[$i + 2])) {
                $view = strtoupper(trim($tokens[$i + 2]->token, '`'));
                if (SqliteShowTranslator::informationSchema($view) === null) {
                    throw new UnsupportedFeatureException($sql, 'sqlite', [\sprintf('information_schema.%s is not provided.', $view)]);
                }

                $name = '__wppack_is_' . \count($views) . '__';
                $views[$name] = $view;
                $result .= $name;
                $i += 2;

                // A view without an alias is named by its own name.
                $j = $i + 1;
                while (isset($tokens[$j]) && $tokens[$j]->type === TokenType::Whitespace) {
                    ++$j;
                }
                $next = $tokens[$j] ?? null;
                if ($next === null || $next->type === TokenType::Delimiter || $next->token === ',' || $next->token === ')'
                    || ($next->type === TokenType::Keyword && $next->keyword !== 'AS' && ($next->flags & Token::FLAG_KEYWORD_RESERVED) !== 0)) {
                    $result .= ' AS ' . $this->quoteId($tokens[$i]->token === '' ? $view : trim($tokens[$i]->token, '`'));
                }

                continue;
            }

            $result .= $token->token;
        }

        return $result;
    }

    /**
     * @param list<string>          $statements
     * @param array<string, string> $views
     *
     * @return list<string>
     */
    private function restoreInformationSchema(array $statements, array $views): array
    {
        if ($views === []) {
            return $statements;
        }

        return array_map(static function (string $statement) use ($views): string {
            // In what SQLite reads, a text is in single quotes.
            [$statement, $masks] = self::mask($statement, "'");
            foreach ($views as $name => $view) {
                $statement = (string) preg_replace('/"?' . $name . '"?/', '(' . SqliteShowTranslator::informationSchema($view) . ')', $statement);
            }

            return strtr($statement, $masks);
        }, $statements);
    }

    /**
     * SQLite has no backslash escapes. A literal with one is rewritten so that
     * the parser and SQLite read the same value, since parts of a statement
     * reach SQLite as the parser returned them. SQLite also ends its SQL at a
     * NUL byte, which a serialized object holds: such a value goes as hex.
     */
    private function normalizeLiterals(string $sql): string
    {
        if (!str_contains($sql, '\\')) {
            return $sql;
        }

        $isSchema = preg_match('/^\s*(?:CREATE|ALTER|DROP)\b/i', $sql) === 1;
        $result = '';
        $previous = null;
        foreach ((new Lexer($sql))->list->tokens as $token) {
            if ($token->type === TokenType::String && str_contains($token->token, '\\')) {
                $value = MySQLStringLiteral::decode($token->token);
                $literal = static fn(string $value): string => "'" . str_replace("'", "''", $value) . "'";
                $result .= match (true) {
                    !str_contains($value, '\\') && !str_contains($value, "\0") => $literal($value),
                    $previous === 'LIKE' && str_contains($value, '\\') => $literal(strtr($value, ['\\\\' => '\\', '\\' => "\x1a"])) . " ESCAPE '\x1a'",
                    $isSchema || $previous === 'BINARY' => $token->token,
                    default => "CAST(x'" . bin2hex($value) . "' AS TEXT)",
                };
            } else {
                $result .= $token->token;
            }

            if (!$this->isSemanticVoid($token)) {
                $previous = strtoupper($token->token);
            }
        }

        return $result;
    }

    // ── DML handlers ──

    /**
     * @param array<int, string> $labels
     */
    private function translateSelect(SelectStatement $stmt, Parser $parser, array $labels = []): string
    {
        $rw = $this->createRewriter($parser);
        $labels = array_filter(
            $labels,
            static fn(int $i): bool => isset($stmt->expr[$i]) && $stmt->expr[$i]->alias === null && !str_ends_with((string) $stmt->expr[$i]->expr, '*'),
            \ARRAY_FILTER_USE_KEY,
        );
        $position = 0;
        $isSelectList = true;
        $inGroupBy = false;
        $previous = null;

        // GROUP BY names an alias before a column; SQLite a column before an alias.
        $aliases = [];
        foreach ($stmt->expr as $expression) {
            if ($expression->alias !== null && $expression->expr !== null && !str_contains($expression->expr, '?')) {
                // The parser takes the alias of a CASE for a part of it
                $aliases[strtolower($expression->alias)] = (string) preg_replace('/\s+(?:AS\s+)?[`"\']?' . preg_quote($expression->alias, '/') . '[`"\']?$/i', '', $expression->expr);
            }
        }

        // SELECT a.id FROM a JOIN b ORDER BY id: ORDER BY names a selected column
        // before one of the tables, of which SQLite finds two.
        $selected = [];
        if (\count($stmt->from) + \count($stmt->join ?? []) > 1) {
            foreach ($stmt->expr as $expression) {
                if ($expression instanceof Expression && $expression->alias === null && $expression->table !== null && $expression->column !== null) {
                    $selected[strtolower($expression->column)][] = (string) $expression->expr;
                }
            }
        }
        $inOrderBy = false;

        while ($rw->hasMore()) {
            $token = $rw->peek();
            if ($token === null) {
                break;
            }

            $depth = $rw->getDepth();
            if ($depth === 0 && $token->type === TokenType::Keyword) {
                $inOrderBy = $token->keyword === 'ORDER BY' || ($inOrderBy && !\in_array($token->keyword, ['LIMIT', 'UNION', 'UNION ALL', 'FOR UPDATE'], true));
                $inGroupBy = $token->keyword === 'GROUP BY' || ($inGroupBy && !\in_array($token->keyword, ['HAVING', 'ORDER BY', 'LIMIT', 'UNION', 'UNION ALL', 'WINDOW', 'FOR UPDATE'], true));
            }

            if ($isSelectList && $depth === 0
                && ($token->token === ',' || $token->type === TokenType::Delimiter || ($token->type === TokenType::Keyword && \in_array($token->keyword, self::AFTER_SELECT_LIST, true)))) {
                if (isset($labels[$position])) {
                    $rw->add(' AS ' . $this->quoteId($labels[$position]));
                }
                ++$position;
                $isSelectList = $token->token === ',';
            }

            if ($inGroupBy && $depth === 0 && ($token->type === TokenType::None || ($token->type === TokenType::Symbol && ($token->flags & Token::FLAG_SYMBOL_BACKTICK) !== 0))
                && isset($aliases[strtolower((string) $token->value)]) && $previous !== '.'
                && !\in_array($rw->peekNth(2)?->token, ['.', '('], true)
                && strcasecmp(trim($aliases[strtolower((string) $token->value)], '`'), (string) $token->value) !== 0) {
                $rw->skip();
                $rw->add('(' . $this->translateFragment($aliases[strtolower((string) $token->value)]) . ')');
                $previous = (string) $token->value;

                continue;
            }

            if ($inOrderBy && $depth === 0 && \in_array($token->type, [TokenType::None, TokenType::Symbol], true) && \count($selected[strtolower((string) $token->value)] ?? []) === 1
                && $previous !== '.' && !\in_array($rw->peekNth(2)?->token, ['.', '('], true)) {
                $rw->skip();
                $rw->add($this->translateFragment($selected[strtolower((string) $token->value)][0]));
                $previous = (string) $token->value;

                continue;
            }

            if (!$this->isSemanticVoid($token)) {
                $previous = $token->token;
            }

            // Composed keyword: FOR UPDATE → strip
            if ($token->type === TokenType::Keyword && $token->keyword === 'FOR UPDATE') {
                $rw->skip();
                continue;
            }

            // What only MySQL's optimizer and cache read
            if ($token->type === TokenType::Keyword && \in_array($token->keyword, ['SQL_CALC_FOUND_ROWS', 'SQL_NO_CACHE', 'SQL_CACHE', 'SQL_BIG_RESULT', 'SQL_SMALL_RESULT', 'SQL_BUFFER_RESULT'], true)) {
                $rw->skip();
                continue;
            }

            // FROM DUAL → skip (MySQL-ism for "no tables")
            if ($token->type === TokenType::Keyword && $token->keyword === 'FROM') {
                $next = $rw->peekNth(2);
                if ($next !== null && $next->type === TokenType::Keyword && $next->keyword === 'DUAL') {
                    $rw->skip(); // FROM
                    $rw->skip(); // DUAL
                    continue;
                }
            }

            // INDEX HINTS: USE/FORCE/IGNORE INDEX (...) → skip
            if ($token->type === TokenType::Keyword
                && \in_array($token->keyword, ['USE', 'FORCE', 'IGNORE'], true)) {
                $next = $rw->peekNth(2);
                if ($next !== null && ($next->keyword === 'INDEX' || $next->keyword === 'KEY')) {
                    $rw->skip(); // USE/FORCE/IGNORE
                    $rw->skip(); // INDEX/KEY
                    if ($rw->peek()?->token === '(') {
                        $this->skipMatchingParen($rw);
                    }
                    continue;
                }
            }

            // HAVING without GROUP BY → inject GROUP BY 1
            if ($token->type === TokenType::Keyword && $token->keyword === 'HAVING' && $depth === 0
                && $stmt->having !== null && $stmt->group === null) {
                $rw->add(' GROUP BY 1');
                // Fall through to consume HAVING normally
            }

            // LIMIT: rewrite using AST info
            if ($token->type === TokenType::Keyword && $token->keyword === 'LIMIT' && $depth === 0 && $stmt->limit !== null) {
                $this->rewriteLimit($rw, $stmt->limit->offset, $stmt->limit->rowCount);
                continue;
            }

            $this->inSelectList = $isSelectList;
            try {
                $this->translateExpression($rw);
            } finally {
                $this->inSelectList = false;
            }
        }

        if ($isSelectList && isset($labels[$position])) {
            $rw->add(' AS ' . $this->quoteId($labels[$position]));
        }

        return $rw->getResult();
    }

    /**
     * INSERT and REPLACE. MySQL fills the columns that are left out and have
     * no default with the zero of their type, and generates an ID for 0;
     * the ID generated is returned with the rows, for insert_id.
     *
     * @return list<string>
     */
    private function translateInsert(InsertStatement|ReplaceStatement $stmt, Parser $parser, string $sql): array
    {
        // INSERT ... SET col=val → INSERT ... (col) VALUES (val)
        if ($stmt->set !== null && $stmt->set !== []) {
            $clauses = StatementSplitter::clauses($sql, ['SET', 'ON']);
            $columns = $values = [];
            foreach (StatementSplitter::list($clauses['SET'] ?? '') as $assignment) {
                if (preg_match('/^((?:`[^`]+`|"[^"]+"|[\w$]+)\s*\.\s*)?(`[^`]+`|"[^"]+"|[\w$]+)\s*=(.+)$/s', $assignment, $m) !== 1) {
                    throw new UnsupportedFeatureException($sql, 'sqlite', [\sprintf('The assignment "%s" could not be parsed.', $assignment)]);
                }
                $columns[] = '`' . trim($m[2], '`"') . '`';
                $values[] = trim($m[3]);
            }

            $sql = \sprintf('%s (%s) VALUES (%s)%s', $clauses[''], implode(', ', $columns), implode(', ', $values), isset($clauses['ON']) ? ' ON ' . $clauses['ON'] : '');
            $parser = new Parser($sql);
            $stmt = $parser->statements[0] ?? null;
            if (!$stmt instanceof InsertStatement && !$stmt instanceof ReplaceStatement || ($stmt->set !== null && $stmt->set !== [])) {
                throw new ParserFailureException($sql, 'sqlite', ['INSERT ... SET could not be rewritten.']);
            }
        }

        $dest = $stmt->into?->dest;
        $table = $dest instanceof \PhpMyAdmin\SqlParser\Components\Expression ? $dest->table : null;
        $known = $table !== null && $this->inspector->table($table) !== null ? $this->inspector->columns($table) : [];
        $given = $stmt->into?->columns;
        $autoIncrement = null;
        foreach ($known as $column) {
            if ($column['autoIncrement']) {
                $autoIncrement = $column['name'];
            }
        }

        $missing = [];
        if ($given !== null && $known !== []) {
            $named = array_map('strtolower', $given);
            foreach ($known as $key => $column) {
                if (!\in_array($key, $named, true) && $column['notNull'] && $column['default'] === null && !$column['autoIncrement']
                    && !($column['primary'] && preg_match('/int/i', $column['type']) === 1)) {
                    $missing[$column['name']] = SqliteSchemaTranslator::zeroOf($column['type']);
                }
            }
        }
        if (preg_match('/\bUNION\b/i', $sql) === 1) {
            $missing = [];
        }

        $upsert = $table !== null && $known !== [] ? $this->selectUpsert($table, $given !== null ? array_values($given) : array_values(array_map(static fn(array $column): string => $column['name'], $known)), $sql, $known, $missing) : null;
        if ($upsert !== null) {
            return [$upsert];
        }

        $position = null;
        if ($autoIncrement !== null) {
            $names = $given ?? array_map(static fn(array $column): string => $column['name'], array_values($known));
            foreach ($names as $i => $name) {
                if (strcasecmp($name, $autoIncrement) === 0) {
                    $position = $i;
                }
            }
        }

        $extraColumns = implode('', array_map(fn(string $name): string => ', ' . $this->quoteId($name), array_keys($missing)));
        $extraValues = implode('', array_map(static fn(string $value): string => ', ' . $value, $missing));
        $isIgnore = $stmt->options !== null && $stmt->options->has('IGNORE');

        $rw = $this->createRewriter($parser);
        $names = array_map(strtolower(...), $given ?? array_map(static fn(array $column): string => $column['name'], array_values($known)));
        $phase = 'head';
        $item = 0;
        // The tokens before the current one, without spaces
        $before = [null, null];
        $added = $isBytes = false;
        $selectClauses = [];

        try {
            while ($rw->hasMore()) {
                $token = $rw->peek();
                if ($token === null) {
                    break;
                }

                $depth = $rw->getDepth();
                $keyword = $token->type === TokenType::Keyword ? $token->keyword : null;

                if ($phase === 'head' && $depth === 0 && \in_array($keyword, ['INSERT', 'REPLACE'], true)) {
                    $rw->skip();
                    while (($next = $rw->peek()) !== null && ($this->isSemanticVoid($next)
                        || ($next->type === TokenType::Keyword && \in_array($next->keyword, ['IGNORE', 'LOW_PRIORITY', 'DELAYED', 'HIGH_PRIORITY'], true)))) {
                        $rw->skip();
                    }
                    $rw->add(match (true) {
                        $keyword === 'REPLACE' => 'INSERT OR REPLACE',
                        $isIgnore => 'INSERT OR IGNORE',
                        default => 'INSERT',
                    });

                    continue;
                }

                if ($phase === 'head' && $depth === 0 && $token->token === '(' && $token->type === TokenType::Operator && $given !== null) {
                    $phase = 'columns';
                } elseif ($phase === 'columns' && $depth === 1 && $token->token === ')') {
                    $rw->add($extraColumns);
                    $phase = 'named';
                } elseif (\in_array($phase, ['head', 'named'], true) && $depth === 0 && \in_array($keyword, ['VALUES', 'VALUE'], true)) {
                    $rw->skip();
                    $rw->add('VALUES');
                    $phase = 'values';

                    continue;
                } elseif ($phase === 'values' && $depth === 0 && $token->token === '(') {
                    $item = 0;
                } elseif ($phase === 'values' && $depth === 1 && $token->token === ',') {
                    ++$item;
                } elseif ($phase === 'values' && $depth === 1 && $token->token === ')') {
                    $rw->add($extraValues);
                } elseif ($phase === 'values' && $depth === 1 && $item === $position
                    && \in_array($token->token, ['0', "'0'", '?'], true) && \in_array($this->nextMeaningful($rw)?->token, [',', ')'], true)) {
                    // 0 asks for an ID, as NULL does.
                    $rw->skip();
                    $rw->add($token->token === '?' ? 'NULLIF(?, 0)' : 'NULL');

                    continue;
                } elseif ($phase === 'values' && $depth === 0 && $keyword === 'AS') {
                    // VALUES (...) AS new: the new row, which SQLite names excluded.
                    $rw->skip();
                    $this->rowAlias = trim((string) $rw->skip()?->token, '`');

                    continue;
                } elseif (\in_array($phase, ['head', 'named'], true) && $depth === 0 && $keyword === 'SELECT') {
                    $phase = 'select';
                    $item = 0;
                } elseif ($phase === 'select' && $depth === 0 && $token->token === ',' && $selectClauses === []) {
                    ++$item;
                } elseif ($phase === 'select' && $depth === 0 && $item === $position && $selectClauses === []
                    && \in_array($token->token, ['0', "'0'"], true) && \in_array($before[1], ['SELECT', ','], true) && $this->nextMeaningful($rw)?->token === ',') {
                    // As in VALUES
                    $rw->skip();
                    $rw->add('NULL');

                    continue;
                } elseif ($phase === 'select' && $depth === 0 && $keyword === 'FROM' && !$added) {
                    $rw->add($extraValues . ' ');
                    $added = true;
                } elseif ($phase === 'select' && $depth === 0 && str_starts_with((string) $keyword, 'UNION')) {
                    // Another SELECT, of the same columns
                    $rw->add($added ? '' : $extraValues . ' ');
                    $added = false;
                    $selectClauses = [];
                    $item = 0;
                } elseif ($phase === 'select' && $depth === 0 && $keyword !== null && $keyword !== 'SELECT') {
                    $selectClauses[] = $keyword;
                }

                if ($phase === 'values' && $depth === 1 && $isBytes && ($token->token === ',' || $token->token === ')')) {
                    $rw->add(' AS BLOB)');
                    $isBytes = false;
                } elseif ($phase === 'values' && $depth === 1 && !$isBytes && \in_array($before[1], ['(', ','], true) && !$this->isSemanticVoid($token)
                    && self::isBinaryType($known[$names[$item] ?? '']['type'] ?? '') && !\in_array($this->nextMeaningful($rw)?->token, [',', ')'], true)) {
                    // What a function returns
                    $rw->add('CAST(');
                    $isBytes = true;
                }

                if ($token->token === '?' || $token->type === TokenType::String) {
                    $column = match (true) {
                        $phase === 'values' && $depth === 1 && \in_array($before[1], ['(', ','], true) => $names[$item] ?? null,
                        $phase === 'select' && $depth === 0 && $selectClauses === [] && \in_array($before[1], ['SELECT', ','], true)
                            && self::isBinaryType($known[$names[$item] ?? '']['type'] ?? '') => $names[$item],
                        $phase === 'upsert' && $depth === 0 && $before[1] === '=' => strtolower(trim((string) $before[0], '`"')),
                        default => null,
                    };
                    $type = $known[$column ?? '']['type'] ?? '';
                    if ((self::isNumberType($type) || self::isBinaryType($type)) && (\in_array($next = $this->nextMeaningful($rw)?->token, [',', ')', ';', null], true) || ($phase === 'select' && preg_match('/^(?:FROM|UNION|ON\b)/i', $next) === 1))) {
                        $rw->skip();
                        $rw->add(self::storedValue($token->token === '?' ? '?' : self::quoteLiteral((string) $token->value), $type));
                        $before = [$before[1], '?'];

                        continue;
                    }
                }
                if (!$this->isSemanticVoid($token)) {
                    $before = [$before[1], $token->token];
                }

                // ON DUPLICATE KEY UPDATE → ON CONFLICT DO UPDATE SET
                if ($depth === 0 && $keyword === 'ON' && $rw->peekNth(2)?->keyword === 'DUPLICATE') {
                    if ($phase === 'select') {
                        if (!$added) {
                            $rw->add($extraValues);
                            $added = true;
                        }
                        // SQLite reads ON after a SELECT without WHERE as a join.
                        if (array_intersect($selectClauses, ['WHERE', 'GROUP BY', 'HAVING', 'ORDER BY', 'LIMIT']) === []) {
                            $rw->add(' WHERE true');
                        }
                    }
                    while (($taken = $rw->take()) !== null && $taken->keyword !== 'UPDATE') {
                        // ON DUPLICATE KEY UPDATE
                    }
                    $rw->add(' ON CONFLICT DO UPDATE SET');
                    $phase = 'upsert';
                    $this->inUpsert = true;

                    continue;
                }

                if ($token->type === TokenType::Keyword && $token->keyword === 'LIMIT') {
                    $this->rewriteLimitFromTokens($rw);

                    continue;
                }

                $this->translateExpression($rw);
            }
        } finally {
            $this->inUpsert = false;
            $this->rowAlias = null;
        }

        if ($phase === 'select' && !$added) {
            $rw->add($extraValues);
        }

        $result = (string) preg_replace('/^\s*(INSERT(?: OR \w+)?)\s+/', '$1 ', rtrim($rw->getResult(), "; \t\r\n"));
        if ($known !== []) {
            $result .= $autoIncrement !== null
                ? ' RETURNING ' . $this->quoteId($autoIncrement) . ' AS "' . SqliteDriver::INSERT_ID . '"'
                : ' RETURNING 0 AS "' . SqliteDriver::INSERT_ID . '"';
        }

        return [$result];
    }

    /**
     * `INSERT ... SELECT ... FROM a ON DUPLICATE KEY UPDATE b = a.c`: the rows
     * are kept, those that exist updated and the others inserted.
     *
     * @param list<string>                                  $names
     * @param array<string, array{name: string, type: string}> $known
     * @param array<string, string>                         $missing values of columns that are not given
     */
    private function selectUpsert(string $table, array $names, string $sql, array $known, array $missing): ?string
    {
        if (preg_match('/^(?:INSERT)\b[^(]*(?:\([^()]*\)\s*)?(SELECT\b.+?)\s+ON\s+DUPLICATE\s+KEY\s+UPDATE\s+(.+)$/is', trim($sql), $m) !== 1) {
            return null;
        }

        $from = StatementSplitter::clauses($m[1], ['FROM', 'WHERE', 'GROUP BY', 'HAVING', 'ORDER BY', 'LIMIT'])['FROM'] ?? '';
        preg_match_all('/(?:^|,|\bJOIN\s)\s*(?:`?[\w$]+`?\s*\.\s*)?(`[^`]+`|[\w$]+)(?:\s+(?:AS\s+)?(?!(?:ON|USING|LEFT|RIGHT|INNER|CROSS|NATURAL|JOIN|USE|FORCE|IGNORE|STRAIGHT_JOIN)\b)(`[^`]+`|[\w$]+))?/i', $from, $tables, \PREG_SET_ORDER);
        $upsert = SelectUpsert::parse($names, $m[1], $m[2], array_map(static fn(array $t): string => trim($t[2] ?? $t[1], '`'), $tables));
        $keys = array_filter($this->inspector->uniqueKeys($table), static fn(array $key): bool => array_udiff($key, $names, strcasecmp(...)) === []);
        if ($upsert === null || $keys === []) {
            return null;
        }

        $read = $this->translate($upsert->read);
        if (\count($read) !== 1) {
            return null;
        }

        $columns = array_change_key_case($upsert->columns);
        $type = static fn(string $column): string => $known[strtolower($column)]['type'] ?? '';
        // The driver binds the values to the first statement
        $values = $setters = [];
        foreach ($upsert->assignments as $column => $value) {
            $value = (string) preg_replace_callback('/\'(?:[^\']|\'\')*\'|"(?:[^"]|"")*"|\?/', static function (array $m) use (&$values): string {
                if ($m[0] !== '?') {
                    return $m[0];
                }
                $values[] = '? AS _p' . \count($values);

                return '_source._p' . (\count($values) - 1);
            }, $this->translateFragment($value));
            $setters[] = $this->quoteId($column) . ' = ' . self::storedValue($value, $type($column));
        }

        $target = $this->quoteId($table);
        $rows = '"_wppack_rows_' . bin2hex(random_bytes(4)) . '"';
        $match = implode(' OR ', array_map(
            fn(array $key): string => '(' . implode(' AND ', array_map(fn(string $column): string => \sprintf('%s.%s = _source.%s', $target, $this->quoteId($column), $columns[strtolower($column)]), $key)) . ')',
            $keys,
        ));

        // The driver runs these as one
        return SqliteDriver::scriptMarker() . ' ' . implode(";\n", [
            \sprintf('CREATE TEMP TABLE %s AS WITH _rows AS (%s) SELECT %s FROM _rows', $rows, $read[0], implode(', ', ['_rows.*', ...$values])),
            \sprintf('UPDATE %s SET %s FROM temp.%s AS _source WHERE %s', $target, implode(', ', $setters), $rows, $match),
            \sprintf(
                'INSERT INTO %s (%s) SELECT %s FROM temp.%s AS _source WHERE NOT EXISTS (SELECT 1 FROM %s WHERE %s)',
                $target,
                implode(', ', array_map($this->quoteId(...), [...$names, ...array_keys($missing)])),
                implode(', ', [...array_map(fn(string $name): string => self::storedValue('_source.' . $columns[strtolower($name)], $type($name)), $names), ...array_values($missing)]),
                $rows,
                $target,
                $match,
            ),
            'DROP TABLE IF EXISTS temp.' . $rows,
        ]);
    }

    private function nextMeaningful(QueryRewriter $rw): ?Token
    {
        for ($i = 2; ($token = $rw->peekNth($i)) !== null; ++$i) {
            if (!$this->isSemanticVoid($token)) {
                return $token;
            }
        }

        return null;
    }

    private function quoteId(string $identifier): string
    {
        return SqliteTableDefinition::quote($identifier);
    }

    // ── Expression translation ──

    /**
     * Translate the next token from the rewriter, handling function and operator transforms.
     *
     * This is the core expression translator called by all DML handlers.
     * String literals pass through untouched (consume as-is).
     */
    private function translateExpression(QueryRewriter $rw): void
    {
        $token = $rw->peek();
        if ($token === null) {
            return;
        }

        // ! → NOT, except in !=
        if ($token->type === TokenType::Operator && $token->token === '!') {
            $rw->skip();
            $rw->add('NOT ');

            return;
        }

        // && and || are AND and OR in MySQL; <=> is IS.
        if ($token->type === TokenType::Operator && \in_array($token->token, ['&&', '||', '<=>'], true)) {
            $rw->skip();
            $rw->add(match ($token->token) {
                '&&' => ' AND ',
                '||' => ' OR ',
                default => ' IS ',
            });

            return;
        }

        if ($token->type === TokenType::Keyword && \in_array($token->keyword, ['DIV', 'MOD'], true) && $rw->peekNth(2)?->token !== '(') {
            $rw->skip();
            $rw->add($token->keyword === 'DIV' ? ' / ' : ' % ');

            return;
        }

        // MySQL divides as decimals, SQLite integers as integers.
        if ($token->type === TokenType::Operator && $token->token === '/') {
            $rw->skip();
            $rw->add('* 1.0 / ');

            return;
        }

        // @@time_zone, @@global.sql_mode
        if ($token->type === TokenType::Symbol && str_starts_with($token->token, '@@')) {
            $rw->skip();
            $name = substr($token->token, 2);
            if (\in_array(strtolower($name), ['global', 'session', 'local'], true) && $rw->peekRaw()?->token === '.') {
                $rw->skip();
                $name = (string) $rw->skip()?->token;
            }
            $rw->add(SqliteShowTranslator::variable(trim($name, '`')));

            return;
        }

        // @a: a variable that SET has given a value
        if ($token->type === TokenType::Symbol && preg_match('/^@[`"\']?([\w.$]+)[`"\']?$/', $token->token, $variable) === 1 && $rw->peekNth(2)?->token !== ':=') {
            $rw->skip();
            $rw->add(\sprintf('_WPPACK_VARIABLE(%s)', self::quoteLiteral(strtolower($variable[1]))));

            return;
        }

        // _binary 'a', _utf8mb4'a': there is one character set
        if (preg_match('/^_(?:binary|utf8mb4|utf8mb3|utf8|latin1|ascii)$/i', $token->token) === 1 && $rw->peekNth(2)?->type === TokenType::String) {
            $rw->skip();

            return;
        }

        // b'101'
        if (preg_match("/^b'([01]+)'$/i", $token->token, $bits) === 1) {
            $rw->skip();
            $rw->add((string) bindec($bits[1]));

            return;
        }
        if (strcasecmp($token->token, 'b') === 0 && $rw->peekNth(2)?->type === TokenType::String && $rw->peekNth(2)->position === $token->position + 1 && preg_match('/^[01]+$/', (string) $rw->peekNth(2)->value) === 1) {
            $rw->skip();
            $rw->add((string) bindec((string) $rw->skip()?->value));

            return;
        }

        if ($token->type === TokenType::Keyword && $token->keyword === 'RLIKE') {
            $rw->skip();
            $rw->add('REGEXP');

            return;
        }

        if ($this->inUpsert && $this->rowAlias !== null && $rw->peekNth(2)?->token === '.'
            && strcasecmp(trim($token->token, '`'), $this->rowAlias) === 0 && $rw->previous()?->token !== '.') {
            $rw->skip();
            $rw->add('excluded');

            return;
        }

        // A keyword that names a table or column: order.item_id, t.order
        if ($token->type === TokenType::Keyword && ($rw->peekNth(2)?->token === '.' || $rw->previous()?->token === '.')
            && preg_match('/^[A-Za-z_]\w*$/', $token->token) === 1) {
            $rw->skip();
            $rw->add($this->quoteId($token->token));

            return;
        }

        if ($token->type === TokenType::Keyword && $token->keyword !== null && $rw->peekNth(2)?->token === '(') {
            // VALUES(col) in ON DUPLICATE KEY UPDATE → excluded.col
            if ($this->inUpsert && $token->keyword === 'VALUES') {
                $rw->skip();
                $rw->skip();
                $inner = $rw->skip();
                $rw->skip();
                $plain = $inner !== null && ($inner->type === TokenType::None || ($inner->type === TokenType::Keyword && ($inner->flags & Token::FLAG_KEYWORD_RESERVED) === 0));
                $rw->add('excluded.' . ($plain ? $inner->token : $this->quoteId(trim((string) $inner?->token, '`"'))));

                return;
            }

            // INSERT(str, pos, len, new)
            if ($token->keyword === 'INSERT') {
                $rw->skip();
                $rw->add('_WPPACK_INSERT');

                return;
            }

            if (!$this->inJson && $token->keyword === 'JSON_ARRAY_APPEND') {
                $this->inJson = true;
                try {
                    $args = array_map($this->transformArgExpression(...), $this->extractFunctionArgs($rw) ?? []);
                } finally {
                    $this->inJson = false;
                }
                if (\count($args) !== 3) {
                    throw new UnsupportedFeatureException('JSON_ARRAY_APPEND', 'sqlite', ['JSON_ARRAY_APPEND takes a document, a path and a value.']);
                }
                $rw->add(\sprintf("_WPPACK_JSON(json_insert(%s, %s || '[#]', %s))", ...$args));

                return;
            }

            // SQLite writes JSON without spaces, MySQL with.
            if (!$this->inJson && \in_array($token->keyword, self::JSON_RESULTS, true)) {
                $this->inJson = true;
                try {
                    $depth = $rw->getDepth();
                    $rw->skip();
                    $rw->add('_WPPACK_JSON(' . ($token->keyword === 'JSON_ARRAYAGG' ? 'json_group_array' : strtolower($token->keyword)));
                    $rw->consume();
                    while ($rw->peek() !== null && $rw->getDepth() > $depth) {
                        $this->translateExpression($rw);
                    }
                    $rw->add(')');
                } finally {
                    $this->inJson = false;
                }

                return;
            }
        }

        if ($this->columnTypes !== null && ($token->type === TokenType::None || ($token->type === TokenType::Symbol && ($token->flags & Token::FLAG_SYMBOL_BACKTICK) !== 0)
                // hash, status, type
                || ($token->type === TokenType::Keyword && ($token->flags & Token::FLAG_KEYWORD_RESERVED) === 0 && isset($this->columnTypes[strtolower($token->token)])))
            && $rw->previous()?->token !== '.' && $this->translateComparedColumn($rw)) {
            return;
        }

        // DATE_FORMAT(post_date, '%H.%i') >= 7.300000 (WP_Date_Query): the
        // REAL makes SQLite compare the text as a number, as MySQL does.
        if ($token->type === TokenType::Number && str_contains($token->token, '.')
            && \in_array($rw->previous()?->token, ['=', '<', '>', '<=', '>=', '<>', '!='], true)) {
            $rw->skip();
            $rw->add(' CAST(' . $token->token . ' AS REAL)');

            return;
        }

        // String literals → pass through (with ISO 8601 date normalization for SQLite)
        if ($token->type === TokenType::String) {
            $raw = $token->token;
            // ISO 8601: '2024-01-15T10:30:45Z' → '2024-01-15 10:30:45'
            if (preg_match("/^'(\\d{4}-\\d{2}-\\d{2})T(\\d{2}:\\d{2}:\\d{2})Z?'$/", $raw, $m)) {
                $rw->skip();
                $rw->add("'" . $m[1] . ' ' . $m[2] . "'");

                return;
            }
            $rw->consume();

            return;
        }

        if ($token->type !== TokenType::Keyword || $token->keyword === null) {
            // Non-keyword tokens (operators, numbers, identifiers, symbols) → consume
            $rw->consume();

            return;
        }

        $kw = $token->keyword;

        // FROM DUAL → skip (MySQL compatibility — SQLite has no DUAL table)
        if ($kw === 'FROM') {
            $next = $rw->peekNth(2);
            if ($next !== null && $next->type === TokenType::Keyword && $next->keyword === 'DUAL') {
                $rw->skip(); // FROM
                $rw->skip(); // DUAL

                return;
            }
        }

        // ── Composed keywords ──
        if ($kw === 'FOR UPDATE') {
            $rw->skip();

            return;
        }

        // ── Zero-arg functions: NOW() → datetime('now') ──
        if (isset(self::ZERO_ARG_MAP[$kw])
            && $rw->peekNth(2)?->token === '('
            && $rw->peekNth(3)?->token === ')') {
            $rw->skip(); // function name
            $rw->skip(); // (
            $rw->skip(); // )
            $rw->add(self::ZERO_ARG_MAP[$kw]);

            return;
        }

        // NOW(6): a time has whole seconds
        if (isset(self::ZERO_ARG_MAP[$kw]) && $rw->peekNth(2)?->token === '(' && $rw->peekNth(3)?->type === TokenType::Number && $rw->peekNth(4)?->token === ')') {
            for ($i = 0; $i < 4; ++$i) {
                $rw->skip();
            }
            $rw->add(self::ZERO_ARG_MAP[$kw]);

            return;
        }

        // ── Standalone keyword replacements ──
        if (isset(self::KEYWORD_MAP[$kw])
            && $rw->peekNth(2)?->token !== '(') {
            $rw->skip();
            $rw->add(self::KEYWORD_MAP[$kw]);

            return;
        }

        // ── Function renames ──
        if (isset(self::RENAME_MAP[$kw])
            && $rw->peekNth(2)?->token === '(') {
            $rw->skip();
            $rw->add(self::RENAME_MAP[$kw]);

            return;
        }

        // ── Structural transforms ──
        if ($rw->peekNth(2)?->token === '(') {
            if ($this->tryStructuralTransform($rw, $kw)) {
                return;
            }
        }

        // ── LIMIT ──
        if ($kw === 'LIMIT') {
            $this->rewriteLimitFromTokens($rw);

            return;
        }

        // ── LIKE BINARY → GLOB with pattern conversion ──
        if ($kw === 'LIKE') {
            $next = $rw->peekNth(2);
            if ($next !== null && $next->type === TokenType::Keyword && $next->keyword === 'BINARY') {
                $rw->skip(); // LIKE
                $rw->skip(); // BINARY
                $rw->add('GLOB');
                $patternToken = $rw->peek();
                if ($patternToken !== null && $patternToken->type === TokenType::String) {
                    $rw->skip();
                    $pattern = str_replace(['%', '_'], ['*', '?'], (string) $patternToken->value);
                    $rw->add("'" . str_replace("'", "''", $pattern) . "'");
                }

                return;
            }

            // ── LIKE: add ESCAPE '\' so MySQL's default escape behaviour works in SQLite ──
            $rw->consume(); // consume LIKE
            $patternToken = $rw->peek();

            if ($patternToken !== null && $patternToken->type === TokenType::String) {
                $rawToken = $patternToken->token;
                if (str_contains($rawToken, '\\_') || str_contains($rawToken, '\\%')) {
                    $rw->skip();
                    $inner = mb_substr($rawToken, 1, -1);
                    $escaped = str_replace(['\\_', '\\%'], ["\x1a_", "\x1a%"], $inner);
                    $rw->add("'" . $escaped . "' ESCAPE '\x1a'");

                    return;
                }
            }

            // LIKE ('a%'), LIKE CONCAT('%', a)
            if ($patternToken?->token === '(' || $rw->peekNth(2)?->token === '(') {
                $pattern = '';
                $depth = 0;
                do {
                    $token = $rw->take();
                    $pattern .= $token->token ?? '';
                    $depth += match ($token?->token) {
                        '(' => 1,
                        ')' => -1,
                        default => 0,
                    };
                } while ($token !== null && ($depth > 0 || $token->token !== ')'));
                $rw->add(' ' . $this->translateFragment($pattern) . ($rw->peek()?->keyword === 'ESCAPE' ? '' : " ESCAPE '\\'"));

                return;
            }

            // For parameterised patterns (?) and plain string patterns:
            // MySQL treats \ as the default LIKE escape character; SQLite does not.
            // Peek past the pattern token to check for an explicit ESCAPE clause.
            $afterPattern = $rw->peekNth(2);
            $hasEscape = $afterPattern !== null
                && $afterPattern->type === TokenType::Keyword
                && $afterPattern->keyword === 'ESCAPE';

            if (!$hasEscape) {
                // Consume the pattern token, then append ESCAPE '\'
                $rw->consume();
                $rw->add(" ESCAPE '\\'");
            }

            return;
        }

        // ── CAST(x AS SIGNED/UNSIGNED) → CAST(x AS INTEGER) ──
        if ($kw === 'SIGNED' || $kw === 'UNSIGNED') {
            $rw->skip();
            $rw->add('INTEGER');

            return;
        }

        // ── CAST(x AS CHAR) → CAST(x AS TEXT) ──
        if ($kw === 'CHAR' && $rw->getDepth() > 0) {
            $rw->skip();
            $rw->add('TEXT');

            return;
        }

        // ── LOW_PRIORITY / DELAYED / HIGH_PRIORITY → skip ──
        if (\in_array($kw, ['LOW_PRIORITY', 'DELAYED', 'HIGH_PRIORITY'], true)) {
            $rw->skip();

            return;
        }

        // ── BINARY: CAST context → BLOB; `= BINARY 'x'` compares with case ──
        if ($kw === 'BINARY') {
            $previous = $rw->previous();
            $isType = $previous !== null && \in_array($previous->keyword ?? $previous->token, ['AS', ','], true);
            $rw->skip();
            $operand = $rw->peek();
            if ($isType && $rw->getDepth() > 0) {
                $rw->add('BLOB');
            } elseif ($operand !== null && \in_array($operand->type, [TokenType::String, TokenType::Symbol, TokenType::None, TokenType::Number], true)) {
                // Text is compared without its case here (COLLATE NOCASE):
                // the operand's own collation is what makes it BINARY.
                $rw->consume();
                while ($this->isQualifiedNext($rw)) {
                    $rw->consume();
                    $rw->consume();
                }
                $rw->add(' COLLATE BINARY');
            }

            return;
        }

        // ── COLLATE x_bin / x_cs → BINARY, x_ci → NOCASE, others dropped ──
        if ($kw === 'COLLATE') {
            $rw->skip(); // COLLATE
            $name = strtolower(trim((string) $rw->peek()?->token, '`\'"'));
            $rw->skip(); // collation name
            $collation = match (true) {
                $name === 'binary', str_ends_with($name, '_bin'), str_ends_with($name, '_cs') => 'BINARY',
                str_ends_with($name, '_ci') => 'NOCASE',
                default => null,
            };
            if ($collation !== null) {
                $rw->add('COLLATE ' . $collation);
            }

            return;
        }

        // ── Empty IN clause: IN () → IN (NULL) ──
        if ($kw === 'IN') {
            $rw->consume(); // IN
            $next = $rw->peek();
            if ($next !== null && $next->token === '(') {
                $afterOpen = $rw->peekNth(2);
                if ($afterOpen !== null && $afterOpen->token === ')') {
                    $rw->skip(); // (
                    $rw->skip(); // )
                    $rw->add('(NULL)');

                    return;
                }
            }

            return;
        }

        // Default: consume
        $rw->consume();
    }

    /**
     * Translates `col = expr, col2 = expr`: the names are columns to set,
     * not to compare.
     *
     * @internal
     *
     * @param list<string> $assignments
     * @param string|null  $table       the table of the columns, for what they store
     */
    public function translateAssignments(array $assignments, ?string $table = null): string
    {
        $columns = $table !== null && $this->inspector->table($table) !== null ? $this->inspector->columns($table) : [];

        return implode(', ', array_map(function (string $assignment) use ($columns): string {
            if (preg_match('/^((?:`[^`]+`|"[^"]+"|[\w$]+))\s*=(?!=)\s*(.+)$/s', $assignment, $m) !== 1) {
                return $this->translateFragment($assignment);
            }

            $name = trim($m[1], '`"');
            $column = $columns[strtolower($name)] ?? null;
            // Out of strict mode MySQL stores the zero of the type
            if (strcasecmp(trim($m[2]), 'NULL') === 0 && ($column['notNull'] ?? false)) {
                return $this->quoteId($name) . ' = ' . SqliteSchemaTranslator::zeroOf($column['type']);
            }
            $value = $this->translateFragment($m[2]);

            return $this->quoteId($name) . ' = ' . (preg_match("/^(?:\\?|'[^']*'|\"[^\"]*\")$/", trim($m[2])) === 1 || self::isBinaryType($column['type'] ?? '')
                ? self::storedValue($value, $column['type'] ?? '')
                : $value);
        }, $assignments));
    }

    /**
     * A text that is written to a column, converted if that is one of numbers
     * or of bytes: SQLite finds no text equal to a BLOB.
     */
    private static function storedValue(string $value, string $type): string
    {
        if (self::isBinaryType($type)) {
            return \sprintf('CAST(%s AS BLOB)', $value);
        }

        return self::isNumberType($type) && preg_match("/^'-?\d+'$/", $value) !== 1
            ? \sprintf('_WPPACK_NUMBER(%s, %d)', $value, preg_match('/int|bool|bit|year/i', $type))
            : $value;
    }

    /**
     * The types of the columns of the tables a statement names.
     *
     * @return array<string, string>|null
     */
    private function columnTypesOf(string $sql): ?array
    {
        $this->columnNames = null;
        if (!$this->inspector->isAvailable()) {
            return null;
        }

        $types = $this->columnNames = [];
        preg_match_all('/\b(?:FROM|JOIN|UPDATE|INTO)\s+(?:`?[\w$]+`?\s*\.\s*)?`?([\w$]+)`?/i', self::mask($sql, "'\"")[0], $matches);
        foreach (array_unique($matches[1]) as $name) {
            if ($this->inspector->table($name) === null) {
                continue;
            }
            foreach ($this->inspector->columns($name) as $key => $column) {
                $this->columnNames[$key] ??= $column['name'];
                // A name that is a number in one table and a text in another is a text.
                if (!isset($types[$key]) || self::isNumberType($types[$key])) {
                    $types[$key] = $column['type'];
                }
            }
        }

        return $types;
    }

    /**
     * `a JOIN b ON id = b.a_id JOIN c`: a name in a condition is of the tables
     * joined so far in MySQL, and of any of them in SQLite.
     */
    private function qualifyConditions(string $sql): string
    {
        [$masked, $masks] = self::mask($sql, "'\"");
        $from = preg_match('/^\s*SELECT\b/i', $masked) === 1
            ? StatementSplitter::clauses($masked, ['FROM', 'WHERE', 'GROUP BY', 'HAVING', 'ORDER BY', 'LIMIT', 'UNION', 'UNION ALL'])['FROM'] ?? ''
            : '';
        $references = preg_split('/\bJOIN\b/i', $from) ?: [];
        if (\count($references) < 3 || preg_match('/\bSELECT\b/i', $from) === 1) {
            return $sql;
        }

        $columns = [];
        foreach ($references as $reference) {
            if (preg_match('/^[\s(]*(?:`?[\w$]+`?\s*\.\s*)?(`[^`]+`|[\w$]+)(?:\s+(?:AS\s+)?(?!(?:ON|USING|LEFT|RIGHT|INNER|CROSS|NATURAL|USE|FORCE|IGNORE)\b)(`[^`]+`|[\w$]+))?/i', $reference, $m) !== 1) {
                return $sql;
            }
            $columns[$m[2] ?? $m[1]] = $this->inspector->columns(trim($m[1], '`'));
        }

        foreach ($references as $i => $reference) {
            $condition = preg_split('/\bON\b/i', $reference, 2)[1] ?? null;
            if ($condition === null) {
                continue;
            }
            $having = static fn(array $tables, string $name): array => array_keys(array_filter($tables, static fn(array $of): bool => isset($of[strtolower($name)])));
            $references[$i] = substr($reference, 0, -\strlen($condition)) . preg_replace_callback(
                '/(?<![\w$`.])(`?)([A-Za-z_][\w$]*)\1(?![\w$`]|\s*[.(])/',
                static function (array $m) use ($columns, $i, $having): string {
                    $joined = $having(\array_slice($columns, 0, $i + 1), $m[2]);

                    return \count($joined) === 1 && $having(\array_slice($columns, $i + 1), $m[2]) !== [] ? $joined[0] . '.' . $m[0] : $m[0];
                },
                $condition,
            );
        }

        $qualified = implode('JOIN', $references);

        return $qualified === $from ? $sql : strtr(substr_replace($masked, $qualified, (int) strpos($masked, $from), \strlen($from)), $masks);
    }

    /**
     * `hash IN ('a', 'b')` and `hash BETWEEN 'a' AND 'b'` of a binary column
     *
     * @param int $length of the name of the column, in tokens
     */
    private function translateBinaryRange(QueryRewriter $rw, int $length): bool
    {
        $n = $length + 1;
        $n += $rw->peekNth($n)?->keyword === 'NOT' ? 1 : 0;
        $operator = (string) $rw->peekNth($n)?->keyword;
        $isList = \in_array($operator, ['IN', 'NOT IN'], true);
        if (!$isList && !\in_array($operator, ['BETWEEN', 'NOT BETWEEN'], true)) {
            return false;
        }

        $values = [];
        for ($k = $n + ($isList ? 2 : 1); ($token = $rw->peekNth($k)) !== null; ++$k) {
            if ($token->type === TokenType::String || $token->token === '?') {
                $values[] = \sprintf('CAST(%s AS BLOB)', $token->token === '?' ? '?' : self::quoteLiteral((string) $token->value));
                if (!$isList && \count($values) === 2) {
                    break;
                }
            } elseif ($token->token === ')' && $isList && $values !== []) {
                break;
            } elseif ($token->token !== ',' && $token->keyword !== 'AND') {
                return false;
            }
        }

        for ($i = 0; $i < $length; ++$i) {
            $this->consumeName($rw);
        }
        for ($i = $length; $i < $k; ++$i) {
            $rw->skip();
        }
        $rw->add(\sprintf($isList ? ' %s (%s)' : ' %s %s', str_starts_with($operator, 'NOT') || $n > $length + 1 ? 'NOT ' . ($isList ? 'IN' : 'BETWEEN') : $operator, implode($isList ? ', ' : ' AND ', $values)));

        return true;
    }

    /**
     * A key or a hash; what a BLOB holds is not compared.
     */
    private static function isBinaryType(string $type): bool
    {
        return preg_match('/^(?:var)?binary\b/i', $type) === 1;
    }

    private static function isNumberType(string $type): bool
    {
        return preg_match('/int|dec|numeric|float|double|real|bool|bit|year/i', $type) === 1;
    }

    /**
     * MySQL compares a text with a number as numbers, and with a time as
     * times; SQLite compares them as texts. A column that is compared so is
     * converted, unless it holds numbers or times already. A column of
     * numbers compared with a text that is no number is compared with the
     * number MySQL reads in it.
     */
    private function translateComparedColumn(QueryRewriter $rw): bool
    {
        // In ON DUPLICATE KEY UPDATE, a column to set.
        if ($this->inUpsert && $rw->getDepth() === 0 && \in_array($rw->previous()?->token, [',', 'UPDATE'], true)) {
            return false;
        }

        // The name: a, t.a, `t`.`a`
        $n = 1;
        while (true) {
            $part = $rw->peekNth($n);
            if ($part === null || ($n > 1 && $part->type !== TokenType::None && $part->type !== TokenType::Symbol && $part->type !== TokenType::Keyword)) {
                return false;
            }
            if ($rw->peekNth($n + 1)?->token !== '.') {
                break;
            }
            $n += 2;
        }

        $name = strtolower(trim((string) $rw->peekNth($n)?->token, '`'));
        $operator = $rw->peekNth($n + 1);
        $operand = $rw->peekNth($n + 2);
        if ($operator === null || $operand === null) {
            return false;
        }

        $type = $this->columnTypes[$name] ?? null;
        if ($type !== null && self::isBinaryType($type) && $operator->type === TokenType::Operator && \in_array($operator->token, ['=', '<', '>', '<=', '>=', '<>', '!='], true)
            && ($operand->type === TokenType::String || $operand->token === '?')) {
            for ($i = 0; $i <= $n; ++$i) {
                $this->consumeName($rw);
            }
            $rw->skip();
            $rw->add(\sprintf(' CAST(%s AS BLOB)', $operand->token === '?' ? '?' : self::quoteLiteral((string) $operand->value)));

            return true;
        }
        if ($type !== null && self::isBinaryType($type) && $this->translateBinaryRange($rw, $n)) {
            return true;
        }
        $isNumber = $type !== null && self::isNumberType($type);
        $isTime = $type !== null && preg_match('/^(?:date|time|year)/i', $type) === 1;
        $kind = null;

        if ($type !== null && preg_match('/^(?:date|timestamp)/i', $type) === 1 && $this->translateComparedDate($rw, $n)) {
            return true;
        }

        if ($operator->type === TokenType::Operator && \in_array($operator->token, ['=', '<', '>', '<=', '>=', '<>', '!=', '<=>'], true)) {
            $kind = match (true) {
                $operand->type === TokenType::Number,
                $operand->token === '-' && $rw->peekNth($n + 3)?->type === TokenType::Number,
                $operand->type === TokenType::Keyword && \in_array($operand->keyword, self::NUMBER_FUNCTIONS, true) && $rw->peekNth($n + 3)?->token === '(' => 'number',
                $operand->type === TokenType::Keyword && \in_array($operand->keyword, self::TIME_FUNCTIONS, true) => 'time',
                $operand->type === TokenType::String && $isNumber => 'text',
                default => null,
            };
        } elseif ($operator->type === TokenType::Keyword && $operator->keyword === 'IN' && $operand->token === '(') {
            $kind = 'number';
            for ($k = $n + 3; ($item = $rw->peekNth($k)) !== null && $item->token !== ')'; ++$k) {
                if ($item->type !== TokenType::Number && $item->token !== ',') {
                    $kind = null;

                    break;
                }
            }
        } elseif ($operator->type === TokenType::Keyword && $operator->keyword === 'BETWEEN' && $operand->type === TokenType::Number) {
            $kind = 'number';
        }

        if ($kind === null || ($kind === 'number' && $isNumber) || ($kind === 'time' && ($isTime || $isNumber))) {
            return false;
        }

        if ($kind === 'text') {
            $value = trim((string) $operand->value);
            if (is_numeric($value)) {
                return false;
            }
            for ($i = 0; $i <= $n; ++$i) {
                $this->consumeName($rw);
            }
            $rw->skip();
            $rw->add(' ' . (preg_match('/^[-+]?(?:\d+\.?\d*|\.\d+)(?:e[-+]?\d+)?/i', $value, $m) === 1 ? $m[0] : '0'));

            return true;
        }

        $name = '';
        for ($i = 0; $i < $n; ++$i) {
            $part = $rw->skip();
            $name .= match (true) {
                $part === null => '',
                $part->type === TokenType::Symbol, $part->type === TokenType::Keyword && $part->token !== '.' => $this->quoteId((string) $part->value),
                default => $part->token,
            };
        }
        $rw->add($kind === 'number' ? 'CAST(' . $name . ' AS NUMERIC)' : '_WPPACK_DATETIME(' . $name . ')');

        return true;
    }

    /**
     * MySQL compares a column of dates or times with a number as a date or
     * time that the number writes (20231231, 20231231235959, 231231, 0):
     * the column and the number are compared as times. With a number that
     * writes no date, as the number the column reads as: 20231231235959.
     *
     * @param int $n the position of the last part of the name of the column
     */
    private function translateComparedDate(QueryRewriter $rw, int $n): bool
    {
        $operator = $rw->peekNth($n + 1);
        if ($operator === null) {
            return false;
        }

        if ($operator->type === TokenType::Operator && \in_array($operator->token, ['=', '<', '>', '<=', '>=', '<>', '!=', '<=>'], true)) {
            $numbers = [$n + 2];
        } elseif ($operator->type === TokenType::Keyword && $operator->keyword === 'BETWEEN' && $rw->peekNth($n + 3)?->keyword === 'AND') {
            $numbers = [$n + 2, $n + 4];
        } else {
            return false;
        }

        $moments = [];
        foreach ($numbers as $position) {
            $number = $rw->peekNth($position);
            if ($number?->type !== TokenType::Number) {
                return false;
            }
            $moments[] = self::numberAsDateTime($number->token);
        }

        // Nor is the number a part of an expression: 20231231 + 1.
        $after = $rw->peekNth(end($numbers) + 1);
        if ($after !== null && $after->type === TokenType::Operator && !\in_array($after->token, [')', ','], true)) {
            return false;
        }

        $name = '';
        for ($i = 0; $i < $n; ++$i) {
            $part = $rw->skip();
            $name .= match (true) {
                $part === null => '',
                $part->type === TokenType::Symbol, $part->type === TokenType::Keyword && $part->token !== '.' => $this->quoteId((string) $part->value),
                default => $part->token,
            };
        }
        if (\in_array(null, $moments, true)) {
            $rw->add(\sprintf("CAST(REPLACE(REPLACE(REPLACE(%s, '-', ''), ' ', ''), ':', '') AS NUMERIC)", $name));

            return true;
        }
        $rw->add('_WPPACK_DATETIME(' . $name . ')');

        foreach ($moments as $moment) {
            $rw->consume(); // the operator, or AND
            $rw->skip();
            $rw->add(self::quoteLiteral((string) $moment));
        }

        return true;
    }

    /**
     * The date and time that MySQL reads in a number: YYYYMMDD, YYMMDD,
     * either with hhmmss, or 0.
     */
    private static function numberAsDateTime(string $number): ?string
    {
        if (preg_match('/^0+$/', $number) === 1) {
            return '0000-00-00 00:00:00';
        }

        if (preg_match('/^(?:\d{6}|\d{8}|\d{12}|\d{14})$/', $number) !== 1) {
            return null;
        }

        $short = \strlen($number) === 6 || \strlen($number) === 12;
        $year = (int) substr($number, 0, $short ? 2 : 4);
        if ($short) {
            $year += $year < 70 ? 2000 : 1900;
        }
        $rest = str_split(str_pad(substr($number, $short ? 2 : 4), 10, '0'), 2);
        [$month, $day, $hour, $minute, $second] = array_map('intval', $rest);
        if (!checkdate($month, $day, $year) || $hour > 23 || $minute > 59 || $second > 59) {
            return null;
        }

        return \sprintf('%04d-%02d-%02d %02d:%02d:%02d', $year, $month, $day, $hour, $minute, $second);
    }

    private function consumeName(QueryRewriter $rw): void
    {
        $token = $rw->peek();
        if ($token?->type === TokenType::Keyword && $token->token !== '.' && preg_match('/^[A-Za-z_]\w*$/', $token->token) === 1 && $rw->previous()?->token === '.') {
            $rw->skip();
            $rw->add($this->quoteId($token->token));
        } else {
            $rw->consume();
        }
    }

    // ── Structural transforms ──

    private function tryStructuralTransform(QueryRewriter $rw, string $kw): bool
    {
        return match ($kw) {
            'DATE_ADD' => $this->transformDateAddSub($rw, '+'),
            'DATE_SUB' => $this->transformDateAddSub($rw, '-'),
            'ADDDATE' => $this->transformDateAddSub($rw, '+'),
            'SUBDATE' => $this->transformDateAddSub($rw, '-'),
            'CAST' => $this->transformCast($rw),
            'COUNT' => $this->transformCount($rw),
            'TIMESTAMPDIFF' => $this->transformTimestampDiff($rw),
            'UNIX_TIMESTAMP' => $this->transformUnixTimestamp($rw),
            'FROM_UNIXTIME' => $this->transformFromUnixtime($rw),
            'LEFT' => $this->transformLeftFunc($rw),
            'RIGHT' => $this->transformRightFunc($rw),
            'IF' => $this->transformIfFunc($rw),
            'CONCAT' => $this->transformConcat($rw),
            'MONTH' => $this->transformDateExtract($rw, '%m'),
            'YEAR' => $this->transformDateExtract($rw, '%Y'),
            'DAY', 'DAYOFMONTH' => $this->transformDateExtract($rw, '%d'),
            'HOUR' => $this->transformDateExtract($rw, '%H'),
            'MINUTE' => $this->transformDateExtract($rw, '%M'),
            'SECOND' => $this->transformDateExtract($rw, '%S'),
            'DAYOFWEEK' => $this->transformDayOfWeek($rw),
            'DAYOFYEAR' => $this->transformDateExtract($rw, '%j'),
            'WEEKDAY' => $this->transformWeekday($rw),
            'GREATEST' => $this->transformGreatestLeast($rw, 'MAX'),
            'LEAST' => $this->transformGreatestLeast($rw, 'MIN'),
            'ISNULL' => $this->transformIsnull($rw),
            'LOG' => $this->transformLog($rw),
            'CONVERT' => $this->transformConvert($rw),
            'FIELD' => $this->transformField($rw),
            'GROUP_CONCAT' => $this->transformGroupConcat($rw),
            'CRC32', 'INET_ATON' => $this->transformLargeInteger($rw, $kw),
            'LENGTH', 'OCTET_LENGTH' => $this->transformLength($rw),
            'SPACE' => $this->transformSpace($rw),
            'TIME_TO_SEC' => $this->transformTimeToSec($rw),
            'SEC_TO_TIME' => $this->transformSecToTime($rw),
            'DAYNAME' => $this->transformDayName($rw),
            'MONTHNAME' => $this->transformMonthName($rw),
            'QUARTER' => $this->transformQuarter($rw),
            'LAST_DAY' => $this->transformLastDay($rw),
            'MAKEDATE' => $this->transformMakeDate($rw),
            'LPAD' => $this->transformLpad($rw),
            'TRIM' => $this->transformTrim($rw),
            'RAND' => $this->transformRand($rw),
            'RPAD' => $this->transformRpad($rw),
            'PERIOD_ADD' => $this->transformPeriodAdd($rw),
            'PERIOD_DIFF' => $this->transformPeriodDiff($rw),
            default => false,
        };
    }

    /**
     * DATE_ADD(d, INTERVAL n unit), DATE_SUB(...), ADDDATE(d, n), SUBDATE(...)
     * → _WPPACK_DATE_ADD(d, n, 'unit', ±1), which adds as MySQL adds: to a
     * date, a date; to an invalid date, NULL.
     */
    private function transformDateAddSub(QueryRewriter $rw, string $sign): bool
    {
        $args = $this->extractFunctionArgs($rw) ?? [];
        if (\count($args) !== 2) {
            throw new UnsupportedFeatureException('DATE_ADD', 'sqlite', ['DATE_ADD takes a date and an interval.']);
        }

        $interval = $args[1];
        $unit = 'DAY';
        if (($interval[0] ?? null)?->keyword === 'INTERVAL') {
            $last = array_pop($interval);
            $unit = strtoupper($last->token);
            array_shift($interval);
        }

        $rw->add(\sprintf(
            "_WPPACK_DATE_ADD(%s, %s, '%s', %d, %d)",
            $this->transformArgExpression($args[0]),
            $this->transformArgExpression($interval),
            $unit,
            $sign === '-' ? -1 : 1,
            $this->inSelectList ? 1 : 0,
        ));

        return true;
    }

    /**
     * CAST(x AS type) as MySQL casts.
     */
    private function transformCast(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw) ?? [];
        $tokens = $args[0] ?? [];
        $as = null;
        $depth = 0;
        foreach ($tokens as $i => $token) {
            if ($token->type === TokenType::Operator) {
                $depth += match ($token->token) {
                    '(' => 1,
                    ')' => -1,
                    default => 0,
                };
            }
            if ($depth === 0 && $token->type === TokenType::Keyword && $token->keyword === 'AS') {
                $as = $i;
            }
        }
        if ($as === null || \count($args) !== 1) {
            throw new UnsupportedFeatureException('CAST', 'sqlite', ['CAST takes an expression and a type.']);
        }

        $expression = $this->transformArgExpression(\array_slice($tokens, 0, $as));
        $type = strtoupper(trim($this->joinTokensWithSpaces(\array_slice($tokens, $as + 1))));
        $scale = preg_match('/^DEC(?:IMAL)?\s*\(\s*\d+\s*,\s*(\d+)\s*\)$/', $type, $m) === 1 ? (int) $m[1] : 0;

        $rw->add(match (true) {
            $type === 'DATETIME' || str_starts_with($type, 'DATETIME(') => "_WPPACK_DATETIME($expression)",
            $type === 'DATE' => "_WPPACK_DATETIME($expression, 'date')",
            $type === 'TIME' || str_starts_with($type, 'TIME(') => "_WPPACK_DATETIME($expression, 'time')",
            preg_match('/^(?:SIGNED|UNSIGNED)(?:\s+INT(?:EGER)?)?$/', $type) === 1 => "CAST($expression AS INTEGER)",
            str_starts_with($type, 'DEC') || str_starts_with($type, 'NUMERIC') => "CAST(ROUND(CAST($expression AS REAL), $scale) AS REAL)",
            preg_match('/^(?:FLOAT|DOUBLE|REAL)/', $type) === 1 => "CAST($expression AS REAL)",
            str_starts_with($type, 'BINARY') => "CAST($expression AS BLOB)",
            $type === 'JSON' => "_WPPACK_JSON($expression)",
            default => "CAST($expression AS TEXT)",
        });
        if (preg_match('/^(?:DATE|DATETIME|TIME)\b/', $type, $m) === 1) {
            $this->readOperandsAsTimes($rw, $m[0] === 'DATE' ? 'day' : strtolower($m[0]));
        }

        return true;
    }

    /**
     * `CAST(a AS DATE) >= '20260101'`: MySQL reads the text as a time, in any
     * way of writing it.
     */
    private function readOperandsAsTimes(QueryRewriter $rw, string $kind): void
    {
        $read = function () use ($rw, $kind): void {
            $token = $rw->peek();
            if ($token !== null && ($token->type === TokenType::String || $token->token === '?')) {
                $rw->skip();
                $rw->add(\sprintf(" _WPPACK_DATETIME(%s, '%s')", $token->token === '?' ? '?' : self::quoteLiteral((string) $token->value), $kind));
            }
        };

        if ($rw->peek()?->keyword === 'NOT' && \in_array($rw->peekNth(2)?->keyword, ['BETWEEN', 'IN'], true)) {
            $rw->consume();
        }
        $operator = $rw->peek();
        if (\in_array($operator?->token, ['=', '<', '>', '<=', '>=', '<>', '!='], true)) {
            $rw->consume();
            $read();
        } elseif (\in_array($operator?->keyword, ['BETWEEN', 'NOT BETWEEN'], true)) {
            $rw->consume();
            $read();
            if ($rw->peek()?->keyword === 'AND') {
                $rw->consume();
                $read();
            }
        } elseif (\in_array($operator?->keyword, ['IN', 'NOT IN'], true) && $rw->peekNth(2)?->token === '(' && $rw->peekNth(3)?->keyword !== 'SELECT') {
            $rw->consume();
            do {
                $rw->consume();
                $read();
            } while ($rw->peek()?->token === ',');
        }
    }

    /**
     * COUNT(DISTINCT a, b): rows in which no column is NULL, counted once.
     */
    private function transformCount(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw) ?? [];
        if (\count($args) > 1 && ($args[0][0] ?? null)?->keyword === 'DISTINCT') {
            array_shift($args[0]);
            $columns = array_map(fn(array $tokens): string => $this->transformArgExpression($tokens), $args);
            $rw->add(\sprintf(
                'COUNT(DISTINCT CASE WHEN %s THEN json_array(%s) END)',
                implode(' AND ', array_map(static fn(string $column): string => $column . ' IS NOT NULL', $columns)),
                implode(', ', $columns),
            ));

            return true;
        }

        $rw->add('COUNT(' . implode(', ', array_map(fn(array $tokens): string => $this->transformArgExpression($tokens), $args)) . ')');

        return true;
    }

    /**
     * An operand of an operator: in parentheses, unless it is a name or a value.
     */
    private static function operand(string $expression): string
    {
        return preg_match('/^(?:[\w$.]+|"(?:[^"]|"")*"|\'(?:[^\']|\'\')*\'|\?\d*)$/', $expression) === 1 ? $expression : '(' . $expression . ')';
    }

    /**
     * LENGTH(s): in bytes, as MySQL counts.
     */
    private function transformLength(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw) ?? [];
        $rw->add(\sprintf('length(CAST(%s AS BLOB))', $this->transformArgExpression($args[0] ?? [])));

        return true;
    }

    /**
     * TIMESTAMPDIFF(unit, a, b): the unit is a word, given to the function as a text.
     */
    private function transformTimestampDiff(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw) ?? [];
        if (\count($args) !== 3) {
            throw new UnsupportedFeatureException('TIMESTAMPDIFF', 'sqlite', ['TIMESTAMPDIFF takes a unit and two times.']);
        }

        $rw->add(\sprintf(
            "TIMESTAMPDIFF('%s', %s, %s)",
            strtoupper(trim($this->joinTokensWithSpaces($args[0]), "'\"")),
            $this->transformArgExpression($args[1]),
            $this->transformArgExpression($args[2]),
        ));

        return true;
    }

    /**
     * UNIX_TIMESTAMP(t)
     */
    private function transformUnixTimestamp(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw) ?? [];
        $rw->add($args === [] || $args === [[]]
            ? "CAST(strftime('%s', 'now') AS INTEGER)"
            : \sprintf("CAST(strftime('%%s', %s) AS INTEGER)", $this->transformArgExpression($args[0])));

        return true;
    }

    /**
     * FROM_UNIXTIME(t) → datetime(t, 'unixepoch'); FROM_UNIXTIME(t, format) → DATE_FORMAT(...)
     */
    private function transformFromUnixtime(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw) ?? [];
        if ($args === [] || $args[0] === []) {
            throw new UnsupportedFeatureException('FROM_UNIXTIME', 'sqlite', ['FROM_UNIXTIME takes a time.']);
        }

        $time = \sprintf("datetime(CAST(%s AS NUMERIC), 'unixepoch')", $this->transformArgExpression($args[0]));
        $rw->add(isset($args[1]) ? \sprintf('DATE_FORMAT(%s, %s)', $time, $this->transformArgExpression($args[1])) : $time);

        return true;
    }

    /**
     * LEFT(s, n) → SUBSTR(s, 1, n)
     */
    private function transformLeftFunc(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 2) {
            return false;
        }

        $strExpr = $this->transformArgExpression($args[0]);
        $lenExpr = $this->transformArgExpression($args[1]);
        $rw->add(\sprintf('SUBSTR(%s, 1, %s)', $strExpr, $lenExpr));

        return true;
    }

    /**
     * IF(cond, t, f) → CASE WHEN cond THEN t ELSE f END
     */
    private function transformIfFunc(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 3) {
            return false;
        }

        $cond = $this->transformArgExpression($args[0]);
        $trueVal = $this->transformArgExpression($args[1]);
        $falseVal = $this->transformArgExpression($args[2]);
        $rw->add(\sprintf('CASE WHEN %s THEN %s ELSE %s END', $cond, $trueVal, $falseVal));

        return true;
    }

    /**
     * CONCAT(a, b, c) → a || b || c
     */
    private function transformConcat(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || $args === []) {
            return false;
        }

        $parts = [];
        foreach ($args as $arg) {
            $parts[] = self::operand($this->transformArgExpression($arg));
        }

        $rw->add(\count($parts) > 1 ? '(' . implode(' || ', $parts) . ')' : $parts[0]);

        return true;
    }

    /**
     * RIGHT(s, n) → SUBSTR(s, -n)
     */
    private function transformRightFunc(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 2) {
            return false;
        }

        $strExpr = $this->transformArgExpression($args[0]);
        $lenExpr = $this->transformArgExpression($args[1]);
        $rw->add(\sprintf('SUBSTR(%s, -%s)', $strExpr, $lenExpr));

        return true;
    }

    /**
     * The argument of a function of a time. SQLite only reads one of text that
     * is written with separators.
     *
     * @param list<Token> $tokens
     */
    private function transformTime(array $tokens): string
    {
        $expression = $this->transformArgExpression($tokens);
        $name = array_values(array_filter($tokens, fn(Token $token): bool => !$this->isSemanticVoid($token)));
        $name = strtolower(trim(end($name) !== false ? end($name)->token : '', '`'));
        $type = $this->columnTypes[$name] ?? (str_ends_with($name, '_value') ? 'text' : '');

        return preg_match('/char|text/i', $type) === 1 ? "_WPPACK_DATETIME($expression)" : $expression;
    }

    /**
     * MONTH(d) → CAST(strftime('%m', d) AS INTEGER)
     * YEAR(d)  → CAST(strftime('%Y', d) AS INTEGER)
     * etc.
     */
    private function transformDateExtract(QueryRewriter $rw, string $format): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 1) {
            return false;
        }

        $expr = $this->transformTime($args[0]);
        $rw->add(\sprintf("CAST(strftime('%s', %s) AS INTEGER)", $format, $expr));

        return true;
    }

    /**
     * DAYOFWEEK(d) → CAST(strftime('%w', d) AS INTEGER) + 1
     * MySQL DAYOFWEEK: 1=Sunday, 7=Saturday; SQLite %w: 0=Sunday, 6=Saturday
     */
    private function transformDayOfWeek(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 1) {
            return false;
        }

        $expr = $this->transformTime($args[0]);
        $rw->add(\sprintf("(CAST(strftime('%%w', %s) AS INTEGER) + 1)", $expr));

        return true;
    }

    /**
     * WEEKDAY(d) → (CAST(strftime('%w', d) AS INTEGER) + 6) % 7
     * MySQL WEEKDAY: 0=Monday, 6=Sunday; SQLite %w: 0=Sunday, 6=Saturday
     */
    private function transformWeekday(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 1) {
            return false;
        }

        $expr = $this->transformTime($args[0]);
        $rw->add(\sprintf("((CAST(strftime('%%w', %s) AS INTEGER) + 6) %% 7)", $expr));

        return true;
    }

    /**
     * GREATEST(a, b) → MAX(a, b)
     * LEAST(a, b) → MIN(a, b)
     */
    private function transformGreatestLeast(QueryRewriter $rw, string $func): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || $args === []) {
            return false;
        }

        $parts = [];
        foreach ($args as $arg) {
            $parts[] = $this->transformArgExpression($arg);
        }

        $rw->add(\sprintf('%s(%s)', $func, implode(', ', $parts)));

        return true;
    }

    /**
     * ISNULL(x) → (x IS NULL)
     */
    private function transformIsnull(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 1) {
            return false;
        }

        $expr = $this->transformArgExpression($args[0]);
        $rw->add(\sprintf('(%s IS NULL)', $expr));

        return true;
    }

    /**
     * LOG(x) → ln(x)  (natural log — SQLite doesn't have ln, use UDF or math)
     * LOG(b, x) → (ln(x) / ln(b))
     *
     * Note: SQLite doesn't have a native ln() function. This relies on a LOG UDF
     * being registered, or falls back to keeping LOG as-is for the UDF.
     */
    private function transformLog(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || $args === []) {
            return false;
        }

        if (\count($args) === 1) {
            $x = $this->transformArgExpression($args[0]);
            $rw->add(\sprintf('LOG(%s)', $x));
        } else {
            // LOG(b, x) → LOG(x) / LOG(b)
            $b = $this->transformArgExpression($args[0]);
            $x = $this->transformArgExpression($args[1]);
            $rw->add(\sprintf('(LOG(%s) / LOG(%s))', $x, $b));
        }

        return true;
    }

    /**
     * CONVERT(val, type) → CAST(val AS type)
     * CONVERT(val USING charset) → val (SQLite stores everything as UTF-8
     * by default, so the charset conversion is a no-op).
     *
     * phpmyadmin/sql-parser puts the USING keyword + charset name into
     * the same arg0 token list when there's no comma, so we look for
     * the USING keyword and split ourselves.
     */
    private function transformConvert(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 1) {
            return false;
        }

        // USING form: CONVERT(expr USING charset). All tokens land in args[0];
        // we peel the USING ... tail off and treat the rest as the expression.
        if (\count($args) === 1) {
            $exprTokens = [];
            foreach ($args[0] as $token) {
                if ($token->type === TokenType::Keyword && strtoupper((string) $token->keyword) === 'USING') {
                    break;
                }
                $exprTokens[] = $token;
            }

            if ($exprTokens === []) {
                return false;
            }

            $expr = $this->joinTokensWithSpaces($exprTokens);
            // SQLite storage is UTF-8 by default; emit the expression
            // unchanged so CONVERT USING becomes a no-op.
            $rw->add($expr);

            return true;
        }

        $expr = $this->transformArgExpression($args[0]);
        $rawType = strtoupper(trim($this->transformArgExpression($args[1])));

        $type = match ($rawType) {
            'SIGNED', 'UNSIGNED' => 'INTEGER',
            'CHAR' => 'TEXT',
            default => $rawType,
        };

        $rw->add(\sprintf('CAST(%s AS %s)', $expr, $type));

        return true;
    }

    /**
     * FIELD(val, 'a', 'b', 'c') → CASE WHEN val='a' THEN 1 ... ELSE 0 END
     */
    private function transformField(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 2) {
            return false;
        }

        $search = $this->transformArgExpression($args[0]);
        $parts = [];

        for ($i = 1, $c = \count($args); $i < $c; $i++) {
            $val = $this->transformArgExpression($args[$i]);
            $parts[] = \sprintf('WHEN %s = %s THEN %d', $search, $val, $i);
        }

        $rw->add('CASE ' . implode(' ', $parts) . ' ELSE 0 END');

        return true;
    }

    /**
     * CRC32(a) → CAST(CRC32(a) AS INTEGER): PHP before 8.4 gives a large one as text
     */
    private function transformLargeInteger(QueryRewriter $rw, string $function): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) !== 1) {
            return false;
        }

        $rw->add(\sprintf('CAST(%s(%s) AS INTEGER)', $function, $this->transformArgExpression($args[0])));

        return true;
    }

    /**
     * GROUP_CONCAT([DISTINCT] a[, b...] [ORDER BY ...] [SEPARATOR s])
     * → _WPPACK_GROUP_CONCAT(a || b, s, distinct [ORDER BY ...])
     */
    private function transformGroupConcat(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw) ?? [];
        $distinct = ($args[0][0] ?? null)?->keyword === 'DISTINCT';
        if ($distinct) {
            array_shift($args[0]);
        }

        // ORDER BY and SEPARATOR follow the last value, and the columns of
        // ORDER BY are separated by commas as the values are.
        $values = $order = $separator = [];
        $part = 'value';
        foreach ($args as $tokens) {
            if ($part === 'value') {
                $values[] = [];
            } else {
                $order[] = [];
            }

            foreach ($tokens as $token) {
                if ($token->type === TokenType::Keyword && \in_array($token->keyword, ['ORDER BY', 'SEPARATOR'], true)) {
                    $part = $token->keyword;
                    if ($part === 'ORDER BY') {
                        $order[] = [];
                    }

                    continue;
                }

                match ($part) {
                    'value' => $values[array_key_last($values)][] = $token,
                    'ORDER BY' => $order[array_key_last($order)][] = $token,
                    default => $separator[] = $token,
                };
            }
        }

        $orderBy = $this->transformArgExpressions($order);
        $values = $this->transformArgExpressions($values);
        $rw->add(\sprintf(
            '_WPPACK_GROUP_CONCAT(%s, %s, %d%s)',
            \count($values) > 1 ? '(' . implode(' || ', array_map(static fn(string $v): string => "($v)", $values)) . ')' : $values[0],
            $separator !== [] ? $this->transformArgExpression($this->trimTokens($separator)) : "','",
            $distinct ? 1 : 0,
            $orderBy !== [] ? ' ORDER BY ' . implode(', ', $orderBy) : '',
        ));

        return true;
    }

    /**
     * @param list<list<Token>> $args
     *
     * @return list<string>
     */
    private function transformArgExpressions(array $args): array
    {
        return array_map(fn(array $tokens): string => $this->transformArgExpression($this->trimTokens($tokens)), $args);
    }

    /**
     * SPACE(n) → replace(hex(zeroblob(n)), '00', ' ')
     *
     * SQLite lacks a native repeat() for single characters, but zeroblob
     * allocates n NUL bytes cheaply and hex() expands each to '00'; the
     * replace() swap finishes with an n-char space string. Small hack,
     * but the alternative is a recursive CTE for every SPACE call.
     */
    private function transformSpace(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 1) {
            return false;
        }

        $expr = $this->transformArgExpression($args[0]);
        $rw->add(\sprintf("replace(hex(zeroblob(%s)), '00', ' ')", $expr));

        return true;
    }

    /**
     * TIME_TO_SEC('HH:MM:SS') → (hours*3600 + minutes*60 + seconds)
     *
     * Accepts the canonical MySQL TIME form. For values over 24h MySQL
     * returns the full seconds count; SQLite's strftime can't parse
     * HH:MM:SS > 23:59:59, so we decompose by substring arithmetic which
     * also handles the oversized case (e.g. '90:00:00').
     *
     * Negative times ('-01:00:05') are valid in MySQL; the CAST on a
     * sub-string that starts with '-' parses the negative hour correctly,
     * but minutes / seconds don't carry the sign. We compute the unsigned
     * part from the trailing substrings (always positive) and apply the
     * sign explicitly based on the leading character of the input.
     */
    private function transformTimeToSec(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 1) {
            return false;
        }

        $expr = $this->transformArgExpression($args[0]);

        $rw->add(\sprintf(
            '(CASE WHEN substr(%1$s, 1, 1) = \'-\' THEN -1 ELSE 1 END) * ('
            . "ABS(CAST(substr(%1\$s, 1, instr(%1\$s, ':') - 1) AS INTEGER)) * 3600 + "
            . "CAST(substr(%1\$s, instr(%1\$s, ':') + 1, 2) AS INTEGER) * 60 + "
            . "CAST(substr(%1\$s, -2, 2) AS INTEGER)"
            . ')',
            $expr,
        ));

        return true;
    }

    /**
     * DAYNAME(d) → CASE by strftime('%w', d) → 'Sunday'..'Saturday'
     *
     * SQLite has no locale-aware day/month names, and strftime('%A') is
     * unsupported. The CASE expression here is verbose but produces the
     * same English strings MySQL does.
     */
    private function transformDayName(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 1) {
            return false;
        }

        $expr = $this->transformTime($args[0]);
        $rw->add(\sprintf(
            "(CASE CAST(strftime('%%w', %s) AS INTEGER) "
            . "WHEN 0 THEN 'Sunday' "
            . "WHEN 1 THEN 'Monday' "
            . "WHEN 2 THEN 'Tuesday' "
            . "WHEN 3 THEN 'Wednesday' "
            . "WHEN 4 THEN 'Thursday' "
            . "WHEN 5 THEN 'Friday' "
            . "WHEN 6 THEN 'Saturday' "
            . "END)",
            $expr,
        ));

        return true;
    }

    /**
     * MONTHNAME(d) → CASE by strftime('%m', d) → 'January'..'December'
     */
    private function transformMonthName(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 1) {
            return false;
        }

        $expr = $this->transformTime($args[0]);
        $rw->add(\sprintf(
            "(CASE CAST(strftime('%%m', %s) AS INTEGER) "
            . "WHEN 1 THEN 'January' WHEN 2 THEN 'February' "
            . "WHEN 3 THEN 'March' WHEN 4 THEN 'April' "
            . "WHEN 5 THEN 'May' WHEN 6 THEN 'June' "
            . "WHEN 7 THEN 'July' WHEN 8 THEN 'August' "
            . "WHEN 9 THEN 'September' WHEN 10 THEN 'October' "
            . "WHEN 11 THEN 'November' WHEN 12 THEN 'December' "
            . "END)",
            $expr,
        ));

        return true;
    }

    /**
     * PERIOD_ADD(period, months) → same month-arithmetic rewrite as pgsql.
     * Produces the resulting YYYYMM integer.
     */
    private function transformPeriodAdd(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 2) {
            return false;
        }

        $p = $this->transformArgExpression($args[0]);
        $n = $this->transformArgExpression($args[1]);

        $rw->add(\sprintf(
            '(((%1$s) / 100) * 12 + ((%1$s) %% 100) - 1 + (%2$s)) / 12 * 100'
            . ' + (((%1$s) / 100) * 12 + ((%1$s) %% 100) - 1 + (%2$s)) %% 12 + 1',
            $p,
            $n,
        ));

        return true;
    }

    /**
     * PERIOD_DIFF(p1, p2) → months between two YYYYMM periods.
     */
    private function transformPeriodDiff(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 2) {
            return false;
        }

        $p1 = $this->transformArgExpression($args[0]);
        $p2 = $this->transformArgExpression($args[1]);

        $rw->add(\sprintf(
            '(((%1$s) / 100) * 12 + ((%1$s) %% 100)) - (((%2$s) / 100) * 12 + ((%2$s) %% 100))',
            $p1,
            $p2,
        ));

        return true;
    }

    /**
     * MAKEDATE(year, day_of_year) → date(year || '-01-01', '+' || (day-1) || ' days')
     */
    private function transformMakeDate(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 2) {
            return false;
        }

        $year = $this->transformArgExpression($args[0]);
        $day = $this->transformArgExpression($args[1]);
        $rw->add(\sprintf(
            "date((%s) || '-01-01', ((%s) - 1) || ' days')",
            $year,
            $day,
        ));

        return true;
    }

    /**
     * A number from 0 to 1; random() is any integer.
     */
    private function transformRand(QueryRewriter $rw): bool
    {
        $seed = $this->extractFunctionArgs($rw)[0] ?? [];
        $rw->add($seed === [] ? '(0.5 + random() / 18446744073709551616.0)' : \sprintf('_WPPACK_RAND(%s, %d)', $this->transformArgExpression($seed), ++$this->seededCalls));

        return true;
    }

    private function transformTrim(QueryRewriter $rw): bool
    {
        $from = null;
        for ($n = 3, $depth = 0; ($token = $rw->peekNth($n)) !== null && $depth >= 0; ++$n) {
            $depth += match ($token->type === TokenType::String ? '' : $token->token) {
                '(' => 1,
                ')' => -1,
                default => 0,
            };
            if ($depth === 0 && $token->keyword === 'FROM') {
                $from = $token;
            }
        }
        // TRIM(a) is the same
        if ($from === null) {
            return false;
        }

        $tokens = $this->extractFunctionArgs($rw)[0] ?? [];
        $side = 'BOTH';
        $parts = [[], []];
        $isText = 0;
        foreach ($tokens as $token) {
            if ($token === $from) {
                $isText = 1;
            } elseif ($isText === 0 && \in_array($token->keyword, ['LEADING', 'TRAILING', 'BOTH'], true)) {
                $side = (string) $token->keyword;
            } else {
                $parts[$isText][] = $token;
            }
        }
        $removed = trim($this->transformArgExpression($parts[0]));
        $rw->add(\sprintf("_WPPACK_TRIM(%s, %s, '%s')", $removed === '' ? "' '" : $removed, trim($this->transformArgExpression($parts[1])), $side));

        return true;
    }

    /**
     * LPAD(str, len, pad) → substr(replace(hex(zeroblob(len)), '00', pad) || str, -len)
     *
     * SQLite has no native LPAD. The zeroblob trick generates a pad-filled
     * prefix of len chars, then substr(-len) clips the right to len total
     * chars — resulting in the canonical MySQL LPAD output for ASCII-safe
     * single-byte pads. Multi-byte pads behave as if each byte were its
     * own char (good enough for the WP use case of padding zeros / spaces).
     */
    private function transformLpad(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 3) {
            return false;
        }

        $str = $this->transformArgExpression($args[0]);
        $len = $this->transformArgExpression($args[1]);
        $pad = $this->transformArgExpression($args[2]);
        $rw->add(\sprintf(
            "substr(replace(hex(zeroblob(%s)), '00', %s) || %s, -(%s))",
            $len,
            $pad,
            $str,
            $len,
        ));

        return true;
    }

    /**
     * RPAD(str, len, pad) → substr(str || replace(hex(zeroblob(len)), '00', pad), 1, len)
     */
    private function transformRpad(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 3) {
            return false;
        }

        $str = $this->transformArgExpression($args[0]);
        $len = $this->transformArgExpression($args[1]);
        $pad = $this->transformArgExpression($args[2]);
        $rw->add(\sprintf(
            "substr(%s || replace(hex(zeroblob(%s)), '00', %s), 1, %s)",
            $str,
            $len,
            $pad,
            $len,
        ));

        return true;
    }

    /**
     * LAST_DAY(d) → date(d, 'start of month', '+1 month', '-1 day')
     *
     * SQLite's date() modifiers chain left-to-right: take d, snap to
     * the first of the month, add a month, subtract a day = last day
     * of d's month. Matches MySQL LAST_DAY output as an ISO date
     * string 'YYYY-MM-DD'.
     */
    private function transformLastDay(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 1) {
            return false;
        }

        $expr = $this->transformArgExpression($args[0]);
        $rw->add(\sprintf(
            "date(%s, 'start of month', '+1 month', '-1 day')",
            $expr,
        ));

        return true;
    }

    /**
     * QUARTER(d) → (CAST(strftime('%m', d) AS INTEGER) - 1) / 3 + 1
     */
    private function transformQuarter(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 1) {
            return false;
        }

        $expr = $this->transformTime($args[0]);
        $rw->add(\sprintf(
            "((CAST(strftime('%%m', %s) AS INTEGER) - 1) / 3 + 1)",
            $expr,
        ));

        return true;
    }

    /**
     * SEC_TO_TIME(n) → printf('%02d:%02d:%02d', n / 3600, (n % 3600) / 60, n % 60)
     */
    private function transformSecToTime(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 1) {
            return false;
        }

        $expr = $this->transformArgExpression($args[0]);
        $rw->add(\sprintf(
            "printf('%%02d:%%02d:%%02d', (%1\$s) / 3600, ((%1\$s) %% 3600) / 60, (%1\$s) %% 60)",
            $expr,
        ));

        return true;
    }

    // ── LIMIT rewriting ──

    /**
     * Rewrite LIMIT using AST offset/rowCount values.
     *
     * @param int|string $offset
     * @param int|string $rowCount
     */
    private function rewriteLimit(QueryRewriter $rw, int|string $offset, int|string $rowCount): void
    {
        // Skip all LIMIT-related tokens. Accept either literal Number tokens
        // or `?` placeholder tokens — when WordPress builds a LIMIT with
        // $wpdb->prepare('... LIMIT %d, %d', …) the values land as ? after
        // PlaceholderConverter, not numeric literals.
        $rw->skip(); // LIMIT keyword

        $isLimitValue = static function (?Token $t): bool {
            if ($t === null) {
                return false;
            }

            return $t->type === TokenType::Number
                || ($t->type === TokenType::Symbol && $t->token === '?');
        };

        // Skip number or ?
        if ($isLimitValue($rw->peek())) {
            $rw->skip();
        }

        // Check for comma (offset, count syntax)
        $next = $rw->peek();
        if ($next !== null && $next->type === TokenType::Operator && $next->token === ',') {
            $rw->skip(); // comma
            if ($isLimitValue($rw->peek())) {
                $rw->skip(); // second number / ?
            }
        }

        // Check for OFFSET keyword (LIMIT N OFFSET M syntax)
        $next = $rw->peek();
        if ($next !== null && $next->type === TokenType::Keyword && $next->keyword === 'OFFSET') {
            $rw->skip(); // OFFSET
            if ($isLimitValue($rw->peek())) {
                $rw->skip(); // offset number / ?
            }
        }

        // Placeholders can't be reordered: LIMIT ?, ? means (offset, count)
        // and first ? binds offset, second ? binds count. SQLite accepts the
        // same `LIMIT offset, count` shape as MySQL, so pass it through
        // unchanged to keep the bind order stable.
        if ($offset === '?' || $rowCount === '?') {
            $rw->add('LIMIT ' . $offset . ', ' . $rowCount);

            return;
        }

        $offsetVal = (int) $offset;
        if ($offsetVal === 0) {
            $rw->add('LIMIT ' . $rowCount);
        } else {
            $rw->add('LIMIT ' . $rowCount . ' OFFSET ' . $offset);
        }
    }

    /**
     * Rewrite LIMIT by reading tokens directly (when AST limit info is unavailable).
     */
    private function rewriteLimitFromTokens(QueryRewriter $rw): void
    {
        $rw->skip(); // LIMIT keyword

        $first = $rw->peek();
        if ($first === null || $first->type !== TokenType::Number) {
            $rw->add('LIMIT');

            return;
        }

        $firstNum = $first->token;
        $rw->skip(); // first number

        $next = $rw->peek();
        if ($next !== null && $next->type === TokenType::Operator && $next->token === ',') {
            $rw->skip(); // comma
            $second = $rw->peek();
            if ($second !== null && $second->type === TokenType::Number) {
                $secondNum = $second->token;
                $rw->skip(); // second number

                if ($firstNum === '0') {
                    $rw->add('LIMIT ' . $secondNum);
                } else {
                    $rw->add('LIMIT ' . $secondNum . ' OFFSET ' . $firstNum);
                }

                return;
            }
        }

        $rw->add('LIMIT ' . $firstNum);
    }

    // ── Argument extraction helpers ──

    /**
     * Transform an argument token list into a SQL expression string.
     *
     * Applies all expression-level transforms (function renames, etc.) to the
     * argument tokens by running them through a fresh QueryRewriter.
     *
     * @param list<Token> $tokens
     */
    private function transformArgExpression(array $tokens): string
    {
        // Filter out whitespace-only args
        $semantic = array_filter($tokens, fn(Token $t) => !$this->isSemanticVoid($t));
        if ($semantic === []) {
            return '';
        }

        // Build a mini rewriter for the argument tokens
        $rw = new QueryRewriter($tokens, \count($tokens));

        while ($rw->peek() !== null) {
            $this->translateExpression($rw);
        }

        return trim($rw->getResult());
    }

    // ── Generic token rewrite ──

    /**
     * Rewrite all tokens with expression-level transforms.
     * Used as fallback for UPDATE, DELETE, and unrecognized statements.
     *
     * @internal
     */
    public function rewriteTokens(Parser $parser): string
    {
        $rw = $this->createRewriter($parser);

        while ($rw->hasMore()) {
            $token = $rw->peek();
            if ($token === null) {
                break;
            }

            // LIMIT handling
            if ($token->type === TokenType::Keyword && $token->keyword === 'LIMIT') {
                $this->rewriteLimitFromTokens($rw);
                continue;
            }

            $this->translateExpression($rw);
        }

        return $rw->getResult();
    }

    // ── Meta commands ──

    /**
     * SET @a = 1, FOREIGN_KEY_CHECKS = 0. Other variables have no effect here.
     *
     * @return list<string>
     */
    private function translateSet(string $assignments): array
    {
        $statements = [];
        foreach (StatementSplitter::list($assignments) as $assignment) {
            if (preg_match('/^@(?!@)[`"\']?([\w.$]+)[`"\']?\s*:?=\s*(.+)$/s', $assignment, $m) === 1) {
                $statements[] = \sprintf('SELECT _WPPACK_SET_VARIABLE(%s, %s)', self::quoteLiteral(strtolower($m[1])), $this->translateFragment($m[2]));
            } elseif (preg_match('/^(?:@@)?(?:SESSION\s*[.\s]\s*|GLOBAL\s*[.\s]\s*)?FOREIGN_KEY_CHECKS\s*:?=\s*(.+)$/is', $assignment, $m) === 1) {
                $statements[] = 'PRAGMA foreign_keys=' . (preg_match('/^(?:0|OFF|FALSE|\'0\'|\'OFF\')$/i', trim($m[1])) === 1 ? 'OFF' : 'ON');
            }
        }

        return $statements;
    }

    /**
     * @return list<string>|null
     */
    private function translateMetaCommand(string $sql): ?array
    {
        if (preg_match('/^START\s+TRANSACTION\b/i', $sql)) {
            return ['BEGIN'];
        }

        // CHECK, ANALYZE, REPAIR and OPTIMIZE TABLE → dummy success
        if (preg_match('/^(CHECK|ANALYZE|REPAIR|OPTIMIZE)\s+(?:LOCAL\s+|NO_WRITE_TO_BINLOG\s+)?TABLES?\s+((?:[`"]?[\w$]+[`"]?\s*\.\s*)?[`"]?[\w$]+[`"]?(?:\s*,\s*(?:[`"]?[\w$]+[`"]?\s*\.\s*)?[`"]?[\w$]+[`"]?)*)/i', $sql, $m)) {
            return [implode(' UNION ALL ', array_map(
                static fn(string $table): string => \sprintf(
                    "SELECT 'main.%s' AS \"Table\", '%s' AS \"Op\", 'status' AS \"Msg_type\", 'OK' AS \"Msg_text\"",
                    trim((string) preg_replace('/^.*\./', '', $table), '`" '),
                    strtolower($m[1]),
                ),
                explode(',', $m[2]),
            ))];
        }

        return null;
    }

    /**
     * `.d` of `p.d`, after the name that is consumed.
     */
    private function isQualifiedNext(QueryRewriter $rw): bool
    {
        return $rw->peek()?->token === '.' && $rw->peekNth(2) !== null;
    }
}
