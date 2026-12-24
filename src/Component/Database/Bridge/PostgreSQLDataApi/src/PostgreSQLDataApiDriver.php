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

namespace WPPack\Component\Database\Bridge\PostgreSQLDataApi;

use AsyncAws\RdsDataService\RdsDataServiceClient;
use AsyncAws\RdsDataService\ValueObject\ColumnMetadata;
use AsyncAws\RdsDataService\ValueObject\Field;
use AsyncAws\RdsDataService\ValueObject\FieldMemberStringValue;
use AsyncAws\RdsDataService\ValueObject\SqlParameter;
use WPPack\Component\Database\Bridge\PostgreSQL\NulByte;
use WPPack\Component\Database\Bridge\PostgreSQL\PostgreSQLDriver;
use WPPack\Component\Database\Bridge\PostgreSQL\PostgreSQLPlatform;
use WPPack\Component\Database\Bridge\PostgreSQL\Translator\PostgreSQLQueryTranslator;
use WPPack\Component\Database\Bridge\PostgreSQL\ZeroDate;
use WPPack\Component\Database\Driver\AbstractDriver;
use WPPack\Component\Database\Driver\DataApiDriverTrait;
use WPPack\Component\Database\Platform\PlatformInterface;
use WPPack\Component\Database\Translator\QueryTranslatorInterface;

/**
 * Aurora PostgreSQL Data API driver.
 *
 * HTTP-based, stateless driver that talks to RDS Data API. It reuses
 * PostgreSQLPlatform / PostgreSQLQueryTranslator for SQL dialect parity
 * with the native PostgreSQL driver but does NOT extend PostgreSQLDriver —
 * there is no PgSql\Connection here, only an RdsDataServiceClient, so
 * getNativeConnection() returns the HTTP client rather than any legacy
 * database resource.
 *
 * DSN: pgsql+dataapi://cluster-arn/dbname?secret_arn=xxx&region=us-east-1
 *
 * ## Schema / search_path
 *
 * The RDS Data API `schema` request field is documented but reserved —
 * per AWS it is "currently not supported" and has no effect. Because
 * Data API is stateless HTTP (each ExecuteStatement is a fresh
 * session), a `SET search_path` in one call does NOT carry over to the
 * next. Workarounds:
 *   - Pin the search_path at the IAM secret / role level.
 *   - Use schema-qualified identifiers (`schema.table`).
 *   - Wrap per-request state in a transaction (`transactionId`) and
 *     issue `SET search_path` once as the first statement —
 *     `DataApiDriverTrait::$transactionId` carries across calls within
 *     a single BEGIN / COMMIT boundary, so the SET persists there.
 *
 * @see \WPPack\Component\Database\Driver\DataApiDriverTrait::$transactionId
 */
class PostgreSQLDataApiDriver extends AbstractDriver
{
    use DataApiDriverTrait {
        doExecuteStatement as private executeDataApiStatement;
        buildDataApiParameters as private buildParameters;
        fieldToPhp as private readField;
    }

    private ?PlatformInterface $platform = null;

    public function __construct(
        RdsDataServiceClient $client,
        string $resourceArn,
        #[\SensitiveParameter]
        string $secretArn,
        string $database,
    ) {
        $this->dataApiClient = $client;
        $this->resourceArn = $resourceArn;
        $this->secretArn = $secretArn;
        $this->dataApiDatabase = $database;
    }

    public function getName(): string
    {
        return 'pgsql+dataapi';
    }

    public function getPlatform(): PlatformInterface
    {
        return $this->platform ??= new PostgreSQLPlatform();
    }

    public function getQueryTranslator(): QueryTranslatorInterface
    {
        return new PostgreSQLQueryTranslator($this);
    }

    /**
     * Each call has a session of its own, so the generated ID comes with the
     * response: the translator has INSERT return it.
     */
    protected function doExecuteStatement(string $sql, array $params = []): int
    {
        if (!str_contains($sql, PostgreSQLDriver::INSERT_ID_COLUMN)) {
            return $this->executeDataApiStatement($sql, $params);
        }

        $result = $this->doExecuteQuery($sql, $params);
        $rows = $result->fetchAllAssociative();
        $this->generatedId = (int) ($rows[0][PostgreSQLDriver::INSERT_ID_COLUMN] ?? 0);

        return max(\count($rows), $result->rowCount());
    }

    /**
     * @param list<mixed> $params
     *
     * @return list<SqlParameter>
     */
    private function buildDataApiParameters(array $params): array
    {
        return $this->buildParameters(array_map(static fn(mixed $value): mixed => \is_string($value) ? NulByte::encode(ZeroDate::encode($value)) : $value, $params));
    }

    private function fieldToPhp(Field $field, ?ColumnMetadata $column = null): mixed
    {
        if (!$field instanceof FieldMemberStringValue) {
            return $this->readField($field);
        }

        return \in_array($column?->getTypeName(), ['date', 'timestamp', 'timestamptz'], true)
            ? ZeroDate::decode($field->getStringValue())
            : NulByte::decode($field->getStringValue());
    }
}
