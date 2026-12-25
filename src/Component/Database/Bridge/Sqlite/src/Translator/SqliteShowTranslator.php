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

namespace WPPack\Component\Database\Bridge\Sqlite\Translator;

use PhpMyAdmin\SqlParser\Lexer;
use PhpMyAdmin\SqlParser\TokenType;
use WPPack\Component\Database\Exception\UnsupportedFeatureException;

/**
 * Translates SHOW, DESCRIBE and the views of information_schema to queries of
 * sqlite_master and the pragma functions, with MySQL's column names and the
 * MySQL types that CREATE TABLE recorded in _mysql_data_types_cache.
 *
 * Indexes are created as "table__name", unique in the database, and their
 * MySQL name and the lengths of prefixed columns are recorded under the
 * table '#index' as {"name": ..., "sub": [...]}.
 *
 * @internal
 */
final class SqliteShowTranslator
{
    private const IDENTIFIER = '(?:`[^`]+`|"[^"]+"|[\w$]+)';

    /** Tables of the translator itself, and those of SQLite. */
    public const OWN_TABLES = "m.name NOT LIKE 'sqlite\\_%' ESCAPE '\\' AND m.name NOT IN ('_mysql_data_types_cache', '_wppack_locks')";

    /** @var array<string, string> */
    public const VARIABLES = [
        'sql_mode' => '',
        'character_set_client' => 'utf8mb4',
        'character_set_connection' => 'utf8mb4',
        'character_set_results' => 'utf8mb4',
        'character_set_database' => 'utf8mb4',
        'character_set_server' => 'utf8mb4',
        'collation_connection' => 'utf8mb4_unicode_ci',
        'collation_database' => 'utf8mb4_unicode_ci',
        'collation_server' => 'utf8mb4_unicode_ci',
        'max_allowed_packet' => '67108864',
        'wait_timeout' => '28800',
        'interactive_timeout' => '28800',
        'net_read_timeout' => '30',
        'net_write_timeout' => '60',
        'time_zone' => 'SYSTEM',
        'system_time_zone' => 'UTC',
        'hostname' => 'localhost',
        'port' => '3306',
        'version' => '10.0.0-wppack',
        'version_comment' => 'SQLite',
        'innodb_version' => '10.0.0',
        'lower_case_table_names' => '0',
        'autocommit' => '1',
        'foreign_key_checks' => '1',
        'unique_checks' => '1',
        'group_concat_max_len' => '1024',
        'max_connections' => '151',
        'tx_isolation' => 'SERIALIZABLE',
        'transaction_isolation' => 'SERIALIZABLE',
    ];

    /** The MySQL type of a column. */
    private const TYPE = "CASE WHEN c.mysql_type IN ('bool', 'boolean') THEN 'tinyint(1)' ELSE COALESCE(c.mysql_type, lower(p.type)) END";

