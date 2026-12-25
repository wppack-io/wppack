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

use PhpMyAdmin\SqlParser\Lexer;
use PhpMyAdmin\SqlParser\Token;
use PhpMyAdmin\SqlParser\TokenType;
use Psr\Log\LoggerInterface;
use WPPack\Component\Database\Bridge\AuroraDSQL\LockStatement;
use WPPack\Component\Database\Bridge\AuroraDSQL\TemporaryTables;
use WPPack\Component\Database\Bridge\PostgreSQL\Translator\PostgreSQLQueryTranslator;
use WPPack\Component\Database\Bridge\PostgreSQL\Translator\PostgreSQLShowTranslator;
use WPPack\Component\Database\Bridge\PostgreSQL\Translator\TableInspector;
use WPPack\Component\Database\Driver\DriverInterface;
use WPPack\Component\Database\Exception\UnsupportedFeatureException;
use WPPack\Component\Database\Translator\QueryTranslatorInterface;

/**
 * Query translator for Aurora DSQL.
 *
 * Schema statements go to AuroraDSQLSchemaTranslator and everything else to
 * the PostgreSQL translator. MySQL idioms that DSQL can express, or that
 * only matter to MySQL's storage, are rewritten; a statement that DSQL
 * cannot carry out raises an UnsupportedFeatureException.
 *
 * @see https://docs.aws.amazon.com/aurora-dsql/latest/userguide/working-with-postgresql-compatibility-supported-sql-features.html
 */
final class AuroraDSQLQueryTranslator implements QueryTranslatorInterface
{
    public const DOCUMENTATION_URL = 'https://docs.aws.amazon.com/aurora-dsql/latest/userguide/working-with-postgresql-compatibility-supported-sql-features.html';

    /**
     * DSQL has no functions for the size of a table, but keeps the number of
     * its pages. Its primary key is the table itself.
     */
    private const REPLACEMENTS = [
        PostgreSQLShowTranslator::DATA_LENGTH => 'c.relpages::bigint * 8192',
        PostgreSQLShowTranslator::INDEX_LENGTH => '(SELECT COALESCE(SUM(x.relpages), 0)::bigint * 8192 FROM pg_index i JOIN pg_class x ON x.oid = i.indexrelid '
            . 'WHERE i.indrelid = c.oid AND NOT i.indisprimary)',
    ];

    private const LOCK_FUNCTIONS = ['GET_LOCK', 'RELEASE_LOCK', 'RELEASE_ALL_LOCKS', 'IS_FREE_LOCK', 'IS_USED_LOCK'];

    private readonly TableInspector $inspector;
    private readonly PostgreSQLQueryTranslator $pgsql;
    private readonly AuroraDSQLSchemaTranslator $schema;
    private readonly TemporaryTables $temporaryTables;
    private readonly TemporaryTableTranslator $temporary;

    /**
     * @param DriverInterface|null $driver        reads the constraints and columns that ON DUPLICATE KEY
     *                                            UPDATE, REPLACE and CHANGE COLUMN depend on
     * @param int                  $identityCache see AuroraDSQLSchemaTranslator
     * @param int                  $connectionId  what CONNECTION_ID() returns
     * @param TemporaryTables|null $temporaryTables those of the driver
     * @param TableInspector|null  $inspector     that of the driver
     */
    public function __construct(?DriverInterface $driver = null, ?LoggerInterface $logger = null, int $identityCache = 1, private readonly int $connectionId = 0, ?TemporaryTables $temporaryTables = null, ?TableInspector $inspector = null)
    {
        $this->inspector = $inspector ?? self::createInspector($driver, $logger);
        $this->pgsql = new PostgreSQLQueryTranslator($driver, $logger, $this->inspector);
        $this->schema = new AuroraDSQLSchemaTranslator($this->pgsql, $this->inspector, $identityCache);
        $this->temporaryTables = $temporaryTables ?? new TemporaryTables(static fn(): array => [], $connectionId);
        $this->temporary = new TemporaryTableTranslator($this->temporaryTables, $this->pgsql, $this->schema, static fn(): bool => $driver?->inTransaction() ?? false);
    }

