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

namespace WPPack\Component\Database;

/**
 * Converts WordPress-style placeholders (%s, %d, %f) to native ? placeholders.
 *
 * Only placeholders outside quoted literals and backquoted names count:
 * LIKE '%draft%' holds none. With %s, %d or %f, the query is a format, so
 * %% stands for %, as in sprintf(); without them it is left as it is.
 * If the query already uses ? placeholders, it passes through unchanged.
 * Mixing both styles in the same query raises InvalidArgumentException.
 */
final class PlaceholderConverter
{
    /**
     * @param list<mixed> $params
     *
     * @return array{string, list<mixed>}
     *
     * @throws \InvalidArgumentException when a query mixes ? and %s/%d/%f placeholders
     */
    public static function convert(string $query, array $params): array
    {
        $hasQuestionMark = false;
        $hasPercentPlaceholder = false;

        foreach (self::tokens($query) as [$token, $quoted]) {
            if ($quoted) {
                continue;
            }

            $hasQuestionMark = $hasQuestionMark || $token === '?';
            $hasPercentPlaceholder = $hasPercentPlaceholder || \in_array($token, ['%s', '%d', '%f'], true);
        }

        // Reject mixed styles — silent passthrough would produce invalid SQL at the DB layer
        if ($hasQuestionMark && $hasPercentPlaceholder) {
            throw new \InvalidArgumentException(
                'Query contains both ? and %s/%d/%f placeholders. Use one placeholder style consistently.',
            );
        }

        if (!$hasPercentPlaceholder) {
            return [$query, $params];
        }

        $sql = '';

        foreach (self::tokens($query) as [$token, $quoted]) {
            if ($quoted) {
                $sql .= str_replace('%%', '%', $token);
            } elseif ($token === '%%') {
                $sql .= '%';
            } elseif (\in_array($token, ['%s', '%d', '%f'], true)) {
                $sql .= '?';
            } else {
                $sql .= $token;
            }
        }

        return [$sql, $params];
    }

    /**
     * Splits the query into quoted literals and names, %-sequences, ? and
     * the text between them.
     *
     * @return list<array{string, bool}> each piece, and whether it is quoted
     */
    private static function tokens(string $query): array
    {
        // Possessive quantifiers: a long literal must not run the PCRE
        // backtracking stack out, which would cut the query short.
        $found = preg_match_all(
            '/\'(?:[^\'\\\\]++|\\\\.|\'\')*+\'|"(?:[^"\\\\]++|\\\\.|"")*+"|`(?:[^`]++|``)*+`|%[%sdf]?|\?|[^\'"`%?]++|[\'"`]/s',
            $query,
            $matches,
        );
        if ($found === false) {
            throw new \RuntimeException(\sprintf('The query could not be read for placeholders: %s.', preg_last_error_msg()));
        }

        return array_map(
            static fn(string $token): array => [$token, \in_array($token[0], ["'", '"', '`'], true) && \strlen($token) > 1],
            $matches[0],
        );
    }
}
