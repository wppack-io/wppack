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

namespace WPPack\Component\Database\Bridge\AuroraDSQL;

use PhpMyAdmin\SqlParser\Lexer;
use PhpMyAdmin\SqlParser\Token;
use PhpMyAdmin\SqlParser\TokenType;

/**
 * The temporary tables of a connection. Aurora DSQL has none: they are
 * ordinary tables with names of their own, which the statements of the
 * connection are given in place of the names that MySQL knows.
 *
 * They are dropped when the driver is closed or PHP ends. Those of a process
 * that was killed are dropped a day later, when another temporary table is
 * created.
 *
 * @internal
 */
final class TemporaryTables
{
    /** SHOW TABLES and information_schema leave out what starts with "_wppack_". */
    private const PREFIX = '_wppack_tmp_';
    private const LIFETIME = 86400;

    /** @var array<string, string> the name of the table for each name in MySQL */
    private array $tables = [];

    /** @var list<string> tables that are gone for MySQL, and still to be dropped */
    private array $dropped = [];

    private int $count = 0;
    private bool $dropsAtEnd = false;

    /**
     * @param \Closure(string, list<mixed>): list<array<string, mixed>> $execute
     * @param int                                                       $owner   the ID of the connection
     */
    public function __construct(
        private readonly \Closure $execute,
        private readonly int $owner,
    ) {}

    /**
     * @return string|null null when there is no temporary table of the name
     */
    public function find(string $name): ?string
    {
        return $this->tables[strtolower($name)] ?? null;
    }

    public function newTable(): string
    {
        return self::PREFIX . time() . '_' . $this->owner . '_' . ++$this->count;
    }

    public function add(string $name, string $table): void
    {
        $this->tables[strtolower($name)] = $table;

        if (!$this->dropsAtEnd) {
            $this->dropAtEnd();
            $this->dropStale();
        }
    }

    /**
     * @param bool $isNow false within a transaction, which takes no change of the schema
     */
    public function drop(string $name, bool $isNow): void
    {
        $table = $this->find($name);
        if ($table === null) {
            return;
        }

        unset($this->tables[strtolower($name)]);
        $this->dropped[] = $table;

        if ($isNow) {
            $this->dropGone();
        }
    }

    public function dropAll(): void
    {
        $this->dropped = [...$this->dropped, ...array_values($this->tables)];
        $this->tables = [];
        $this->dropGone();
    }

    /**
     * Puts the names of the tables into a statement of MySQL.
     */
    public function rename(string $sql): string
    {
        if ($this->tables === [] || preg_match('/(?<![\w$])(?:' . implode('|', array_map(static fn(string $name): string => preg_quote($name, '/'), array_keys($this->tables))) . ')(?![\w$])/i', $sql) !== 1) {
            return $sql;
        }

        $result = $previous = '';
        foreach ((new Lexer($sql))->list->tokens as $token) {
            if ($token->type === TokenType::Delimiter) {
                continue;
            }

            // Not a.name, which is a column
            $table = $previous !== '.' && self::isName($token) ? $this->find(trim($token->token, '`')) : null;
            $result .= $table !== null ? '`' . $table . '`' : $token->token;
            $previous = $token->type === TokenType::Whitespace ? $previous : $token->token;
        }

        return $result;
    }

    private static function isName(Token $token): bool
    {
        return $token->type === TokenType::None
            || ($token->type === TokenType::Symbol && ($token->flags & Token::FLAG_SYMBOL_BACKTICK) !== 0)
            || ($token->type === TokenType::Keyword && ($token->flags & Token::FLAG_KEYWORD_RESERVED) === 0);
    }

    private function dropGone(): void
    {
        while (($table = array_pop($this->dropped)) !== null) {
            ($this->execute)(\sprintf('DROP TABLE IF EXISTS "%s"', $table), []);
        }
    }

    private function dropStale(): void
    {
        foreach (($this->execute)("SELECT tablename::text AS name FROM pg_tables WHERE schemaname = current_schema() AND starts_with(tablename::text, ?)", [self::PREFIX]) as ['name' => $table]) {
            if ((int) explode('_', substr((string) $table, \strlen(self::PREFIX)))[0] < time() - self::LIFETIME) {
                $this->dropped[] = (string) $table;
            }
        }

        $this->dropGone();
    }

    /**
     * A fatal error ends PHP without closing the driver.
     */
    private function dropAtEnd(): void
    {
        $this->dropsAtEnd = true;

        $tables = \WeakReference::create($this);
        register_shutdown_function(static function () use ($tables): void {
            try {
                $tables->get()?->dropAll();
            } catch (\Throwable) {
                // Another connection drops them later
            }
        });
    }
}