    /**
     * @internal
     */
    public static function createInspector(?DriverInterface $driver, ?LoggerInterface $logger): TableInspector
    {
        return new TableInspector(
            $driver,
            $logger,
            // One that is being built is waited for when it is needed; see AuroraDSQLDriver::waitForIndexes().
            "i.indisvalid OR EXISTS (SELECT 1 FROM sys.jobs j WHERE j.object_id = i.indexrelid AND j.status NOT IN ('failed', 'cancelled'))",
        );
    }

    public function translate(string $sql): array
    {
        $sql = trim($sql);

        $statements = $this->temporary->translate($sql);
        if ($statements !== null) {
            $this->inspector->forget();

            return $statements;
        }

        $sql = $this->temporaryTables->rename($sql);
        $this->rejectUnsupported($sql);

        if (PostgreSQLQueryTranslator::isNative($sql)) {
            return [$sql];
        }

        $statements = $this->schema->translate($sql);
        if ($statements !== null) {
            $this->inspector->forget();

            return $statements;
        }

        // DSQL has FOR UPDATE and FOR KEY SHARE; the first also covers what a
        // shared lock protects against. Nothing waits for a lock there, so
        // NOWAIT and SKIP LOCKED have no meaning: a conflict fails COMMIT.
        $sql = (string) preg_replace(
            ['/\s(?:LOCK\s+IN\s+SHARE\s+MODE|FOR\s+(?:SHARE|(?:NO\s+KEY\s+)?UPDATE))(?:\s+(?:NOWAIT|SKIP\s+LOCKED))?\s*;?$/i', '/\sFOR\s+KEY\s+SHARE\s+(?:NOWAIT|SKIP\s+LOCKED)\s*;?$/i'],
            [' FOR UPDATE', ' FOR KEY SHARE'],
            $sql,
        );

        $calls = $this->lockCalls($sql);
        $replacements = self::REPLACEMENTS + [
            'PG_BACKEND_PID()' => (string) $this->connectionId,
            // pg_stat_activity is empty: this connection is all that is known
            PostgreSQLShowTranslator::PROCESSES => \sprintf(
                "(SELECT %d AS pid, current_user AS usename, NULL::inet AS client_addr, current_database() AS datname, 'active' AS state, now() AS state_change, NULL::text AS query) AS processes",
                $this->connectionId,
            ),
        ];
        $statements = array_map(static fn(string $statement): string => strtr($statement, $replacements), $this->pgsql->translate($sql));

        // Not one that only follows, such as moving a sequence: it would call the functions again
        return $calls === [] ? $statements : array_map(
            static fn(string $statement): string => str_contains($statement, '_wppack_lock_') || str_contains($statement, '?') ? (new LockStatement($statement, $calls))->toStatement() : $statement,
            $statements,
        );
    }

    private function rejectUnsupported(string $sql): void
    {
        $reason = match (true) {
            preg_match('/^CREATE\s+(?:LOCAL\s+|GLOBAL\s+)?TEMP(?:ORARY)?\s+TABLE\b/i', $sql) === 1
                => 'Aurora DSQL has no temporary tables.',
            preg_match('/^CREATE\s+(?:DEFINER\s*=\s*\S+\s+)?(?:OR\s+REPLACE\s+)?(?:CONSTRAINT\s+)?TRIGGER\b/i', $sql) === 1
                && !PostgreSQLQueryTranslator::isNative($sql)
                => 'Triggers run as written for PostgreSQL (EXECUTE FUNCTION of a plpgsql function); MySQL trigger bodies are not translated.',
            preg_match('/^CREATE\s+(?:DEFINER\s*=\s*\S+\s+)?(?:OR\s+REPLACE\s+)?(?:FUNCTION|PROCEDURE)\b/i', $sql) === 1
                && !PostgreSQLQueryTranslator::isNative($sql)
                => 'Functions and procedures run as written for PostgreSQL (LANGUAGE sql or plpgsql); MySQL bodies are not translated.',
            default => null,
        };

        if ($reason !== null) {
            throw new UnsupportedFeatureException($sql, 'dsql', [$reason . ' See ' . self::DOCUMENTATION_URL]);
        }
    }

