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

use PhpMyAdmin\SqlParser\Lexer;
use PhpMyAdmin\SqlParser\Parser;
use PhpMyAdmin\SqlParser\Statements\SelectStatement;
use PhpMyAdmin\SqlParser\Statements\SetStatement;
use PhpMyAdmin\SqlParser\Token;
use PhpMyAdmin\SqlParser\TokenType;
use Psr\Log\LoggerInterface;
use WPPack\Component\Database\Driver\DriverInterface;
use WPPack\Component\Database\Exception\ParserFailureException;
use WPPack\Component\Database\Exception\TranslationException;
use WPPack\Component\Database\Exception\UnsupportedFeatureException;
use WPPack\Component\Database\Sql\QueryRewriter;
use WPPack\Component\Database\Translator\QueryTranslatorHelpersTrait;
use WPPack\Component\Database\Translator\QueryTranslatorInterface;

/**
 * Translates MySQL SQL to PostgreSQL SQL using AST-guided token rewriting.
 *
 * Uses phpmyadmin/sql-parser's Parser for AST (structural understanding) and
 * QueryRewriter for token-level manipulation (expression transformation).
 *
 * String literals (TokenType::String) are never transformed.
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
    ];

    private readonly TableInspector $inspector;
    private readonly PostgreSQLSchemaTranslator $schema;
    private readonly PostgreSQLShowTranslator $show;
    private readonly PostgreSQLWriteTranslator $write;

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

    /** @var array<string, string> */
    private const ZERO_ARG_MAP = [
        'CURDATE' => 'CURRENT_DATE',
        'CURTIME' => 'CURRENT_TIME',
        'UNIX_TIMESTAMP' => 'EXTRACT(EPOCH FROM NOW())::INTEGER',
        'UTC_TIMESTAMP' => "NOW() AT TIME ZONE 'UTC'",
        'UTC_DATE' => "(NOW() AT TIME ZONE 'UTC')::date",
        'UTC_TIME' => "(NOW() AT TIME ZONE 'UTC')::time",
        'LOCALTIME' => 'NOW()',
        'LOCALTIMESTAMP' => 'NOW()',
        'VERSION' => 'version()',
        'DATABASE' => 'CURRENT_DATABASE()',
        'FOUND_ROWS' => '-1',
    ];

    /** @var array<string, string> */
    private const RENAME_MAP = [
        'RAND' => 'random',
        'IFNULL' => 'COALESCE',
        'LAST_INSERT_ID' => 'lastval',
        'CHAR_LENGTH' => 'LENGTH',
        'CHARACTER_LENGTH' => 'LENGTH',
        'MID' => 'SUBSTRING',
        'LCASE' => 'lower',
        'UCASE' => 'upper',
    ];

    public function translate(string $sql): array
    {
        $trimmed = trim($sql);

        if (self::isNative($trimmed)) {
            return [$sql];
        }

        // DO expr → SELECT expr (MySQL no-op / connection ping)
        if (preg_match('/^\s*DO\s+/i', $trimmed)) {
            return [(string) preg_replace('/^\s*DO\s+/i', 'SELECT ', $trimmed)];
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
        if (preg_match('/\bMATCH\s*\(.*?\)\s*AGAINST\b/is', $trimmed)) {
            throw new UnsupportedFeatureException(
                $sql,
                'pgsql',
                ['FULLTEXT MATCH ... AGAINST is not supported on PostgreSQL — use to_tsvector() / to_tsquery() with a dedicated tsvector column'],
            );
        }

        $statements = $this->write->translate($trimmed);
        if ($statements !== null) {
            return $statements;
        }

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
            $stmt instanceof SelectStatement => [$this->translateSelect($stmt, $parser)],
            $stmt instanceof SetStatement => [],
            default => [$this->rewriteTokens($parser)],
        };
    }

    // ── DML handlers ──

    private function translateSelect(SelectStatement $stmt, Parser $parser): string
    {
        $rw = $this->createRewriter($parser);

        // DISTINCT + ORDER BY: PgSQL requires ORDER BY columns in SELECT
        $missingOrderCols = $this->detectMissingOrderByColumns($stmt);
        $isCount = \count($stmt->expr) === 1 && preg_match('/^COUNT\s*\(/i', (string) $stmt->expr[0]->expr) === 1
            && ($stmt->group ?? []) === [] && $stmt->limit === null && $stmt->union === [];

        while ($rw->hasMore()) {
            $token = $rw->peek();
            if ($token === null) {
                break;
            }

            // SQL_CALC_FOUND_ROWS → skip
            if ($token->type === TokenType::Keyword && $token->keyword === 'SQL_CALC_FOUND_ROWS') {
                $rw->skip();
                continue;
            }

            // Inject missing ORDER BY columns before FROM
            if ($missingOrderCols !== [] && $token->type === TokenType::Keyword && $token->keyword === 'FROM') {
                $rw->add(', ' . implode(', ', $missingOrderCols));
                $missingOrderCols = [];
            }

            // FROM DUAL → skip
            if ($token->type === TokenType::Keyword && $token->keyword === 'FROM') {
                $next = $rw->peekNth(2);
                if ($next !== null && $next->type === TokenType::Keyword && $next->keyword === 'DUAL') {
                    $rw->skip();
                    $rw->skip();
                    continue;
                }
            }

            // INDEX HINTS: USE/FORCE/IGNORE INDEX (...) → skip
            if ($token->type === TokenType::Keyword
                && \in_array($token->keyword, ['USE', 'FORCE', 'IGNORE'], true)) {
                $next = $rw->peekNth(2);
                if ($next !== null && ($next->keyword === 'INDEX' || $next->keyword === 'KEY')) {
                    $rw->skip();
                    $rw->skip();
                    if ($rw->peek()?->token === '(') {
                        $this->skipMatchingParen($rw);
                    }
                    continue;
                }
            }

            // HAVING without GROUP BY → inject GROUP BY 1
            if ($token->type === TokenType::Keyword && $token->keyword === 'HAVING'
                && $stmt->having !== null && $stmt->group === null) {
                $rw->add(' GROUP BY 1');
            }

            // PostgreSQL refuses to order a lone COUNT(*) by a column.
            if ($isCount && $token->type === TokenType::Keyword && $token->keyword === 'ORDER BY' && $rw->getDepth() === 0) {
                break;
            }

            // LIMIT: rewrite using AST
            if ($token->type === TokenType::Keyword && $token->keyword === 'LIMIT' && $stmt->limit !== null) {
                $this->rewriteLimit($rw, $stmt->limit->offset, $stmt->limit->rowCount);
                continue;
            }

            $this->translateExpression($rw);
        }

        return $rw->getResult();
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
            foreach ($selectExprs as $se) {
                if ($se === $orderExpr || str_ends_with($se, '.' . $orderExpr)) {
                    $found = true;
                    break;
                }
            }

            if (!$found) {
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

        // WHERE 1: a condition is no number in PostgreSQL.
        if ($token->type === TokenType::Number && \in_array($token->token, ['0', '1'], true)
            && \in_array($rw->previous()?->keyword, ['WHERE', 'HAVING', 'ON'], true)
            && ($rw->peekNth(2) === null || $rw->peekNth(2)->token === ')' || \in_array($rw->peekNth(2)->keyword, ['AND', 'OR', 'ORDER BY', 'GROUP BY', 'HAVING', 'LIMIT', 'UNION'], true))) {
            $rw->skip();
            $rw->add($token->token === '1' ? 'TRUE' : 'FALSE');

            return;
        }

        if ($this->translateNumericCoercion($rw)) {
            return;
        }

        // Unquoted identifiers that contain uppercase letters must be
        // double-quoted so PostgreSQL preserves case. PG folds every
        // unquoted identifier to lowercase, which breaks WordPress
        // schemas whose columns are stored case-preserved (e.g.
        // "ID", "comment_ID", "comment_post_ID"). Lowercase-only
        // identifiers are left untouched — PG's fold happens to match
        // the stored name on both sides.
        if ($token->type === TokenType::None
            && $token->token !== ''
            && preg_match('/[A-Z]/', $token->token) === 1) {
            $rw->skip();
            $rw->add('"' . str_replace('"', '""', $token->token) . '"');

            return;
        }

        if ($token->type !== TokenType::Keyword || $token->keyword === null) {
            $rw->consume();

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

        // ── Zero-arg functions ──
        if (isset(self::ZERO_ARG_MAP[$kw])
            && $rw->peekNth(2)?->token === '('
            && $rw->peekNth(3)?->token === ')') {
            $rw->skip();
            $rw->skip();
            $rw->skip();
            $rw->add(self::ZERO_ARG_MAP[$kw]);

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

        // ── REGEXP [BINARY] → ~* (case-insensitive) or ~ (case-sensitive) ──
        if ($kw === 'REGEXP') {
            $next = $rw->peekNth(2);
            if ($next !== null && $next->type === TokenType::Keyword && $next->keyword === 'BINARY') {
                $rw->skip(); // REGEXP
                $rw->skip(); // BINARY
                $rw->add('~'); // case-sensitive
            } else {
                $rw->skip();
                $rw->add('~*'); // case-insensitive
            }

            return;
        }

        // ── LIKE → ILIKE (MySQL LIKE is case-insensitive by default) ──
        if ($kw === 'LIKE') {
            $next = $rw->peekNth(2);
            // LIKE BINARY → keep as LIKE (case-sensitive in PgSQL)
            if ($next !== null && $next->type === TokenType::Keyword && $next->keyword === 'BINARY') {
                $rw->consume(); // LIKE
                $rw->skip(); // BINARY

                return;
            }

            // Regular LIKE → ILIKE + ESCAPE handling
            $rw->skip();
            $rw->add('ILIKE');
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

            // MySQL treats \ as the default LIKE escape character; PostgreSQL does not.
            // Add ESCAPE '\' for parameterised patterns (?) and plain string patterns.
            $afterPattern = $rw->peekNth(2);
            $hasEscape = $afterPattern !== null
                && $afterPattern->type === TokenType::Keyword
                && $afterPattern->keyword === 'ESCAPE';

            if (!$hasEscape) {
                $rw->consume();
                // Use E'\\' (explicit escape-string syntax) rather than '\' — the
                // latter has an odd number of backslashes, which trips
                // PlaceholderScanner's quote tracker when rewriting ? → $N.
                $rw->add(" ESCAPE E'\\\\'");
            }

            return;
        }

        // ── CAST(x AS SIGNED/UNSIGNED) → CAST(x AS BIGINT) ──
        if ($kw === 'SIGNED' || $kw === 'UNSIGNED') {
            $rw->skip();
            $rw->add('BIGINT');

            return;
        }

        // ── CAST(x AS CHAR) → CAST(x AS TEXT) ──
        if ($kw === 'CHAR' && $rw->getDepth() > 0) {
            $rw->skip();
            $rw->add('TEXT');

            return;
        }

        // ── BINARY: CAST context → BYTEA, otherwise skip ──
        if ($kw === 'BINARY') {
            $rw->skip();
            if ($rw->getDepth() > 0) {
                $rw->add('BYTEA');
            }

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

        // ── LOW_PRIORITY / DELAYED / HIGH_PRIORITY → skip ──
        if (\in_array($kw, ['LOW_PRIORITY', 'DELAYED', 'HIGH_PRIORITY'], true)) {
            $rw->skip();

            return;
        }

        $rw->consume();
    }

    private function translateString(QueryRewriter $rw, Token $token): void
    {
        $value = (string) $token->value;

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
        } else {
            $rw->consume();
        }
    }

    /**
     * `column + 0` and CAST(column AS SIGNED), by which MySQL reads the number
     * a string starts with. WordPress sorts and compares meta values this way;
     * a plain cast would fail on the first value that is not a number.
     */
    private function translateNumericCoercion(QueryRewriter $rw): bool
    {
        $isName = static fn(?Token $token): bool => $token !== null
            && ($token->type === TokenType::None || ($token->type === TokenType::Symbol && ($token->flags & Token::FLAG_SYMBOL_BACKTICK) !== 0))
            && $token->token !== '?';

        $offset = 1;
        $isCast = $rw->peek()?->keyword === 'CAST' && $rw->peekNth(2)?->token === '(';
        if ($isCast) {
            $offset = 3;
        }

        $name = [];
        while ($isName($token = $rw->peekNth($offset)) && $token !== null) {
            $name[] = $token->type === TokenType::Symbol ? $this->quoteId((string) $token->value)
                : (preg_match('/[A-Z]/', $token->token) ? $this->quoteId($token->token) : $token->token);
            ++$offset;
            if ($rw->peekNth($offset)?->token !== '.') {
                break;
            }
            ++$offset;
        }

        if ($name === [] || $rw->previous()?->token === '.') {
            return false;
        }

        $hasSign = $rw->peekNth($offset)?->token === '+0';
        $matches = $isCast
            ? $rw->peekNth($offset)?->keyword === 'AS' && \in_array($rw->peekNth($offset + 1)?->keyword, ['SIGNED', 'UNSIGNED'], true)
            : $hasSign
                || ($rw->peekNth($offset)?->token === '+' && $rw->peekNth($offset + 1)?->token === '0');
        if (!$matches) {
            return false;
        }

        // CAST(... AS SIGNED [INTEGER]) ends with a parenthesis.
        $last = $hasSign ? $offset : $offset + 1;
        while ($isCast && ($token = $rw->peekNth($last)) !== null && $token->token !== ')') {
            ++$last;
        }

        for ($i = 0; $i < $last; ++$i) {
            $rw->skip();
        }

        $column = implode('.', $name);
        $rw->add($isCast
            ? \sprintf("CASE WHEN %1\$s IS NOT NULL THEN COALESCE(substring(%1\$s::text from '^\\s*([-+]{0,1}[0-9]+)')::bigint, 0) END", $column)
            : \sprintf("CASE WHEN %1\$s IS NOT NULL THEN COALESCE(substring(%1\$s::text from '^\\s*([-+]{0,1}[0-9]*\\.{0,1}[0-9]+)')::numeric, 0) END", $column));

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

    // ── Structural transforms ──

    private function tryStructuralTransform(QueryRewriter $rw, string $kw): bool
    {
        return match ($kw) {
            'DATE_ADD' => $this->transformDateAddSub($rw, '+'),
            'DATE_SUB' => $this->transformDateAddSub($rw, '-'),
            'DATE_FORMAT' => $this->transformDateFormat($rw),
            'STR_TO_DATE' => $this->transformStrToDate($rw),
            'FROM_UNIXTIME' => $this->transformFromUnixtime($rw),
            'LEFT' => $this->transformLeftFunc($rw),
            'IF' => $this->transformIfFunc($rw),
            'CONCAT' => $this->transformConcat($rw),
            'CONCAT_WS' => $this->transformConcatWs($rw),
            'DATEDIFF' => $this->transformDatediff($rw),
            'MONTH' => $this->transformDateExtract($rw, 'MONTH'),
            'YEAR' => $this->transformDateExtract($rw, 'YEAR'),
            'DAY', 'DAYOFMONTH' => $this->transformDateExtract($rw, 'DAY'),
            'HOUR' => $this->transformDateExtract($rw, 'HOUR'),
            'MINUTE' => $this->transformDateExtract($rw, 'MINUTE'),
            'SECOND' => $this->transformDateExtract($rw, 'SECOND'),
            'DAYOFWEEK' => $this->transformDayOfWeek($rw),
            'DAYOFYEAR' => $this->transformDateExtract($rw, 'DOY'),
            'WEEKDAY' => $this->transformWeekday($rw),
            'LOCATE' => $this->transformLocate($rw),
            'GROUP_CONCAT' => $this->transformGroupConcat($rw),
            'SPACE' => $this->transformSpace($rw),
            'TIME_TO_SEC' => $this->transformTimeToSec($rw),
            'SEC_TO_TIME' => $this->transformSecToTime($rw),
            'DAYNAME' => $this->transformDayName($rw),
            'MONTHNAME' => $this->transformMonthName($rw),
            'QUARTER' => $this->transformDateExtract($rw, 'QUARTER'),
            'LAST_DAY' => $this->transformLastDay($rw),
            'MAKEDATE' => $this->transformMakeDate($rw),
            'PERIOD_ADD' => $this->transformPeriodAdd($rw),
            'PERIOD_DIFF' => $this->transformPeriodDiff($rw),
            'SUBSTRING_INDEX' => $this->transformSubstringIndex($rw),
            'FIND_IN_SET' => $this->transformFindInSet($rw),
            'JSON_EXTRACT' => $this->transformJsonExtract($rw),
            'ISNULL' => $this->transformIsnull($rw),
            'WEEK' => $this->transformWeek($rw),
            'CONVERT' => $this->transformConvert($rw),
            'FIELD' => $this->transformField($rw),
            'UNHEX' => $this->transformUnhex($rw),
            'TO_BASE64' => $this->transformToBase64($rw),
            'FROM_BASE64' => $this->transformFromBase64($rw),
            'INET_ATON' => $this->transformInetAton($rw),
            'INET_NTOA' => $this->transformInetNtoa($rw),
            'LOG' => $this->transformLog($rw),
            'GET_LOCK' => $this->transformGetLock($rw),
            'RELEASE_LOCK' => $this->transformReleaseLock($rw),
            'IS_FREE_LOCK' => $this->transformIsFreeLock($rw),
            default => false,
        };
    }

    private function transformDateAddSub(QueryRewriter $rw, string $sign): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 2) {
            return false;
        }

        $intervalParts = $this->parseIntervalArg($args[1]);
        if ($intervalParts === null) {
            return false;
        }

        [$number, $unit] = $intervalParts;
        $dateExpr = $this->transformArgExpression($args[0]);

        $rw->add(\sprintf("%s %s INTERVAL '%s %s'", $dateExpr, $sign, $number, strtolower($unit)));

        return true;
    }

    private function transformDateFormat(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 2) {
            return false;
        }

        $dateExpr = $this->transformArgExpression($args[0]);
        $formatToken = $this->findStringToken($args[1]);
        if ($formatToken === null) {
            return false;
        }

        // Use strtr() for simultaneous replacement (avoids cascading issues)
        $format = strtr((string) $formatToken->value, [
            '%Y' => 'YYYY', '%y' => 'YY', '%m' => 'MM', '%c' => 'FMMM',
            '%d' => 'DD', '%e' => 'FMDD', '%H' => 'HH24', '%h' => 'HH12',
            '%I' => 'HH12', '%i' => 'MI', '%s' => 'SS', '%S' => 'SS',
            '%j' => 'DDD', '%W' => 'Day', '%w' => 'D', '%p' => 'AM',
            '%T' => 'HH24:MI:SS', '%r' => 'HH12:MI:SS AM',
            '%a' => 'Dy', '%b' => 'Mon', '%M' => 'FMMonth',
            '%D' => 'FMDDth', '%k' => 'FMHH24', '%l' => 'FMHH12',
            '%U' => 'WW', '%u' => 'IW', '%V' => 'IW', '%v' => 'IW',
            '%X' => 'YYYY', '%x' => 'YY', '%f' => 'US',
        ]);

        $rw->add(\sprintf("TO_CHAR(%s, '%s')", $dateExpr, $format));

        return true;
    }

    private function transformFromUnixtime(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 1) {
            return false;
        }

        $expr = $this->transformArgExpression($args[0]);
        $rw->add(\sprintf('TO_TIMESTAMP(%s)', $expr));

        return true;
    }

    /**
     * STR_TO_DATE(str, format) → to_timestamp(str, fmt) or to_date(str, fmt).
     *
     * MySQL's format specifiers (%Y, %m, %d ...) map onto PostgreSQL's
     * template patterns (YYYY, MM, DD ...). Date-only formats produce
     * to_date() (returns DATE), formats with time components produce
     * to_timestamp() (returns TIMESTAMP).
     *
     * Unmapped specifiers are refused with TranslationException so the
     * caller gets a clear signal instead of silently-wrong parsing —
     * previously unknown specifiers passed through verbatim and PG would
     * either return NULL or match literally, both surprising.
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

        $rawFormat = (string) $formatToken->value;

        $map = [
            '%Y' => 'YYYY', '%y' => 'YY', '%m' => 'MM', '%c' => 'FMMM',
            '%d' => 'DD', '%e' => 'FMDD', '%H' => 'HH24', '%h' => 'HH12',
            '%I' => 'HH12', '%i' => 'MI', '%s' => 'SS', '%S' => 'SS',
            '%j' => 'DDD', '%T' => 'HH24:MI:SS', '%r' => 'HH12:MI:SS AM',
            '%p' => 'AM', '%f' => 'US',
            // Weekday / week-of-year
            '%W' => 'Day', '%a' => 'Dy', '%w' => 'D', '%U' => 'WW', '%u' => 'IW',
            // Month name
            '%M' => 'Month', '%b' => 'Mon',
            // Day-of-month variants
            '%D' => 'DDth',
            // Escape
            '%%' => '%',
        ];

        // Detect specifiers we don't map — PG has no equivalent for %z
        // (timezone offset with sign), %V/%v (ISO/Sunday-based week mix),
        // %X/%x (ISO year pair). Refuse rather than silently emit broken
        // format strings.
        if (preg_match_all('/%(.)/', $rawFormat, $m) > 0) {
            foreach ($m[1] as $specChar) {
                $spec = '%' . $specChar;
                if (!\array_key_exists($spec, $map)) {
                    throw new UnsupportedFeatureException(
                        $rw->getResult() . ' ... STR_TO_DATE(?, ' . var_export($rawFormat, true) . ')',
                        'pgsql',
                        [\sprintf('STR_TO_DATE format specifier %s has no PostgreSQL equivalent', $spec)],
                    );
                }
            }
        }

        $mapped = strtr($rawFormat, $map);

        $hasTimeComponent = preg_match('/%[HhIisSTpfr]/', $rawFormat) === 1;
        $pgFunc = $hasTimeComponent ? 'to_timestamp' : 'to_date';

        $rw->add(\sprintf("%s(%s, '%s')", $pgFunc, $strExpr, $mapped));

        return true;
    }

    private function transformLeftFunc(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 2) {
            return false;
        }

        $strExpr = $this->transformArgExpression($args[0]);
        $lenExpr = $this->transformArgExpression($args[1]);
        $rw->add(\sprintf('SUBSTRING(%s FROM 1 FOR %s)', $strExpr, $lenExpr));

        return true;
    }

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
     * CONCAT(a, b, c) → PostgreSQL supports CONCAT natively, but pass through.
     * We handle it here for consistency with the structural transform pattern.
     */
    private function transformConcat(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || $args === []) {
            return false;
        }

        $parts = [];
        foreach ($args as $arg) {
            $parts[] = $this->transformArgExpression($arg);
        }

        $rw->add('CONCAT(' . implode(', ', $parts) . ')');

        return true;
    }

    /**
     * CONCAT_WS(sep, a, b) → PostgreSQL supports CONCAT_WS natively.
     */
    private function transformConcatWs(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 2) {
            return false;
        }

        $parts = [];
        foreach ($args as $arg) {
            $parts[] = $this->transformArgExpression($arg);
        }

        $rw->add('CONCAT_WS(' . implode(', ', $parts) . ')');

        return true;
    }

    /**
     * DATEDIFF(d1, d2) → CAST(DATE_PART('day', d1::timestamp - d2::timestamp) AS INTEGER)
     */
    private function transformDatediff(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 2) {
            return false;
        }

        $d1 = $this->transformArgExpression($args[0]);
        $d2 = $this->transformArgExpression($args[1]);
        $rw->add(\sprintf("CAST(DATE_PART('day', %s::timestamp - %s::timestamp) AS INTEGER)", $d1, $d2));

        return true;
    }

    /**
     * MONTH(d) → EXTRACT(MONTH FROM d)
     * YEAR(d)  → EXTRACT(YEAR FROM d)
     * etc.
     */
    private function transformDateExtract(QueryRewriter $rw, string $field): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 1) {
            return false;
        }

        $expr = $this->transformArgExpression($args[0]);
        $rw->add(\sprintf('EXTRACT(%s FROM %s)', $field, $expr));

        return true;
    }

    /**
     * DAYOFWEEK(d) → EXTRACT(DOW FROM d) + 1
     * MySQL: 1=Sunday, 7=Saturday; PostgreSQL DOW: 0=Sunday, 6=Saturday
     */
    private function transformDayOfWeek(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 1) {
            return false;
        }

        $expr = $this->transformArgExpression($args[0]);
        $rw->add(\sprintf('(EXTRACT(DOW FROM %s) + 1)', $expr));

        return true;
    }

    /**
     * WEEKDAY(d) → EXTRACT(ISODOW FROM d) - 1
     * MySQL: 0=Monday, 6=Sunday; PostgreSQL ISODOW: 1=Monday, 7=Sunday
     */
    private function transformWeekday(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 1) {
            return false;
        }

        $expr = $this->transformArgExpression($args[0]);
        $rw->add(\sprintf('(EXTRACT(ISODOW FROM %s) - 1)', $expr));

        return true;
    }

    /**
     * LOCATE(sub, str) → POSITION(sub IN str)
     */
    private function transformLocate(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 2) {
            return false;
        }

        $sub = $this->transformArgExpression($args[0]);
        $str = $this->transformArgExpression($args[1]);
        $rw->add(\sprintf('POSITION(%s IN %s)', $sub, $str));

        return true;
    }

    /**
     * GROUP_CONCAT(expr [ORDER BY ...] [SEPARATOR sep])
     *   → STRING_AGG(expr::text, sep [ORDER BY ...])
     *
     * PostgreSQL's STRING_AGG takes ORDER BY *after* the delimiter argument,
     * not inside the expression position where MySQL accepts it, so the
     * ORDER BY clause must be hoisted to the aggregate's ORDER BY slot.
     */
    private function transformGroupConcat(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || $args === []) {
            return false;
        }

        $allTokens = $args[0];
        $exprTokens = [];
        $orderByTokens = [];
        $separator = "','";

        $foundSep = false;
        $foundOrderBy = false;
        foreach ($allTokens as $token) {
            if (!$foundSep && !$foundOrderBy
                && $token->type === TokenType::Keyword
                && $token->keyword === 'ORDER BY'
            ) {
                $foundOrderBy = true;
                continue;
            }
            if (!$foundSep && $token->type === TokenType::Keyword && $token->keyword === 'SEPARATOR') {
                $foundSep = true;
                $foundOrderBy = false;
                continue;
            }
            if ($foundSep) {
                if ($token->type === TokenType::String) {
                    $separator = $token->token;
                }
            } elseif ($foundOrderBy) {
                $orderByTokens[] = $token;
            } else {
                $exprTokens[] = $token;
            }
        }

        if (!$foundSep && \count($args) >= 2) {
            $sepStr = $this->findStringToken($args[\count($args) - 1]);
            if ($sepStr !== null) {
                $separator = $sepStr->token;
            }
        }

        // extractFunctionArgs strips whitespace between tokens, so
        // `DISTINCT name ORDER BY id` collapses to `DISTINCTnameORDER BYid`
        // when fed straight through transformArgExpression. Join token
        // strings with a single space so PostgreSQL receives a syntactically
        // valid STRING_AGG argument.
        $expr = $exprTokens !== []
            ? $this->joinTokensWithSpaces($exprTokens)
            : $this->transformArgExpression($args[0]);

        $orderByClause = $orderByTokens !== []
            ? ' ORDER BY ' . $this->joinTokensWithSpaces($orderByTokens)
            : '';

        $rw->add(\sprintf('STRING_AGG(%s::text, %s%s)', $expr, $separator, $orderByClause));

        return true;
    }

    /**
     * SUBSTRING_INDEX(str, delim, n) → split_part for positive n, a right-
     * anchored expression for negative n.
     *
     * Positive n: everything BEFORE the n-th occurrence of delim.
     * Negative n: everything AFTER the (|n|)-th occurrence counted from the
     * right. PostgreSQL split_part() is 1-based and doesn't support
     * negative indices natively, so negative n rewrites via reverse().
     */
    private function transformSubstringIndex(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 3) {
            return false;
        }

        $str = $this->transformArgExpression($args[0]);
        $delim = $this->transformArgExpression($args[1]);
        $count = trim($this->transformArgExpression($args[2]));

        if ($count === '' || !preg_match('/^-?\d+$/', $count)) {
            // Variable / expression count — we can't pick a rewrite shape
            // at translate-time. Fall through to rewriteTokens so the
            // engine emits a recognisable error.
            return false;
        }

        $n = (int) $count;
        if ($n >= 0) {
            $rw->add(\sprintf('split_part(%s, %s, %d)', $str, $delim, max(1, $n)));
        } else {
            // Reverse trick: split_part(reverse(s), reverse(d), |n|) gives
            // the tail piece in reverse; reverse it again for the original.
            $rw->add(\sprintf(
                'reverse(split_part(reverse(%s), reverse(%s), %d))',
                $str,
                $delim,
                -$n,
            ));
        }

        return true;
    }

    /**
     * SPACE(n) → repeat(' ', n)
     */
    private function transformSpace(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 1) {
            return false;
        }

        $expr = $this->transformArgExpression($args[0]);
        $rw->add(\sprintf("repeat(' ', %s)", $expr));

        return true;
    }

    /**
     * TIME_TO_SEC('01:00:05') → EXTRACT(EPOCH FROM '01:00:05'::interval)::INTEGER
     *
     * Accepts the input as a time-like string / interval literal; casts via
     * ::interval so '90:00:00' (> 24h, legal in MySQL TIME) also works.
     */
    private function transformTimeToSec(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 1) {
            return false;
        }

        $expr = $this->transformArgExpression($args[0]);
        $rw->add(\sprintf('EXTRACT(EPOCH FROM (%s)::interval)::INTEGER', $expr));

        return true;
    }

    /**
     * DAYNAME(d) → to_char(d::timestamp, 'FMDay')
     *
     * MySQL returns the English locale name of the weekday.
     * `FM` prefix trims trailing spaces so output matches MySQL's
     * un-padded format (PG's default Day is space-padded to 9 chars).
     */
    private function transformDayName(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 1) {
            return false;
        }

        $expr = $this->transformArgExpression($args[0]);
        $rw->add(\sprintf("to_char((%s)::timestamp, 'FMDay')", $expr));

        return true;
    }

    /**
     * PERIOD_ADD(period, months) → P + months as YYYYMM.
     *
     * period is an integer YYYYMM (MySQL accepts YYMM too but we ignore
     * that legacy path). Convert to months-since-epoch, add, convert back.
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
     * MAKEDATE(year, day_of_year) → (DATE 'year-01-01' + (day - 1) days)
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
            "(make_date((%s)::int, 1, 1) + ((%s)::int - 1) * interval '1 day')::date",
            $year,
            $day,
        ));

        return true;
    }

    /**
     * LAST_DAY(d) → last day of d's month as a DATE.
     *
     * Postgres trick: truncate to month start, add a month, subtract a
     * day. The final `::date` cast ensures the expression evaluates to a
     * DATE (not a TIMESTAMP) so downstream comparisons behave like
     * MySQL's LAST_DAY output.
     */
    private function transformLastDay(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 1) {
            return false;
        }

        $expr = $this->transformArgExpression($args[0]);
        $rw->add(\sprintf(
            "(date_trunc('month', (%s)::date) + interval '1 month - 1 day')::date",
            $expr,
        ));

        return true;
    }

    /**
     * MONTHNAME(d) → to_char(d::timestamp, 'FMMonth')
     */
    private function transformMonthName(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 1) {
            return false;
        }

        $expr = $this->transformArgExpression($args[0]);
        $rw->add(\sprintf("to_char((%s)::timestamp, 'FMMonth')", $expr));

        return true;
    }

    /**
     * SEC_TO_TIME(3605) → to_char((3605 * interval '1 second'), 'HH24:MI:SS')
     */
    private function transformSecToTime(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 1) {
            return false;
        }

        $expr = $this->transformArgExpression($args[0]);
        $rw->add(\sprintf(
            "to_char((%s) * interval '1 second', 'HH24:MI:SS')",
            $expr,
        ));

        return true;
    }

    /**
     * JSON_EXTRACT(col, '$.a.b[0].c') → col::jsonb #> '{a,b,0,c}'
     *
     * Only simple JSONPath expressions (dotted keys + array indices) are
     * supported. Wildcards (`$[*]`, `$..foo`), filters (`$[?...]`) are
     * rejected. Double-quoted keys `$."a.b"` containing path metacharacters
     * (`.`, `[`, `]`, `,`) have no safe pg rewrite — postgres' jsonb
     * path-array `{a,b}` treats `,` as a segment separator — so those are
     * refused via UnsupportedFeatureException rather than silently split.
     */
    private function transformJsonExtract(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 2) {
            return false;
        }

        $col = $this->transformArgExpression($args[0]);
        $pathToken = $this->findStringToken($args[1]);
        if ($pathToken === null) {
            return false;
        }

        $path = (string) $pathToken->value;

        // Strip leading `$` / `$.`
        if (!str_starts_with($path, '$')) {
            return false;
        }
        $tail = substr($path, 1);
        $tail = ltrim($tail, '.');

        if (str_contains($tail, '*') || str_contains($tail, '?') || str_contains($tail, '..')) {
            return false;
        }

        // Detect `"..."`-quoted keys. A quoted key whose content contains
        // `.` / `[` / `]` / `,` can't be round-tripped through the jsonb
        // `{a,b}` array literal (`,` is the separator) — refuse rather than
        // silently splitting on the inner comma.
        if (preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"/', $tail, $qm, \PREG_OFFSET_CAPTURE) > 0) {
            foreach ($qm[1] as [$content, $_offset]) {
                if (preg_match('/[.\[\],]/', $content) === 1) {
                    throw new UnsupportedFeatureException(
                        $rw->getResult() . ' ... JSON_EXTRACT(?, ' . var_export($path, true) . ')',
                        'pgsql',
                        ['JSON_EXTRACT path with a quoted key containing "." / "[" / "]" / "," cannot be mapped to PostgreSQL jsonb path syntax'],
                    );
                }
            }
        }

        // Split `a.b[0].c` into ['a', 'b', '0', 'c']. With quoted-key
        // safety-check above, a split on path metacharacters is now safe.
        $segments = [];
        foreach (preg_split('/[.\[\]]+/', $tail, -1, \PREG_SPLIT_NO_EMPTY) ?: [] as $seg) {
            // Strip enclosing double quotes if present.
            if (strlen($seg) >= 2 && $seg[0] === '"' && $seg[-1] === '"') {
                $seg = substr($seg, 1, -1);
                $seg = stripcslashes($seg);
            }
            $segments[] = $seg;
        }

        if ($segments === []) {
            $rw->add(\sprintf('%s::jsonb', $col));

            return true;
        }

        $quoted = array_map(static fn(string $s): string => str_replace(['\\', '"'], ['\\\\', '\\"'], $s), $segments);
        $rw->add(\sprintf("(%s::jsonb #> '{%s}')", $col, implode(',', $quoted)));

        return true;
    }

    /**
     * FIND_IN_SET(x, csv) →
     *   COALESCE(array_position(string_to_array(csv, ','), x::text), 0)
     *
     * MySQL returns 0 when x is absent; array_position returns NULL, so
     * wrap in COALESCE. The x::text cast handles callers that pass a
     * numeric (typical for `FIND_IN_SET(1, role_ids)`) so comparison
     * against the text array elements is still valid.
     */
    private function transformFindInSet(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 2) {
            return false;
        }

        $needle = $this->transformArgExpression($args[0]);
        $haystack = $this->transformArgExpression($args[1]);

        $rw->add(\sprintf(
            "COALESCE(array_position(string_to_array(%s, ','), %s::text), 0)",
            $haystack,
            $needle,
        ));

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
     * WEEK(d [, mode]) → EXTRACT(WEEK FROM d)
     *
     * PostgreSQL's EXTRACT(WEEK) returns the ISO 8601 week number (Monday start).
     * MySQL's mode parameter (0-7) controls Sunday/Monday start and range,
     * but PostgreSQL has no direct equivalent. We always use ISO week.
     */
    private function transformWeek(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 1) {
            return false;
        }

        $expr = $this->transformArgExpression($args[0]);
        // mode parameter is consumed but PgSQL only supports ISO week (EXTRACT WEEK)

        $rw->add(\sprintf('EXTRACT(WEEK FROM %s)', $expr));

        return true;
    }

    /**
     * CONVERT(val, type) → CAST(val AS type)
     * CONVERT(val USING charset) → val::text (PostgreSQL uses client
     * encoding globally; per-expression charset conversion has no
     * equivalent, so we fold the expression to text).
     */
    private function transformConvert(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 1) {
            return false;
        }

        // USING form: CONVERT(expr USING charset) — all tokens in args[0].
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
            $rw->add(\sprintf('(%s)::text', $expr));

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
     * FIELD(val, 'a', 'b', 'c') → CASE WHEN val='a' THEN 1 WHEN val='b' THEN 2 ... ELSE 0 END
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
     * UNHEX(hex) → decode(hex, 'hex')
     */
    private function transformUnhex(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 1) {
            return false;
        }

        $rw->add(\sprintf("decode(%s, 'hex')", $this->transformArgExpression($args[0])));

        return true;
    }

    /**
     * TO_BASE64(str) → encode(str::bytea, 'base64')
     */
    private function transformToBase64(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 1) {
            return false;
        }

        $rw->add(\sprintf("encode(%s::bytea, 'base64')", $this->transformArgExpression($args[0])));

        return true;
    }

    /**
     * FROM_BASE64(str) → decode(str, 'base64')
     */
    private function transformFromBase64(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 1) {
            return false;
        }

        $rw->add(\sprintf("decode(%s, 'base64')", $this->transformArgExpression($args[0])));

        return true;
    }

    /**
     * INET_ATON(ip) → (ip::inet - '0.0.0.0'::inet)
     */
    private function transformInetAton(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 1) {
            return false;
        }

        $rw->add(\sprintf("(%s::inet - '0.0.0.0'::inet)", $this->transformArgExpression($args[0])));

        return true;
    }

    /**
     * INET_NTOA(num) → ('0.0.0.0'::inet + num)::text
     */
    private function transformInetNtoa(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || \count($args) < 1) {
            return false;
        }

        $rw->add(\sprintf("('0.0.0.0'::inet + %s)::text", $this->transformArgExpression($args[0])));

        return true;
    }

    /**
     * MySQL LOG(x) = natural log; PostgreSQL LOG(x) = log base 10.
     * LOG(b, x) has the same meaning in both.
     */
    private function transformLog(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || $args === []) {
            return false;
        }

        if (\count($args) === 1) {
            // MySQL LOG(x) = natural log → PostgreSQL LN(x)
            $rw->add('LN(' . $this->transformArgExpression($args[0]) . ')');
        } else {
            // MySQL LOG(b, x) = log base b → PostgreSQL LOG(b, x) — same semantics
            $rw->add('LOG(' . $this->transformArgExpression($args[0]) . ', ' . $this->transformArgExpression($args[1]) . ')');
        }

        return true;
    }

    /**
     * GET_LOCK('name', timeout) → pg_try_advisory_lock(hashtext('name')::bigint)::int
     */
    private function transformGetLock(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || $args === []) {
            return false;
        }

        $name = $this->transformArgExpression($args[0]);
        $rw->add(\sprintf('pg_try_advisory_lock(hashtext(%s)::bigint)::int', $name));

        return true;
    }

    /**
     * RELEASE_LOCK('name') → pg_advisory_unlock(hashtext('name')::bigint)::int
     */
    private function transformReleaseLock(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || $args === []) {
            return false;
        }

        $name = $this->transformArgExpression($args[0]);
        $rw->add(\sprintf('pg_advisory_unlock(hashtext(%s)::bigint)::int', $name));

        return true;
    }

    /**
     * IS_FREE_LOCK('name') → check if advisory lock is free.
     *
     * Try to acquire + immediately release. Returns 1 if free, 0 if held.
     */
    private function transformIsFreeLock(QueryRewriter $rw): bool
    {
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || $args === []) {
            return false;
        }

        $name = $this->transformArgExpression($args[0]);
        $key = \sprintf('hashtext(%s)::bigint', $name);
        // Try acquire: if success, immediately release and return 1 (free)
        // If fail: return 0 (held)
        $rw->add(\sprintf('(CASE WHEN pg_try_advisory_lock(%s) THEN pg_advisory_unlock(%s)::int ELSE 0 END)', $key, $key));

        return true;
    }

    // ── LIMIT ──

    /**
     * @param int|string $offset
     * @param int|string $rowCount
     */
    private function rewriteLimit(QueryRewriter $rw, int|string $offset, int|string $rowCount): void
    {
        // Delegate to the token-level pass — sql-parser reports '?' for
        // placeholders the same way it reports '5' for literals, so the
        // AST-guided and token-only paths converge on identical handling.
        $this->rewriteLimitFromTokens($rw);
    }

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

    // ── DDL helpers ──

    // ── Argument extraction ──

    /**
     * @return list<list<Token>>|null
     */
    private function extractFunctionArgs(QueryRewriter $rw): ?array
    {
        $rw->skip(); // function name
        $openParen = $rw->peek();
        if ($openParen === null || $openParen->token !== '(') {
            return null;
        }
        $rw->skip(); // (

        $args = [[]];
        $depth = 1;
        $argIndex = 0;

        while ($rw->hasMore()) {
            $token = $rw->peek();
            if ($token === null) {
                break;
            }

            if ($token->type === TokenType::Operator && $token->token === '(') {
                $depth++;
            } elseif ($token->type === TokenType::Operator && $token->token === ')') {
                $depth--;
                if ($depth === 0) {
                    $rw->skip();
                    break;
                }
            } elseif ($token->type === TokenType::Operator && $token->token === ',' && $depth === 1) {
                $rw->skip();
                $argIndex++;
                $args[$argIndex] = [];
                continue;
            }

            $consumed = $rw->skip();
            if ($consumed !== null) {
                $args[$argIndex][] = $consumed;
            }
        }

        return \array_values($args);
    }

    /**
     * @param list<Token> $tokens
     */
    private function transformArgExpression(array $tokens): string
    {
        $semantic = array_filter($tokens, fn(Token $t) => !$this->isSemanticVoid($t));
        if ($semantic === []) {
            return '';
        }

        $rw = new QueryRewriter($tokens, \count($tokens));

        while ($rw->hasMore()) {
            $this->translateExpression($rw);
        }

        return trim($rw->getResult());
    }

    /**
     * @param list<Token> $tokens
     * @return array{string, string}|null
     */
    private function parseIntervalArg(array $tokens): ?array
    {
        $number = null;
        $unit = null;

        foreach ($tokens as $token) {
            if ($this->isSemanticVoid($token)) {
                continue;
            }
            if ($token->type === TokenType::Keyword && $token->keyword === 'INTERVAL') {
                continue;
            }
            if ($token->type === TokenType::Number && $number === null) {
                $number = $token->token;
                continue;
            }
            if ($token->type === TokenType::Keyword && $number !== null) {
                $unit = $token->token;
                break;
            }
        }

        if ($number === null || $unit === null) {
            return null;
        }

        return [$number, $unit];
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
        if (preg_match('/^(CHECK|ANALYZE|REPAIR)\s+TABLE\s+[`"]?([\w$]+)[`"]?/i', $sql, $m)) {
            return [\sprintf("SELECT '%s' AS \"Table\", '%s' AS \"Op\", 'status' AS \"Msg_type\", 'OK' AS \"Msg_text\"", $m[2], strtolower($m[1]))];
        }

        return null;
    }
}