    /** One row for each column of each table. */
    private const COLUMNS = <<<'SQL'
        SELECT m.name AS "Table", p.name AS "Field", %1$s AS "Type",
        CASE WHEN %1$s GLOB '*char*' OR %1$s GLOB '*text*' OR %1$s GLOB 'enum*' OR %1$s GLOB 'set*' THEN 'utf8mb4_unicode_ci' END AS "Collation",
        CASE WHEN p."notnull" OR p.pk > 0 THEN 'NO' ELSE 'YES' END AS "Null",
        CASE WHEN p.pk > 0 THEN 'PRI'
        WHEN EXISTS (SELECT 1 FROM pragma_index_list(m.name) il WHERE il."unique" AND il.origin <> 'pk'
        AND (SELECT COUNT(*) FROM pragma_index_info(il.name)) = 1 AND (SELECT ii.name FROM pragma_index_info(il.name) ii WHERE ii.seqno = 0) = p.name) THEN 'UNI'
        WHEN EXISTS (SELECT 1 FROM pragma_index_list(m.name) il WHERE il.origin <> 'pk'
        AND (SELECT ii.name FROM pragma_index_info(il.name) ii WHERE ii.seqno = 0) = p.name) THEN 'MUL'
        ELSE '' END AS "Key",
        CASE WHEN p.dflt_value IS NULL OR upper(p.dflt_value) = 'NULL' THEN NULL
        WHEN p.dflt_value GLOB '''*''' THEN replace(substr(p.dflt_value, 2, length(p.dflt_value) - 2), '''''', '''')
        WHEN p.dflt_value GLOB '"*"' THEN replace(substr(p.dflt_value, 2, length(p.dflt_value) - 2), '""', '"')
        WHEN upper(p.dflt_value) = 'TRUE' THEN '1' WHEN upper(p.dflt_value) = 'FALSE' THEN '0'
        ELSE p.dflt_value END AS "Default",
        CASE WHEN p.pk = 1 AND m.sql LIKE '%%AUTOINCREMENT%%' THEN 'auto_increment'
        WHEN EXISTS (SELECT 1 FROM sqlite_master t WHERE t.type = 'trigger' AND t.name = '__' || m.name || '_' || p.name || '_on_update__') THEN 'on update CURRENT_TIMESTAMP'
        ELSE '' END AS "Extra",
        'select,insert,update,references' AS "Privileges",
        COALESCE((SELECT k.mysql_type FROM _mysql_data_types_cache k WHERE k."table" = '#comment' AND k.column_or_index = m.name || char(10) || p.name), '') AS "Comment", p.cid + 1 AS ordinal
        FROM sqlite_master m JOIN pragma_table_info(m.name) p
        LEFT JOIN _mysql_data_types_cache c ON c."table" = m.name AND c.column_or_index = p.name
        WHERE m.type = 'table' AND %2$s
        SQL;

    /** One row for each column of each index, the primary key first. */
    private const INDEXES = <<<'SQL'
        SELECT m.name AS "Table", 0 AS "Non_unique", 'PRIMARY' AS "Key_name", p.pk AS "Seq_in_index", p.name AS "Column_name",
        'A' AS "Collation", 0 AS "Cardinality", NULL AS "Sub_part", NULL AS "Packed", '' AS "Null",
        'BTREE' AS "Index_type", '' AS "Comment", '' AS "Index_comment", 'YES' AS "Visible", NULL AS "Expression"
        FROM sqlite_master m JOIN pragma_table_info(m.name) p
        WHERE m.type = 'table' AND p.pk > 0 AND %1$s
        UNION ALL
        SELECT m.name, CASE WHEN il."unique" THEN 0 ELSE 1 END,
        COALESCE(json_extract(c.mysql_type, '$.name'),
        CASE WHEN il.name GLOB 'sqlite_autoindex_*' THEN (SELECT f.name FROM pragma_index_info(il.name) f WHERE f.seqno = 0)
        WHEN substr(il.name, 1, length(m.name) + 2) = m.name || '__' THEN substr(il.name, length(m.name) + 3) ELSE il.name END),
        ii.seqno + 1, ii.name, 'A', 0, json_extract(c.mysql_type, '$.sub[' || ii.seqno || ']'), NULL,
        CASE WHEN (SELECT t."notnull" FROM pragma_table_info(m.name) t WHERE t.name = ii.name) THEN '' ELSE 'YES' END,
        'BTREE', '', '', 'YES', NULL
        FROM sqlite_master m JOIN pragma_index_list(m.name) il JOIN pragma_index_info(il.name) ii
        LEFT JOIN _mysql_data_types_cache c ON c."table" = '#index' AND c.column_or_index = il.name
        WHERE m.type = 'table' AND il.origin <> 'pk' AND %1$s
        SQL;

    private const TABLE_STATUS = <<<'SQL'
        SELECT m.name AS "Name", 'InnoDB' AS "Engine", 10 AS "Version", 'Dynamic' AS "Row_format", 0 AS "Rows", 0 AS "Avg_row_length",
        0 AS "Data_length", 0 AS "Max_data_length", 0 AS "Index_length", 0 AS "Data_free", _WPPACK_NEXT_ID(m.name, m.sql) AS "Auto_increment",
        (SELECT k.mysql_type FROM _mysql_data_types_cache k WHERE k."table" = '#created' AND k.column_or_index = m.name || char(10)) AS "Create_time", NULL AS "Update_time", NULL AS "Check_time", 'utf8mb4_unicode_ci' AS "Collation",
        NULL AS "Checksum", '' AS "Create_options",
        COALESCE((SELECT k.mysql_type FROM _mysql_data_types_cache k WHERE k."table" = '#comment' AND k.column_or_index = m.name || char(10)), '') AS "Comment"
        FROM sqlite_master m WHERE m.type = 'table' AND %s
        SQL;

    private const CHECKS = <<<'SQL'
        SELECT m.name AS table_name, f.value ->> '$.name' AS name, f.value ->> '$.clause' AS clause
        FROM sqlite_master m JOIN json_each(_WPPACK_CONSTRAINTS(m.sql)) f WHERE m.type = 'table' AND f.value ->> '$.type' = 'CHECK' AND %s
        SQL;

    /** Those that a table may be said to have: ID, whether it is the default, sort length, padding. */
    private const COLLATIONS = "(VALUES ('utf8mb4_0900_ai_ci', 255, 'Yes', 0, 'NO PAD'), ('utf8mb4_bin', 46, '', 1, 'PAD SPACE'), ('utf8mb4_general_ci', 45, '', 1, 'PAD SPACE'), "
        . "('utf8mb4_unicode_520_ci', 246, '', 8, 'PAD SPACE'), ('utf8mb4_unicode_ci', 224, '', 8, 'PAD SPACE'))";

    /** Foreign keys. */
    private const FOREIGN_KEYS = <<<'SQL'
        SELECT m.name AS table_name, f.value ->> '$.name' AS name, c.key + 1 AS position, c.value AS column_name,
        f.value ->> '$.table' AS referenced_table, json_extract(f.value, '$.referenced[' || c.key || ']') AS referenced_column,
        f.value ->> '$.on_update' AS on_update, f.value ->> '$.on_delete' AS on_delete
        FROM sqlite_master m JOIN json_each(_WPPACK_CONSTRAINTS(m.sql)) f JOIN json_each(f.value, '$.columns') c
        WHERE m.type = 'table' AND f.value ->> '$.type' = 'FOREIGN KEY' AND %s
        SQL;

    /** Views of MySQL's information_schema, by the columns plugins ask for. */
    private const INFORMATION_SCHEMA = [
        'TABLES' => [
            'TABLE_CATALOG' => "'def'", 'TABLE_SCHEMA' => "'main'", 'TABLE_NAME' => '"Name"', 'TABLE_TYPE' => "'BASE TABLE'",
            'ENGINE' => '"Engine"', 'VERSION' => '"Version"', 'ROW_FORMAT' => '"Row_format"', 'TABLE_ROWS' => '"Rows"',
            'AVG_ROW_LENGTH' => '"Avg_row_length"', 'DATA_LENGTH' => '"Data_length"', 'MAX_DATA_LENGTH' => '"Max_data_length"',
            'INDEX_LENGTH' => '"Index_length"', 'DATA_FREE' => '"Data_free"', 'AUTO_INCREMENT' => '"Auto_increment"',
            'CREATE_TIME' => '"Create_time"', 'UPDATE_TIME' => '"Update_time"', 'CHECK_TIME' => '"Check_time"',
            'TABLE_COLLATION' => '"Collation"', 'CHECKSUM' => '"Checksum"', 'CREATE_OPTIONS' => '"Create_options"', 'TABLE_COMMENT' => '"Comment"',
        ],
        'COLUMNS' => [
            'TABLE_CATALOG' => "'def'", 'TABLE_SCHEMA' => "'main'", 'TABLE_NAME' => '"Table"', 'COLUMN_NAME' => '"Field"',
            'ORDINAL_POSITION' => 'ordinal', 'COLUMN_DEFAULT' => '"Default"', 'IS_NULLABLE' => '"Null"',
            'DATA_TYPE' => "substr(\"Type\", 1, min(instr(\"Type\" || '(', '('), instr(\"Type\" || ' ', ' ')) - 1)",
            'CHARACTER_MAXIMUM_LENGTH' => self::TEXT_LENGTH,
            'CHARACTER_OCTET_LENGTH' => "CASE WHEN \"Type\" GLOB '*char(*' THEN 4 * " . self::TEXT_LENGTH . ' ELSE ' . self::TEXT_LENGTH . ' END',
            'NUMERIC_PRECISION' => "CASE WHEN \"Type\" GLOB 'decimal(*' THEN CAST(substr(\"Type\", 9) AS INTEGER) END",
            'NUMERIC_SCALE' => "CASE WHEN \"Type\" GLOB 'decimal(*,*' THEN CAST(substr(\"Type\", instr(\"Type\", ',') + 1) AS INTEGER) WHEN \"Type\" GLOB 'decimal*' THEN 0 END",
            'CHARACTER_SET_NAME' => "CASE WHEN \"Collation\" IS NOT NULL THEN 'utf8mb4' END", 'COLLATION_NAME' => '"Collation"',
            'COLUMN_TYPE' => '"Type"', 'COLUMN_KEY' => '"Key"', 'EXTRA' => '"Extra"', 'PRIVILEGES' => '"Privileges"', 'COLUMN_COMMENT' => '"Comment"',
        ],
        'STATISTICS' => [
            'TABLE_CATALOG' => "'def'", 'TABLE_SCHEMA' => "'main'", 'TABLE_NAME' => '"Table"', 'NON_UNIQUE' => '"Non_unique"',
            'INDEX_SCHEMA' => "'main'", 'INDEX_NAME' => '"Key_name"', 'SEQ_IN_INDEX' => '"Seq_in_index"', 'COLUMN_NAME' => '"Column_name"',
            'COLLATION' => '"Collation"', 'CARDINALITY' => '"Cardinality"', 'SUB_PART' => '"Sub_part"', 'PACKED' => '"Packed"', 'NULLABLE' => '"Null"',
            'INDEX_TYPE' => '"Index_type"', 'COMMENT' => '"Comment"', 'INDEX_COMMENT' => '"Index_comment"', 'IS_VISIBLE' => '"Visible"', 'EXPRESSION' => '"Expression"',
        ],
        'KEY_COLUMN_USAGE' => [
            'CONSTRAINT_CATALOG' => "'def'", 'CONSTRAINT_SCHEMA' => "'main'", 'CONSTRAINT_NAME' => 'name', 'TABLE_CATALOG' => "'def'",
            'TABLE_SCHEMA' => "'main'", 'TABLE_NAME' => 'table_name', 'COLUMN_NAME' => 'column_name', 'ORDINAL_POSITION' => 'position',
            'POSITION_IN_UNIQUE_CONSTRAINT' => 'CASE WHEN referenced_table IS NOT NULL THEN position END',
            'REFERENCED_TABLE_SCHEMA' => "CASE WHEN referenced_table IS NOT NULL THEN 'main' END", 'REFERENCED_TABLE_NAME' => 'referenced_table',
            'REFERENCED_COLUMN_NAME' => 'referenced_column',
        ],
        'TABLE_CONSTRAINTS' => [
            'CONSTRAINT_CATALOG' => "'def'", 'CONSTRAINT_SCHEMA' => "'main'", 'CONSTRAINT_NAME' => 'name',
            'TABLE_SCHEMA' => "'main'", 'TABLE_NAME' => 'table_name', 'CONSTRAINT_TYPE' => 'type', 'ENFORCED' => "'YES'",
        ],
        'REFERENTIAL_CONSTRAINTS' => [
            'CONSTRAINT_CATALOG' => "'def'", 'CONSTRAINT_SCHEMA' => "'main'", 'CONSTRAINT_NAME' => 'name',
            'UNIQUE_CONSTRAINT_CATALOG' => "'def'", 'UNIQUE_CONSTRAINT_SCHEMA' => "'main'", 'UNIQUE_CONSTRAINT_NAME' => "'PRIMARY'",
            'MATCH_OPTION' => "'NONE'", 'UPDATE_RULE' => 'on_update', 'DELETE_RULE' => 'on_delete',
            'TABLE_NAME' => 'table_name', 'REFERENCED_TABLE_NAME' => 'referenced_table',
        ],
        'VIEWS' => [
            'TABLE_CATALOG' => "'def'", 'TABLE_SCHEMA' => "'main'", 'TABLE_NAME' => 'm.name',
            'VIEW_DEFINITION' => "trim(substr(m.sql, instr(upper(m.sql), ' AS ') + 4))", 'CHECK_OPTION' => "'NONE'", 'IS_UPDATABLE' => "'NO'",
            'DEFINER' => "'root@localhost'", 'SECURITY_TYPE' => "'DEFINER'", 'CHARACTER_SET_CLIENT' => "'utf8mb4'", 'COLLATION_CONNECTION' => "'utf8mb4_unicode_ci'",
        ],
        'ENGINES' => [
            'ENGINE' => "'InnoDB'", 'SUPPORT' => "'DEFAULT'", 'COMMENT' => "''", 'TRANSACTIONS' => "'YES'", 'XA' => "'NO'", 'SAVEPOINTS' => "'YES'",
        ],
        'SCHEMATA' => [
            'CATALOG_NAME' => "'def'", 'SCHEMA_NAME' => 'column1', 'DEFAULT_CHARACTER_SET_NAME' => "'utf8mb4'", 'DEFAULT_COLLATION_NAME' => "'utf8mb4_unicode_ci'",
            'SQL_PATH' => 'NULL', 'DEFAULT_ENCRYPTION' => "'NO'",
        ],
        'CHARACTER_SETS' => [
            'CHARACTER_SET_NAME' => "'utf8mb4'", 'DEFAULT_COLLATE_NAME' => "'utf8mb4_unicode_ci'", 'DESCRIPTION' => "'UTF-8 Unicode'", 'MAXLEN' => '4',
        ],
        'COLLATIONS' => [
            'COLLATION_NAME' => 'column1', 'CHARACTER_SET_NAME' => "'utf8mb4'", 'ID' => 'column2', 'IS_DEFAULT' => 'column3', 'IS_COMPILED' => "'Yes'",
            'SORTLEN' => 'column4', 'PAD_ATTRIBUTE' => 'column5',
        ],
        'CHECK_CONSTRAINTS' => [
            'CONSTRAINT_CATALOG' => "'def'", 'CONSTRAINT_SCHEMA' => "'main'", 'CONSTRAINT_NAME' => 'name', 'CHECK_CLAUSE' => 'clause',
        ],
        'COLLATION_CHARACTER_SET_APPLICABILITY' => ['COLLATION_NAME' => 'column1', 'CHARACTER_SET_NAME' => "'utf8mb4'"],
        'PROCESSLIST' => [
            'ID' => 'CONNECTION_ID()', 'USER' => "'root'", 'HOST' => "'localhost'", 'DB' => "'main'", 'COMMAND' => "'Query'",
            'TIME' => '0', 'STATE' => "'executing'", 'INFO' => 'NULL',
        ],
        'USER_PRIVILEGES' => [
            'GRANTEE' => "'''root''@''localhost'''", 'TABLE_CATALOG' => "'def'", 'PRIVILEGE_TYPE' => 'column1', 'IS_GRANTABLE' => "'YES'",
        ],
    ];

    /** The number of characters a text column takes. */
    private const TEXT_LENGTH = "CASE WHEN \"Type\" GLOB '*char(*' THEN CAST(substr(\"Type\", instr(\"Type\", '(') + 1) AS INTEGER)
        WHEN \"Type\" = 'tinytext' THEN 255 WHEN \"Type\" = 'text' THEN 65535 WHEN \"Type\" = 'mediumtext' THEN 16777215
        WHEN \"Type\" = 'longtext' THEN 4294967295 END";

    /**
     * A query with the columns and rows of a view of MySQL's
     * information_schema, where the schema is the database 'main'.
     *
     * @return string|null null for a view that is not provided
     */
    public static function informationSchema(string $view): ?string
    {
        $view = strtoupper($view);
        $constraints = 'SELECT "Table" AS table_name, "Key_name" AS name, "Seq_in_index" AS position, "Column_name" AS column_name,'
            . ' NULL AS referenced_table, NULL AS referenced_column, CASE WHEN "Key_name" = \'PRIMARY\' THEN \'PRIMARY KEY\' ELSE \'UNIQUE\' END AS type'
            . ' FROM (' . \sprintf(self::INDEXES, self::OWN_TABLES) . ') WHERE "Non_unique" = 0'
            . ' UNION ALL SELECT table_name, name, position, column_name, referenced_table, referenced_column, \'FOREIGN KEY\''
            . ' FROM (' . \sprintf(self::FOREIGN_KEYS, self::OWN_TABLES) . ')';
        $source = match ($view) {
            'TABLES' => '(' . \sprintf(self::TABLE_STATUS, self::OWN_TABLES) . ')',
            'COLUMNS' => '(' . \sprintf(self::COLUMNS, self::TYPE, self::OWN_TABLES) . ')',
            'STATISTICS' => '(' . \sprintf(self::INDEXES, self::OWN_TABLES) . ')',
            'KEY_COLUMN_USAGE' => '(' . $constraints . ')',
            'TABLE_CONSTRAINTS' => '(SELECT DISTINCT table_name, name, type FROM (' . $constraints . ') UNION ALL SELECT table_name, name, \'CHECK\' FROM (' . \sprintf(self::CHECKS, self::OWN_TABLES) . '))',
            'REFERENTIAL_CONSTRAINTS' => '(SELECT DISTINCT table_name, name, referenced_table, on_update, on_delete FROM (' . \sprintf(self::FOREIGN_KEYS, self::OWN_TABLES) . '))',
            'VIEWS' => "sqlite_master m WHERE m.type = 'view'",
            'ENGINES', 'CHARACTER_SETS' => '(SELECT 1)',
            'SCHEMATA' => "(VALUES ('information_schema'), ('main'))",
            'COLLATIONS', 'COLLATION_CHARACTER_SET_APPLICABILITY' => self::COLLATIONS,
            'CHECK_CONSTRAINTS' => '(' . \sprintf(self::CHECKS, self::OWN_TABLES) . ')',
            // This connection.
            'PROCESSLIST' => '(SELECT 1)',
            'USER_PRIVILEGES' => "(VALUES ('SELECT'), ('INSERT'), ('UPDATE'), ('DELETE'), ('CREATE'), ('DROP'), ('INDEX'), ('ALTER'), ('CREATE TEMPORARY TABLES'), ('LOCK TABLES'), ('CREATE VIEW'), ('SHOW VIEW'), ('TRIGGER'))",
            default => null,
        };
        if ($source === null) {
            return null;
        }

        $columns = [];
        foreach (self::INFORMATION_SCHEMA[$view] as $name => $expression) {
            $columns[] = \sprintf('%s AS "%s"', $expression, $name);
        }

        return 'SELECT ' . implode(', ', $columns) . ' FROM ' . $source;
    }

    /**
     * @return list<string>|null null when $sql is not a statement this class handles
     */
    public function translate(string $sql): ?array
    {
        $sql = rtrim(trim($sql), "; \t\r\n");
        $id = self::IDENTIFIER;

        if (preg_match('/^SELECT\s+@@/i', $sql) && ($variables = $this->systemVariables($sql)) !== null) {
            return [$variables];
        }

        if (preg_match("/^(?:DESCRIBE|DESC|EXPLAIN)\s+(?:$id\s*\.\s*)?($id)(?:\s+(.+))?$/i", $sql, $m)
            && !preg_match('/^(?:SELECT|INSERT|UPDATE|DELETE|REPLACE|WITH|ANALYZE|FORMAT|EXTENDED|QUERY)$/i', $m[1])) {
            $condition = isset($m[2]) ? "LIKE '" . str_replace("'", "''", trim($m[2], '`"\'')) . "'" : '';

            return [$this->columns($sql, $m[1], $condition, false)];
        }

        if (!preg_match('/^SHOW\s/i', $sql)) {
            return null;
        }

        if (preg_match("/^SHOW\s+(?:EXTENDED\s+)?(FULL\s+)?(?:COLUMNS|FIELDS)\s+(?:FROM|IN)\s+(?:$id\s*\.\s*)?($id)(?:\s+(?:FROM|IN)\s+$id)?(?:\s+((?:LIKE|WHERE)\b.+))?$/is", $sql, $m)) {
            return [$this->columns($sql, $m[2], $m[3] ?? '', $m[1] !== '')];
        }

        if (preg_match("/^SHOW\s+(?:EXTENDED\s+)?(?:INDEX|INDEXES|KEYS)\s+(?:FROM|IN)\s+(?:$id\s*\.\s*)?($id)(?:\s+(?:FROM|IN)\s+$id)?(?:\s+(WHERE\b.+))?$/is", $sql, $m)) {
            $query = \sprintf(self::INDEXES, $this->forTable($m[1]));
            $names = ['Table', 'Non_unique', 'Key_name', 'Seq_in_index', 'Column_name', 'Collation', 'Cardinality', 'Sub_part', 'Packed', 'Null', 'Index_type', 'Comment', 'Index_comment', 'Visible', 'Expression'];

            return [$this->filter($sql, $query, $names, $m[2] ?? '', 'Key_name') . " ORDER BY \"Key_name\" <> 'PRIMARY', \"Key_name\", \"Seq_in_index\""];
        }

        if (preg_match("/^SHOW\s+(?:EXTENDED\s+)?(FULL\s+)?TABLES(?:\s+(?:FROM|IN)\s+$id)?(?:\s+((?:LIKE|WHERE)\b.+))?$/is", $sql, $m)) {
            $full = ($m[1] ?? '') !== '';
            $condition = (string) preg_replace('/\bTables_in_[\w$]+|`Tables_in_[^`]+`/i', 'name', $m[2] ?? '');
            $query = $this->filter(
                $sql,
                "SELECT m.name AS name, CASE m.type WHEN 'view' THEN 'VIEW' ELSE 'BASE TABLE' END AS \"Table_type\" FROM sqlite_master m WHERE m.type IN ('table', 'view') AND " . self::OWN_TABLES,
                ['name', 'Table_type'],
                $condition,
                'name',
            );

            return [($full ? $query : 'SELECT name FROM (' . $query . ')') . ' ORDER BY name'];
        }

        if (preg_match("/^SHOW\s+TABLE\s+STATUS(?:\s+(?:FROM|IN)\s+$id)?(?:\s+((?:LIKE|WHERE)\b.+))?$/is", $sql, $m)) {
            $names = ['Name', 'Engine', 'Version', 'Row_format', 'Rows', 'Avg_row_length', 'Data_length', 'Max_data_length', 'Index_length', 'Data_free', 'Auto_increment', 'Create_time', 'Update_time', 'Check_time', 'Collation', 'Checksum', 'Create_options', 'Comment'];

            return [$this->filter($sql, \sprintf(self::TABLE_STATUS, self::OWN_TABLES), $names, $m[1] ?? '', 'Name') . ' ORDER BY "Name"'];
        }

        if (preg_match("/^SHOW\s+CREATE\s+TABLE\s+(?:$id\s*\.\s*)?($id)$/i", $sql, $m)) {
            return [$this->createTable($m[1])];
        }

        if (preg_match('/^SHOW\s+(?:GLOBAL\s+|SESSION\s+)?VARIABLES(?:\s+((?:LIKE|WHERE)\b.+))?$/is', $sql, $m)) {
            $rows = [];
            foreach (self::VARIABLES as $name => $value) {
                $rows[] = \sprintf('SELECT %s AS "Variable_name", %s AS "Value"', $this->literal($name), $this->literal($value));
            }

            return [$this->filter($sql, implode(' UNION ALL ', $rows), ['Variable_name', 'Value'], $m[1] ?? '', 'Variable_name')];
        }

        // Plugins wait while the server is busy: no more than one thread is said to run.
        if (preg_match('/^SHOW\s+(?:GLOBAL\s+|SESSION\s+)?STATUS(?:\s+((?:LIKE|WHERE)\b.+))?$/is', $sql, $m)) {
            $query = 'SELECT \'Threads_running\' AS "Variable_name", \'1\' AS "Value" UNION ALL SELECT \'Threads_connected\', \'1\'';

            return [$this->filter($sql, $query, ['Variable_name', 'Value'], $m[1] ?? '', 'Variable_name')];
        }

        if (preg_match('/^SHOW\s+COLLATION(?:\s+((?:LIKE|WHERE)\b.+))?$/is', $sql, $m)) {
            $names = ['Collation', 'Charset', 'Id', 'Default', 'Compiled', 'Sortlen', 'Pad_attribute'];
            $query = 'SELECT column1 AS "Collation", \'utf8mb4\' AS "Charset", column2 AS "Id", column3 AS "Default", \'Yes\' AS "Compiled", column4 AS "Sortlen", column5 AS "Pad_attribute" FROM ' . self::COLLATIONS;

            return [$this->filter($sql, $query, $names, $m[1] ?? '', 'Collation')];
        }

        if (preg_match('/^SHOW\s+(?:DATABASES|SCHEMAS)(?:\s+((?:LIKE|WHERE)\b.+))?$/is', $sql, $m)) {
            return [$this->filter($sql, "SELECT column1 AS \"Database\" FROM (VALUES ('information_schema'), ('main'))", ['Database'], $m[1] ?? '', 'Database')];
        }

        return match (true) {
            preg_match('/^SHOW\s+(?:CHARACTER\s+SET|CHARSET)\b/i', $sql) === 1
                => ["SELECT 'utf8mb4' AS \"Charset\", 'UTF-8 Unicode' AS \"Description\", 'utf8mb4_unicode_ci' AS \"Default collation\", 4 AS \"Maxlen\""],
            preg_match('/^SHOW\s+GRANTS\b/i', $sql) === 1
                => ["SELECT 'GRANT ALL PRIVILEGES ON *.* TO ''root''@''localhost''' AS \"Grants for root@localhost\""],
            preg_match('/^SHOW\s+CREATE\s+(?:PROCEDURE|FUNCTION)\b/i', $sql) === 1
                => ['SELECT \'\' AS "Procedure", \'\' AS "Create Procedure" WHERE 0'],
            preg_match('/^SHOW\s+COUNT\s*\(\s*\*\s*\)\s+(WARNINGS|ERRORS)$/i', $sql, $m) === 1
                => [\sprintf('SELECT 0 AS "@@session.%s"', strtolower($m[1]) === 'errors' ? 'error_count' : 'warning_count')],
            preg_match('/^SHOW\s+(?:FULL\s+)?PROCESSLIST$/i', $sql) === 1
                => ['SELECT CONNECTION_ID() AS "Id", \'root\' AS "User", \'localhost\' AS "Host", \'main\' AS "db", \'Query\' AS "Command", 0 AS "Time", \'executing\' AS "State", NULL AS "Info"'],
            preg_match('/^SHOW\s+(?:STORAGE\s+)?ENGINES$/i', $sql) === 1
                => ["SELECT 'InnoDB' AS \"Engine\", 'DEFAULT' AS \"Support\", '' AS \"Comment\", 'YES' AS \"Transactions\", 'NO' AS \"XA\", 'YES' AS \"Savepoints\""],
            // The triggers the translator makes for ON UPDATE CURRENT_TIMESTAMP are not MySQL's.
            preg_match('/^SHOW\s+TRIGGERS\b/i', $sql) === 1
                => ['SELECT \'\' AS "Trigger", \'\' AS "Event", \'\' AS "Table", \'\' AS "Statement", \'\' AS "Timing" WHERE 0'],
            preg_match('/^SHOW\s+(?:PROCEDURE|FUNCTION)\s+STATUS\b/i', $sql) === 1
                => ['SELECT \'\' AS "Db", \'\' AS "Name", \'\' AS "Type" WHERE 0'],
            preg_match('/^SHOW\s+(?:WARNINGS|ERRORS)\b/i', $sql) === 1
                => ['SELECT \'\' AS "Level", 0 AS "Code", \'\' AS "Message" WHERE 0'],
            preg_match('/^SHOW\s+(?:MASTER|BINARY|SLAVE|REPLICA)\b/i', $sql) === 1
                => ['SELECT \'\' AS "File", 0 AS "Position" WHERE 0'],
            default => null,
        };
    }

    /**
     * The value of a system variable, as a literal.
     */
    public static function variable(string $name): string
    {
        return "'" . str_replace("'", "''", self::VARIABLES[strtolower($name)] ?? '') . "'";
    }

    private function columns(string $sql, string $table, string $condition, bool $full): string
    {
        $names = $full
            ? ['Field', 'Type', 'Collation', 'Null', 'Key', 'Default', 'Extra', 'Privileges', 'Comment']
            : ['Field', 'Type', 'Null', 'Key', 'Default', 'Extra'];

        return \sprintf(
            'SELECT %s FROM (%s) ORDER BY ordinal',
            implode(', ', array_map(static fn(string $name): string => '"' . $name . '"', $names)),
            $this->filter($sql, \sprintf(self::COLUMNS, self::TYPE, $this->forTable($table)), [...$names, 'ordinal'], $condition, 'Field'),
        );
    }

    private function forTable(string $table): string
    {
        return 'm.name = ' . $this->literal($this->unquote($table)) . ' COLLATE NOCASE';
    }

    /**
     * Applies LIKE or WHERE to a query.
     *
     * @param list<string> $names the columns a condition may refer to
     */
    private function filter(string $sql, string $query, array $names, string $condition, string $likeColumn): string
    {
        if ($condition === '') {
            return 'SELECT * FROM (' . $query . ')';
        }

        $isLike = preg_match('/^LIKE\b/i', $condition) === 1;
        $columns = array_combine(array_map(strtolower(...), $names), $names);
        $where = $isLike ? '"' . $likeColumn . '" LIKE ' : '';
        $previous = $isLike ? 'LIKE' : '';
        $tokens = array_values(array_filter(
            (new Lexer((string) preg_replace('/^(?:LIKE|WHERE)\s+/i', '', $condition)))->list->tokens,
            static fn($token): bool => $token->type !== TokenType::Delimiter && $token->type !== TokenType::Comment,
        ));

        foreach ($tokens as $i => $token) {
            if ($token->type === TokenType::Whitespace) {
                $where .= ' ';

                continue;
            }

            $text = $token->type === TokenType::Symbol && $token->token !== '?' ? $this->unquote($token->token) : $token->token;
            $column = $columns[strtolower($text)] ?? null;

            $where .= match (true) {
                $token->type === TokenType::String => $this->literal((string) $token->value),
                // NULL is a column of these results as well as a keyword.
                $column !== null && !\in_array($previous, ['IS', 'NOT', 'IS NOT'], true) => '"' . $column . '"',
                $token->type === TokenType::Number, $token->type === TokenType::Operator, $text === '?',
                \in_array($token->keyword, ['AND', 'OR', 'NOT', 'IN', 'IS', 'NULL', 'NOT NULL', 'IS NOT', 'BETWEEN', 'LIKE', 'ESCAPE'], true) => $token->token,
                \in_array(strtoupper($text), ['REGEXP', 'RLIKE'], true) => 'REGEXP',
                default => throw new UnsupportedFeatureException($sql, 'sqlite', [\sprintf('"%s" is not a column of the result of this SHOW statement.', $text)]),
            };

            // MySQL escapes with a backslash, unless it is told otherwise.
            if ($previous === 'LIKE' && ($token->type === TokenType::String || $text === '?')) {
                $next = null;
                foreach (\array_slice($tokens, $i + 1) as $after) {
                    if ($after->type !== TokenType::Whitespace) {
                        $next = $after;
                        break;
                    }
                }
                if ($next?->keyword !== 'ESCAPE') {
                    $where .= " ESCAPE '\\'";
                }
            }
            $previous = (string) $token->keyword;
        }

        return 'SELECT * FROM (' . $query . ') WHERE ' . trim($where);
    }

    private function createTable(string $table): string
    {
        $where = $this->forTable($table);

        return \sprintf(
            <<<'SQL'
                SELECT "Table", 'CREATE TABLE `' || "Table" || '` (' || char(10) || group_concat('  ' || line, ',' || char(10)) || char(10)
                || ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' AS "Create Table" FROM (
                SELECT "Table", 1 AS part, ordinal AS position, '' AS name, '`' || "Field" || '` ' || "Type" || CASE WHEN "Null" = 'NO' THEN ' NOT NULL' ELSE '' END
                || CASE WHEN "Default" IS NULL THEN CASE WHEN "Null" = 'YES' THEN ' DEFAULT NULL' ELSE '' END
                WHEN upper("Default") IN ('CURRENT_TIMESTAMP', 'CURRENT_TIMESTAMP()', 'NOW()') THEN ' DEFAULT CURRENT_TIMESTAMP'
                ELSE ' DEFAULT ''' || replace("Default", '''', '''''') || '''' END
                || CASE WHEN "Extra" = 'auto_increment' THEN ' AUTO_INCREMENT' WHEN "Extra" <> '' THEN ' ' || "Extra" ELSE '' END
                || CASE WHEN "Comment" <> '' THEN ' COMMENT ''' || replace("Comment", '''', '''''') || '''' ELSE '' END AS line
                FROM (%1$s)
                UNION ALL
                SELECT "Table", CASE WHEN "Key_name" = 'PRIMARY' THEN 2 ELSE 3 END, 0, "Key_name",
                CASE WHEN "Key_name" = 'PRIMARY' THEN 'PRIMARY KEY' WHEN min("Non_unique") = 0 THEN 'UNIQUE KEY `' || "Key_name" || '`' ELSE 'KEY `' || "Key_name" || '`' END
                || ' (' || group_concat('`' || "Column_name" || '`' || COALESCE('(' || "Sub_part" || ')', ''), ',') || ')'
                FROM (SELECT * FROM (%2$s) ORDER BY "Seq_in_index") GROUP BY "Table", "Key_name"
                UNION ALL
                SELECT table_name, 4, 0, name, 'CONSTRAINT `' || name || '` FOREIGN KEY (' || group_concat('`' || column_name || '`', ', ') || ') REFERENCES `' || referenced_table || '` ('
                || group_concat('`' || referenced_column || '`', ', ') || ')' || CASE WHEN on_delete <> 'NO ACTION' THEN ' ON DELETE ' || on_delete ELSE '' END || CASE WHEN on_update <> 'NO ACTION' THEN ' ON UPDATE ' || on_update ELSE '' END
                FROM (%3$s) GROUP BY table_name, name
                UNION ALL
                SELECT table_name, 5, 0, name, 'CONSTRAINT `' || name || '` CHECK (' || clause || ')' FROM (%4$s)
                ORDER BY part, position, name
                ) GROUP BY "Table"
                SQL,
            \sprintf(self::COLUMNS, self::TYPE, $where),
            \sprintf(self::INDEXES, $where),
            \sprintf(self::FOREIGN_KEYS, $where),
            \sprintf(self::CHECKS, $where),
        );
    }

    /**
     * A plain list of system variables, or null for other queries with them,
     * which the query translator takes.
     */
    private function systemVariables(string $sql): ?string
    {
        $columns = [];
        foreach (\WPPack\Component\Database\Translator\StatementSplitter::list((string) preg_replace('/^SELECT\s+/i', '', $sql)) as $item) {
            if (!preg_match('/^(@@(?:(?:SESSION|GLOBAL|LOCAL)\s*\.\s*)?(\w+))(?:\s+(?:AS\s+)?[`"\']?(\w+)[`"\']?)?(?:\s+LIMIT\s+\d+)?$/i', $item, $m)) {
                return null;
            }

            $columns[] = \sprintf('%s AS "%s"', self::variable($m[2]), str_replace('"', '""', ($m[3] ?? '') !== '' ? $m[3] : $m[1]));
        }

        return 'SELECT ' . implode(', ', $columns);
    }

    private function unquote(string $identifier): string
    {
        return trim($identifier, '`"');
    }

    private function literal(string $value): string
    {
        return "'" . str_replace("'", "''", $value) . "'";
    }
}