    /**
     * Takes the calls of GET_LOCK() and the like out of a statement.
     *
     * @return list<array{function: string, name: ?string, parameter: ?int, drop: list<int>}>
     */
    private function lockCalls(string &$sql): array
    {
        if (stripos($sql, '_LOCK') === false) {
            return [];
        }

        $tokens = array_values(array_filter((new Lexer($sql))->list->tokens, static fn(Token $token): bool => $token->type !== TokenType::Comment && $token->type !== TokenType::Delimiter));
        $calls = [];
        $result = '';
        $placeholders = 0;
        $isItem = true;

        for ($i = 0, $count = \count($tokens); $i < $count; ++$i) {
            $token = $tokens[$i];
            $function = strtoupper($token->token);
            $start = $this->next($tokens, $i + 1);

            if ($token->type === TokenType::String || !\in_array($function, self::LOCK_FUNCTIONS, true) || ($tokens[$start] ?? null)?->token !== '(') {
                $placeholders += self::isPlaceholder($token) ? 1 : 0;
                $isItem = $token->type === TokenType::Whitespace ? $isItem : \in_array($function, ['SELECT', 'DO', ','], true);
                $result .= $token->token;

                continue;
            }

            $name = $drop = $arguments = [];
            $depth = 0;
            for ($end = $start; $end < $count; ++$end) {
                $argument = $tokens[$end];
                $depth += match ($argument->type === TokenType::String ? '' : $argument->token) {
                    '(' => 1,
                    ')' => -1,
                    default => 0,
                };
                if ($depth === 0) {
                    break;
                }
                if (self::isPlaceholder($argument)) {
                    $drop[] = $placeholders++;
                }
                if ($depth === 1 && $argument->token === ',' && $argument->type !== TokenType::String) {
                    $arguments[] = $argument;
                }
                // SHA1(name): the hash is only there to shorten the name
                if ($arguments === [] && !\in_array($argument->token, ['(', ')'], true) && $argument->type !== TokenType::Whitespace && strcasecmp($argument->token, 'SHA1') !== 0) {
                    $name[] = $argument;
                }
            }

            $isNull = \count($name) === 1 && strcasecmp($name[0]->token, 'NULL') === 0;
            if ($function !== 'RELEASE_ALL_LOCKS' && (\count($name) !== 1 || !$isNull && !self::isPlaceholder($name[0]) && $name[0]->type !== TokenType::String)) {
                throw new UnsupportedFeatureException($sql, 'dsql', [\sprintf('The name of a lock has to be a string for %s() on Aurora DSQL.', $function)]);
            }

            $calls[] = [
                'function' => $function,
                'name' => isset($name[0]) && $name[0]->type === TokenType::String ? (string) $name[0]->value : null,
                'parameter' => isset($name[0]) && self::isPlaceholder($name[0]) ? $drop[0] : null,
                'drop' => $drop,
            ];
            $result .= '_wppack_lock_' . (\count($calls) - 1);

            // The name MySQL gives the column
            $after = $tokens[$this->next($tokens, $end + 1)] ?? null;
            if ($isItem && ($after === null || $after->token === ',')) {
                $result .= ' AS `' . str_replace('`', '', implode('', array_map(static fn(Token $t): string => $t->token, \array_slice($tokens, $i, $end - $i + 1)))) . '`';
            }
            $isItem = false;
            $i = $end;
        }

        if ($calls !== []) {
            $sql = $result;
        }

        return $calls;
    }

    /**
     * @param list<Token> $tokens
     */
    private function next(array $tokens, int $position): int
    {
        while (($tokens[$position] ?? null)?->type === TokenType::Whitespace) {
            ++$position;
        }

        return $position;
    }

    private static function isPlaceholder(Token $token): bool
    {
        return $token->token === '?' && $token->type !== TokenType::String;
    }
}
