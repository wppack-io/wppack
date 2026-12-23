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

namespace WPPack\Component\Database\Bridge\PostgreSQL\Tests;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Database\Bridge\PostgreSQL\PostgreSQLDriver;
use WPPack\Component\Database\Exception\DriverException;
use WPPack\Component\Dsn\Dsn;

/**
 * Integration tests for PostgreSQLDriver.
 *
 * Activates only when DATABASE_DSN points to a PostgreSQL backend
 * (e.g. pgsql://wppack:wppack@127.0.0.1:5432/wppack_test). Skipped
 * otherwise so local development without PostgreSQL is unaffected.
 */
final class PostgreSQLDriverTest extends TestCase
{
    private ?PostgreSQLDriver $driver = null;

    protected function setUp(): void
    {
        $dsn = $_SERVER['DATABASE_DSN'] ?? $_ENV['DATABASE_DSN'] ?? '';

        if (!is_string($dsn) || !str_starts_with($dsn, 'pgsql:')) {
            self::markTestSkipped('Requires DATABASE_DSN=pgsql:... (got: ' . ($dsn === '' ? '(unset)' : $dsn) . ')');
        }

        $parsed = Dsn::fromString($dsn);

        $this->driver = new PostgreSQLDriver(
            host: $parsed->getHost() ?? '127.0.0.1',
            username: $parsed->getUser() ?? 'wppack',
            password: $parsed->getPassword() ?? '',
            database: ltrim($parsed->getPath() ?? '', '/') ?: 'wppack_test',
            port: $parsed->getPort() ?? 5432,
        );

        $this->driver->connect();
        $this->driver->executeStatement('DROP TABLE IF EXISTS wppack_test_table');
        $this->driver->executeStatement('CREATE TABLE wppack_test_table (id SERIAL PRIMARY KEY, name TEXT, data BYTEA)');
    }

    protected function tearDown(): void
    {
        if ($this->driver !== null && $this->driver->isConnected()) {
            $this->driver->executeStatement('DROP TABLE IF EXISTS wppack_test_table');
            $this->driver->close();
        }
    }

    #[Test]
    public function nameAndPlatform(): void
    {
        self::assertSame('pgsql', $this->driver->getName());
        self::assertSame('pgsql', $this->driver->getPlatform()->getEngine());
    }

    #[Test]
    public function connectAndIsConnected(): void
    {
        self::assertTrue($this->driver->isConnected());
    }

    #[Test]
    public function executeStatementAndQuery(): void
    {
        $this->driver->executeStatement("INSERT INTO wppack_test_table (name) VALUES ('Alice')");
        $this->driver->executeStatement("INSERT INTO wppack_test_table (name) VALUES ('Bob')");

        $result = $this->driver->executeQuery('SELECT * FROM wppack_test_table ORDER BY id');
        $rows = $result->fetchAllAssociative();

        self::assertCount(2, $rows);
        self::assertSame('Alice', $rows[0]['name']);
        self::assertSame('Bob', $rows[1]['name']);
    }

    #[Test]
    public function executeWithParams(): void
    {
        $this->driver->executeStatement('INSERT INTO wppack_test_table (name) VALUES (?)', ['Charlie']);

        $result = $this->driver->executeQuery('SELECT name FROM wppack_test_table WHERE name = ?', ['Charlie']);

        self::assertSame('Charlie', $result->fetchAssociative()['name']);
    }

    #[Test]
    public function preparedStatement(): void
    {
        $stmt = $this->driver->prepare('INSERT INTO wppack_test_table (name) VALUES (?)');
        $stmt->executeStatement(['Dave']);
        $stmt->executeStatement(['Eve']);
        $stmt->close();

        $result = $this->driver->executeQuery('SELECT COUNT(*) AS cnt FROM wppack_test_table');

        self::assertSame(2, (int) $result->fetchOne());
    }

    #[Test]
    public function transaction(): void
    {
        self::assertFalse($this->driver->inTransaction());

        $this->driver->beginTransaction();

        self::assertTrue($this->driver->inTransaction());

        $this->driver->executeStatement("INSERT INTO wppack_test_table (name) VALUES ('Frank')");
        $this->driver->commit();

        self::assertFalse($this->driver->inTransaction());

        $result = $this->driver->executeQuery('SELECT COUNT(*) FROM wppack_test_table');

        self::assertSame(1, (int) $result->fetchOne());
    }

    #[Test]
    public function rollBack(): void
    {
        $this->driver->beginTransaction();
        $this->driver->executeStatement("INSERT INTO wppack_test_table (name) VALUES ('Grace')");
        $this->driver->rollBack();

        $result = $this->driver->executeQuery('SELECT COUNT(*) FROM wppack_test_table');

        self::assertSame(0, (int) $result->fetchOne());
    }

    #[Test]
    public function commitAfterAFailedStatementIsAnError(): void
    {
        foreach (['commit' => fn() => $this->driver->commit(), 'statement' => fn() => $this->driver->executeStatement('COMMIT')] as $how => $commit) {
            $this->driver->executeStatement('BEGIN');
            $this->driver->executeStatement("INSERT INTO wppack_test_table (name) VALUES ('Grace')");
            try {
                $this->driver->executeStatement('SELECT nowhere');
                self::fail('The statement should have failed.');
            } catch (DriverException) {
            }

            try {
                $commit();
                self::fail($how . ' reported the lost changes as saved.');
            } catch (DriverException $e) {
                self::assertStringContainsString('rolled back', $e->getMessage());
            }

            self::assertFalse($this->driver->inTransaction());
            self::assertSame('0', $this->driver->executeQuery('SELECT COUNT(*) FROM wppack_test_table')->fetchOne());
        }
    }

