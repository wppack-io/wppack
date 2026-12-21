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

namespace WPPack\Component\Database\Tests\Placeholder;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Database\Placeholder\PreparedBank;

final class PreparedBankTest extends TestCase
{
    #[Test]
    public function idIsDeterministicForSameInputs(): void
    {
        $bank = new PreparedBank();

        self::assertSame(
            $bank->idFor('a = ?', ['foo']),
            $bank->idFor('a = ?', ['foo']),
        );
    }

    #[Test]
    public function idDiffersWhenValuesDiffer(): void
    {
        $bank = new PreparedBank();

        self::assertNotSame(
            $bank->idFor('a = ?', ['foo']),
            $bank->idFor('a = ?', ['bar']),
        );
    }

    #[Test]
    public function idDiffersWhenSqlDiffers(): void
    {
        $bank = new PreparedBank();

        self::assertNotSame(
            $bank->idFor('a = ?', ['foo']),
            $bank->idFor('b = ?', ['foo']),
        );
    }

    #[Test]
    public function idIsTwelveHexCharacters(): void
    {
        $bank = new PreparedBank();

        self::assertMatchesRegularExpression('#^[a-f0-9]{16}$#', $bank->idFor('x', ['y']));
    }

    #[Test]
    public function markerFormatIsStandardSqlComment(): void
    {
        $bank = new PreparedBank();

        self::assertSame('/*WPP:abc123def456*/', $bank->markerFor('abc123def456'));
    }

    /**
     * WP_Query prepares the status clause once per post type since WordPress
     * 7.2, so the same fragment is in the statement several times.
     */
    #[Test]
    public function consumeReturnsParamsForEachOccurrenceOfAMarker(): void
    {
        $bank = new PreparedBank();
        $bank->store('aaaaaaaaaaaaaaaa', ['x']);

        [$sql, $params] = $bank->consume('a = ?/*WPP:aaaaaaaaaaaaaaaa*/ OR a = ?/*WPP:aaaaaaaaaaaaaaaa*/');

        self::assertSame('a = ? OR a = ?', $sql);
        self::assertSame(['x', 'x'], $params);
    }

    #[Test]
    public function consumeExtractsParamsInAppearanceOrder(): void
    {
        $bank = new PreparedBank();
        $bank->store('aaaaaaaaaaaaaaaa', ['x']);
        $bank->store('bbbbbbbbbbbbbbbb', ['y']);

        [$cleanSql, $params] = $bank->consume('a = ?/*WPP:aaaaaaaaaaaaaaaa*/ AND b = ?/*WPP:bbbbbbbbbbbbbbbb*/');

        self::assertSame('a = ? AND b = ?', $cleanSql);
        self::assertSame(['x', 'y'], $params);
    }

    #[Test]
    public function consumeFlattensMultiParamEntries(): void
    {
        $bank = new PreparedBank();
        $bank->store('aaaaaaaaaaaaaaaa', ['x', 'y']);
        $bank->store('bbbbbbbbbbbbbbbb', ['z']);

        [$cleanSql, $params] = $bank->consume('a = ? AND b = ?/*WPP:aaaaaaaaaaaaaaaa*/ OR c = ?/*WPP:bbbbbbbbbbbbbbbb*/');

        self::assertSame('a = ? AND b = ? OR c = ?', $cleanSql);
        self::assertSame(['x', 'y', 'z'], $params);
    }

    /**
     * wpdb runs the SQL that prepare() returned as often as it is given.
     */
    #[Test]
    public function consumeKeepsTheEntryForTheNextRun(): void
    {
        $bank = new PreparedBank();
        $bank->store('aaaaaaaaaaaaaaaa', ['x']);

        self::assertSame(['x'], $bank->consume('a = ?/*WPP:aaaaaaaaaaaaaaaa*/')[1]);
        self::assertSame(['x'], $bank->consume('a = ?/*WPP:aaaaaaaaaaaaaaaa*/')[1]);
        self::assertSame(1, $bank->size());
    }

