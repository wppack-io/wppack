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

namespace WPPack\Component\Database\Bridge\AuroraDSQL\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Database\Bridge\AuroraDSQL\AuroraDSQLDriver;
use WPPack\Component\Database\Bridge\AuroraDSQL\Translator\AuroraDSQLSchemaTranslator;
use WPPack\Component\Database\Exception\DriverException;

/**
 * An UPDATE in batches against the limits of a DSQL transaction, which the
 * proxy of the integration tests does not have.
 */
final class BatchedUpdateTest extends TestCase
{
    /**
     * @param list<int> $expected the rows changed by each transaction that succeeded
     */
    #[Test]
    #[DataProvider('tables')]
    public function everyRowIsChangedWithinTheLimits(int $rows, int $limit, string $error, array $expected): void
    {
        $driver = $this->driver($rows, $limit, $error);

        self::assertSame($rows, $this->fill($driver));
        self::assertSame($expected, $driver->changed);
    }

    /**
     * @return iterable<string, array{int, int, string, list<int>}>
     */
    public static function tables(): iterable
    {
        yield 'an empty table' => [0, 3000, '', [0]];
        yield 'fewer rows than a batch' => [10, 3000, '', [10]];
        yield 'exactly one batch' => [3000, 3000, '', [3000, 0]];
        yield 'several batches' => [6500, 3000, '', [3000, 3000, 500]];
        yield 'wide rows' => [2000, 1000, 'ERROR:  transaction size limit 10mb exceeded', [750, 750, 500]];
        yield 'rows that only fit one by one' => [3, 1, 'ERROR:  transaction size limit 10mb exceeded', [1, 1, 1, 0]];
    }

    #[Test]
    public function aRowThatDoesNotFitAtAllIsReported(): void
    {
        $this->expectExceptionMessage('transaction size limit');

        $this->fill($this->driver(3, 0, 'ERROR:  transaction size limit 10mb exceeded'));
    }

    #[Test]
    public function otherErrorsAreNotTakenForALimit(): void
    {
        $driver = $this->driver(3, 0, 'ERROR:  permission denied');

        try {
            $this->fill($driver);
            self::fail('The error is to be thrown.');
        } catch (DriverException) {
            self::assertSame(1, $driver->calls);
        }
    }

    private function fill(AuroraDSQLDriver $driver): int
    {
        return (new \ReflectionMethod(AuroraDSQLDriver::class, 'doExecuteStatement'))
            ->invoke($driver, AuroraDSQLSchemaTranslator::batchMarker() . 'LIMIT %d');
    }

    /**
     * @return AuroraDSQLDriver&object{changed: list<int>, calls: int}
     */
    private function driver(int $rows, int $limit, string $error): AuroraDSQLDriver
    {
        return new class ($rows, $limit, $error) extends AuroraDSQLDriver {
            /** @var list<int> */
            public array $changed = [];
            public int $calls = 0;

            public function __construct(private int $rows, private readonly int $limit, private readonly string $error)
            {
                parent::__construct('proxy.dsql.us-east-1.on.aws', 'us-east-1', 'postgres', token: 'unused');
            }

            protected function executeBatch(string $sql): int
            {
                ++$this->calls;
                $changed = min($this->rows, (int) substr($sql, 6));
                if ($changed > $this->limit) {
                    throw new DriverException($this->error);
                }
                $this->rows -= $changed;

                return $this->changed[] = $changed;
            }
        };
    }
}