    /**
     * A serialized object names its private properties with NUL bytes.
     */
    #[Test]
    #[TestWith(["O:1:\"A\":1:{s:4:\"\0A\0b\";s:3:\"\u{e9}\\\";}"])]
    #[TestWith(["\u{FDD0}, \u{FDD0}0, \u{FDD0}1, \0\u{FDD0}\0000"], 'the character that stands for them')]
    public function nulBytesInTextAreKept(string $value): void
    {
        $this->driver->executeStatement('INSERT INTO wppack_test_table (name) VALUES (?)', [$value]);
        self::assertSame($value, $this->driver->executeQuery('SELECT name FROM wppack_test_table')->fetchOne());
        self::assertSame($value, $this->driver->executeQuery('SELECT name FROM wppack_test_table WHERE name = ' . $this->driver->quoteStringLiteral($value))->fetchOne());

        $statement = $this->driver->prepare('SELECT ?::text, name FROM wppack_test_table WHERE name = ?');
        self::assertSame([$value, $value], array_values($statement->executeQuery([$value, $value])->fetchAssociative() ?: []));
        $statement->close();
    }

    #[Test]
    public function conditionsAndBinaryDataReadAsInMySQL(): void
    {
        $row = $this->driver->executeQuery("SELECT 1 = 1 AS yes, 1 = 2 AS no, NULL::boolean AS unknown, 't'::text AS letter, '\\x00ff27'::bytea AS data")->fetchAssociative();

        self::assertSame(['yes' => '1', 'no' => '0', 'unknown' => null, 'letter' => 't', 'data' => "\x00\xff'"], $row);
    }

    #[Test]
    public function anIdThatIsGeneratedReplacesOneThatWasSetByAPreparedQuery(): void
    {
        $set = $this->driver->prepare(\sprintf("SELECT SET_CONFIG('%s', ?, false) AS v", PostgreSQLDriver::INSERT_ID_SETTING));
        $set->executeQuery(['42']);
        $set->close();

        $this->driver->executeStatement('INSERT INTO wppack_test_table (name) VALUES (?) RETURNING id AS "' . PostgreSQLDriver::INSERT_ID_COLUMN . '"', ['Gus']);

        $setting = $this->driver->executeQuery(\sprintf("SELECT CURRENT_SETTING('%s', true) AS v", PostgreSQLDriver::INSERT_ID_SETTING))->fetchOne();
        self::assertSame('', $setting);
    }

    #[Test]
    public function preparedStatementsBehaveLikeDirectOnes(): void
    {
        $this->driver->executeStatement('CREATE TEMPORARY TABLE dated (id SERIAL, at TIMESTAMP)');
        $insert = $this->driver->prepare('INSERT INTO dated (at) VALUES (?) RETURNING id AS "' . PostgreSQLDriver::INSERT_ID_COLUMN . '"');
        $insert->executeStatement(['0000-00-00 00:00:00']);
        $insert->executeStatement(['2024-01-01 00:00:00']);

        self::assertSame(2, $this->driver->lastInsertId());
        $select = $this->driver->prepare('SELECT at > ? AS later FROM dated ORDER BY id');
        self::assertSame([['later' => '0'], ['later' => '1']], $select->executeQuery(['0000-00-00 00:00:00'])->fetchAllAssociative());

        // The session is gone: the next query opens a new one.
        $this->driver->close();
        $insert->close();
        $this->expectExceptionMessage('Prepare it again');
        $select->executeQuery(['2024-01-01']);
    }

    #[Test]
    public function lastInsertId(): void
    {
        $this->driver->executeStatement("INSERT INTO wppack_test_table (name) VALUES ('Heidi')");

        self::assertSame(1, $this->driver->lastInsertId());
    }

    #[Test]
    public function nativeConnection(): void
    {
        self::assertInstanceOf(\PgSql\Connection::class, $this->driver->getNativeConnection());
    }

    #[Test]
    public function quoteStringLiteralWrapsAndEscapes(): void
    {
        self::assertSame("'hello'", $this->driver->quoteStringLiteral('hello'));
        // PostgreSQL pg_escape_literal doubles embedded single quotes.
        self::assertSame("'O''Brien'", $this->driver->quoteStringLiteral("O'Brien"));
    }

    #[Test]
    public function quoteStringLiteralHandlesEmptyString(): void
    {
        self::assertSame("''", $this->driver->quoteStringLiteral(''));
    }

    #[Test]
    public function quoteStringLiteralHandlesBackslash(): void
    {
        // pg_escape_literal returns the E-prefixed escape-string form
        // (` E'a\\b'`) when the input contains a backslash so the literal
        // stays valid regardless of standard_conforming_strings. Leading
        // whitespace is intentional — it separates the literal from an
        // adjacent identifier when spliced into SQL.
        $quoted = $this->driver->quoteStringLiteral('a\\b');

        self::assertMatchesRegularExpression("/^\\s*E?'.*'$/", $quoted);
        self::assertStringContainsString('a\\', $quoted);
    }

    #[Test]
    public function queryTranslator(): void
    {
        $translator = $this->driver->getQueryTranslator();

        self::assertInstanceOf(
            \WPPack\Component\Database\Bridge\PostgreSQL\Translator\PostgreSQLQueryTranslator::class,
            $translator,
        );
    }
}
