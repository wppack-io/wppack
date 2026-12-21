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

namespace WPPack\Component\Database\Bridge\MySQLDataApi\Tests;

use AsyncAws\RdsDataService\RdsDataServiceClient;
use AsyncAws\RdsDataService\Result\BeginTransactionResponse;
use AsyncAws\RdsDataService\Result\RollbackTransactionResponse;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Database\Bridge\MySQLDataApi\MySQLDataApiDriver;
use WPPack\Component\Database\Exception\DriverTimeoutException;

final class MySQLDataApiTransactionTest extends TestCase
{
    #[Test]
    public function aCommitThatTimesOutRollsTheTransactionBackAndReportsTheTimeout(): void
    {
        $begun = $this->createMock(BeginTransactionResponse::class);
        $begun->method('getTransactionId')->willReturn('tx-1');
        $rolledBack = $this->createMock(RollbackTransactionResponse::class);

        $client = $this->createMock(RdsDataServiceClient::class);
        $client->method('beginTransaction')->willReturn($begun);
        $client->expects(self::once())->method('commitTransaction')
            ->willThrowException(new \RuntimeException('Request timed out'));
        $client->expects(self::once())->method('rollbackTransaction')
            ->with(self::callback(static fn($request): bool => $request->getTransactionId() === 'tx-1'))
            ->willReturn($rolledBack);

        $driver = new MySQLDataApiDriver($client, 'arn:cluster', 'arn:secret', 'wp');
        $driver->beginTransaction();

        try {
            $driver->commit();
            self::fail('The commit did not fail.');
        } catch (DriverTimeoutException) {
        }

        self::assertFalse($driver->inTransaction());
    }
}