    #[Test]
    public function theEntryUsedLeastRecentlyGoesPastTheLimit(): void
    {
        $bank = new PreparedBank();
        $bank->store('aaaaaaaaaaaaaaaa', ['first']);
        $bank->store('bbbbbbbbbbbbbbbb', ['second']);
        $bank->store('dddddddddddddddd', ['fourth']);
        $bank->consume('a = ?/*WPP:aaaaaaaaaaaaaaaa*/ AND d = ?/*WPP:dddddddddddddddd*/');
        $bank->consume('a = ?/*WPP:aaaaaaaaaaaaaaaa*/');

        for ($i = 3; $i < PreparedBank::MAX_ENTRIES; $i++) {
            $bank->store(\sprintf('%016x', $i), [$i]);
        }
        self::assertSame(PreparedBank::MAX_ENTRIES, $bank->size());

        $bank->store('cccccccccccccccc', ['third']);
        self::assertSame(PreparedBank::MAX_ENTRIES, $bank->size());
        self::assertSame([], $bank->consume('d = ?/*WPP:dddddddddddddddd*/')[1]);
        self::assertSame(['first'], $bank->consume('a = ?/*WPP:aaaaaaaaaaaaaaaa*/')[1]);
        self::assertSame(['second'], $bank->consume('b = ?/*WPP:bbbbbbbbbbbbbbbb*/')[1], 'one not used yet stays');
    }

    #[Test]
    public function entriesNotUsedYetAreKeptPastTheLimit(): void
    {
        $bank = new PreparedBank();
        $sql = [];
        for ($i = 0; $i <= PreparedBank::MAX_ENTRIES; $i++) {
            $id = \sprintf('%016x', $i);
            $bank->store($id, [$i]);
            $sql[] = '?' . $bank->markerFor($id);
        }

        [$clean, $params] = $bank->consume(implode(', ', $sql));

        self::assertSame(range(0, PreparedBank::MAX_ENTRIES), $params);
        self::assertSame(implode(', ', array_fill(0, PreparedBank::MAX_ENTRIES + 1, '?')), $clean);
    }

    #[Test]
    public function consumeReturnsEmptyParamsWhenSqlHasNoMarker(): void
    {
        $bank = new PreparedBank();
        $bank->store('aaaaaaaaaaaaaaaa', ['x']);

        [$cleanSql, $params] = $bank->consume('SELECT 1');

        self::assertSame('SELECT 1', $cleanSql);
        self::assertSame([], $params);
        // Bank entry preserved because nothing was consumed
        self::assertSame(1, $bank->size());
    }

    #[Test]
    public function consumeLeavesAnUnknownMarker(): void
    {
        $bank = new PreparedBank();
        $bank->store('aaaaaaaaaaaaaaaa', ['x']);

        // An unknown marker stays, and no params are added for it: the query
        // fails on the placeholder that finds no value.
        [$cleanSql, $params] = $bank->consume('a = ?/*WPP:aaaaaaaaaaaaaaaa*/ AND b = ?/*WPP:cafebabecafebabe*/');

        self::assertSame('a = ? AND b = ?/*WPP:cafebabecafebabe*/', $cleanSql);
        self::assertSame(['x'], $params);
    }

    #[Test]
    public function resetDropsAllEntries(): void
    {
        $bank = new PreparedBank();
        $bank->store('aaaaaaaaaaaaaaaa', ['x']);
        $bank->store('bbbbbbbbbbbbbbbb', ['y']);

        $bank->reset();

        self::assertSame(0, $bank->size());
    }

    #[Test]
    public function idsAreStableWithinInstanceAndDivergeBetweenInstances(): void
    {
        // Same input → same id within an instance (dedup still works).
        $a = new PreparedBank();
        self::assertSame($a->idFor('x = ?', ['q']), $a->idFor('x = ?', ['q']));

        // Different instances generate different ids because each one carries
        // its own random salt. This makes markers non-forgeable across
        // WPPackWpdb instances: a marker from a previous request / another
        // process can't splice into the current bank.
        $b = new PreparedBank();
        self::assertNotSame($a->idFor('x = ?', ['q']), $b->idFor('x = ?', ['q']));
    }

    #[Test]
    public function explicitSaltProducesReproducibleIds(): void
    {
        // Dependency-injectable salt for callers that need stable ids across
        // instances (tests, deterministic fixtures).
        $a = new PreparedBank('fixed-salt');
        $b = new PreparedBank('fixed-salt');

        self::assertSame(
            $a->idFor('x = ?', ['q']),
            $b->idFor('x = ?', ['q']),
        );
    }
}
