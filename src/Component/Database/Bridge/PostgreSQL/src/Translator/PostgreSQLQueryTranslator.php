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

use PhpMyAdmin\SqlParser\Components\JoinKeyword;
use PhpMyAdmin\SqlParser\Components\OrderKeyword;
use PhpMyAdmin\SqlParser\Lexer;
use PhpMyAdmin\SqlParser\Parser;
use PhpMyAdmin\SqlParser\Statements\SelectStatement;
use PhpMyAdmin\SqlParser\Statements\SetStatement;
use PhpMyAdmin\SqlParser\Token;
use PhpMyAdmin\SqlParser\TokenType;
use Psr\Log\LoggerInterface;
use WPPack\Component\Database\Bridge\PostgreSQL\NulByte;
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
use WPPack\Component\Database\Translator\StatementSplitter;
use WPPack\Component\Database\Translator\TreeWalker;

/**
 * Translates MySQL SQL to PostgreSQL SQL using AST-guided token rewriting.
 *
 * Uses phpmyadmin/sql-parser's Parser for AST (structural understanding) and
 * QueryRewriter for token-level manipulation (expression transformation).
 *
 * The value of a string literal is never transformed, but its notation is.
 */
final class PostgreSQLQueryTranslator implements QueryTranslatorInterface
{
    use QueryTranslatorHelpersTrait;

    /** Statements MySQL does not have, and routines whose body is PostgreSQL's. */
    private const NATIVE = [
        '/^(?:(?:CREATE|ALTER|DROP)\s+(?:SEQUENCE|STATISTICS|DOMAIN|ROUTINE|EXTENSION|TYPE|SCHEMA)|ALTER\s+(?:VIEW\s+(?:(?!\bAS\b).)*$|INDEX|SYSTEM|DEFAULT\s+PRIVILEGES)'
            . '|COMMENT\s+ON|SET\s+CONSTRAINTS|DO\s+(?:LANGUAGE\s+\w+\s+)?\$)/is',
        '/^CREATE\s+(?:OR\s+REPLACE\s+)?(?:CONSTRAINT\s+)?TRIGGER\b.*\bEXECUTE\s+(?:FUNCTION|PROCEDURE)\b/is',
        '/^CREATE\s+(?:OR\s+REPLACE\s+)?(?:FUNCTION|PROCEDURE)\b.*\bLANGUAGE\s+[\'"]?(?:sql|plpgsql)\b.*\bAS\s+[$\']/is',
        '/^CREATE\s+(?:OR\s+REPLACE\s+)?(?:FUNCTION|PROCEDURE)\b.*\$\s*LANGUAGE\s+[\'"]?(?:sql|plpgsql)\b/is',
        // MySQL's information_schema has other columns and no current_schema()
        '/^SELECT\b.*\bFROM\s+information_schema\..*\bcurrent_schema\(\)/is',
    ];

    private readonly TableInspector $inspector;
    private readonly PostgreSQLSchemaTranslator $schema;
    private readonly PostgreSQLShowTranslator $show;
    private readonly PostgreSQLWriteTranslator $write;
    private readonly PostgreSQLFunctionTranslator $functions;
    private readonly SelectNormalizer $select;

    /**
     * @param DriverInterface|null $driver reads the keys and columns that upserts, AUTO_INCREMENT and
     *                                     schema changes depend on
     */
    public function __construct(
        ?DriverInterface $driver = null,
        private readonly ?LoggerInterface $logger = null,
        ?TableInspector $inspector = null,
    ) {
        $this->inspector = $inspector ?? new TableInspector($driver, $logger);
        $this->schema = new PostgreSQLSchemaTranslator($this, $this->inspector);
        $this->show = new PostgreSQLShowTranslator();
        $this->write = new PostgreSQLWriteTranslator($this, $this->inspector);
        $this->functions = new PostgreSQLFunctionTranslator($this);
        $this->select = new SelectNormalizer($this, $this->inspector);
    }

