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

use AsyncAws\RdsDataService\Enum\TypeHint;
use AsyncAws\RdsDataService\RdsDataServiceClient;
use AsyncAws\RdsDataService\ValueObject\ColumnMetadata;
use AsyncAws\RdsDataService\ValueObject\Field;
use AsyncAws\RdsDataService\ValueObject\FieldMemberStringValue;
use AsyncAws\RdsDataService\ValueObject\SqlParameter;
use WPPack\Component\Database\Bridge\PostgreSQL\NulByte;
use WPPack\Component\Database\Bridge\PostgreSQL\NumericText;
use WPPack\Component\Database\Bridge\PostgreSQL\ParameterTypes;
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
        buildDataApiRequest as private buildRequest;
        buildDataApiParameters as private buildParameters;
        fieldToPhp as private readField;
    }

    private ?PlatformInterface $platform = null;
    private readonly ParameterTypes $parameterTypes;

    /** @var array<string, array<string, string>> types by table and column */
    private array $columnTypes = [];

    private bool $isReadingTypes = false;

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
        $this->parameterTypes = new ParameterTypes($this->columnTypes(...));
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
     * The Data API sends a string as text, where a native connection leaves
     * its type open for PostgreSQL to find: a date could not be written to a
     * timestamp column. A type hint tells what it is.
     *
     * @see https://docs.aws.amazon.com/rdsdataservice/latest/APIReference/API_SqlParameter.html
     *
     * @param list<mixed> $params
     *
     * @return array<string, mixed>
     */
    private function buildDataApiRequest(string $sql, array $params): array
    {
        if (!$this->isReadingTypes) {
            $params = array_values(NumericText::encodeParameters($sql, $params, $this->parameterTypes));
        }

        $request = $this->buildRequest($sql, $params);

        if (preg_match('/^\s*(?:CREATE|ALTER|DROP)\b/i', $sql)) {
            $this->columnTypes = [];
        }

        if ($params === [] || $this->isReadingTypes) {
            return $request;
        }

        foreach ($this->parameterTypes->of($sql) as $i => $type) {
            $value = $params[$i] ?? null;
            if (\is_scalar($value)) {
                $request['parameters'][$i] = $this->typedParameter('param' . ($i + 1), $value, $type) ?? $request['parameters'][$i];
            }
        }

        return $request;
    }

    /**
     * @return SqlParameter|null null for a value to be sent as it is, or one
     *                           that is not of the type, for the database to refuse
     */
    private function typedParameter(string $name, bool|int|float|string $value, string $type): ?SqlParameter
    {
        $text = ZeroDate::encode(\is_bool($value) ? (string) (int) $value : (string) $value);

        [$field, $hint] = match (true) {
            str_starts_with($type, 'timestamp') && preg_match('/^(\d{4}-\d\d-\d\d)( \d\d:\d\d:\d\d(?:\.\d{1,3})?)?$/', $text, $m) === 1
                => [['stringValue' => $m[1] . ($m[2] ?? ' 00:00:00')], TypeHint::TIMESTAMP],
            $type === 'date' && preg_match('/^(\d{4}-\d\d-\d\d)(?: \d\d:\d\d:\d\d)?$/', $text, $m) === 1
                => [['stringValue' => $m[1]], TypeHint::DATE],
            str_starts_with($type, 'time') && preg_match('/^\d\d:\d\d:\d\d(?:\.\d{1,3})?$/', $text) === 1
                => [['stringValue' => $text], TypeHint::TIME],
            str_starts_with($type, 'numeric') && is_numeric($text) => [['stringValue' => $text], TypeHint::DECIMAL],
            str_starts_with($type, 'json') => [['stringValue' => $text], TypeHint::JSON],
            $type === 'uuid' => [['stringValue' => $text], TypeHint::UUID],
            \in_array($type, ['bigint', 'integer', 'smallint'], true) && filter_var($text, \FILTER_VALIDATE_INT) !== false
                => [['longValue' => (int) $text], null],
            \in_array($type, ['double precision', 'real'], true) && is_numeric($text) => [['doubleValue' => (float) $text], null],
            // A number is no text to PostgreSQL either
            !\is_string($value) && preg_match('/^(?:text|character|varchar|char)\b/', $type) === 1 => [['stringValue' => $text], null],
            default => [null, null],
        };

        return $field === null ? null : new SqlParameter(['name' => $name, 'value' => Field::create($field), 'typeHint' => $hint]);
    }

    /**
     * @return array<string, string>
     */
    private function columnTypes(string $table): array
    {
        if (isset($this->columnTypes[$table])) {
            return $this->columnTypes[$table];
        }

        $this->isReadingTypes = true;
        try {
            $rows = $this->doExecuteQuery('SELECT column_name AS name, data_type AS type FROM information_schema.columns WHERE table_name = ?', [$table])->fetchAllAssociative();
        } finally {
            $this->isReadingTypes = false;
        }

        $types = [];
        foreach ($rows as $row) {
            $types[(string) $row['name']] = (string) $row['type'];
        }

        // Not kept when empty: the table may be created later on
        return $types === [] ? [] : $this->columnTypes[$table] = $types;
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
