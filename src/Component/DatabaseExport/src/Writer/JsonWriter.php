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

namespace WPPack\Component\DatabaseExport\Writer;

use WPPack\Component\Database\Schema\TableSchema;
use WPPack\Component\DatabaseExport\ExportConfiguration;

/**
 * Writes database export in streaming JSON format.
 *
 * Output structure:
 * {
 *   "tables": {
 *     "table_name": {
 *       "columns": ["col1", "col2"],
 *       "rows": [[val1, val2], ...]
 *     }
 *   }
 * }
 */
final class JsonWriter implements ExportWriterInterface
{
    private bool $firstTable = true;
    private bool $firstRow = true;

    public function begin($stream, ExportConfiguration $config): void
    {
        $this->firstTable = true;

        fwrite($stream, '{"tables":{');
    }

    public function beginTable($stream, TableSchema $schema): void
    {
        $this->firstRow = true;

        if (!$this->firstTable) {
            fwrite($stream, ',');
        }

        $this->firstTable = false;

        $columnNames = array_map(fn($col) => $col->name, $schema->columns);
        $columnsJson = json_encode($columnNames, \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);
        $nameJson = json_encode($schema->name, \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);

        fwrite($stream, $nameJson . ':{"columns":' . $columnsJson . ',"rows":[');
    }

    public function writeRows($stream, TableSchema $schema, array $rows): void
    {
        foreach ($rows as $row) {
            if (!$this->firstRow) {
                fwrite($stream, ',');
            }

            $this->firstRow = false;

            $values = [];

            foreach ($schema->columns as $column) {
                $value = $row[$column->name] ?? null;

                if ($value === null) {
                    $values[] = 'null';
                } elseif ($column->isBinary) {
                    $values[] = $this->encode(base64_encode((string) $value));
                } elseif ($column->isNumeric) {
                    $values[] = $this->encodeNumber($value);
                } else {
                    $values[] = $this->encode((string) $value);
                }
            }

            fwrite($stream, '[' . implode(',', $values) . ']');
        }
    }

    public function endTable($stream, TableSchema $schema): void
    {
        fwrite($stream, ']}');
    }

    public function end($stream): void
    {
        fwrite($stream, '}}');
    }

    /**
     * Drivers return decimals and large integers as strings. Their digits are
     * written unchanged: int and float cannot hold all of them.
     */
    private function encodeNumber(mixed $value): string
    {
        if (!\is_string($value)) {
            return $this->encode($value);
        }

        // JSON has no leading zeros (ZEROFILL columns)
        $number = (string) preg_replace('/^(-?)0+(?=\d)/', '$1', $value);

        return preg_match('/^-?\d+(\.\d+)?([eE][+-]?\d+)?$/D', $number) === 1 ? $number : $this->encode($value);
    }

    private function encode(mixed $value): string
    {
        return json_encode($value, \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);
    }
}