    /**
     * Whether a statement is PostgreSQL's own and is to be run as it is.
     */
    public static function isNative(string $sql): bool
    {
        foreach (self::NATIVE as $pattern) {
            if (preg_match($pattern, $sql)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Forgets what is known about the definition of a table, or of all.
     *
     * Definitions are kept for the life of the process and dropped on every
     * schema statement that is translated. A long-running worker has to call
     * this when another process may have changed the schema.
     */
    public function invalidateConstraintCache(?string $table = null): void
    {
        $this->inspector->forget($table);
    }

    /** @var list<string> */
    private const IGNORED_PATTERNS = [
        '/^\s*SET\s+NAMES\s+/i',
        '/^\s*LOCK\s+TABLES?\s+/i',
        '/^\s*UNLOCK\s+TABLES?\s*/i',
        '/^\s*OPTIMIZE\s+TABLE\s+/i',
        '/^\s*CREATE\s+DATABASE\b/i',
        '/^\s*DROP\s+DATABASE\b/i',
    ];

    /** Options of SELECT that PostgreSQL does not have. */
    private const SELECT_OPTIONS = [
        'SQL_CALC_FOUND_ROWS', 'SQL_NO_CACHE', 'SQL_CACHE', 'SQL_BIG_RESULT', 'SQL_SMALL_RESULT', 'SQL_BUFFER_RESULT',
        'LOW_PRIORITY', 'DELAYED', 'HIGH_PRIORITY',
    ];

    /** What ends the condition of a WHERE, HAVING or ON. */
    private const AFTER_CONDITION = [
        'WHERE', 'GROUP BY', 'HAVING', 'ORDER BY', 'LIMIT', 'OFFSET', 'UNION', 'INTERSECT', 'EXCEPT', 'WINDOW', 'FOR', 'LOCK', 'RETURNING',
        'ON', 'USING', 'SET', 'NATURAL', 'STRAIGHT_JOIN', 'INNER', 'OUTER', 'CROSS', 'FULL', 'JOIN', 'VALUES', 'SELECT', 'INTO',
    ];

    private const AFTER_SELECT_LIST = ['FROM', 'WHERE', 'UNION', 'UNION ALL', 'UNION DISTINCT', 'ORDER BY', 'LIMIT', 'INTO', 'FOR UPDATE'];

    private const COMPARISONS = [
        'IS', 'IN', 'LIKE', 'ILIKE', 'BETWEEN', 'EXISTS', 'REGEXP', 'RLIKE', 'SIMILAR', 'NOT', 'AND', 'OR', 'XOR', 'ANY', 'ALL', 'TRUE', 'FALSE',
    ];

    private const TEXT_FUNCTIONS = ['SUBSTRING_INDEX', 'SUBSTRING', 'SUBSTR', 'MID', 'LEFT', 'RIGHT', 'JSON_UNQUOTE'];

    /** Those that return what they are given, which may be text. */
    private const PASSING_FUNCTIONS = ['COALESCE', 'IFNULL', 'NULLIF', 'IF'];

    private const ARITHMETIC = ['+', '-', '*', '/', '%'];

    /** Columns of WordPress with capitals, which plugins write without. */
    private const MIXED_CASE = [
        'id' => '/(?:posts|users)$/', 'comment_id' => '/comments$/', 'comment_post_id' => '/comments$/', 'comment_author_ip' => '/comments$/',
    ];

    /**
     * Names that MySQL takes without quotes and PostgreSQL does not.
     */
    private const RESERVED = [
        'all', 'analyse', 'asymmetric', 'authorization', 'concurrently', 'deferrable', 'do', 'end', 'except', 'freeze', 'initially', 'intersect',
        'isnull', 'notnull', 'offset', 'only', 'overlaps', 'placing', 'returning', 'similar', 'some', 'symmetric', 'tablesample', 'user',
        'variadic', 'verbose', 'window',
    ];

    /** Those of them that may be meant as such in a query. */
    private const KEYWORDS = [
        'all', 'asymmetric', 'end', 'except', 'intersect', 'isnull', 'notnull', 'offset', 'only', 'overlaps', 'placing', 'returning', 'similar', 'some',
        'symmetric', 'tablesample', 'window',
    ];

    /** The statement being translated, and its tables by name or alias. */
    private string $statement = '';

    /** @var array<string, string>|null */
    private ?array $tables = null;

    private const CORE_TABLE = '/^[a-z0-9]+_(?:\d+_)?(?:posts|users|terms|comments|links|options|blogs|site|signups|registration_log|blog_versions|(?:post|user|term|comment|site|blog)meta|term_taxonomy|term_relationships)$/i';

    /** Whether a WHERE or ON is being translated, where no alias of a column is known. */
    private bool $isFilter = false;

    /** Whether the columns of the outermost SELECT are being translated. */
    private bool $isSelectList = false;

    public function translate(string $sql): array
    {
        $sql = OptimizerModifier::remove($sql);
        $trimmed = trim($sql);
        $this->statement = $sql;
        $this->tables = null;
        $this->isSelectList = $this->isFilter = false;

        if (self::isNative($trimmed)) {
            return [$sql];
        }

        // DO expr → SELECT expr (MySQL no-op / connection ping)
        if (preg_match('/^\s*DO\s+/i', $trimmed)) {
            return $this->translate((string) preg_replace('/^\s*DO\s+/i', 'SELECT ', $trimmed));
        }

        $savepoint = $this->translateSavepoint($trimmed);
        if ($savepoint !== null) {
            return [$savepoint];
        }

        if (preg_match('/^(?:CREATE|ALTER|DROP|RENAME|TRUNCATE)\b/i', $trimmed)) {
            $statements = $this->schema->translate($trimmed);
            $this->inspector->forget();

            if ($statements !== null) {
                return $statements;
            }
        }

        foreach (self::IGNORED_PATTERNS as $pattern) {
            if (preg_match($pattern, $trimmed)) {
                return [];
            }
        }

        $result = $this->translateMetaCommand($trimmed) ?? $this->show->translate($trimmed);
        if ($result !== null) {
            return $result;
        }

        // MySQL FULLTEXT indexes + MATCH(...) AGAINST(...) translate in
        // principle to PostgreSQL's to_tsvector() / plainto_tsquery()
        // operator form, but the rewrite depends on schema-level
        // tsvector columns that only the site owner can provision. A
        // silent pass-through would reach pg as unknown syntax and
        // return zero rows — producing the appearance of 'search works
        // but finds nothing'. Fail loudly with a clear message so the
        // operator picks an explicit integration path instead.
        // Read without strings and comments: a post may quote such SQL.
        [$code] = LiteralMasker::mask($trimmed);
        if (preg_match('/\bMATCH\s*\(.*?\)\s*AGAINST\b/is', $code)) {
            throw new UnsupportedFeatureException(
                $sql,
                'pgsql',
                ['FULLTEXT MATCH ... AGAINST is not supported on PostgreSQL — use to_tsvector() / to_tsquery() with a dedicated tsvector column'],
            );
        }

        $labels = self::labels($trimmed);
        $sql = self::lockJoined(RowCounter::rewrite(TreeWalker::rewrite($sql)));
        $trimmed = StatementSplitter::completeJoins($trimmed);
        $statements = $this->write->translate($trimmed);
        if ($statements !== null) {
            return $statements;
        }

        $sql = $this->select->normalize(StatementSplitter::completeJoins($sql));
        $parser = new Parser($sql);

        // phpmyadmin/sql-parser records context-sensitive warnings alongside
        // real parse failures; only treat the combination of "errors AND no
        // statement produced" as a hard translation failure so that e.g.
        // stand-alone ROLLBACK/COMMIT, which the library flags with "No
        // transaction was previously started", still flows through.
        if ($parser->errors !== []) {
            $messages = array_values(array_map(
                static fn(\Throwable $e): string => $e->getMessage(),
                $parser->errors,
            ));

            if ($parser->statements === []) {
                $this->logger?->error('PostgreSQL query translation failed', [
                    'sql' => $sql,
                    'errors' => $messages,
                ]);

                throw new ParserFailureException($sql, 'pgsql', $messages);
            }

            $this->logger?->warning('PostgreSQL query translation: parser reported warnings', [
                'sql' => $sql,
                'errors' => $messages,
            ]);
        }

        $stmt = $parser->statements[0] ?? null;

        if ($stmt === null) {
            $this->logger?->warning('PostgreSQL query translation: unrecognised statement, falling back to token rewrite', [
                'sql' => $sql,
            ]);

            return [$this->rewriteTokens($parser)];
        }

        return match (true) {
            $stmt instanceof SelectStatement => [$this->translateSelect($stmt, $parser, $labels)],
            $stmt instanceof SetStatement => [],
            default => [$this->rewriteTokens($parser)],
        };
    }

    // ── DML handlers ──

    /**
     * The names that MySQL gives to the columns of a result without an alias:
     * plugins read `$row['COUNT(*)']`.
     *
     * @return array<int, string> by the position of the column
     */
    private static function labels(string $sql): array
    {
        // Most queries only select columns.
        if (preg_match('/^SELECT\b(?!(?:[\s,.`*]|\b(?!FROM\b)[a-z_$][\w$]*+)++FROM\b)/i', $sql) !== 1) {
            return [];
        }

        $list = StatementSplitter::clauses($sql, ['FROM', 'WHERE', 'UNION', 'UNION ALL', 'UNION DISTINCT', 'ORDER BY', 'LIMIT', 'INTO', 'FOR UPDATE'])[''];
        $list = (string) preg_replace('/^SELECT\s+(?:(?:DISTINCT|DISTINCTROW|ALL|HIGH_PRIORITY|STRAIGHT_JOIN|SQL_\w+)\b\s*)*/i', '', $list);
        $labels = [];
        foreach (StatementSplitter::list($list) as $i => $item) {
            // PostgreSQL cuts longer names. What is bound is not known here.
            if (preg_match('/^\'([^\'\\\\]{1,63})\'$/', $item, $m) === 1) {
                $labels[$i] = $m[1];
            } elseif (\strlen($item) <= 63 && !str_contains($item, '?') && !str_starts_with($item, "'") && SelectNormalizer::splitAlias($item)[1] === null
                // A column is named as it is, also in parentheses; MySQL names an expression as it is written.
                && (preg_match('/^(?![0-9])[(\s]*(?:(?:`[^`]+`|[\w$]+)\s*\.\s*)*(?:`[^`]+`|[\w$]+|\*)[)\s]*$/', $item) !== 1 || preg_match('/^(?:NULL|TRUE|FALSE)$/i', $item) === 1)) {
                $labels[$i] = $item;
            }
        }

        return $labels;
    }

    /**
     * @param array<int, string> $labels
     */
    private function translateSelect(SelectStatement $stmt, Parser $parser, array $labels = []): string
    {
        $rw = $this->createRewriter($parser);
        $labels = array_filter(
            $labels,
            static fn(int $i): bool => isset($stmt->expr[$i]) && $stmt->expr[$i]->alias === null && $stmt->expr[$i]->expr !== '*',
            \ARRAY_FILTER_USE_KEY,
        );
        $position = 0;

        // DISTINCT + ORDER BY: PgSQL requires ORDER BY columns in SELECT
        $missingOrderCols = $this->detectMissingOrderByColumns($stmt);
        $isCount = \count($stmt->expr) === 1 && preg_match('/^COUNT\s*\(/i', (string) $stmt->expr[0]->expr) === 1
            && ($stmt->group ?? []) === [] && $stmt->limit === null && $stmt->union === [];

        // MySQL has NULL before any value, PostgreSQL after it.
        $orders = $stmt->union === [] ? array_values($stmt->order ?? []) : [];
        $inOrderBy = false;

        $this->isSelectList = true;
        while ($rw->hasMore()) {
            $token = $rw->peek();
            if ($token === null) {
                break;
            }

            if ($rw->getDepth() === 0) {
                $endsOrderBy = $token->type === TokenType::Delimiter || ($token->type === TokenType::Keyword && \in_array($token->keyword, ['LIMIT', 'OFFSET', 'FOR UPDATE', 'FOR', 'LOCK'], true));
                if ($inOrderBy && ($token->token === ',' || $endsOrderBy)) {
                    $rw->add($this->nullsOrder(array_shift($orders), $stmt));
                }
                $inOrderBy = $token->keyword === 'ORDER BY' || ($inOrderBy && !$endsOrderBy);
            }

            if ($this->isSelectList && $rw->getDepth() === 0
                && ($token->token === ',' || $token->type === TokenType::Delimiter || ($token->type === TokenType::Keyword && \in_array($token->keyword, self::AFTER_SELECT_LIST, true)))) {
                $this->addLabel($rw, $labels[$position] ?? null);
                ++$position;
                $this->isSelectList = $token->token === ',';
            }

            // Inject missing ORDER BY columns before FROM
            if ($missingOrderCols !== [] && $token->type === TokenType::Keyword && $token->keyword === 'FROM' && $rw->getDepth() === 0) {
                $rw->add(', ' . implode(', ', array_map($this->translateFragment(...), $missingOrderCols)));
                $missingOrderCols = [];
            }

            // PostgreSQL refuses to order a lone COUNT(*) by a column.
            if ($isCount && $token->type === TokenType::Keyword && $token->keyword === 'ORDER BY' && $rw->getDepth() === 0) {
                $inOrderBy = false;
                break;
            }

            $this->translateExpression($rw);
        }

        if ($this->isSelectList) {
            $this->addLabel($rw, $labels[$position] ?? null);
        }
        if ($inOrderBy) {
            $rw->add($this->nullsOrder(array_shift($orders), $stmt));
        }

        return $rw->getResult();
    }

    /**
     * Where NULL goes in an order that may have one; an index only gives the
     * order that PostgreSQL has by default.
     */
    private function nullsOrder(?OrderKeyword $order, SelectStatement $stmt): string
    {
        $expression = (string) $order?->expr?->expr;
        $name = trim((string) $order?->expr?->column, '`');
        $isOuterJoined = array_filter($stmt->join ?? [], static fn(JoinKeyword $join): bool => preg_match('/LEFT|RIGHT|FULL/i', (string) $join->type) === 1) !== [];

        $mayBeNull = match (true) {
            $expression === '' || ctype_digit($expression) || preg_match('/^(?:COUNT|RAND)\s*\(/i', $expression) === 1 => false,
            str_contains($expression, '_value') => true,
            // What is computed uses no index of a column
            $name === '' || $name !== trim((string) preg_replace('/^.*\./', '', $expression), '` ') => $isOuterJoined || preg_match('/\b(?:CAST|CONVERT|NULLIF|STR_TO_DATE|DATE|DATEDIFF|IF|CASE)\b(?!.*\bLIKE\b)/is', $expression) === 1,
            default => $isOuterJoined && !\in_array(trim((string) $order?->expr?->table, '`'), ['', (string) ($stmt->from[0]->alias ?? $stmt->from[0]->table ?? '')], true)
                || ($this->inspector->isAvailable() && preg_grep(self::CORE_TABLE, $this->tables(), \PREG_GREP_INVERT) !== [] && $this->isNullable($name)),
        };

        return $mayBeNull ? (strcasecmp((string) $order?->type?->value, 'DESC') === 0 ? ' NULLS LAST' : ' NULLS FIRST') : '';
    }

    private function isNullable(string $name): bool
    {
        foreach (array_unique($this->tables()) as $table) {
            $column = array_change_key_case($this->inspector->columns($table))[strtolower($name)] ?? null;
            if ($column !== null) {
                return !$column['notNull'];
            }
        }

        return false;
    }

    private function addLabel(QueryRewriter $rw, ?string $label): void
    {
        if ($label !== null) {
            $rw->add(' AS ' . $this->quoteId($label));
        }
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
     * @internal
     *
     * @param list<Token> $tokens
     */
    public function translateTokens(array $tokens): string
    {
        $rw = new QueryRewriter($tokens, \count($tokens));
        while ($rw->peek() !== null) {
            $this->translateExpression($rw);
        }

        return trim($rw->getResult());
    }

    /**
     * Translates `a = 1, b = a + 1`. The name before each equals sign is a
     * column to set, not one to compare.
     *
     * @internal
     *
     * @param list<string> $assignments
     */
    public function translateAssignments(array $assignments): string
    {
        return implode(', ', array_map(function (string $assignment): string {
            return preg_match('/^((?:`[^`]+`|"[^"]+"|[\w$]+))\s*=(?!=)\s*(.+)$/s', $assignment, $m) === 1
                ? $this->translateFragment($m[1]) . ' = ' . match (strtoupper($m[2])) {
                    // A BOOLEAN column is a number here as it is in MySQL.
                    'TRUE' => '1',
                    'FALSE' => '0',
                    default => $this->translateFragment($m[2]),
                }
            : $this->translateFragment($assignment);
        }, $assignments));
    }

    /**
     * Translates tokens that are used as a condition. Any value is one in
     * MySQL, where everything but 0 and NULL holds.
     *
     * @internal
     *
     * @param list<Token> $tokens
     */
    public function translateCondition(array $tokens): string
    {
        $sql = '';
        $operand = [];
        $depth = $cases = 0;
        $isBetween = false;

        foreach ($tokens as $token) {
            $keyword = self::keywordOf($token);
            $depth += match ($keyword) {
                '(' => 1,
                ')' => -1,
                default => 0,
            };
            $cases += match ($keyword) {
                'CASE' => 1,
                'END' => $cases > 0 ? -1 : 0,
                default => 0,
            };

            if ($depth === 0 && $cases === 0) {
                if ($keyword === 'BETWEEN') {
                    $isBetween = true;
                } elseif ($keyword === 'AND' && $isBetween) {
                    $isBetween = false;
                } elseif (\in_array($keyword, ['AND', 'OR', '&&', '||'], true)) {
                    $sql .= $this->translateOperand($operand) . ' ' . match ($keyword) {
                        '&&' => 'AND',
                        '||' => 'OR',
                        default => $keyword,
                    } . ' ';
                    $operand = [];

                    continue;
                }
            }

            $operand[] = $token;
        }

        return $sql . $this->translateOperand($operand);
    }

    /**
     * @param list<Token> $tokens one side of an AND or OR
     */
    private function translateOperand(array $tokens): string
    {
        $tokens = $this->trimTokens($tokens);
        if ($tokens === []) {
            return '';
        }

        $first = self::keywordOf($tokens[0]);
        if ($first === 'NOT' || $first === '!') {
            return 'NOT ' . $this->translateOperand(\array_slice($tokens, 1));
        }

        if ($first === '(' && $this->isGroup($tokens)) {
            $inner = $this->trimTokens(\array_slice($tokens, 1, -1));
            if (!\in_array(self::keywordOf($inner[0] ?? null), ['SELECT', 'WITH'], true)) {
                return '(' . $this->translateCondition($inner) . ')';
            }
        }

        $sql = $this->translateTokens($tokens);
        if ($this->isCondition($tokens)) {
            return $sql;
        }

        if (\count($tokens) === 1 && $tokens[0]->type === TokenType::Number) {
            return (float) $sql !== 0.0 ? 'TRUE' : 'FALSE';
        }

        return \sprintf(
            "%s::text ~ '^(true|[ ]*[-+]{0,1}[0.]*[1-9])'",
            \count($tokens) === 1 || PostgreSQLFunctionTranslator::isName($tokens) ? $sql : '(' . $sql . ')',
        );
    }

    /**
     * Whether the tokens compare something, so that PostgreSQL has a boolean.
     *
     * @internal
     *
     * @param list<Token> $tokens
     */
    public function isCondition(array $tokens): bool
    {
        $tokens = $this->trimTokens($tokens);
        if ($this->isGroup($tokens)) {
            $tokens = $this->trimTokens(\array_slice($tokens, 1, -1));

            return !\in_array(self::keywordOf($tokens[0] ?? null), ['SELECT', 'WITH'], true) && $this->isCondition($tokens);
        }

        if (\in_array(self::keywordOf($tokens[0] ?? null), ['ISNULL', 'REGEXP_LIKE'], true) && $this->isGroup(\array_slice($tokens, 1))) {
            return true;
        }

        $depth = $cases = 0;
        foreach ($tokens as $token) {
            $keyword = self::keywordOf($token);
            $cases += match ($keyword) {
                'CASE' => 1,
                'END' => $cases > 0 ? -1 : 0,
                default => 0,
            };
            $depth += match ($keyword) {
                '(' => 1,
                ')' => -1,
                default => 0,
            };
            if ($depth !== 0 || $cases !== 0) {
                continue;
            }

            if (\in_array($keyword, self::COMPARISONS, true)
                || ($token->type === TokenType::Operator && preg_match('/^(?:[<>!]{0,1}=|[<>]|<>|<=>|&&|!|!{0,1}~~{0,1}\*{0,1})$/', $token->token) === 1)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether one pair of parentheses holds all the tokens.
     *
     * @param list<Token> $tokens
     */
    private function isGroup(array $tokens): bool
    {
        $tokens = $this->trimTokens($tokens);
        $depth = 0;
        foreach ($tokens as $i => $token) {
            $depth += match (self::keywordOf($token)) {
                '(' => 1,
                ')' => -1,
                default => 0,
            };
            if ($depth === 0) {
                return $i > 0 && $i === \count($tokens) - 1;
            }
        }

        return false;
    }

    /**
     * Whether a column holds text, as that of a meta value does. Only asked
     * where MySQL would convert it, because it may take a query to know.
     *
     * @internal
     *
     * @param list<Token> $tokens
     */
    public function isTextColumn(array $tokens): bool
    {
        $type = $this->columnType($tokens);
        if ($type !== null) {
            return $type === 'text' || str_starts_with($type, 'character');
        }

        return str_ends_with(trim($tokens[\count($tokens) - 1]->token, '`'), '_value') || $this->mayBeSelectedText($tokens);
    }

    /**
     * @internal
     *
     * @param list<Token> $tokens
     */
    public function columnType(array $tokens): ?string
    {
        $name = array_map(static fn(Token $t): string => trim($t->token, '`'), $tokens);
        $column = (string) array_pop($name);
        $tables = $this->tables();
        if (\count($name) >= 2) {
            $tables = array_intersect_key($tables, [$name[\count($name) - 2] => true]);
        }

        foreach ($tables as $table) {
            $columns = $this->inspector->columns($table);
            // p.id for p.ID: MySQL ignores the case of column names.
            $type = $columns[$column]['type'] ?? array_change_key_case($columns)[strtolower($column)]['type'] ?? null;
            if ($type !== null) {
                return $type;
            }
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    private function tables(): array
    {
        return $this->tables ??= self::tablesIn($this->statement);
    }

    /**
     * @internal
     */
    public function hasColumnOfType(string $type): bool
    {
        foreach (array_unique($this->tables()) as $table) {
            if (preg_grep('/^' . $type . '\b/', array_column($this->inspector->columns($table), 'type')) !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * The tables an unqualified column may be of. One that is only named
     * outside of parentheses is of no table of a subquery.
     *
     * @return array<string, string>
     */
    private function tablesOf(string $column): array
    {
        if (preg_match('/\(\s*SELECT\b/i', $this->statement) !== 1) {
            return $this->tables();
        }

        $statement = self::withoutStrings($this->statement);
        $outer = (string) preg_replace('/\((?:[^()]++|(?R))*+\)/', '()', $statement);
        $name = '/(?<![\w$.`])`?' . preg_quote($column, '/') . '`?(?![\w$`]|\s*\.)/i';
        $count = preg_match_all($name, $outer);

        return $count > 0 && $count === preg_match_all($name, $statement) ? self::tablesIn($outer) : $this->tables();
    }

    private static function withoutStrings(string $sql): string
    {
        return preg_replace("/'(?:[^'\\\\]++|\\\\.|'')*+'/s", "''", $sql) ?? $sql;
    }

    /**
     * @return array<string, string>
     */
    private static function tablesIn(string $sql): array
    {
        $id = '(`[^`]+`|[\w$]+)';
        $table = "(?:$id\\s*\\.\\s*)?$id(?:\\s+(?:AS\\s+)?(?!(?:ON|USING|WHERE|LEFT|RIGHT|INNER|CROSS|JOIN|NATURAL|SET|GROUP|ORDER|HAVING|LIMIT|USE|FORCE|IGNORE|UNION|VALUES|SELECT|AS|STRAIGHT_JOIN)\\b)$id)?";
        $tables = [];
        // Without strings, which may hold a word such as from.
        $statement = self::withoutStrings($sql);
        preg_match_all("/\b(?:FROM|JOIN|UPDATE|INTO)\s+$table/i", $statement, $matches, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE);
        foreach ($matches as $match) {
            // FROM in EXTRACT(), TRIM() or SUBSTRING(), and UPDATE in ON DUPLICATE KEY UPDATE or FOR UPDATE, are followed by no table.
            $before = substr($statement, 0, $match[0][1]);
            if (preg_match('/\b(?:EXTRACT|TRIM|SUBSTRING|SUBSTR|POSITION|OVERLAY)\s*\([^()]*$|\b(?:KEY|FOR)\s*$/i', $before)) {
                continue;
            }

            $m = array_map(static fn(array $group): string => $group[0], $match);
            $end = $match[0][1] + \strlen($m[0]);
            $isFrom = preg_match('/^(?:FROM|UPDATE)\b/i', $m[0]) === 1;
            // FROM a AS x, b AS y
            while (true) {
                $name = trim($m[2], '`');
                $tables[$name] = $name;
                if (isset($m[3])) {
                    $tables[trim($m[3], '`')] = $name;
                }
                if (!$isFrom || preg_match("/\\G\\s*,\\s*$table/i", $statement, $next, 0, $end) !== 1) {
                    break;
                }
                $end += \strlen($next[0]);
                $m = $next;
            }
        }

        return $tables;
    }

    /**
     * The upper-case text of a token that is no string or quoted name.
     */
    private static function keywordOf(?Token $token): string
    {
        return $token === null || \in_array($token->type, [TokenType::String, TokenType::Symbol, TokenType::Comment], true)
            ? ''
            : (string) preg_replace('/\s+/', ' ', strtoupper($token->token));
    }

    /**
     * @internal
     */
    public static function quoteLiteral(string $value): string
    {
        $value = NulByte::encode($value);

        // A backslash is only read the same way everywhere in an escape string.
        return (str_contains($value, '\\') ? 'E' : '') . "'" . strtr($value, ['\\' => '\\\\', "'" => "''"]) . "'";
    }

    /**
     * The parser does not know these statements. MySQL ignores the case of a
     * savepoint's name.
     */
    private function translateSavepoint(string $sql): ?string
    {
        $pattern = '/^(?:(SAVEPOINT)|(RELEASE)\s+SAVEPOINT|ROLLBACK\s+(?:WORK\s+)?TO(?:\s+SAVEPOINT)?)\s+(`[^`]+`|"[^"]+"|[\w$]+)\s*;?$/i';
        if (!preg_match($pattern, $sql, $m)) {
            return null;
        }

        $verb = match (true) {
            $m[1] !== '' => 'SAVEPOINT',
            $m[2] !== '' => 'RELEASE SAVEPOINT',
            default => 'ROLLBACK TO SAVEPOINT',
        };

        return $verb . ' ' . $this->quoteId(strtolower(trim($m[3], '`"')));
    }

    private function quoteId(string $identifier): string
    {
        return '"' . str_replace('"', '""', $identifier) . '"';
    }

    /**
     * Detect ORDER BY columns missing from SELECT when DISTINCT is used.
     *
     * PostgreSQL requires all ORDER BY columns to be in the SELECT list
     * when DISTINCT is used. MySQL allows this.
     *
     * @return list<string>
     */
    private function detectMissingOrderByColumns(SelectStatement $stmt): array
    {
        $hasDistinct = $stmt->options !== null && $stmt->options->has('DISTINCT');
        if (!$hasDistinct || $stmt->order === null || $stmt->expr === []) {
            return [];
        }

        // Collect SELECT expressions
        $selectExprs = [];
        foreach ($stmt->expr as $expr) {
            $e = $expr->expr ?? '';
            if ($e === '*') {
                return []; // Wildcard includes all columns
            }
            $selectExprs[] = $e;
            if ($expr->alias !== null) {
                $selectExprs[] = $expr->alias;
            }
        }

        // Find ORDER BY columns not in SELECT
        $missing = [];
        foreach ($stmt->order as $order) {
            $orderExpr = $order->expr->expr ?? '';
            if ($orderExpr === '') {
                continue;
            }

            $found = false;
            $plain = strtolower(str_replace('`', '', $orderExpr));
            foreach ($selectExprs as $se) {
                $se = strtolower(str_replace('`', '', $se));
                if ($se === $plain || str_ends_with($se, '.' . $plain)) {
                    $found = true;
                    break;
                }
            }

            // A placeholder cannot be repeated.
            if (!$found && !str_contains($orderExpr, '?')) {
                $missing[] = $orderExpr;
            }
        }

        return $missing;
    }

    // ── Expression translation ──

    private function translateExpression(QueryRewriter $rw): void
    {
        $token = $rw->peek();
        if ($token === null) {
            return;
        }

        // X'6162' is binary: PostgreSQL reads bits
        $hex = strcasecmp($token->token, 'X') === 0 ? $rw->peekNth(2) : null;
        if ($hex?->type === TokenType::String && $hex->position === $token->position + 1 && preg_match('/^(?:[0-9a-f]{2})*$/i', (string) $hex->value) === 1) {
            $rw->skip();
            $rw->skip();
            $rw->add(\sprintf("DECODE('%s', 'hex')", $hex->value));

            return;
        }

        if ($token->type === TokenType::String) {
            $this->translateString($rw, $token);

            return;
        }

        // A BOOLEAN column is a number here as it is in MySQL.
        if ($token->type === TokenType::Bool && $this->isValue($rw)) {
            $rw->skip();
            $rw->add(strcasecmp($token->token, 'TRUE') === 0 ? '1' : '0');

            return;
        }

        if ($this->translateSystemVariable($rw) || $this->translateNumericCoercion($rw)) {
            return;
        }

        if ($token->token === '?' && \in_array($rw->peekNth(2)?->token, ['+', '-'], true) && $rw->peekNth(3)?->keyword === 'INTERVAL') {
            $rw->consume();
            $rw->add('::timestamp');

            return;
        }

        if ($this->translateInformationSchema($rw) || $this->translateUsing($rw) || $this->translateName($rw)) {
            return;
        }

        if ($this->isReservedName($rw)) {
            $rw->skip();
            $rw->add($this->quoteId($token->token));
            $this->castLikeOperand($rw);

            return;
        }

        $isCall = $rw->peekNth(2)?->token === '(';
        $isQualified = $rw->previous()?->token === '.';

        // Functions the parser knows are keywords; others look like names.
        if ($isCall && !$isQualified && $this->translateCall($rw, strtoupper($token->token))) {
            return;
        }

        // Unquoted identifiers that contain uppercase letters must be
        // double-quoted so PostgreSQL preserves case. PG folds every
        // unquoted identifier to lowercase, which breaks WordPress
        // schemas whose columns are stored case-preserved (e.g.
        // "ID", "comment_ID", "comment_post_ID"). Lowercase-only
        // identifiers are left untouched — PG's fold happens to match
        // the stored name on both sides.
        if ($token->type === TokenType::None) {
            // WITH RECURSIVE and FOR UPDATE OF: the parser does not know the words.
            $previous = $rw->previous()?->keyword;
            $isKeyword = (strcasecmp($token->token, 'RECURSIVE') === 0 && $previous === 'WITH')
                || (strcasecmp($token->token, 'OF') === 0 && \in_array($previous, ['UPDATE', 'FOR UPDATE'], true));
            if (!$isCall && !$isKeyword && preg_match('/[A-Z]/', $token->token) === 1) {
                $rw->skip();
                $rw->add($this->quoteId($token->token));
            } else {
                $rw->consume();
            }
            $this->castLikeOperand($rw);

            return;
        }

        if ($token->type === TokenType::Operator) {
            $this->translateOperator($rw, $token->token);

            return;
        }

        if ($token->type !== TokenType::Keyword || $token->keyword === null) {
            $rw->consume();
            $this->castLikeOperand($rw);

            return;
        }

        $kw = $token->keyword;

        // FROM DUAL → skip (MySQL compatibility — PostgreSQL has no DUAL table)
        if ($kw === 'FROM') {
            $next = $rw->peekNth(2);
            if ($next !== null && $next->type === TokenType::Keyword && $next->keyword === 'DUAL') {
                $rw->skip(); // FROM
                $rw->skip(); // DUAL

                return;
            }
        }

        // Once a way to keep GROUP BY from sorting.
        if ($kw === 'ORDER BY' && $rw->peekNth(2)?->keyword === 'NULL') {
            $rw->skip();
            $rw->skip();

            return;
        }

        if ($kw === 'CASE') {
            $this->translateCase($rw);

            return;
        }

        if (\in_array($kw, ['WHERE', 'HAVING', 'ON'], true) && !\in_array($rw->peekNth(2)?->keyword, ['DUPLICATE', 'UPDATE', 'DELETE'], true)
            && strtoupper((string) $rw->peekNth(2)?->token) !== 'CONFLICT') {
            $rw->consume();
            $isFilter = $this->isFilter;
            $this->isFilter = $kw !== 'HAVING';
            $rw->add(' ' . $this->translateCondition($this->takeCondition($rw)));
            $this->isFilter = $isFilter;
            if ($rw->peek() !== null && $rw->peek()->token !== ')') {
                $rw->add(' ');
            }

            return;
        }

        if ($kw === 'INTERVAL' && $this->translateInterval($rw)) {
            return;
        }

        // UTC_TIMESTAMP takes no parentheses either.
        if (!$isCall && !$isQualified && \in_array($kw, ['UTC_TIMESTAMP', 'UTC_DATE', 'UTC_TIME'], true)) {
            $rw->skip();
            $rw->add((string) PostgreSQLFunctionTranslator::withoutArguments($kw));

            return;
        }

        if (\in_array($kw, ['USE', 'FORCE', 'IGNORE'], true) && \in_array($rw->peekNth(2)?->keyword, ['INDEX', 'KEY'], true)) {
            $this->skipIndexHint($rw);

            return;
        }

        if ($kw === 'STRAIGHT_JOIN') {
            $isOption = $rw->previous()?->keyword === 'SELECT';
            $rw->skip();
            if (!$isOption) {
                $rw->add('JOIN');
            }

            return;
        }

        if ($kw === 'DIV' || ($kw === 'MOD' && !($isCall && $this->startsExpression($rw)))) {
            $rw->skip();
            $rw->add($kw === 'DIV' ? '/' : '%');
            $this->translateDivisor($rw);

            return;
        }

        // ── LIMIT ──
        if ($kw === 'LIMIT') {
            $this->rewriteLimitFromTokens($rw);

            return;
        }

        // ── REGEXP → ~*, LIKE → ILIKE: both ignore case unless BINARY is given ──
        if ($kw === 'NOT' && \in_array($rw->peekNth(2)?->keyword, ['REGEXP', 'RLIKE'], true)) {
            $rw->skip();
            $this->translatePatternMatch($rw, '!~*', '!~');

            return;
        }

        if ($kw === 'REGEXP' || $kw === 'RLIKE') {
            $this->translatePatternMatch($rw, '~*', '~');

            return;
        }

        if ($kw === 'LIKE') {
            $this->translatePatternMatch($rw, 'ILIKE', 'LIKE');

            return;
        }

        // Text is compared case by case in PostgreSQL anyway.
        if ($kw === 'BINARY') {
            $rw->skip();

            return;
        }

        // ── COLLATE clause → skip ──
        if ($kw === 'COLLATE') {
            $rw->skip(); // COLLATE
            $rw->skip(); // collation name

            return;
        }

        // ── Empty IN clause: IN () → IN (NULL) ──
        if ($kw === 'IN') {
            $rw->consume();
            $next = $rw->peek();
            if ($next !== null && $next->token === '(') {
                $afterOpen = $rw->peekNth(2);
                if ($afterOpen !== null && $afterOpen->token === ')') {
                    $rw->skip();
                    $rw->skip();
                    $rw->add('(NULL)');

                    return;
                }
            }

            return;
        }

        if (\in_array($kw, self::SELECT_OPTIONS, true)) {
            $rw->skip();

            return;
        }

        $rw->consume();
        if (($token->flags & Token::FLAG_KEYWORD_RESERVED) === 0) {
            $this->castLikeOperand($rw);
        }
    }

    /**
     * Functions that PostgreSQL has as well are left to be translated token
     * by token.
     */
    private function translateCall(QueryRewriter $rw, string $name): bool
    {
        // CAST(a AS CHAR(10)), INSERT INTO time (...)
        if (\in_array($rw->previous()?->keyword, ['AS', 'INTO', 'TABLE', 'UPDATE', 'FROM', 'JOIN'], true)) {
            return false;
        }

        $args = $this->extractFunctionArgs(clone $rw);
        $sql = $args === null ? null : $this->functions->translate($name, $args);
        if ($sql === null) {
            return false;
        }

        $call = clone $rw;
        $this->extractFunctionArgs($rw);

        // SUBSTRING_INDEX(option_value, '|', 1) + 0
        $next = $rw->peek()?->token;
        $isNumeric = $next === '+0' || (\in_array($next, ['=', '<', '>', '<=', '>=', '<>', '!=', '+', '-', '*', '/', '%'], true)
            && ($rw->peekNth(2)?->type === TokenType::Number || $this->isCurrentTime($rw, 2)))
            // SUBSTRING_INDEX(a, ':', -1) IN (SELECT ID FROM wp_posts ...)
            || ($rw->peek()?->keyword === 'IN' && $rw->peekNth(2)?->token === '(' && $rw->peekNth(3)?->keyword === 'SELECT'
                && $rw->peekNth(5)?->keyword === 'FROM' && ($column = $rw->peekNth(4)) !== null && PostgreSQLFunctionTranslator::isName([$column])
                && preg_match('/^(?:smallint|integer|bigint|numeric)\b/', (string) $this->columnType([$column])) === 1);
        // COALESCE(NULLIF(meta_value, ''), 0) + 0, a - IFNULL(b.meta_value, 0)
        $isCalculated = ((\in_array($next, self::ARITHMETIC, true) && $rw->peekNth(2)?->keyword !== 'INTERVAL')
            || ($rw->peek()?->type === TokenType::Number && preg_match('/^[-+]/', (string) $next) === 1)
            || \in_array($call->previous()?->token, self::ARITHMETIC, true))
            && \in_array($name, self::PASSING_FUNCTIONS, true) && $this->passesText($args);
        if (($isNumeric && \in_array($name, self::TEXT_FUNCTIONS, true)) || $isCalculated) {
            $tokens = [];
            while ($call->peekRaw() !== $rw->peekRaw() && ($token = $call->take()) !== null) {
                $tokens[] = $token;
            }
            $sql = $this->functions->numberOf($this->trimTokens($tokens));
        }

        // WP_Date_Query compares times as numbers: DATE_FORMAT(d, %s) >= %f
        if (($name === 'DATE_FORMAT' || $name === 'TIME_FORMAT') && \in_array($rw->peek()?->token, ['=', '<', '>', '<=', '>=', '<>', '!='], true)) {
            $value = $rw->peekNth(2);
            if ($value?->type === TokenType::Number) {
                $sql .= '::numeric';
            } elseif ($value?->token === '?' && $args[1][0]->type !== TokenType::String) {
                $sql = PostgreSQLFunctionTranslator::comparableTime($sql) . ' ' . $rw->skip()?->token . ' ' . PostgreSQLFunctionTranslator::comparableTime('?::text');
                $rw->skip();
            }
        }

        if ($name === 'JSON_EXTRACT' && !\in_array($call->previous()?->token, self::ARITHMETIC, true)) {
            $sql .= $this->takeJsonOperand($rw);
        }

        $rw->add($sql);
        $this->castLikeOperand($rw);

        return true;
    }

    /**
     * LIKE takes a number or a date as well in MySQL.
     */
    /**
     * `JSON_EXTRACT(a, '$.n') = 1`: PostgreSQL compares JSON with JSON only. As
     * in MySQL, the number 1 and the string '1' are not the same.
     */
    private function takeJsonOperand(QueryRewriter $rw): string
    {
        $operator = $rw->peek()?->token;
        $value = $rw->peekNth(2);
        $after = $rw->peekNth(3);
        if ($value === null || !\in_array($operator, ['=', '<', '>', '<=', '>=', '<>', '!='], true)
            || \in_array($after?->token, self::ARITHMETIC, true) || $after?->type === TokenType::Number) {
            return '';
        }

        $json = match (true) {
            $value->type === TokenType::Number => \sprintf('TO_JSONB(%s)', $value->token),
            $value->type === TokenType::Bool => \sprintf("'%s'::jsonb", strtolower($value->token)),
            // A number in SQL is not bound
            $value->token === '?' => 'TO_JSONB(?::text)',
            $value->type === TokenType::String && str_starts_with($value->token, "'") => \sprintf('TO_JSONB(%s::text)', self::quoteLiteral(MySQLStringLiteral::decode($value->token))),
            default => null,
        };
        if ($json === null) {
            return '';
        }

        $rw->skip();
        $rw->skip();

        return ' ' . $operator . ' ' . $json;
    }

    private function castLikeOperand(QueryRewriter $rw): void
    {
        $next = $rw->peek()?->keyword === 'NOT' ? $rw->peekNth(2) : $rw->peek();
        if ($next?->keyword === 'LIKE') {
            $rw->add('::text');
        }
    }

    private function translatePatternMatch(QueryRewriter $rw, string $operator, string $binaryOperator): void
    {
        $rw->skip();
        $isBinary = $rw->peek()?->keyword === 'BINARY';
        if ($isBinary) {
            $rw->skip();
        }
        $rw->add($isBinary ? $binaryOperator : $operator);
        if ($rw->peek()?->type === TokenType::Number) {
            $rw->add(" '" . $rw->skip()?->token . "'");
        }
    }

    private function translateOperator(QueryRewriter $rw, string $operator): void
    {
        $replacement = match ($operator) {
            '<=>' => ' IS NOT DISTINCT FROM ',
            '&&' => 'AND',
            '^' => '#',
            '!' => 'NOT ',
            // Not cut to a whole number.
            '/' => ' * 1.0 /',
            default => null,
        };

        if ($replacement !== null) {
            $rw->skip();
            $rw->add($replacement);
        } else {
            $rw->consume();
        }

        if ($operator === '/' || $operator === '%') {
            $this->translateDivisor($rw);
        } elseif ($operator === ')') {
            $this->castLikeOperand($rw);
        }
    }

    /**
     * Dividing by zero gives NULL in MySQL, and an error in PostgreSQL.
     */
    private function translateDivisor(QueryRewriter $rw): void
    {
        $token = $rw->peek();
        if ($token === null || ($token->type === TokenType::Number && (float) $token->token !== 0.0)) {
            return;
        }

        $tokens = [];
        do {
            $next = $rw->peekRaw();
            while ($next !== null && $this->isSemanticVoid($next)) {
                $rw->take();
                $next = $rw->peekRaw();
            }
            $part = $rw->take();
            if ($part === null) {
                break;
            }
            $tokens[] = $part;
            if ($part->token === '(' || $rw->peek()?->token === '(') {
                $depth = $part->token === '(' ? 1 : 0;
                do {
                    $inner = $rw->take();
                    if ($inner === null) {
                        break;
                    }
                    $tokens[] = $inner;
                    $depth += match (self::keywordOf($inner)) {
                        '(' => 1,
                        ')' => -1,
                        default => 0,
                    };
                } while ($depth > 0);
            }
        } while (\in_array($part->token, ['.', '-', '+'], true) || $rw->peek()?->token === '.');

        $rw->add(' NULLIF(' . $this->functions->numeric($tokens) . (\count($tokens) === 1 && $tokens[0]->token === '?' ? '::numeric' : '') . ', 0)');
    }

    /**
     * Whether an operand is to follow rather than an operator.
     */
    private function startsExpression(QueryRewriter $rw): bool
    {
        $previous = $rw->previous();

        return $previous === null
            || ($previous->type === TokenType::Operator && $previous->token !== ')')
            || ($previous->type === TokenType::Keyword && ($previous->flags & Token::FLAG_KEYWORD_RESERVED) !== 0);
    }

    /**
     * The values after THEN and ELSE.
     *
     * @return list<list<Token>>
     */
    private function caseResults(QueryRewriter $rw): array
    {
        $tokens = [];
        while (($token = $rw->take()) !== null) {
            $tokens[] = $token;
        }

        return self::resultsOfCase($tokens);
    }

    /**
     * @internal
     *
     * @param list<Token> $tokens what follows CASE
     *
     * @return list<list<Token>>
     */
    public static function resultsOfCase(array $tokens): array
    {
        $results = [];
        $isResult = false;
        $depth = $cases = 0;
        foreach ($tokens as $token) {
            $keyword = self::keywordOf($token);
            $depth += match ($keyword) {
                '(' => 1,
                ')' => -1,
                default => 0,
            };
            if ($depth === 0 && $cases === 0 && \in_array($keyword, ['WHEN', 'THEN', 'ELSE', 'END'], true)) {
                if ($keyword === 'END') {
                    break;
                }
                $isResult = $keyword !== 'WHEN';
                if ($isResult) {
                    $results[] = [];
                }

                continue;
            }
            $cases += match ($keyword) {
                'CASE' => 1,
                'END' => -1,
                default => 0,
            };
            if ($isResult) {
                $results[\count($results) - 1][] = $token;
            }
        }

        return $results;
    }

    /**
     * @param list<Token> $part
     */
    private function translateCasePart(array $part, bool $isCondition): string
    {
        return match (true) {
            $part === [] => '',
            $isCondition => ' ' . $this->translateCondition($part) . ' ',
            default => ' ' . $this->translateTokens($part) . ' ',
        };
    }

    /**
     * CASE WHEN condition THEN ...
     */
    private function translateCase(QueryRewriter $rw): void
    {
        $rw->consume();
        $rw->add(' ');
        $isSearched = $rw->peek()?->keyword === 'WHEN';
        $depth = $cases = 0;
        $part = [];
        $opener = '';
        $results = $this->caseResults(clone $rw);
        $isText = $this->functions->hasMixedResults($results);
        // THEN LEFT(a, 20) ELSE (LENGTH(a) > 0): MySQL returns text.
        if (!$isText && array_filter($results, fn(array $result): bool => $result !== [] && $this->isCondition($result)) !== []) {
            // THEN 10 ELSE (a = b) and THEN menu_order ELSE ... are numbers.
            $isText = array_filter($results, fn(array $result): bool => $result !== [] && !$this->isCondition($result) && $this->passesText([$result])) !== [];
        }

        while (($token = $rw->take()) !== null) {
            $keyword = self::keywordOf($token);
            $depth += match ($keyword) {
                '(' => 1,
                ')' => -1,
                default => 0,
            };

            if ($depth === 0 && $cases === 0 && \in_array($keyword, ['WHEN', 'THEN', 'ELSE', 'END'], true)) {
                $isResult = \in_array($opener, ['THEN', 'ELSE'], true);
                $rw->add(match (true) {
                    // ELSE (LENGTH(a) > 0): a condition is a number in MySQL.
                    $isResult && $part !== [] && $this->isCondition($part) => \sprintf(' (%s)::int%s ', $this->translateCondition($part), $isText ? '::text' : ''),
                    $isText && $isResult => ' ' . $this->functions->asText($part) . ' ',
                    default => $this->translateCasePart($part, $isSearched && $opener === 'WHEN'),
                } . $keyword);
                $part = [];
                $opener = $keyword;
                if ($opener === 'END') {
                    return;
                }

                continue;
            }

            $cases += match ($keyword) {
                'CASE' => 1,
                'END' => -1,
                default => 0,
            };
            if ($part !== [] || !$this->isSemanticVoid($token)) {
                $part[] = $token;
            }
        }
        $rw->add($this->translateCasePart($part, $isSearched && $opener === 'WHEN'));
    }

    /**
     * @return list<Token>
     */
    private function takeCondition(QueryRewriter $rw): array
    {
        $tokens = [];
        $depth = $cases = 0;

        while (($token = $rw->peekRaw()) !== null) {
            $keyword = self::keywordOf($token);
            if ($depth === 0 && $cases === 0) {
                $isJoin = str_ends_with($keyword, 'JOIN')
                    || (\in_array($keyword, ['LEFT', 'RIGHT'], true) && $rw->peekNth(2)?->token !== '(');
                if ($token->type === TokenType::Delimiter || $isJoin || \in_array($keyword, [')', ','], true)
                    || \in_array($keyword, self::AFTER_CONDITION, true)
                    || preg_match('/^(?:UNION|FOR|LOCK|LEFT|RIGHT|ON) /', $keyword) === 1) {
                    break;
                }
            }

            $depth += match ($keyword) {
                '(' => 1,
                ')' => -1,
                default => 0,
            };
            $cases += match ($keyword) {
                'CASE' => 1,
                'END' => $cases > 0 ? -1 : 0,
                default => 0,
            };
            $tokens[] = $token;
            $rw->take();
        }

        return $tokens;
    }

    /**
     * `date + INTERVAL 1 DAY`. PostgreSQL's own INTERVAL '1 day' has no unit
     * after the string.
     */
    private function translateInterval(QueryRewriter $rw): bool
    {
        $ahead = clone $rw;
        $ahead->skip();
        $value = [];
        $depth = 0;
        while (($token = $ahead->take()) !== null) {
            $keyword = self::keywordOf($token);
            if ($depth === 0 && $this->trimTokens($value) !== [] && PostgreSQLFunctionTranslator::isUnit($token)) {
                $rw->skip();
                for ($i = 0, $count = \count($value) + 1; $i < $count; ++$i) {
                    $rw->take();
                }
                $rw->add($this->functions->interval($value, $keyword));

                return true;
            }

            $depth += match ($keyword) {
                '(' => 1,
                ')' => -1,
                default => 0,
            };
            if ($depth < 0) {
                break;
            }
            $value[] = $token;
        }

        return false;
    }

    /**
     * USE INDEX [FOR ORDER BY] (a, b)
     */
    private function skipIndexHint(QueryRewriter $rw): void
    {
        $rw->skip();
        $rw->skip();
        while (\in_array($rw->peek()?->keyword, ['FOR', 'JOIN', 'ORDER BY', 'GROUP BY'], true)) {
            $rw->skip();
        }
        if ($rw->peek()?->token === '(') {
            $this->skipMatchingParen($rw);
        }
    }

    private function translateString(QueryRewriter $rw, Token $token): void
    {
        $value = MySQLStringLiteral::decode($token->token);

        // Year 0 does not exist in PostgreSQL. Year 1 is before any real date
        // as well, and unlike -infinity has a year to extract.
        $date = match ($value) {
            '0000-00-00 00:00:00' => "'0001-01-01 00:00:00'",
            '0000-00-00' => "'0001-01-01'",
            default => null,
        };

        if ($date !== null) {
            $rw->skip();
            $rw->add($date);
        } elseif ($rw->previous()?->keyword === 'AS' && str_starts_with($token->token, "'")) {
            // AS 'alias' → AS "alias"
            $rw->skip();
            $rw->add($this->quoteId($value));
        } elseif ($this->isAlias($rw->previous()) && str_starts_with($token->token, "'")) {
            $rw->skip();
            $rw->add('AS ' . $this->quoteId($value));
        } elseif (str_starts_with($token->token, "'")) {
            $rw->skip();
            $rw->add(self::quoteLiteral($value));
            // '2024-01-01' + INTERVAL 1 DAY
            if (\in_array($rw->peek()?->token, ['+', '-'], true) && $rw->peekNth(2)?->keyword === 'INTERVAL') {
                $rw->add('::timestamp');
            }
            $this->castLikeOperand($rw);
        } else {
            $rw->consume();
            $this->castLikeOperand($rw);
        }
    }

    /**
     * Whether a string after the given token names a column of the result, as
     * in `SELECT a + 1 'total'`. A name may also be a character set: _utf8'a'.
     */
    private function isAlias(?Token $previous): bool
    {
        return $previous !== null && ($previous->token === ')' || $previous->type === TokenType::Number
            || (PostgreSQLFunctionTranslator::isName([$previous]) && preg_match('/^(?:_.*|[nbxe])$/i', $previous->token) !== 1 && $previous->type !== TokenType::Keyword));
    }

    /**
     * `column + 0`, and a meta value compared with a number: MySQL reads the
     * number a string starts with. A plain cast would fail on the first value
     * that is not a number.
     */
    private function translateNumericCoercion(QueryRewriter $rw): bool
    {
        if ($rw->previous()?->token === '.') {
            return false;
        }

        $name = $this->nameAt($rw, 1);
        $offset = \count($name) + 1;
        if ($name === []) {
            return $this->translateNumberFirst($rw);
        }

        $next = $rw->peekNth($offset);
        if ($next?->token === '(') {
            return false;
        }
        $second = $rw->peekNth($offset + 1);
        $isComparison = \in_array($next?->token, ['=', '<', '>', '<=', '>=', '<>', '!='], true);
        $zeros = match (true) {
            $next?->token === '+0' => 1,
            $next?->token === '+' && $second?->token === '0' => 2,
            default => 0,
        };

        if ($this->translateUnderscoreRange($rw, $name, $offset) || ($isComparison && $this->translateComparedTime($rw, $name, $offset))) {
            return true;
        }

        // MySQL calculates with numbers only: `meta_value + 0.00`, `a.meta_value - b.meta_value`.
        $isArithmetic = (\in_array($next?->token, self::ARITHMETIC, true) && $second?->keyword !== 'INTERVAL')
            || ($next?->type === TokenType::Number && preg_match('/^[-+]/', $next->token) === 1)
            || (\in_array($rw->previous()?->token, self::ARITHMETIC, true) && $next?->keyword !== 'INTERVAL');
        if ($zeros === 0 && (($isComparison || $next?->keyword === 'BETWEEN' || \in_array($next?->token, self::ARITHMETIC, true))
            && ($this->isCurrentTime($rw, $offset + 1) || $second?->type === TokenType::Number || (\in_array($second?->token, ['-', '+'], true) && $rw->peekNth($offset + 2)?->type === TokenType::Number))
            || $isArithmetic)) {
            if (!$this->isCoerced($name)) {
                return false;
            }

            // The digits of a number in a binary column
            if ($this->columnType($name) === 'bytea') {
                $this->takeName($rw, $offset - 1);
                $rw->add($this->functions->number(\sprintf("encode(%s, 'escape')", $this->nameSql($name))));

                return true;
            }

            if (!$this->isTextColumn($name)) {
                return false;
            }
        } elseif ($zeros === 0) {
            return ($isComparison && ($this->translateEmptyNumber($rw, $name, $offset) || $this->translateComparedColumns($rw, $name)))
                || $this->translateMixedList($rw, $name);
        }

        $this->takeName($rw, $offset - 1 + $zeros);
        $rw->add($this->functions->number($this->nameSql($name)));

        return true;
    }

    /**
     * `meta_key NOT BETWEEN '_' AND '_z'`, by which WordPress leaves out hidden
     * fields. Many collations of PostgreSQL pass over the underscore, and all
     * keys would be between the two.
     *
     * @param list<Token> $name
     */
    private function translateUnderscoreRange(QueryRewriter $rw, array $name, int $offset): bool
    {
        $offset += $rw->peekNth($offset)?->keyword === 'NOT' ? 1 : 0;
        $from = $rw->peekNth($offset + 1);
        if (!\in_array($rw->peekNth($offset)?->keyword, ['BETWEEN', 'NOT BETWEEN'], true) || $from?->type !== TokenType::String || !str_starts_with(substr($from->token, 1), '_')) {
            return false;
        }

        $this->takeName($rw, \count($name));
        $rw->add($this->nameSql($name) . ' COLLATE "C"');

        return true;
    }

    /**
     * `5 < meta_value`
     */
    private function translateNumberFirst(QueryRewriter $rw): bool
    {
        if ($rw->peek()?->type !== TokenType::Number || !\in_array($rw->peekNth(2)?->token, ['=', '<', '>', '<=', '>=', '<>', '!='], true)) {
            return false;
        }

        $name = $this->nameAt($rw, 3);
        if ($name === [] || !self::isMetaName($name) || $rw->peekNth(3 + \count($name))?->token === '(' || !$this->isTextColumn($name)) {
            return false;
        }

        $number = $rw->peek()->token;
        $operator = $rw->peekNth(2)->token;
        $this->takeName($rw, 2 + \count($name));
        $rw->add($number . ' ' . $operator . ' ' . $this->functions->number($this->nameSql($name)));

        return true;
    }

    /**
     * Whether a function that returns one of its arguments may return text:
     * that of a meta value, a string, or a function of text.
     *
     * @param list<list<Token>> $args
     */
    private function passesText(array $args): bool
    {
        foreach ($args as $arg) {
            foreach ($arg as $i => $token) {
                if ($token->type === TokenType::String && !is_numeric($token->value)
                    || (PostgreSQLFunctionTranslator::isName([$token]) && ($arg[$i + 1]->token ?? '') !== '(' && self::isMetaName([$token]))
                    || \in_array(strtoupper($token->token), [...self::TEXT_FUNCTIONS, ...self::PASSING_FUNCTIONS], true)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * `@@hostname` or `@@session.sql_mode` within an expression.
     */
    private function translateSystemVariable(QueryRewriter $rw): bool
    {
        $token = $rw->peek();
        if ($token?->type !== TokenType::Symbol || !str_starts_with($token->token, '@@')) {
            return false;
        }

        $count = 1;
        $name = substr($token->token, 2);
        if (\in_array(strtolower($name), ['session', 'global', 'local'], true) && $rw->peekNth(2)?->token === '.') {
            $count = 3;
            $name = (string) $rw->peekNth(3)?->token;
        }
        $value = match (strtolower($name)) {
            'time_zone', 'system_time_zone' => null,
            default => PostgreSQLShowTranslator::variable($name),
        };
        if ($value === null) {
            return false;
        }

        $this->takeName($rw, $count);
        $rw->add($value);

        return true;
    }

    /**
     * `UNIX_TIMESTAMP()`, `(UNIX_TIMESTAMP() - 60)` or `UNIX_TIMESTAMP(NOW() - INTERVAL 1 DAY)`
     */
    private function isCurrentTime(QueryRewriter $rw, int $offset): bool
    {
        $offset += $rw->peekNth($offset)?->token === '(' ? 1 : 0;

        return strtoupper((string) $rw->peekNth($offset)?->token) === 'UNIX_TIMESTAMP' && $rw->peekNth($offset + 1)?->token === '(';
    }

    /**
     * `server_side = ''` on a number: MySQL reads the empty text as 0.
     *
     * @param list<Token> $name
     */
    private function translateEmptyNumber(QueryRewriter $rw, array $name, int $offset): bool
    {
        $value = $rw->peekNth($offset + 1);
        if ($value?->type !== TokenType::String || $value->value !== '' || \in_array($rw->peekNth($offset + 2)?->token, [...self::ARITHMETIC, '.', '('], true)
            || !$this->isNumberColumn($name)) {
            return false;
        }

        $operator = (string) $rw->peekNth($offset)?->token;
        $this->takeName($rw, $offset + 1);
        $rw->add(\sprintf('%s %s 0', $this->nameSql($name), $operator));

        return true;
    }

    /**
     * @param list<Token> $name
     */
    private function isNumberColumn(array $name): bool
    {
        return preg_match('/^(?:smallint|integer|bigint|numeric|real|double precision)\b/', (string) $this->columnType($name)) === 1;
    }

    /**
     * `ID NOT IN ('')`, whose empty text is 0 as in translateEmptyNumber().
     *
     * @param list<Token> $name
     * @param int         $offset where the list starts, after its parenthesis
     */
    private function translateEmptyNumbers(QueryRewriter $rw, array $name, string $in, int $offset): bool
    {
        $values = [];
        for (; ($token = $rw->peekNth($offset)) !== null && $token->token !== ')'; $offset++) {
            if ($token->type === TokenType::String) {
                $values[] = $token->value === '' ? '0' : self::quoteLiteral((string) $token->value);
            } elseif ($token->token === '?') {
                $values[] = '?';
            } elseif ($token->token !== ',') {
                return false;
            }
        }
        if (!\in_array('0', $values, true) || !$this->isNumberColumn($name)) {
            return false;
        }

        $this->takeName($rw, $offset);
        $rw->add(\sprintf('%s %s (%s)', $this->nameSql($name), $in, implode(', ', $values)));

        return true;
    }

    /**
     * `meta_value < NOW()`: MySQL reads the text as a time. Times written as
     * MySQL writes them are in the order of their text; other text is the zero
     * time to MySQL.
     *
     * @param list<Token> $name
     */
    private function translateComparedTime(QueryRewriter $rw, array $name, int $offset): bool
    {
        $function = strtoupper((string) $rw->peekNth($offset + 1)?->token);
        $format = match ($function) {
            'NOW', 'CURRENT_TIMESTAMP', 'SYSDATE', 'LOCALTIME', 'LOCALTIMESTAMP', 'UTC_TIMESTAMP' => 'YYYY-MM-DD HH24:MI:SS',
            'CURDATE', 'CURRENT_DATE', 'UTC_DATE' => 'YYYY-MM-DD',
            default => null,
        };
        $hasParentheses = $rw->peekNth($offset + 2)?->token === '(';
        $end = $offset + ($hasParentheses ? 3 : 1);
        if ($format === null || ($hasParentheses && $rw->peekNth($end)?->token !== ')')
            || \in_array($rw->peekNth($end + 1)?->token, [...self::ARITHMETIC, '.'], true)
            || !self::isMetaName($name) || !$this->isTextColumn($name)) {
            return false;
        }

        $operator = (string) $rw->peekNth($offset)?->token;
        $this->takeName($rw, $end);
        // 2024-05-01 10:00:00, 2024-05-01T10:00 and 20240501 (ACF) are times
        // to MySQL; other text is the zero date.
        $rw->add(\sprintf(
            "(CASE WHEN %1\$s ~ '^[0-9]{4}-[0-9]{2}-[0-9]{2}T' THEN OVERLAY(%1\$s PLACING ' ' FROM 11 FOR 1) WHEN %1\$s ~ '^[0-9]{4}-[0-9]{2}-[0-9]{2}' THEN %1\$s"
            . " WHEN %1\$s ~ '^[0-9]{8}$' THEN SUBSTR(%1\$s, 1, 4) || '-' || SUBSTR(%1\$s, 5, 2) || '-' || SUBSTR(%1\$s, 7, 2) ELSE '0000-00-00' END) %2\$s TO_CHAR(%3\$s, '%4\$s')",
            $this->nameSql($name),
            $operator,
            $this->functions->translate($function, []) ?? 'LOCALTIMESTAMP',
            $format,
        ));

        return true;
    }

    /**
     * `posts.ID = meta.meta_value`: PostgreSQL compares no number or date with
     * text. The text is read as what the other side is, so that an index on
     * that remains of use.
     *
     * @param list<Token> $left
     */
    private function translateComparedColumns(QueryRewriter $rw, array $left): bool
    {
        $offset = \count($left) + 2;
        $right = $this->nameAt($rw, $offset);
        if ($right === [] || $rw->peekNth($offset + \count($right))?->token === '(') {
            return false;
        }
        // ON rev.order_id = orders.ID, where rev selects meta values.
        // A plugin's text column may be compared with a number as well.
        $isLeftText = $this->mayBeText($left) || $this->isTextColumn($left);
        if ($isLeftText === ($this->mayBeText($right) || $this->isTextColumn($right))) {
            return false;
        }

        [$text, $other] = $isLeftText ? [$left, $right] : [$right, $left];
        $type = $this->isTextColumn($text) ? $this->columnType($other) : null;
        $coerced = $this->functions->readAs($type, $this->nameSql($text));
        if ($coerced === null) {
            return false;
        }

        $operator = $rw->peekNth($offset - 1)?->token;
        $this->takeName($rw, $offset + \count($right) - 1);
        $rw->add(\sprintf(
            '%s %s %s',
            $text === $left ? $coerced : $this->nameSql($left),
            $operator,
            $text === $right ? $coerced : $this->nameSql($right),
        ));

        return true;
    }

    /**
     * @param list<Token> $name
     */
    private function mayBeText(array $name): bool
    {
        return self::isMetaName($name) || ($this->mayBeSelectedText($name) && $this->columnType($name) === null);
    }

    /**
     * `ID IN (SELECT meta_value ...)`, `meta_value IN (SELECT ID ...)`,
     * `meta_value IN (1, 2)`, `ID IN ('')` and `ID = (SELECT meta_value ...)`.
     *
     * @param list<Token> $name
     */
    private function translateMixedList(QueryRewriter $rw, array $name): bool
    {
        $offset = \count($name) + 1;
        $not = $rw->peekNth($offset)?->keyword === 'NOT' ? 'NOT ' : '';
        $offset += $not !== '' ? 1 : 0;
        $isList = \in_array($rw->peekNth($offset)?->keyword, ['IN', 'NOT IN'], true);
        $isComparison = \in_array($rw->peekNth($offset)?->token, ['=', '<', '>', '<=', '>=', '<>', '!='], true) && $rw->peekNth($offset + 2)?->keyword === 'SELECT';
        if ((!$isList && !$isComparison) || $rw->peekNth($offset + 1)?->token !== '(') {
            return false;
        }

        $in = $not . (string) $rw->peekNth($offset)?->token;
        $first = $rw->peekNth($offset + 2);
        if ($first?->type === TokenType::Number) {
            if (!$this->isCoerced($name) || !$this->isTextColumn($name)) {
                return false;
            }
            $this->takeName($rw, $offset);
            $rw->add($this->functions->number($this->nameSql($name)) . ' ' . $in);

            return true;
        }

        if ($first?->type === TokenType::String) {
            return $this->translateEmptyNumbers($rw, $name, $in, $offset + 2);
        }

        if ($first?->keyword !== 'SELECT') {
            return false;
        }

        $offset += 3;
        $isDistinct = $rw->peekNth($offset)?->keyword === 'DISTINCT';
        $offset += $isDistinct ? 1 : 0;
        $selected = $this->nameAt($rw, $offset);
        if ($selected === [] || $rw->peekNth($offset + \count($selected))?->keyword !== 'FROM' || $this->mayBeText($name) === $this->mayBeText($selected)) {
            return false;
        }

        [$text, $other] = $this->mayBeText($name) ? [$name, $selected] : [$selected, $name];
        $coerced = $this->functions->readAs($this->isTextColumn($text) ? $this->columnType($other) : null, $this->nameSql($text));
        if ($coerced === null) {
            return false;
        }

        $this->takeName($rw, $offset + \count($selected) - 1);
        $rw->add(\sprintf(
            '%s %s (SELECT %s%s',
            $text === $name ? $coerced : $this->nameSql($name),
            $in,
            $isDistinct ? 'DISTINCT ' : '',
            $text === $selected ? $coerced : $this->nameSql($selected),
        ));

        return true;
    }

    /**
     * An ID or a count in a table of WordPress is not worth a look at it. Other
     * tables may keep an ID as text.
     *
     * A table of WordPress is taken to have a prefix of one word, as `wp_`, and
     * the number of a site. A plugin's table such as `wp_sbi_instagram_posts`
     * is no table of WordPress, and neither is one with a longer prefix: its
     * columns are looked up, which costs a query but gives the right answer.
     *
     * @param list<Token> $name
     */
    private function isCoerced(array $name): bool
    {
        $column = trim($name[\count($name) - 1]->token, '`');

        return self::isMetaName($name)
            || preg_match('/(?:^|_)(?:id|count|parent|order|author)$/i', $column) !== 1
            // The author of a comment is a name.
            || strcasecmp($column, 'comment_author') === 0
            || preg_grep(self::CORE_TABLE, $this->tables(), \PREG_GREP_INVERT) !== [];
    }

    /**
     * @param list<Token> $name
     */
    private static function isMetaName(array $name): bool
    {
        return str_ends_with(rtrim($name[\count($name) - 1]->token, '`'), '_value');
    }

    /**
     * The name of a column that starts at the given token.
     *
     * @return list<Token>
     */
    private function nameAt(QueryRewriter $rw, int $offset): array
    {
        $name = [];
        while (($token = $rw->peekNth($offset)) !== null && PostgreSQLFunctionTranslator::isName([$token])) {
            $name[] = $token;
            $dot = $rw->peekNth($offset + 1);
            if ($dot?->token !== '.') {
                break;
            }
            $name[] = $dot;
            $offset += 2;
        }

        return $name !== [] && PostgreSQLFunctionTranslator::isName($name) ? $name : [];
    }

    /**
     * Takes tokens whose translation is added instead, but for the whitespace
     * before them.
     */
    private function takeName(QueryRewriter $rw, int $count): void
    {
        if ($rw->peekRaw()?->type === TokenType::Whitespace) {
            $rw->add(' ');
        }
        for ($i = 0; $i < $count; ++$i) {
            while (($token = $rw->take()) !== null && $this->isSemanticVoid($token));
        }
    }

    /**
     * @param list<Token> $name
     */
    private function nameSql(array $name): string
    {
        $column = $this->storedName($name);
        $last = \count($name) - 1;

        return implode('', array_map(
            fn(Token $t, int $i): string => match (true) {
                $i === $last && $column !== null => $this->quoteId($column),
                $t->token === '.' || ($t->type !== TokenType::Symbol && !preg_match('/[A-Z]/', $t->token) && !\in_array(strtolower($t->token), self::RESERVED, true)) => $t->token,
                default => $this->quoteId(trim($t->token, '`')),
            },
            $name,
            array_keys($name),
        ));
    }

    /**
     * A column by another case than the one it was created with, which MySQL
     * ignores: `SELECT p.id FROM wp_posts p`.
     */
    private function translateName(QueryRewriter $rw): bool
    {
        $previous = $rw->previous();
        $name = $previous?->token === '.' || $previous?->keyword === 'AS' ? [] : $this->nameAt($rw, 1);
        $count = \count($name);
        $next = $rw->peekNth($count + 1);
        if ($count === 0 || $next?->token === '(' || $this->storedName($name) === null) {
            return false;
        }

        $this->takeName($rw, $count);
        $rw->add($this->nameSql($name));

        // The result has the name that was written.
        $isSelected = \in_array($previous?->keyword, ['SELECT', 'DISTINCT', 'SELECT DISTINCT'], true)
            || ($this->isSelectList && $rw->getDepth() === 0 && $previous?->token === ',');
        if ($isSelected && !$this->isInformationSchema() && ($next === null || $next->token === ',' || $next->keyword === 'FROM')) {
            $rw->add(' AS ' . $this->quoteId(trim($name[$count - 1]->token, '`')));
        }
        $this->castLikeOperand($rw);

        return true;
    }

    /**
     * @param list<Token> $name
     *
     * @return string|null null when it is the one that was written, or not known
     */
    private function storedName(array $name): ?string
    {
        $column = trim($name[\count($name) - 1]->token, '`');
        if ($this->isInformationSchema() && PostgreSQLShowTranslator::isInformationSchemaColumn($column)) {
            return strtoupper($column);
        }

        $lower = strtolower($column);
        $core = self::MIXED_CASE[$lower] ?? null;
        if ($core === null && $column === $lower) {
            return null;
        }

        $tables = $this->tables();
        if (\count($name) >= 3) {
            $tables = array_intersect_key($tables, [trim($name[\count($name) - 3]->token, '`') => true]);
        } elseif ((!$this->isFilter && preg_match('/\bAS\s+`{0,1}' . preg_quote($column, '/') . '\b/', $this->statement) === 1) || $this->mayBeOfSubquery($column)) {
            return null;
        } else {
            $tables = $this->tablesOf($column);
        }
        // As it is in the tables of WordPress, and only there. A plugin's
        // table may have an ID too.
        if ($core !== null && (preg_grep($core, $tables) !== []) === (preg_match('/I[DP]$/', $column) === 1) && $column !== 'id') {
            return null;
        }

        $stored = null;
        foreach ($tables as $table) {
            $columns = $this->inspector->columns($table);
            if (isset($columns[$column])) {
                return null;
            }
            foreach (array_keys($columns) as $candidate) {
                if (strcasecmp($candidate, $column) === 0) {
                    $stored ??= $candidate;
                }
            }
        }

        return $stored;
    }

    /**
     * `commentmeta JOIN comments USING (comment_id)`, where the two tables
     * write the column differently.
     */
    private function translateUsing(QueryRewriter $rw): bool
    {
        if ($rw->peek()?->keyword !== 'USING' || $rw->peekNth(2)?->token !== '(' || $rw->peekNth(4)?->token !== ')') {
            return false;
        }

        $column = strtolower(trim((string) $rw->peekNth(3)?->token, '`'));
        $right = trim((string) $rw->previous()?->token, '`');
        $tables = $this->tables();
        if (!isset(self::MIXED_CASE[$column], $tables[$right])) {
            return false;
        }

        $stored = function (string $table) use ($column): ?string {
            foreach (array_keys($this->inspector->columns($table)) as $candidate) {
                if (strcasecmp($candidate, $column) === 0) {
                    return $candidate;
                }
            }

            return null;
        };
        $rightColumn = $stored($tables[$right]);
        // An alias comes after the table it stands for, which it hides.
        foreach (array_reverse($tables) as $left => $table) {
            $leftColumn = $left === $right || $table === $tables[$right] ? null : $stored($table);
            if ($leftColumn === null || $rightColumn === null) {
                continue;
            }
            if ($leftColumn === $rightColumn) {
                return false;
            }
            $this->takeName($rw, 4);
            $rw->add(\sprintf('ON %s.%s = %s.%s', $this->quoteId($left), $this->quoteId($leftColumn), $this->quoteId($right), $this->quoteId($rightColumn)));

            return true;
        }

        return false;
    }

    /**
     * A table or column named as a reserved word of PostgreSQL: `users AS user`.
     */
    /**
     * `SELECT ... FROM a LEFT JOIN b ... FOR UPDATE`: PostgreSQL locks no row
     * that a LEFT JOIN may leave out, so only the rows of the first table are.
     */
    private static function lockJoined(string $sql): string
    {
        if (!preg_match('/^\s*SELECT\b.*\bLEFT\s+(?:OUTER\s+)?JOIN\b.*\bFOR\s+UPDATE\s*;?\s*$/is', $sql)
            || preg_match('/\bRIGHT\s+(?:OUTER\s+)?JOIN\b/i', $sql)) {
            return $sql;
        }

        $from = StatementSplitter::clauses($sql, ['FROM', 'WHERE', 'GROUP BY', 'HAVING', 'ORDER BY', 'LIMIT', 'FOR UPDATE'])['FROM'] ?? '';
        $stop = 'LEFT|RIGHT|INNER|CROSS|OUTER|JOIN|STRAIGHT_JOIN|NATURAL|USE|FORCE|IGNORE';
        if (!preg_match("/^\s*(?:`?\w+`?\s*\.\s*)?(`?\w+`?)(?:\s+(?:AS\s+)?(?!(?:$stop)\b)(`?\w+`?))?/i", $from, $m)) {
            return $sql;
        }

        return (string) preg_replace('/\bFOR\s+UPDATE(\s*;?\s*)$/i', 'FOR UPDATE OF ' . ($m[2] ?? $m[1]) . '$1', $sql);
    }

    private function isReservedName(QueryRewriter $rw): bool
    {
        $token = $rw->peek();
        $name = strtolower((string) $token?->token);
        $previous = $rw->previous();
        if ($token === null || $token->type === TokenType::Symbol || $rw->peekNth(2)?->token === '('
            || preg_match('/^[\s(]*(?:SELECT|INSERT|REPLACE|UPDATE|DELETE|WITH)\b/i', $this->statement) !== 1) {
            return false;
        }

        // `order`.id: MySQL takes any word before a dot for a table.
        if ($token->type === TokenType::Keyword && $rw->peekNth(2)?->token === '.' && $previous?->token !== '.' && preg_match('/^[a-z_]\w*$/', $name) === 1) {
            return true;
        }
        if (!\in_array($name, self::RESERVED, true)) {
            return false;
        }

        return $rw->peekNth(2)?->token === '.' || $previous?->token === '.' || $previous?->keyword === 'AS' || !\in_array($name, self::KEYWORDS, true)
            // SELECT start, end: no CASE ends where a value is due, as at the start of a condition.
            || ($name === 'end' && ($previous === null || \in_array($previous->token, [',', '('], true) || \in_array($previous->keyword, ['SELECT', 'DISTINCT', 'BY', 'WHERE', 'AND', 'OR', 'ON', 'SET'], true)));
    }

    private function mayBeOfSubquery(string $column): bool
    {
        $count = preg_match_all('/\b(?:FROM|JOIN)\s*\(/i', $this->statement);
        if ($count === 0) {
            return false;
        }

        // Those within others are not found, nor needed.
        preg_match_all('/\b(?:FROM|JOIN)\s*(\((?:[^()]++|(?1))*+\))/i', $this->statement, $matches);

        return $matches[1] === [] || preg_grep('/\*|\b' . preg_quote($column, '/') . '\b/i', $matches[1]) !== [];
    }

    /**
     * Whether a name may be a column of a subquery that selects meta values,
     * and so be text: SELECT SUM(total) FROM (SELECT meta_value AS total ...)
     *
     * @internal
     *
     * @param list<Token> $name
     */
    public function mayBeSelectedText(array $name): bool
    {
        return preg_match('/\b(?:FROM|JOIN)\s*\(\s*SELECT\b.*_value\b/is', $this->statement) === 1 && $this->columnType($name) === null;
    }

    private function isInformationSchema(): bool
    {
        return stripos($this->statement, 'information_schema') !== false;
    }

    /**
     * Gives `information_schema.TABLES` the columns and rows it has in MySQL.
     */
    private function translateInformationSchema(QueryRewriter $rw): bool
    {
        $view = $rw->peekNth(3);
        if (strcasecmp(trim((string) $rw->peek()?->token, '`'), 'information_schema') !== 0 || $rw->peekNth(2)?->token !== '.' || $view === null) {
            return false;
        }

        $name = trim($view->token, '`');
        $query = PostgreSQLShowTranslator::informationSchema($name);
        if ($query === null) {
            return false;
        }

        $next = $rw->peekNth(4);
        $this->takeName($rw, 3);
        $rw->add('(' . $query . ')');
        if ($next === null || $next->keyword === 'AS' || !PostgreSQLFunctionTranslator::isName([$next])) {
            $rw->add($next?->keyword === 'AS' ? ' ' : ' AS ' . (preg_match('/[A-Z]/', $name) ? $this->quoteId($name) : $name) . ' ');
        }

        return true;
    }

    /**
     * Whether the next token is assigned, compared or inserted, rather than a
     * condition of its own.
     */
    private function isValue(QueryRewriter $rw): bool
    {
        $previous = $rw->previous()?->token;

        return \in_array($previous, ['=', '<>', '!='], true)
            || (\in_array($previous, ['(', ','], true) && \in_array($rw->peekNth(2)?->token, [',', ')'], true));
    }

    // ── LIMIT ──

    /**
     * Rewrite MySQL LIMIT clauses into PostgreSQL form while preserving
     * the caller's `?` placeholder ordering. MySQL accepts
     *   LIMIT offset, count   (two-arg form — offset first)
     * PostgreSQL only accepts
     *   LIMIT count OFFSET offset
     * so the naive swap would reorder the bound parameters. We emit
     *   OFFSET <offset> LIMIT <count>
     * instead, which PostgreSQL accepts and which keeps the
     * (offset, count) positional order the caller expects.
     */
    private function rewriteLimitFromTokens(QueryRewriter $rw): void
    {
        $rw->skip(); // LIMIT

        $first = $rw->peek();
        $firstLiteral = $this->readLimitArgument($rw);
        if ($firstLiteral === null) {
            $rw->add('LIMIT');

            return;
        }

        $next = $rw->peek();
        if ($next !== null && $next->type === TokenType::Operator && $next->token === ',') {
            $rw->skip(); // ,
            $secondLiteral = $this->readLimitArgument($rw);
            if ($secondLiteral !== null) {
                // The number MySQL recommends for "all the rest".
                if (\strlen($secondLiteral) > 18) {
                    $rw->add('OFFSET ' . $firstLiteral);

                    return;
                }

                // MySQL "LIMIT offset, count" → PG "OFFSET offset LIMIT count"
                $rw->add('OFFSET ' . $firstLiteral . ' LIMIT ' . $secondLiteral);

                return;
            }
        }

        if ($next !== null && $next->type === TokenType::Keyword && $next->keyword === 'OFFSET') {
            $rw->skip(); // OFFSET
            $offsetLiteral = $this->readLimitArgument($rw);
            if ($offsetLiteral !== null) {
                $rw->add('LIMIT ' . $firstLiteral . ' OFFSET ' . $offsetLiteral);

                return;
            }
        }

        $rw->add('LIMIT ' . $firstLiteral);
    }

    /**
     * Consume one LIMIT/OFFSET argument (numeric literal, `?` placeholder,
     * or named `:name` placeholder) from the rewriter and return its
     * textual form for re-emission. Returns null when no such token is
     * available.
     */
    private function readLimitArgument(QueryRewriter $rw): ?string
    {
        $tok = $rw->peek();
        if ($tok === null) {
            return null;
        }

        if ($tok->type === TokenType::Number) {
            $rw->skip();

            return (string) $tok->token;
        }

        if ($tok->token === '?'
            || ($tok->type === TokenType::Symbol && str_starts_with((string) $tok->token, ':'))) {
            $rw->skip();

            return (string) $tok->token;
        }

        return null;
    }

    // ── Generic token rewrite ──

    private function rewriteTokens(Parser $parser): string
    {
        $rw = $this->createRewriter($parser);

        while ($rw->hasMore()) {
            $token = $rw->peek();
            if ($token === null) {
                break;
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
        if (preg_match('/^(CHECK|ANALYZE|REPAIR)\s+TABLE\s+[`"]?([\w$]+)[`"]?/i', $sql, $m)) {
            return [\sprintf("SELECT '%s' AS \"Table\", '%s' AS \"Op\", 'status' AS \"Msg_type\", 'OK' AS \"Msg_text\"", $m[2], strtolower($m[1]))];
        }

        return null;
    }
}
