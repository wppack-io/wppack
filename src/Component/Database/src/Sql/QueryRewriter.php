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

namespace WPPack\Component\Database\Sql;

use PhpMyAdmin\SqlParser\Token;
use PhpMyAdmin\SqlParser\TokenType;

/**
 * Stateful token-stream rewriter for SQL query translation.
 *
 * Inspired by WP_SQLite_Query_Rewriter from the WordPress SQLite Database
 * Integration plugin. Wraps a phpmyadmin/sql-parser token list and provides
 * consume/skip/add operations for building translated SQL.
 *
 * Key features:
 * - Automatic backtick → double-quote identifier conversion on consume
 * - Parenthesis depth tracking for nested expression context
 * - String literal tokens are consumed as-is (never transformed)
 */
final class QueryRewriter
{
    /** @var list<Token> */
    private readonly array $tokens;
    private readonly int $count;
    private int $index = -1;

    /** @var list<string> */
    private array $output = [];

    private int $depth = 0;

    /**
     * @param list<Token> $tokens
     */
    public function __construct(array $tokens, int $count)
    {
        $this->tokens = $tokens;
        $this->count = $count;
    }

    /**
     * Whether there are more tokens to process.
     */
    public function hasMore(): bool
    {
        return $this->index + 1 < $this->count;
    }

    /**
     * Peek at the next semantic (non-whitespace, non-comment, non-delimiter) token
     * without advancing the position.
     */
    public function peek(): ?Token
    {
        for ($i = $this->index + 1; $i < $this->count; $i++) {
            $token = $this->tokens[$i];
            if (!$this->isSemanticVoid($token)) {
                return $token;
            }
        }

        return null;
    }

    /**
     * The semantic token that was consumed or skipped last.
     */
    public function previous(): ?Token
    {
        for ($i = min($this->index, $this->count - 1); $i >= 0; $i--) {
            if (!$this->isSemanticVoid($this->tokens[$i])) {
                return $this->tokens[$i];
            }
        }

        return null;
    }

    /**
     * Peek at the Nth semantic token ahead (1-based).
     */
    public function peekNth(int $nth): ?Token
    {
        $found = 0;

        for ($i = $this->index + 1; $i < $this->count; $i++) {
            $token = $this->tokens[$i];
            if (!$this->isSemanticVoid($token)) {
                $found++;
                if ($found === $nth) {
                    return $token;
                }
            }
        }

        return null;
    }

    /**
     * Advance to the next semantic token, adding ALL traversed tokens
     * (including whitespace) to the output.
     *
     * Backtick identifiers are automatically converted to double-quoted.
     *
     * @return Token|null The consumed semantic token, or null if end reached
     */
    public function consume(): ?Token
    {
        while (++$this->index < $this->count) {
            $token = $this->tokens[$this->index];
            $this->trackDepth($token);

            if ($token->type === TokenType::Delimiter) {
                continue;
            }

            $this->addTokenToOutput($token);

            if (!$this->isSemanticVoid($token)) {
                return $token;
            }
        }

        return null;
    }

    /**
     * Skip the next semantic token, discarding it and any intermediate tokens.
     *
     * Preserves one whitespace token to avoid syntax errors.
     *
     * @return Token|null The skipped semantic token
     */
    public function skip(): ?Token
    {
        $hadWhitespace = false;

        while (++$this->index < $this->count) {
            $token = $this->tokens[$this->index];
            $this->trackDepth($token);

            if ($token->type === TokenType::Whitespace) {
                $hadWhitespace = true;
            }

            if (!$this->isSemanticVoid($token)) {
                if ($hadWhitespace) {
                    $this->output[] = ' ';
                }

                return $token;
            }
        }

        return null;
    }

    /**
     * The very next token, be it whitespace, without advancing.
     */
    public function peekRaw(): ?Token
    {
        return $this->tokens[$this->index + 1] ?? null;
    }

    /**
     * Advance by one token of any kind and return it, adding nothing to the
     * output.
     */
    public function take(): ?Token
    {
        if (!$this->hasMore()) {
            return null;
        }

        $token = $this->tokens[++$this->index];
        $this->trackDepth($token);

        return $token;
    }

    /**
     * Add a raw string to the output.
     */
    public function add(string $value): void
    {
        $this->output[] = $value;
    }

    /**
     * Build the final SQL string from all output entries.
     */
    public function getResult(): string
    {
        return implode('', $this->output);
    }

    /**
     * Get the current parenthesis nesting depth.
     */
    public function getDepth(): int
    {
        return $this->depth;
    }

    private function addTokenToOutput(Token $token): void
    {
        // Backtick identifiers → double-quoted
        if ($token->type === TokenType::Symbol
            && ($token->flags & Token::FLAG_SYMBOL_BACKTICK) !== 0) {
            $this->output[] = '"' . str_replace('"', '""', (string) $token->value) . '"';

            return;
        }

        // Only MySQL has `#` comments and runs what is in `/*! ... */`. Quotes
        // and question marks in a comment would be taken for part of the SQL.
        if ($token->type === TokenType::Comment
            && ($token->token === '*/' || preg_match('~^#|^/\*!|[\'"?]|^/\*.*/\*~s', $token->token) === 1)) {
            $this->output[] = ' ';

            return;
        }

        $this->output[] = $token->token;
    }

    private function isSemanticVoid(Token $token): bool
    {
        return $token->type === TokenType::Whitespace
            || $token->type === TokenType::Comment
            || $token->type === TokenType::Delimiter;
    }

    private function trackDepth(Token $token): void
    {
        if ($token->type === TokenType::Operator) {
            $this->depth += match ($token->token) {
                '(' => 1,
                ')' => -1,
                default => 0,
            };
        }
    }
}
