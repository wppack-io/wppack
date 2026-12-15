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
use PhpMyAdmin\SqlParser\TokenType;
use Psr\Log\LoggerInterface;
use WPPack\Component\Database\Bridge\PostgreSQL\Translator\PostgreSQLQueryTranslator;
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

    private const LOCK_FUNCTIONS = ['GET_LOCK', 'RELEASE_LOCK', 'RELEASE_ALL_LOCKS', 'IS_FREE_LOCK', 'IS_USED_LOCK'];

    private const NATIVE = '/^(?:(?:CREATE|ALTER|DROP)\s+(?:SEQUENCE|STATISTICS|DOMAIN|ROUTINE)|ALTER\s+(?:VIEW\s+(?:(?!\bAS\b).)*$|SYSTEM|DEFAULT\s+PRIVILEGES)'
        . '|COMMENT\s+ON|SET\s+CONSTRAINTS|DO\s+(?:LANGUAGE\s+\w+\s+)?\$)/is';

    private readonly PostgreSQLQueryTranslator $pgsql;
    private readonly AuroraDSQLSchemaTranslator $schema;

    /**
     * @param DriverInterface|null $driver        reads the constraints and columns that ON DUPLICATE KEY
     *                                            UPDATE, REPLACE and CHANGE COLUMN depend on
     * @param int                  $identityCache see AuroraDSQLSchemaTranslator
     */
    public function __construct(?DriverInterface $driver = null, ?LoggerInterface $logger = null, int $identityCache = 1)
    {
        $this->pgsql = new PostgreSQLQueryTranslator($driver, $logger);
        $this->schema = new AuroraDSQLSchemaTranslator($driver, $identityCache);
    }

    public function translate(string $sql): array
    {
        $sql = trim($sql);

        // MySQL drops only a temporary table here, and DSQL has none.
        if (preg_match('/^DROP\s+TEMPORARY\s+TABLE\s+IF\s+EXISTS\b/i', $sql)) {
            return [];
        }

        $this->rejectUnsupported($sql);

        // Functions and procedures written for PostgreSQL, whose body is not
        // MySQL SQL, and statements MySQL does not have.
        if ($this->isRoutineDefinition($sql) || preg_match(self::NATIVE, $sql)) {
            return [$sql];
        }

        $statements = $this->schema->translate($sql);
        if ($statements !== null) {
            $this->pgsql->invalidateConstraintCache();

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

        return $this->pgsql->translate($sql);
    }

    private function rejectUnsupported(string $sql): void
    {
        $reason = match (true) {
            preg_match('/^(?:CREATE\s+(?:LOCAL\s+|GLOBAL\s+)?TEMP(?:ORARY)?|DROP\s+TEMPORARY)\s+TABLE\b/i', $sql) === 1
                => 'Aurora DSQL has no temporary tables.',
            preg_match('/^CREATE\s+(?:DEFINER\s*=\s*\S+\s+)?(?:OR\s+REPLACE\s+)?(?:CONSTRAINT\s+)?TRIGGER\b/i', $sql) === 1
                => 'Aurora DSQL has no triggers.',
            preg_match('/^CREATE\s+(?:DEFINER\s*=\s*\S+\s+)?(?:OR\s+REPLACE\s+)?(?:FUNCTION|PROCEDURE)\b/i', $sql) === 1
                && !$this->isRoutineDefinition($sql)
                => 'Functions and procedures run as written for PostgreSQL (LANGUAGE sql or plpgsql); MySQL bodies are not translated.',
            preg_match('/^(?:SAVEPOINT|RELEASE(?:\s+SAVEPOINT)?|ROLLBACK\s+(?:(?:WORK|TRANSACTION)\s+)?TO)\s/i', $sql) === 1
                => 'SAVEPOINT is not among the transaction commands of Aurora DSQL.',
            $this->callsLockFunction($sql)
                => 'Aurora DSQL has no advisory locks (GET_LOCK() and the like).',
            default => null,
        };

        if ($reason !== null) {
            throw new UnsupportedFeatureException($sql, 'dsql', [$reason . ' See ' . self::DOCUMENTATION_URL]);
        }
    }

    private function isRoutineDefinition(string $sql): bool
    {
        return preg_match('/^CREATE\s+(?:OR\s+REPLACE\s+)?(?:FUNCTION|PROCEDURE)\b.*\bLANGUAGE\s+[\'"]?(?:sql|plpgsql)\b.*\bAS\s+[$\']|^CREATE\s+(?:OR\s+REPLACE\s+)?(?:FUNCTION|PROCEDURE)\b.*\$\s*LANGUAGE\s+[\'"]?(?:sql|plpgsql)\b/is', $sql) === 1;
    }

    private function callsLockFunction(string $sql): bool
    {
        if (stripos($sql, '_LOCK') === false) {
            return false;
        }

        foreach ((new Lexer($sql))->list->tokens as $token) {
            if ($token->type !== TokenType::String && \in_array(strtoupper($token->token), self::LOCK_FUNCTIONS, true)) {
                return true;
            }
        }

        return false;
    }
}
