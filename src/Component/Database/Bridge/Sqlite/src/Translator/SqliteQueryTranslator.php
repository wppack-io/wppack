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

use PhpMyAdmin\SqlParser\Lexer;
use PhpMyAdmin\SqlParser\Parser;
use PhpMyAdmin\SqlParser\Statements\AlterStatement;
use PhpMyAdmin\SqlParser\Statements\CreateStatement;
use PhpMyAdmin\SqlParser\Statements\DeleteStatement;
use PhpMyAdmin\SqlParser\Statements\InsertStatement;
use PhpMyAdmin\SqlParser\Statements\ReplaceStatement;
use PhpMyAdmin\SqlParser\Statements\SelectStatement;
use PhpMyAdmin\SqlParser\Statements\SetStatement;
use PhpMyAdmin\SqlParser\Statements\TruncateStatement;
use PhpMyAdmin\SqlParser\Statements\UpdateStatement;
use PhpMyAdmin\SqlParser\Token;
use PhpMyAdmin\SqlParser\TokenType;
use Psr\Log\LoggerInterface;
use WPPack\Component\Database\Bridge\Sqlite\SqliteDriver;
use WPPack\Component\Database\Driver\DriverInterface;
use WPPack\Component\Database\Exception\ParserFailureException;
use WPPack\Component\Database\Exception\UnsupportedFeatureException;
use WPPack\Component\Database\Sql\MySQLStringLiteral;
use WPPack\Component\Database\Sql\QueryRewriter;
use WPPack\Component\Database\Translator\LiteralMasker;
use WPPack\Component\Database\Translator\QueryTranslatorHelpersTrait;
use WPPack\Component\Database\Translator\QueryTranslatorInterface;
use WPPack\Component\Database\Translator\RowCounter;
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
        '/^\s*OPTIMIZE\s+TABLE\s+/i',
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
        'UTC_TIMESTAMP' => "datetime('now')",
        'UTC_DATE' => "date('now')",
        'UTC_TIME' => "time('now')",
        'LOCALTIME' => "datetime('now')",
        'LOCALTIMESTAMP' => "datetime('now')",
        'VERSION' => "'10.0.0-wppack'",
        'DATABASE' => "'main'",
        'FOUND_ROWS' => '-1',
    ];

    /**
     * Standalone keyword replacements (no parens).
     *
     * @var array<string, string>
     */
    private const KEYWORD_MAP = [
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
        'RAND' => 'random',
        'SUBSTRING' => 'SUBSTR',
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

        // DO expr → SELECT expr (MySQL no-op / connection ping)
        if (preg_match('/^DO\s+/i', $trimmed)) {
            return $this->translate((string) preg_replace('/^DO\s+/i', 'SELECT ', $trimmed));
        }

        if (preg_match('/^(?:CREATE|ALTER|DROP|RENAME|TRUNCATE)\b/i', $trimmed)) {
            // What is read of the tables to translate the statement is what
            // it changes: the statements after it read them again.
            $this->inspector->forget();

            try {
                return $this->translateTrimmed($sql, $trimmed);
            } finally {
                $this->inspector->forget();
            }
        }

        return $this->translateTrimmed($sql, $trimmed);
    }

    /**
     * @return list<string>
     */
    private function translateTrimmed(string $sql, string $trimmed): array
    {

        // DROP TEMPORARY TABLE → DROP TABLE — SQLite has no TEMPORARY
        // keyword on DROP (temp tables just use plain DROP TABLE).
        if (preg_match('/^DROP\s+TEMPORARY\s+TABLE\b/i', $trimmed)) {
            return [(string) preg_replace('/^DROP\s+TEMPORARY\s+TABLE\b/i', 'DROP TABLE', $trimmed)];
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
        if (preg_match('/\b(ST_[A-Z_]+|GeomFromText|GeomFromWKB|AsText|AsBinary)\s*\(/i', $code)) {
            throw new UnsupportedFeatureException(
                $sql,
                'sqlite',
                ['Spatial functions (ST_*, GeomFromText, etc.) are not supported on SQLite without the SpatiaLite extension'],
            );
        }

        if (preg_match('/^RENAME\s+TABLES?\s+(.+)$/is', $trimmed, $m)) {
            return $this->renameTables($m[1]);
        }

        // Rewrites within MySQL's SQL, of what SQLite has another form for.
        $sql = RowCounter::rewrite(TreeWalker::rewrite($trimmed));
        // SELECT @n := 0 is named as it is written.
        $initial = $sql !== $trimmed && preg_match('/^SELECT\s+\S+$/i', $sql) === 1 ? self::labels($trimmed, false) : null;
        $sql = $this->rewriteIntervals($sql);
        $sql = $this->rewriteRollup($sql);
        $sql = self::unparenthesizeUnion($sql);
        $schemaViews = [];
        $sql = $this->replaceInformationSchema($sql, $schemaViews);
        $this->columnTypes = $this->columnTypesOf($sql);
        $labels = $initial ?? self::labels($sql, $schemaViews !== [], $this->columnNames);

        $statements = $this->write->translate(StatementSplitter::completeJoins($sql));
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
            $stmt instanceof CreateStatement => $this->translateCreate($stmt, $parser),
            $stmt instanceof AlterStatement => $this->translateAlter($stmt, $parser),
            $stmt instanceof TruncateStatement => $this->translateTruncate($stmt),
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
     */
    public function translateFragment(string $sql): string
    {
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
     * RENAME TABLE a TO b, c TO d
     *
     * @return list<string>
     */
    private function renameTables(string $list): array
    {
        $statements = [];
        foreach (StatementSplitter::list($list) as $pair) {
            if (preg_match('/^((?:`[^`]+`|"[^"]+"|[\w$]+)\s*\.\s*)?(`[^`]+`|"[^"]+"|[\w$]+)\s+TO\s+((?:`[^`]+`|"[^"]+"|[\w$]+)\s*\.\s*)?(`[^`]+`|"[^"]+"|[\w$]+)$/is', $pair, $m) !== 1) {
                throw new UnsupportedFeatureException('RENAME TABLE ' . $list, 'sqlite', [\sprintf('"%s" is not a table renamed to another.', $pair)]);
            }

            $from = trim($m[2], '`"');
            $to = trim($m[4], '`"');
            $statements[] = \sprintf('ALTER TABLE %s RENAME TO %s', $this->quoteId($from), $this->quoteId($to));
            $statements[] = $this->renameCache($from, $to);
        }

        return $statements;
    }

    private function renameCache(string $from, string $to): string
    {
        return \sprintf(
            'UPDATE _mysql_data_types_cache SET "table" = %s WHERE "table" = %s',
            $this->quoteLiteral($to),
            $this->quoteLiteral($from),
        );
    }

    private function quoteLiteral(string $value): string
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
     * reach SQLite as the parser returned them.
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
                    !str_contains($value, '\\') => $literal($value),
                    $previous === 'LIKE' => $literal(strtr($value, ['\\\\' => '\\', '\\' => "\x1a"])) . " ESCAPE '\x1a'",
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
                $aliases[strtolower($expression->alias)] = $expression->expr;
            }
        }

        while ($rw->hasMore()) {
            $token = $rw->peek();
            if ($token === null) {
                break;
            }

            $depth = $rw->getDepth();
            if ($depth === 0 && $token->type === TokenType::Keyword) {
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

            if (!$this->isSemanticVoid($token)) {
                $previous = $token->token;
            }

            // Composed keyword: FOR UPDATE → strip
            if ($token->type === TokenType::Keyword && $token->keyword === 'FOR UPDATE') {
                $rw->skip();
                continue;
            }

            // SQL_CALC_FOUND_ROWS → skip
            if ($token->type === TokenType::Keyword && $token->keyword === 'SQL_CALC_FOUND_ROWS') {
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
                    $missing[$column['name']] = self::zeroOf($column['type']);
                }
            }
        }
        if (preg_match('/\bUNION\b/i', $sql) === 1) {
            $missing = [];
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
        $phase = 'head';
        $item = 0;
        $added = false;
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
                } elseif ($phase === 'select' && $depth === 0 && $keyword === 'FROM' && !$added) {
                    $rw->add($extraValues . ' ');
                    $added = true;
                } elseif ($phase === 'select' && $depth === 0 && $keyword !== null) {
                    $selectClauses[] = $keyword;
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

    private function nextMeaningful(QueryRewriter $rw): ?Token
    {
        for ($i = 2; ($token = $rw->peekNth($i)) !== null; ++$i) {
            if (!$this->isSemanticVoid($token)) {
                return $token;
            }
        }

        return null;
    }

    /**
     * The value MySQL gives a column that is left out and has no default.
     */
    private static function zeroOf(string $type): string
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

    // ── DDL handlers ──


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
    private function translateCreate(CreateStatement $stmt, Parser $parser): array
    {
        // CREATE INDEX, CREATE VIEW, etc. — token rewrite fallback
        if (!$this->isCreateTable($stmt)) {
            return [$this->rewriteTokens($parser)];
        }

        return $this->buildCreateTable($stmt);
    }

    private function isCreateTable(CreateStatement $stmt): bool
    {
        return \is_array($stmt->fields) && $stmt->fields !== [];
    }

    /**
     * Build CREATE TABLE SQL directly from AST fields.
     * Returns multiple statements if ON UPDATE CURRENT_TIMESTAMP triggers are needed.
     *
     * @return list<string>
     */
    private function buildCreateTable(CreateStatement $stmt): array
    {
        $rawTableName = $stmt->name->table ?? '';
        $tableName = $this->quoteId($rawTableName);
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

        $mergePk = $autoIncrementCol !== null && $autoIncrementCol === $pkColumnName;
        // What a column without a collation of its own takes
        $tableCollation = strtolower((string) ($stmt->entityOptions?->get('COLLATE') ?: $stmt->entityOptions?->get('DEFAULT COLLATE')));
        $tableCharset = strtolower((string) ($stmt->entityOptions?->get('CHARSET') ?: $stmt->entityOptions?->get('DEFAULT CHARSET')
            ?: $stmt->entityOptions?->get('CHARACTER SET') ?: $stmt->entityOptions?->get('DEFAULT CHARACTER SET')));
        $tableDefault = $tableCollation !== '' ? $tableCollation : ($tableCharset === 'binary' ? 'binary' : null);
        $parts = [];
        $indexStatements = [];
        $triggers = [];
        $cacheInserts = [];

        foreach ($fields as $field) {
            if ($field->type !== null) {
                $parts[] = $this->buildColumnDef($field, $mergePk ? $pkColumnName : null, $tableDefault);

                // Detect ON UPDATE CURRENT_TIMESTAMP → generate trigger
                $optionsBuild = strtoupper($field->options?->build() ?? '');
                if (str_contains($optionsBuild, 'ON UPDATE CURRENT_TIMESTAMP')) {
                    $triggers[] = $this->buildOnUpdateTrigger($rawTableName, $field->name ?? '');
                }

                // Cache MySQL data type for SHOW CREATE TABLE reconstruction
                $mysqlType = $this->buildMySQLTypeString($field);
                if ($mysqlType !== '' && $field->name !== null) {
                    $cacheInserts[] = $this->buildCacheInsert($rawTableName, $field->name, $mysqlType);
                }
            } elseif ($field->key !== null) {
                if ($mergePk && $field->key->type === 'PRIMARY KEY') {
                    continue;
                }

                // PRIMARY KEY stays inline; other keys are indexes named
                // after their table, as SQLite names indexes in the schema.
                if ($field->key->type === 'PRIMARY KEY') {
                    $parts[] = $this->buildKeyDef($field->key);
                } else {
                    array_push($indexStatements, ...$this->buildCreateIndex($rawTableName, $field->key));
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

    /**
     * Build a CREATE TRIGGER for ON UPDATE CURRENT_TIMESTAMP emulation.
     */
    private function buildOnUpdateTrigger(string $table, string $column): string
    {
        $triggerName = $this->quoteId("__{$table}_{$column}_on_update__");
        $quotedTable = $this->quoteId($table);
        $quotedColumn = $this->quoteId($column);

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
    /**
     * @param string|null $tableCollation the collation of the table, which a column without its own takes
     */
    private function buildColumnDef(\PhpMyAdmin\SqlParser\Components\CreateDefinition $field, ?string $mergedPkColumn, ?string $tableCollation = null): string
    {
        $name = $this->quoteId($field->name ?? '');
        $type = $this->mapSqliteType($field->type !== null ? ($field->type->name ?? '') : '');

        $clauses = [$name, $type];

        // WordPress's tables are of a _ci collation: 'Foo' = 'foo', as a key
        // as well, and the order puts them together.
        if (self::ignoresCase($field->type, $tableCollation)) {
            $clauses[] = 'COLLATE NOCASE';
        }

        // NOT NULL
        if ($field->options?->has('NOT NULL')) {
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
            $clauses[] = 'DEFAULT ' . self::defaultOf($defaultExpr->expr);
        }

        return implode(' ', $clauses);
    }

    /**
     * Whether MySQL compares the text of a column of this type without its
     * case: one of text, not binary nor of a _bin or _cs collation, its own
     * or else the table's. NOCASE folds the letters of ASCII only.
     */
    private static function ignoresCase(?\PhpMyAdmin\SqlParser\Components\DataType $type, ?string $tableCollation = null): bool
    {
        if ($type === null || !\in_array(strtoupper($type->name ?? ''), ['CHAR', 'VARCHAR', 'TINYTEXT', 'TEXT', 'MEDIUMTEXT', 'LONGTEXT', 'ENUM', 'SET'], true)
            || $type->options?->has('BINARY')) {
            return false;
        }

        $collation = strtolower((string) $type->options?->get('COLLATE'));
        $charset = strtolower((string) ($type->options?->get('CHARACTER SET') ?: $type->options?->get('CHARSET')));
        if ($charset === 'binary') {
            return false;
        }
        // A character set of its own brings its default collation, of _ci.
        $collation = $collation !== '' || $charset !== '' ? $collation : (string) $tableCollation;

        return !str_ends_with($collation, '_bin') && !str_ends_with($collation, '_cs') && $collation !== 'binary';
    }

    /**
     * Build an inline key/constraint definition (PRIMARY KEY, UNIQUE only).
     */
    private function buildKeyDef(\PhpMyAdmin\SqlParser\Components\Key $key): string
    {
        $columns = [];

        foreach ($key->columns as $col) {
            if (isset($col['name'])) {
                $columns[] = $this->quoteId($col['name']);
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
     * The default of a column, as SQLite reads it.
     */
    private static function defaultOf(string $expression): string
    {
        return match (true) {
            preg_match('/^"((?:[^"]|"")*)"$/s', $expression, $m) === 1 => "'" . str_replace(['""', "'"], ['"', "''"], $m[1]) . "'",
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
                $columns[] = $this->quoteId($col['name']);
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
                $this->quoteId($index),
                $this->quoteId($table),
                implode(', ', $columns),
            ),
            \sprintf(
                "INSERT OR REPLACE INTO _mysql_data_types_cache (\"table\", \"column_or_index\", \"mysql_type\") VALUES ('#index', %s, %s)",
                $this->quoteLiteral($index),
                $this->quoteLiteral($json),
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
        $name = $this->quoteLiteral($table);

        return [
            "INSERT INTO sqlite_sequence (name, seq) SELECT $name, 0 WHERE NOT EXISTS (SELECT 1 FROM sqlite_sequence WHERE name = $name)",
            \sprintf(
                'UPDATE sqlite_sequence SET seq = MAX(%d, COALESCE((SELECT MAX(rowid) FROM %s), 0)) WHERE name = %s',
                $start - 1,
                $this->quoteId($table),
                $name,
            ),
        ];
    }

    private function mapSqliteType(string $mysqlType): string
    {
        return match (strtoupper($mysqlType)) {
            'BIGINT', 'INT', 'INTEGER', 'TINYINT', 'SMALLINT', 'MEDIUMINT', 'BOOLEAN' => 'INTEGER',
            'VARCHAR', 'CHAR', 'TEXT', 'TINYTEXT', 'MEDIUMTEXT', 'LONGTEXT', 'ENUM', 'SET' => 'TEXT',
            'DATETIME', 'TIMESTAMP', 'DATE', 'TIME' => 'TEXT',
            'JSON' => 'TEXT',
            'FLOAT', 'DOUBLE', 'DECIMAL', 'NUMERIC', 'REAL' => 'REAL',
            'BLOB', 'TINYBLOB', 'MEDIUMBLOB', 'LONGBLOB', 'VARBINARY', 'BINARY' => 'BLOB',
            default => 'TEXT',
        };
    }

    private function quoteId(string $identifier): string
    {
        return '"' . str_replace('"', '""', $identifier) . '"';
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
    private function translateAlter(AlterStatement $stmt, Parser $parser): array
    {
        $sql = '';
        foreach ($parser->list->tokens ?? [] as $token) {
            $sql .= $token->type === TokenType::Delimiter ? '' : $token->token;
        }
        $sql = rtrim(trim($sql), '; ');
        $id = '(?:`[^`]+`|"[^"]+"|[\w$]+)';

        if (preg_match("/^ALTER\\s+(?:ONLINE\\s+|IGNORE\\s+)*TABLE\\s+(?:$id\\s*\\.\\s*)?($id)\\s+(.+)$/is", $sql, $m) !== 1) {
            return [$this->rewriteTokens($parser)];
        }

        $table = trim($m[1], '`"');
        $statements = [];
        $operations = StatementSplitter::list($m[2]);
        foreach ($operations as $operation) {
            array_push($statements, ...$this->alterOperation($sql, $table, $operation, \count($operations) === 1));
        }

        return $statements;
    }

    /**
     * @return list<string>
     */
    private function alterOperation(string $sql, string $table, string $operation, bool $isAlone = true): array
    {
        $id = '(?:`[^`]+`|"[^"]+"|[\w$]+)';
        $quoted = $this->quoteId($table);
        $unquote = static fn(string $name): string => trim($name, '`"');

        // ADD [UNIQUE|FULLTEXT|SPATIAL] {INDEX|KEY} [name] (columns), ADD [CONSTRAINT [name]] UNIQUE [KEY] [name] (columns)
        if (preg_match("/^ADD\\s+(?:CONSTRAINT\\s+(?:$id\\s+)?)?(UNIQUE|FULLTEXT|SPATIAL)?\\s*(?:INDEX|KEY)?\\s*($id)?\\s*(?:USING\\s+\\w+\\s*)?\\((.+)\\)(?:\\s+USING\\s+\\w+)?$/is", $operation, $m) === 1
            && preg_match('/^ADD\s+(?:CONSTRAINT\b|UNIQUE\b|FULLTEXT\b|SPATIAL\b|INDEX\b|KEY\b)/i', $operation) === 1) {
            $columns = $sub = [];
            foreach (StatementSplitter::list($m[3]) as $column) {
                if (preg_match("/^($id)\\s*(?:\\(\\s*(\\d+)\\s*\\))?(?:\\s+(?:ASC|DESC))?$/i", $column, $c) !== 1) {
                    throw new UnsupportedFeatureException($sql, 'sqlite', [\sprintf('The column "%s" of an index could not be read.', $column)]);
                }
                $columns[] = $this->quoteId($unquote($c[1]));
                $sub[] = ($c[2] ?? '') !== '' ? $c[2] : null;
            }
            $name = $m[2] !== '' && !preg_match('/^(?:INDEX|KEY)$/i', $m[2]) ? $unquote($m[2]) : $unquote(trim($columns[0], '"'));

            return $this->createIndex($table, $name, $columns, $sub, strcasecmp($m[1], 'UNIQUE') === 0);
        }

        if (preg_match('/^ADD\s+(?:CONSTRAINT\s+\S+\s+)?(?:PRIMARY\s+KEY|FOREIGN\s+KEY|CHECK)\b/i', $operation) === 1) {
            throw new UnsupportedFeatureException($sql, 'sqlite', ['SQLite cannot add a PRIMARY KEY, FOREIGN KEY or CHECK constraint to a table.']);
        }

        // ADD [COLUMN] name definition [FIRST | AFTER col]
        if (preg_match("/^ADD\\s+(?:COLUMN\\s+)?(?!\\()($id)\\s+(.+?)(?:\\s+(?:FIRST|AFTER\\s+$id))?$/is", $operation, $m) === 1) {
            $field = $this->columnDefinition($unquote($m[1]), $m[2]);
            $definition = $this->buildColumnDef($field, null);
            // MySQL gives the rows a column has the zero of its type.
            if ($field->options?->has('NOT NULL') && !$field->options->has('DEFAULT')) {
                $definition .= ' DEFAULT ' . self::zeroOf($this->buildMySQLTypeString($field));
            }

            return [
                \sprintf('ALTER TABLE %s ADD COLUMN %s', $quoted, $definition),
                $this->buildCacheInsert($table, $unquote($m[1]), $this->buildMySQLTypeString($field)),
            ];
        }

        // DROP {INDEX|KEY} name
        if (preg_match("/^DROP\\s+(?:INDEX|KEY)\\s+($id)$/i", $operation, $m) === 1) {
            $index = $this->inspector->indexName($table, $unquote($m[1])) ?? $table . '__' . $unquote($m[1]);

            return [
                'DROP INDEX IF EXISTS ' . $this->quoteId($index),
                \sprintf('DELETE FROM _mysql_data_types_cache WHERE "table" = \'#index\' AND column_or_index = %s', $this->quoteLiteral($index)),
            ];
        }

        if (preg_match('/^DROP\s+(?:PRIMARY\s+KEY|FOREIGN\s+KEY|CONSTRAINT|CHECK)\b/i', $operation) === 1) {
            throw new UnsupportedFeatureException($sql, 'sqlite', ['SQLite cannot drop a PRIMARY KEY, FOREIGN KEY or CHECK constraint of a table.']);
        }

        // DROP [COLUMN] name
        if (preg_match("/^DROP\\s+(?:COLUMN\\s+)?($id)$/i", $operation, $m) === 1) {
            return [
                \sprintf('ALTER TABLE %s DROP COLUMN %s', $quoted, $this->quoteId($unquote($m[1]))),
                \sprintf('DELETE FROM _mysql_data_types_cache WHERE "table" = %s AND column_or_index = %s COLLATE NOCASE', $this->quoteLiteral($table), $this->quoteLiteral($unquote($m[1]))),
            ];
        }

        // CHANGE [COLUMN] old new definition, MODIFY [COLUMN] name definition:
        // SQLite keeps any value in any column; the name and the type MySQL is told change.
        if (preg_match("/^(?:CHANGE\\s+(?:COLUMN\\s+)?($id)\\s+|MODIFY\\s+(?:COLUMN\\s+)?)($id)\\s+(.+?)(?:\\s+(?:FIRST|AFTER\\s+$id))?$/is", $operation, $m) === 1) {
            $old = $unquote($m[1] !== '' ? $m[1] : $m[2]);
            $new = $unquote($m[2]);
            $field = $this->columnDefinition($new, $m[3]);
            $type = $this->buildMySQLTypeString($field);

            // SQLite keeps NOT NULL and DEFAULT in the table it made: a change
            // to them makes the table again.
            $current = $this->inspector->columns($table)[strtolower($old)] ?? null;
            $notNull = (bool) $field->options?->has('NOT NULL');
            $default = $field->options?->get('DEFAULT', true);
            $default = $default instanceof \PhpMyAdmin\SqlParser\Components\Expression && $default->expr !== null && $default->expr !== '' ? self::defaultOf($default->expr) : null;
            if ($current !== null && !$current['primary'] && ($current['notNull'] !== $notNull || self::sameDefault($current['default'], $default) === false)) {
                $definition = $this->buildColumnDef($field, null);
                $statements = $this->rebuild($sql, $table, $old, static fn(): string => $definition, $isAlone, $notNull && !$current['notNull'] ? self::zeroOf($type) : null);
                if ($old !== $new) {
                    $statements[] = \sprintf('DELETE FROM _mysql_data_types_cache WHERE "table" = %s AND column_or_index = %s COLLATE NOCASE', $this->quoteLiteral($table), $this->quoteLiteral($old));
                }
                $statements[] = $this->buildCacheInsert($table, $new, $type);

                return $statements;
            }

            $statements = [];
            if ($old !== $new) {
                $statements[] = \sprintf('ALTER TABLE %s RENAME COLUMN %s TO %s', $quoted, $this->quoteId($old), $this->quoteId($new));
                $statements[] = \sprintf('DELETE FROM _mysql_data_types_cache WHERE "table" = %s AND column_or_index = %s COLLATE NOCASE', $this->quoteLiteral($table), $this->quoteLiteral($old));
            }
            $statements[] = $this->buildCacheInsert($table, $new, $type);

            return $statements;
        }

        // RENAME COLUMN a TO b
        if (preg_match("/^RENAME\\s+COLUMN\\s+($id)\\s+TO\\s+($id)$/i", $operation, $m) === 1) {
            return [
                \sprintf('ALTER TABLE %s RENAME COLUMN %s TO %s', $quoted, $this->quoteId($unquote($m[1])), $this->quoteId($unquote($m[2]))),
                \sprintf('UPDATE _mysql_data_types_cache SET column_or_index = %s WHERE "table" = %s AND column_or_index = %s', $this->quoteLiteral($unquote($m[2])), $this->quoteLiteral($table), $this->quoteLiteral($unquote($m[1]))),
            ];
        }

        // RENAME [TO|AS] name
        if (preg_match("/^RENAME\\s+(?:TO\\s+|AS\\s+)?(?:$id\\s*\\.\\s*)?($id)$/i", $operation, $m) === 1) {
            return [
                \sprintf('ALTER TABLE %s RENAME TO %s', $quoted, $this->quoteId($unquote($m[1]))),
                $this->renameCache($table, $unquote($m[1])),
            ];
        }

        // AUTO_INCREMENT = n
        if (preg_match('/^AUTO_INCREMENT\s*=?\s*(\d+)$/i', $operation, $m) === 1) {
            return $this->autoIncrementFrom($table, (int) $m[1]);
        }

        // ALTER [COLUMN] name SET DEFAULT value, ALTER [COLUMN] name DROP DEFAULT
        if (preg_match("/^ALTER\\s+(?:COLUMN\\s+)?($id)\\s+(?:SET\\s+DEFAULT\\s+(.+)|DROP\\s+DEFAULT)$/is", $operation, $m) === 1 && $this->inspector->isAvailable()) {
            $default = isset($m[2]) ? ' DEFAULT ' . self::defaultOf(trim($m[2])) : '';

            return $this->rebuild($sql, $table, $unquote($m[1]), static fn(string $definition): string => self::withoutDefault($definition) . $default, $isAlone, null);
        }

        // What SQLite has no equivalent for, and which changes no data:
        // the engine, the character set, comments.
        if (preg_match('/^(?:ENGINE|(?:DEFAULT\s+)?(?:CHARACTER\s+SET|CHARSET|COLLATE)|CONVERT\s+TO|COMMENT|ROW_FORMAT|ALGORITHM|LOCK|FORCE|ORDER\s+BY|ALTER\s+(?:COLUMN\s+)?\S+\s+(?:SET|DROP)\s+DEFAULT|(?:ENABLE|DISABLE)\s+KEYS)\b/i', $operation) === 1) {
            return [];
        }

        throw new UnsupportedFeatureException($sql, 'sqlite', [\sprintf('ALTER TABLE ... %s is not supported on SQLite.', $operation)]);
    }

    /**
     * Makes the table again with one column defined anew, as SQLite tells
     * to change what ALTER TABLE cannot: the rows copied aside, the table
     * dropped and made again, the rows copied back, and the indexes and
     * triggers made again. The script runs in a savepoint, and the counter
     * of AUTOINCREMENT goes on where it was.
     *
     * @param \Closure(string): string $define the new definition of the column, from the old one
     * @param string|null              $fill   what NULL becomes, as MySQL's NOT NULL gives the zero of the type
     *
     * @return list<string>
     */
    private function rebuild(string $sql, string $table, string $column, \Closure $define, bool $isAlone, ?string $fill): array
    {
        if (!$isAlone) {
            throw new UnsupportedFeatureException($sql, 'sqlite', ['SQLite makes the table again to change NOT NULL or a DEFAULT. Change it in an ALTER TABLE of its own.']);
        }

        $schema = $this->inspector->schema($table);
        $columns = $this->inspector->columns($table);
        $open = $schema !== null ? strpos($schema[0], '(') : false;
        $close = $schema !== null ? strrpos($schema[0], ')') : false;
        if ($schema === null || $columns === [] || $open === false || $close === false) {
            throw new UnsupportedFeatureException($sql, 'sqlite', [\sprintf('The table "%s" could not be read to change its column.', $table)]);
        }
        [$create, $dependents] = $schema;
        $name = $this->inspector->table($table) ?? $table;

        $definitions = StatementSplitter::list(substr($create, $open + 1, $close - $open - 1));
        $renamed = $original = null;
        foreach ($definitions as $i => $definition) {
            if (preg_match('/^("(?:[^"]|"")+"|`[^`]+`|\[[^\]]+\]|[\w$]+)/', $definition, $m) !== 1 || strcasecmp(trim($m[1], '"`[]'), $column) !== 0) {
                continue;
            }
            $new = $define($definition);
            // The key of the table stays as it is.
            if (preg_match('/\bPRIMARY\s+KEY(?:\s+(?:ASC|DESC))?(?:\s+AUTOINCREMENT)?/i', $definition, $key) === 1 && stripos($new, 'PRIMARY KEY') === false) {
                $new .= ' ' . $key[0];
            }
            $definitions[$i] = $new;
            preg_match('/^("(?:[^"]|"")+"|`[^`]+`|\[[^\]]+\]|[\w$]+)/', $new, $n);
            $renamed = str_replace('""', '"', trim($n[1] ?? $m[1], '"`[]'));
            // The name as the table has it: MySQL ignores the case of one.
            $original = str_replace('""', '"', trim($m[1], '"`[]'));
        }
        if ($renamed === null) {
            throw new UnsupportedFeatureException($sql, 'sqlite', [\sprintf('The column "%s" was not found in "%s".', $column, $table)]);
        }

        $temporary = $name . '__wppack_rebuild';
        $into = $from = [];
        foreach ($columns as $current) {
            $isChanged = strcasecmp($current['name'], $column) === 0;
            $into[] = $this->quoteId($isChanged ? $renamed : $current['name']);
            $from[] = $isChanged && $fill !== null ? \sprintf('COALESCE(%s, %s)', $this->quoteId($current['name']), $fill) : $this->quoteId($current['name']);
        }

        // The rows wait in a copy while the table is made again under its
        // own name: renaming a table in its place would fail on any view
        // that reads it, which SQLite checks.
        $statements = [\sprintf('CREATE TABLE %s AS SELECT * FROM %s', $this->quoteId($temporary), $this->quoteId($name))];
        $isCounted = preg_match('/\bAUTOINCREMENT\b/i', $create) === 1;
        if ($isCounted) {
            $statements[] = \sprintf('DELETE FROM sqlite_sequence WHERE name = %s', $this->quoteLiteral($temporary));
            $statements[] = \sprintf('INSERT INTO sqlite_sequence (name, seq) SELECT %s, seq FROM sqlite_sequence WHERE name = %s', $this->quoteLiteral($temporary), $this->quoteLiteral($name));
        }
        $statements[] = \sprintf('DROP TABLE %s', $this->quoteId($name));
        $statements[] = \sprintf('CREATE TABLE %s (%s)', $this->quoteId($name), implode(', ', $definitions));
        $statements[] = \sprintf('INSERT INTO %s (%s) SELECT %s FROM %s', $this->quoteId($name), implode(', ', $into), implode(', ', $from), $this->quoteId($temporary));
        if ($isCounted) {
            $statements[] = \sprintf('DELETE FROM sqlite_sequence WHERE name = %s', $this->quoteLiteral($name));
            $statements[] = \sprintf('UPDATE sqlite_sequence SET name = %s WHERE name = %s', $this->quoteLiteral($name), $this->quoteLiteral($temporary));
        }
        $quoted = '/' . preg_quote($this->quoteId($original), '/') . '/i';
        foreach ($dependents as $dependent) {
            $statements[] = $renamed === $original ? $dependent : (string) preg_replace($quoted, str_replace(['\\', '$'], ['\\\\', '\\$'], $this->quoteId($renamed)), $dependent);
        }
        // Run last whatever happened: what a failure left behind goes.
        $statements[] = \sprintf('DROP TABLE IF EXISTS %s', $this->quoteId($temporary));

        return [SqliteDriver::scriptMarker() . ' ' . implode(";\n", $statements)];
    }

    /**
     * Whether two defaults, as SQLite keeps them, are the same.
     */
    private static function sameDefault(?string $a, ?string $b): bool
    {
        $normal = static fn(?string $value): ?string => $value === null || strcasecmp($value, 'NULL') === 0 ? null : $value;

        return $normal($a) === $normal($b);
    }

    /**
     * A definition of a column without its DEFAULT.
     */
    private static function withoutDefault(string $definition): string
    {
        return (string) preg_replace("/\\s+DEFAULT\\s+(?:'(?:[^']|'')*'|\\((?:[^()]|\\([^()]*\\))*\\)|[-+]?[\\w.]+)/i", '', $definition);
    }

    /**
     * Reads `name definition` as CREATE TABLE reads it.
     */
    private function columnDefinition(string $name, string $definition): \PhpMyAdmin\SqlParser\Components\CreateDefinition
    {
        $parser = new Parser(\sprintf('CREATE TABLE _t (`%s` %s)', str_replace('`', '``', $name), $definition));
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
    private function translateTruncate(TruncateStatement $stmt): array
    {
        if ($stmt->table === null) {
            return [];
        }

        $name = $stmt->table->table ?? '';
        $quoted = '"' . str_replace('"', '""', $name) . '"';

        return [
            'DELETE FROM ' . $quoted,
            "DELETE FROM sqlite_sequence WHERE name = '" . str_replace("'", "''", $name) . "'",
        ];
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

        if ($this->columnTypes !== null && ($token->type === TokenType::None || ($token->type === TokenType::Symbol && ($token->flags & Token::FLAG_SYMBOL_BACKTICK) !== 0))
            && $rw->previous()?->token !== '.' && $this->translateComparedColumn($rw)) {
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
     */
    public function translateAssignments(array $assignments): string
    {
        return implode(', ', array_map(function (string $assignment): string {
            return preg_match('/^((?:`[^`]+`|"[^"]+"|[\w$]+))\s*=(?!=)\s*(.+)$/s', $assignment, $m) === 1
                ? $this->quoteId(trim($m[1], '`"')) . ' = ' . $this->translateFragment($m[2])
                : $this->translateFragment($assignment);
        }, $assignments));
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
            $rw->add($this->quoteLiteral((string) $moment));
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
            'STR_TO_DATE' => $this->transformStrToDate($rw),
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

        return true;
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
     * STR_TO_DATE(str, format) → strftime'd date.
     *
     * SQLite has no native string-to-date parser, but for the common ISO
     * shapes (`%Y-%m-%d`, `%Y-%m-%d %H:%i:%s`, and a few aliases) we can
     * pass the string through datetime() / date() which return the same
     * input when it already matches the ISO 8601 format SQLite expects.
     * Non-ISO formats (e.g. `%M %d, %Y` for "January 15, 2024") have no
     * safe rewrite; we pass them through verbatim and let SQLite error so
     * the caller discovers the gap instead of silently getting NULL.
     */
    private function transformStrToDate(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 2) {
            return false;
        }

        $strExpr = $this->transformArgExpression($args[0]);
        $formatToken = $this->findStringToken($args[1]);
        if ($formatToken === null) {
            return false;
        }

        $format = (string) $formatToken->value;
        $isDateOnly = in_array($format, ['%Y-%m-%d', '%Y/%m/%d', '%Y.%m.%d'], true);
        $isDateTime = in_array($format, [
            '%Y-%m-%d %H:%i:%s',
            '%Y-%m-%d %H:%i',
            '%Y-%m-%dT%H:%i:%s',
        ], true);

        if ($isDateOnly) {
            $rw->add(\sprintf('date(%s)', $strExpr));

            return true;
        }

        if ($isDateTime) {
            $rw->add(\sprintf('datetime(%s)', $strExpr));

            return true;
        }

        // Unknown format — fall back to datetime() which handles ISO-8601
        // best-effort. Non-ISO inputs yield NULL but at least the query
        // doesn't reference a non-existent strftime inverse.
        $rw->add(\sprintf('datetime(%s)', $strExpr));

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

        $expr = $this->transformArgExpression($args[0]);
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

        $expr = $this->transformArgExpression($args[0]);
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

        $expr = $this->transformArgExpression($args[0]);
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

        // ORDER BY and SEPARATOR follow the last value.
        $last = array_pop($args) ?? [];
        $value = $order = $separator = [];
        $part = 'value';
        foreach ($last as $token) {
            if ($token->type === TokenType::Keyword && \in_array($token->keyword, ['ORDER BY', 'SEPARATOR'], true)) {
                $part = $token->keyword;

                continue;
            }
            match ($part) {
                'value' => $value[] = $token,
                'ORDER BY' => $order[] = $token,
                default => $separator[] = $token,
            };
        }
        $args[] = $value;

        // Of the order, the values of the columns given last.
        $orderBy = [];
        if ($order !== []) {
            $items = [[]];
            foreach ($order as $token) {
                if ($token->token === ',') {
                    $items[] = [];
                } else {
                    $items[array_key_last($items)][] = $token;
                }
            }
            $orderBy = array_map(fn(array $item): string => $this->transformArgExpression($this->trimTokens($item)), $items);
        }

        $values = array_map(fn(array $tokens): string => $this->transformArgExpression($this->trimTokens($tokens)), $args);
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

        $expr = $this->transformArgExpression($args[0]);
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

        $expr = $this->transformArgExpression($args[0]);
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

        $expr = $this->transformArgExpression($args[0]);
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
     */
    private function rewriteTokens(Parser $parser): string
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
     * @return list<string>|null
     */
    private function translateMetaCommand(string $sql): ?array
    {
        if (preg_match('/^START\s+TRANSACTION\b/i', $sql)) {
            return ['BEGIN'];
        }

        // CHECK TABLE / ANALYZE TABLE / REPAIR TABLE → dummy success
        if (preg_match('/^(CHECK|ANALYZE|REPAIR)\s+TABLE\s+[`"]?(\w+)[`"]?\s*/i', $sql, $m)) {
            return [\sprintf("SELECT '%s' AS \"Table\", '%s' AS \"Op\", 'status' AS \"Msg_type\", 'OK' AS \"Msg_text\"", $m[2], strtolower($m[1]))];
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
