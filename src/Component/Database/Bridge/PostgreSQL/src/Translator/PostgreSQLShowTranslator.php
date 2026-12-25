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

namespace WPPack\Component\Database\Bridge\PostgreSQL\Translator;

use PhpMyAdmin\SqlParser\Lexer;
use PhpMyAdmin\SqlParser\TokenType;
use WPPack\Component\Database\Exception\UnsupportedFeatureException;
use WPPack\Component\Database\Translator\StatementSplitter;

/**
 * Translates SHOW and DESCRIBE to queries with the column names and the MySQL
 * types WordPress and dbDelta() expect. LIKE and WHERE are applied.
 */
final class PostgreSQLShowTranslator
{
    private const IDENTIFIER = '(?:`[^`]+`|"[^"]+"|[\w$]+)';

    private const VARIABLES = [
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
        'time_zone' => 'SYSTEM',
        'net_read_timeout' => '30',
        'net_write_timeout' => '60',
    ];

    /** One row for each column of a table, with the table's name to be filled in. */
    private const COLUMNS = <<<'SQL'
        SELECT t.relname::text AS "Table", a.attname::text AS "Field",
        CASE b.base WHEN 'character varying' THEN 'varchar' || COALESCE(b.length, '(255)') WHEN 'character' THEN 'char' || COALESCE(b.length, '(1)')
        WHEN 'smallint' THEN 'smallint(6)' WHEN 'integer' THEN 'int(11)' WHEN 'bigint' THEN 'bigint(20)'
        WHEN 'numeric' THEN 'decimal' || COALESCE(b.length, '') WHEN 'real' THEN 'float' WHEN 'double precision' THEN 'double'
        WHEN 'boolean' THEN 'tinyint(1)' WHEN 'text' THEN 'longtext' WHEN 'bytea' THEN 'longblob' WHEN 'jsonb' THEN 'json' WHEN 'uuid' THEN 'char(36)'
        WHEN 'timestamp without time zone' THEN 'datetime' || COALESCE(NULLIF(b.length, '(0)'), '')
        WHEN 'timestamp with time zone' THEN 'datetime' || COALESCE(NULLIF(b.length, '(0)'), '')
        WHEN 'time without time zone' THEN 'time' || COALESCE(NULLIF(b.length, '(0)'), '') ELSE b.base END AS "Type",
        CASE WHEN b.base IN ('character varying', 'character', 'text') THEN 'utf8mb4_unicode_ci' END AS "Collation",
        CASE WHEN a.attnotnull THEN 'NO' ELSE 'YES' END AS "Null",
        COALESCE((SELECT CASE WHEN bool_or(p.is_primary) THEN 'PRI' WHEN bool_or(i.indisunique AND i.indnkeyatts = 1) THEN 'UNI' ELSE 'MUL' END
        FROM pg_index i JOIN pg_class c ON c.oid = i.indexrelid
        CROSS JOIN LATERAL (SELECT i.indisprimary OR c.relname::text = t.relname::text || '_PRIMARY' AS is_primary) AS p
        WHERE i.indrelid = t.oid AND (i.indkey[0] = a.attnum OR (p.is_primary
        AND a.attnum IN (SELECT i.indkey[k.n - 1] FROM generate_series(1, i.indnkeyatts::int) AS k(n))))
        HAVING count(*) > 0), '') AS "Key",
        CASE WHEN a.attidentity <> '' OR b.expression LIKE 'nextval(%' OR a.attgenerated <> '' THEN NULL
        WHEN b.expression LIKE '''0001-01-01 00:00:00''%' THEN '0000-00-00 00:00:00' WHEN b.expression LIKE '''0001-01-01''%' THEN '0000-00-00'
        WHEN b.expression LIKE 'NULL::%' THEN NULL
        WHEN b.expression LIKE '''%' THEN replace(regexp_replace(b.expression, '^''(.*)''(::[^'']*){0,1}$', '\1'), '''''', '''')
        ELSE regexp_replace(b.expression, '::[a-z ]+(\([0-9,]+\)){0,1}$', '') END AS "Default",
        CASE WHEN a.attidentity <> '' OR b.expression LIKE 'nextval(%' THEN 'auto_increment' WHEN a.attgenerated <> '' THEN 'STORED GENERATED' ELSE '' END AS "Extra",
        'select,insert,update,references' AS "Privileges", COALESCE(col_description(t.oid, a.attnum), '') AS "Comment",
        a.attnum AS ordinal
        FROM pg_attribute a
        JOIN pg_class t ON t.oid = a.attrelid
        LEFT JOIN pg_attrdef d ON d.adrelid = a.attrelid AND d.adnum = a.attnum
        CROSS JOIN LATERAL (SELECT regexp_replace(format_type(a.atttypid, a.atttypmod), '\([0-9,]+\)', '') AS base,
        substring(format_type(a.atttypid, a.atttypmod) from '\([0-9,]+\)') AS length, pg_get_expr(d.adbin, d.adrelid) AS expression) AS b
        WHERE %s AND a.attnum > 0 AND NOT a.attisdropped
        SQL;

    /** Only key columns: the primary key of Aurora DSQL includes every other column as well. */
    private const INDEXES = <<<'SQL'
        SELECT t.relname::text AS "Table", CASE WHEN i.indisunique THEN 0 ELSE 1 END AS "Non_unique",
        CASE WHEN i.indisprimary THEN 'PRIMARY'
        WHEN starts_with(c.relname::text, t.relname::text || '_') THEN substr(c.relname::text, length(t.relname::text) + 2)
        ELSE c.relname::text END AS "Key_name",
        k.ord AS "Seq_in_index",
        COALESCE(a.attname::text, substring(pg_get_indexdef(i.indexrelid, k.ord, true) from '^encode\("{0,1}([^",]+)"{0,1}, ''hex'''), substring(pg_get_indexdef(i.indexrelid, k.ord, true) from '^"{0,1}left"{0,1}\("{0,1}([^",]+)"{0,1}, [0-9]+\)$')) AS "Column_name",
        'A' AS "Collation", 0 AS "Cardinality",
        substring(pg_get_indexdef(i.indexrelid, k.ord, true) from '^"{0,1}left"{0,1}\(.*, ([0-9]+)\)$') AS "Sub_part",
        NULL AS "Packed", CASE WHEN a.attnotnull THEN '' ELSE 'YES' END AS "Null",
        'BTREE' AS "Index_type", '' AS "Comment", '' AS "Index_comment", 'YES' AS "Visible",
        CASE WHEN a.attname IS NULL THEN pg_get_indexdef(i.indexrelid, k.ord, true) END AS "Expression"
        FROM pg_index i
        JOIN pg_class t ON t.oid = i.indrelid
        JOIN pg_class c ON c.oid = i.indexrelid
        CROSS JOIN LATERAL generate_series(1, i.indnkeyatts::int) AS k(ord)
        LEFT JOIN pg_attribute a ON a.attrelid = t.oid AND a.attnum = i.indkey[k.ord - 1]
        WHERE %s
        SQL;

    private const TABLES = <<<'SQL'
        SELECT table_name::text AS table_name, CASE table_type WHEN 'VIEW' THEN 'VIEW' ELSE 'BASE TABLE' END AS table_type
        FROM information_schema.tables WHERE table_schema = current_schema() AND NOT starts_with(table_name::text, '_wppack_')
        SQL;

    /** @internal */
    public const PROCESSES = "pg_stat_activity WHERE datname = current_database() AND backend_type = 'client backend'";

    /** @internal */
    public const DATA_LENGTH = 'COALESCE(pg_table_size(c.oid), 0)';

    /** @internal */
    public const INDEX_LENGTH = 'COALESCE(pg_indexes_size(c.oid), 0)';

    private const TABLE_STATUS = <<<'SQL'
        SELECT c.relname::text AS "Name", 'InnoDB' AS "Engine", 10 AS "Version", 'Dynamic' AS "Row_format",
        GREATEST(c.reltuples::bigint, 0) AS "Rows", 0 AS "Avg_row_length",
        SQL . ' ' . self::DATA_LENGTH . ' AS "Data_length", 0 AS "Max_data_length", ' . self::INDEX_LENGTH . ' AS "Index_length", ' . <<<'SQL'
        0 AS "Data_free", NULL AS "Auto_increment", NULL AS "Create_time", NULL AS "Update_time", NULL AS "Check_time",
        'utf8mb4_unicode_ci' AS "Collation", NULL AS "Checksum", '' AS "Create_options", COALESCE(obj_description(c.oid, 'pg_class'), '') AS "Comment"
        FROM pg_class c WHERE c.relkind IN ('r', 'p') AND c.relnamespace = (SELECT oid FROM pg_namespace WHERE nspname = current_schema()) AND NOT starts_with(c.relname::text, '_wppack_')
        SQL;

    /** Views of MySQL's information_schema, by the columns plugins ask for. */
    private const INFORMATION_SCHEMA = [
        'TABLES' => [
            'TABLE_CATALOG' => "'def'", 'TABLE_SCHEMA' => 'current_database()::text', 'TABLE_NAME' => '"Name"', 'TABLE_TYPE' => "'BASE TABLE'",
            'ENGINE' => '"Engine"', 'VERSION' => '"Version"', 'ROW_FORMAT' => '"Row_format"', 'TABLE_ROWS' => '"Rows"',
            'AVG_ROW_LENGTH' => '"Avg_row_length"', 'DATA_LENGTH' => '"Data_length"', 'MAX_DATA_LENGTH' => '"Max_data_length"',
            'INDEX_LENGTH' => '"Index_length"', 'DATA_FREE' => '"Data_free"', 'AUTO_INCREMENT' => '"Auto_increment"',
            'CREATE_TIME' => '"Create_time"', 'UPDATE_TIME' => '"Update_time"', 'CHECK_TIME' => '"Check_time"',
            'TABLE_COLLATION' => '"Collation"', 'CHECKSUM' => '"Checksum"', 'CREATE_OPTIONS' => '"Create_options"', 'TABLE_COMMENT' => '"Comment"',
        ],
        'COLUMNS' => [
            'TABLE_CATALOG' => "'def'", 'TABLE_SCHEMA' => 'current_database()::text', 'TABLE_NAME' => '"Table"', 'COLUMN_NAME' => '"Field"',
            'ORDINAL_POSITION' => 'ordinal', 'COLUMN_DEFAULT' => '"Default"', 'IS_NULLABLE' => '"Null"',
            'DATA_TYPE' => "substring(\"Type\" from '^[a-z]+')",
            'CHARACTER_MAXIMUM_LENGTH' => "CASE WHEN \"Type\" ~ 'char' THEN substring(\"Type\" from '[0-9]+')::bigint WHEN \"Type\" ~ 'text|blob' THEN 4294967295 END",
            'CHARACTER_OCTET_LENGTH' => "CASE WHEN \"Type\" ~ 'char' THEN substring(\"Type\" from '[0-9]+')::bigint * 4 WHEN \"Type\" ~ 'text|blob' THEN 4294967295 END",
            'NUMERIC_PRECISION' => "CASE WHEN \"Type\" ~ 'decimal' THEN substring(\"Type\" from '[0-9]+')::bigint END",
            'NUMERIC_SCALE' => "CASE WHEN \"Type\" ~ 'decimal' THEN substring(\"Type\" from ',([0-9]+)')::bigint END",
            'CHARACTER_SET_NAME' => "CASE WHEN \"Collation\" IS NOT NULL THEN 'utf8mb4' END", 'COLLATION_NAME' => '"Collation"',
            'COLUMN_TYPE' => '"Type"', 'COLUMN_KEY' => '"Key"', 'EXTRA' => '"Extra"', 'PRIVILEGES' => '"Privileges"', 'COLUMN_COMMENT' => '"Comment"',
        ],
        'STATISTICS' => [
            'TABLE_CATALOG' => "'def'", 'TABLE_SCHEMA' => 'current_database()::text', 'TABLE_NAME' => '"Table"', 'NON_UNIQUE' => '"Non_unique"',
            'INDEX_SCHEMA' => 'current_database()::text', 'INDEX_NAME' => '"Key_name"', 'SEQ_IN_INDEX' => '"Seq_in_index"', 'COLUMN_NAME' => '"Column_name"',
            'COLLATION' => '"Collation"', 'CARDINALITY' => '"Cardinality"', 'SUB_PART' => '"Sub_part"::bigint', 'PACKED' => '"Packed"', 'NULLABLE' => '"Null"',
            'INDEX_TYPE' => '"Index_type"', 'COMMENT' => '"Comment"', 'INDEX_COMMENT' => '"Index_comment"', 'IS_VISIBLE' => '"Visible"', 'EXPRESSION' => '"Expression"',
        ],
        'KEY_COLUMN_USAGE' => [
            'CONSTRAINT_SCHEMA' => 'current_database()::text', 'CONSTRAINT_NAME' => "CASE o.contype WHEN 'p' THEN 'PRIMARY' ELSE o.conname::text END",
            'TABLE_SCHEMA' => 'current_database()::text', 'TABLE_NAME' => 't.relname::text', 'COLUMN_NAME' => 'a.attname::text', 'ORDINAL_POSITION' => 'k.ord',
            'REFERENCED_TABLE_SCHEMA' => 'CASE WHEN f.oid IS NOT NULL THEN current_database()::text END', 'REFERENCED_TABLE_NAME' => 'f.relname::text',
            'REFERENCED_COLUMN_NAME' => 'b.attname::text',
        ],
        'TABLE_CONSTRAINTS' => [
            'CONSTRAINT_CATALOG' => "'def'", 'CONSTRAINT_SCHEMA' => 'current_database()::text', 'CONSTRAINT_NAME' => "CASE o.contype WHEN 'p' THEN 'PRIMARY' ELSE o.conname::text END",
            'TABLE_SCHEMA' => 'current_database()::text', 'TABLE_NAME' => 't.relname::text',
            'CONSTRAINT_TYPE' => "CASE o.contype WHEN 'p' THEN 'PRIMARY KEY' WHEN 'u' THEN 'UNIQUE' WHEN 'f' THEN 'FOREIGN KEY' ELSE 'CHECK' END",
        ],
        'REFERENTIAL_CONSTRAINTS' => [
            'CONSTRAINT_SCHEMA' => 'current_database()::text', 'CONSTRAINT_NAME' => 'o.conname::text', 'UPDATE_RULE' => self::RULE_OF_UPDATE, 'DELETE_RULE' => self::RULE_OF_DELETE,
            'TABLE_NAME' => 't.relname::text', 'REFERENCED_TABLE_NAME' => 'f.relname::text',
        ],
        'VIEWS' => [
            'TABLE_CATALOG' => "'def'", 'TABLE_SCHEMA' => 'current_database()::text', 'TABLE_NAME' => 'viewname::text', 'VIEW_DEFINITION' => 'definition',
        ],
        'ENGINES' => [
            'ENGINE' => "'InnoDB'", 'SUPPORT' => "'DEFAULT'", 'COMMENT' => "''", 'TRANSACTIONS' => "'YES'", 'XA' => "'NO'", 'SAVEPOINTS' => "'YES'",
        ],
        'COLLATION_CHARACTER_SET_APPLICABILITY' => ['COLLATION_NAME' => 'name', 'CHARACTER_SET_NAME' => "'utf8mb4'"],
        'PROCESSLIST' => [
            'ID' => 'pid::bigint', 'USER' => 'usename::text', 'HOST' => "COALESCE(HOST(client_addr), 'localhost')", 'DB' => 'datname::text',
            'COMMAND' => "CASE WHEN state = 'active' THEN 'Query' ELSE 'Sleep' END", 'TIME' => 'COALESCE(EXTRACT(EPOCH FROM now() - state_change)::bigint, 0)',
            'STATE' => "CASE WHEN state = 'active' THEN 'executing' ELSE '' END", 'INFO' => "CASE WHEN state = 'active' THEN query END",
        ],
        'USER_PRIVILEGES' => [
            'GRANTEE' => "'''' || current_user || ''''", 'TABLE_CATALOG' => "'def'", 'PRIVILEGE_TYPE' => 'privilege', 'IS_GRANTABLE' => "'NO'",
        ],
    ];

    private const RULE_OF_UPDATE = "CASE o.confupdtype WHEN 'c' THEN 'CASCADE' WHEN 'n' THEN 'SET NULL' WHEN 'r' THEN 'RESTRICT' ELSE 'NO ACTION' END";

    private const RULE_OF_DELETE = "CASE o.confdeltype WHEN 'c' THEN 'CASCADE' WHEN 'n' THEN 'SET NULL' WHEN 'r' THEN 'RESTRICT' ELSE 'NO ACTION' END";

    private const CONSTRAINTS = <<<'SQL'
        pg_constraint o JOIN pg_class t ON t.oid = o.conrelid LEFT JOIN pg_class f ON f.oid = o.confrelid AND o.contype = 'f'
        WHERE t.relnamespace = (SELECT oid FROM pg_namespace WHERE nspname = current_schema()) AND o.contype IN
        SQL;

    private const KEY_COLUMNS = <<<'SQL'
        pg_constraint o JOIN pg_class t ON t.oid = o.conrelid CROSS JOIN LATERAL generate_series(1, cardinality(o.conkey)) AS k(ord)
        JOIN pg_attribute a ON a.attrelid = t.oid AND a.attnum = o.conkey[k.ord]
        LEFT JOIN pg_class f ON f.oid = o.confrelid AND o.contype = 'f' LEFT JOIN pg_attribute b ON b.attrelid = f.oid AND b.attnum = o.confkey[k.ord]
        WHERE o.contype IN ('p', 'u', 'f') AND t.relnamespace = (SELECT oid FROM pg_namespace WHERE nspname = current_schema())
        SQL;

    /**
     * A query with the columns and rows of a view of MySQL's
     * information_schema, where the schema is the database.
     *
     * @return string|null null for a view that is not provided
     */
    public static function informationSchema(string $view): ?string
    {
        $view = strtoupper($view);
        $inSchema = "t.relkind IN ('r', 'p') AND t.relnamespace = (SELECT oid FROM pg_namespace WHERE nspname = current_schema())";
        $source = match ($view) {
            'TABLES' => '(' . self::TABLE_STATUS . ') AS source',
            'COLUMNS' => '(' . substr_replace(self::COLUMNS, $inSchema, (int) strrpos(self::COLUMNS, '%s'), 2) . ') AS source',
            'STATISTICS' => '(' . substr_replace(self::INDEXES, $inSchema, (int) strrpos(self::INDEXES, '%s'), 2) . ') AS source',
            'KEY_COLUMN_USAGE' => self::KEY_COLUMNS,
            'TABLE_CONSTRAINTS' => self::CONSTRAINTS . " ('p', 'u', 'f', 'c')",
            'REFERENTIAL_CONSTRAINTS' => self::CONSTRAINTS . " ('f')",
            'VIEWS' => 'pg_views WHERE schemaname = current_schema()',
            'ENGINES' => '(VALUES (1)) AS source',
            // The collations that tables are said to have.
            'COLLATION_CHARACTER_SET_APPLICABILITY' => "(VALUES ('utf8mb4_unicode_ci'), ('utf8mb4_unicode_520_ci'), ('utf8mb4_general_ci'), ('utf8mb4_0900_ai_ci')) AS source (name)",
            // The connections to this database.
            'PROCESSLIST' => self::PROCESSES,
            'USER_PRIVILEGES' => "(VALUES ('SELECT'), ('INSERT'), ('UPDATE'), ('DELETE'), ('CREATE'), ('DROP'), ('INDEX'), ('ALTER'), ('CREATE TEMPORARY TABLES'), ('LOCK TABLES'), ('CREATE VIEW')) AS source (privilege)",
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
     * Whether a view of information_schema has a column of this name.
     */
    public static function isInformationSchemaColumn(string $name): bool
    {
        return isset(array_merge(...array_values(self::INFORMATION_SCHEMA))[strtoupper($name)]);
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
            && !preg_match('/^(?:SELECT|INSERT|UPDATE|DELETE|REPLACE|WITH|ANALYZE|FORMAT|EXTENDED|VERBOSE)$/i', $m[1])) {
            $condition = isset($m[2]) ? "LIKE '" . trim($m[2], '`"\'') . "'" : '';

            return [$this->columns($sql, $m[1], $condition, false)];
        }

        if (!preg_match('/^SHOW\s/i', $sql)) {
            return null;
        }

        if (preg_match("/^SHOW\s+(?:EXTENDED\s+)?(FULL\s+)?(?:COLUMNS|FIELDS)\s+(?:FROM|IN)\s+(?:$id\s*\.\s*)?($id)(?:\s+(?:FROM|IN)\s+$id)?(?:\s+((?:LIKE|WHERE)\b.+))?$/is", $sql, $m)) {
            return [$this->columns($sql, $m[2], $m[3] ?? '', $m[1] !== '')];
        }

        if (preg_match("/^SHOW\s+(?:EXTENDED\s+)?(?:INDEX|INDEXES|KEYS)\s+(?:FROM|IN)\s+(?:$id\s*\.\s*)?($id)(?:\s+(?:FROM|IN)\s+$id)?(?:\s+(WHERE\b.+))?$/is", $sql, $m)) {
            $query = $this->forTable(self::INDEXES, $this->unquote($m[1]));
            $names = ['Table', 'Non_unique', 'Key_name', 'Seq_in_index', 'Column_name', 'Collation', 'Cardinality', 'Sub_part', 'Packed', 'Null', 'Index_type', 'Comment', 'Index_comment', 'Visible', 'Expression'];

            return [$this->filter($sql, $query, $names, $m[2] ?? '', 'Key_name') . " ORDER BY \"Key_name\" <> 'PRIMARY', \"Key_name\", \"Seq_in_index\""];
        }

        if (preg_match("/^SHOW\s+(?:EXTENDED\s+)?(FULL\s+)?TABLES(?:\s+(?:FROM|IN)\s+$id)?(?:\s+((?:LIKE|WHERE)\b.+))?$/is", $sql, $m)) {
            $full = ($m[1] ?? '') !== '';
            $condition = (string) preg_replace('/\bTables_in_[\w$]+|`Tables_in_[^`]+`/i', 'table_name', $m[2] ?? '');
            $query = $this->filter($sql, self::TABLES, ['table_name', 'table_type'], $condition, 'table_name', 'LIKE');

            return [($full ? $query : 'SELECT table_name FROM (' . $query . ') AS tables') . ' ORDER BY table_name'];
        }

        if (preg_match("/^SHOW\s+TABLE\s+STATUS(?:\s+(?:FROM|IN)\s+$id)?(?:\s+((?:LIKE|WHERE)\b.+))?$/is", $sql, $m)) {
            $names = ['Name', 'Engine', 'Version', 'Row_format', 'Rows', 'Data_length', 'Index_length', 'Auto_increment', 'Collation', 'Comment'];

            return [$this->filter($sql, self::TABLE_STATUS, $names, $m[1] ?? '', 'Name', 'LIKE') . ' ORDER BY "Name"'];
        }

        if (preg_match("/^SHOW\s+CREATE\s+TABLE\s+(?:$id\s*\.\s*)?($id)$/i", $sql, $m)) {
            return [$this->createTable($this->unquote($m[1]))];
        }

        if (preg_match('/^SHOW\s+(?:GLOBAL\s+|SESSION\s+)?VARIABLES(?:\s+((?:LIKE|WHERE)\b.+))?$/is', $sql, $m)) {
            $rows = [];
            foreach (self::VARIABLES as $name => $value) {
                $rows[] = \sprintf('(%s, %s)', $this->literal($name), $this->literal($value));
            }
            $query = 'SELECT * FROM (VALUES ' . implode(', ', $rows) . ') AS variables ("Variable_name", "Value")';

            return [$this->filter($sql, $query, ['Variable_name', 'Value'], $m[1] ?? '', 'Variable_name')];
        }

        // Plugins wait while the server is busy. It is not looked up, which
        // Aurora DSQL would not allow: no more than one thread is said to run.
        if (preg_match('/^SHOW\s+(?:GLOBAL\s+|SESSION\s+)?STATUS(?:\s+((?:LIKE|WHERE)\b.+))?$/is', $sql, $m)) {
            $query = 'SELECT * FROM (VALUES (\'Threads_running\', \'1\'), (\'Threads_connected\', \'1\')) AS status ("Variable_name", "Value")';

            return [$this->filter($sql, $query, ['Variable_name', 'Value'], $m[1] ?? '', 'Variable_name')];
        }

        return match (true) {
            preg_match('/^SHOW\s+(?:CHARACTER\s+SET|CHARSET|COLLATION)\b/i', $sql) === 1
                => ['SELECT collname AS "Collation" FROM pg_collation LIMIT 0'],
            preg_match('/^SHOW\s+(?:DATABASES|SCHEMAS)\b/i', $sql) === 1
                => ['SELECT datname AS "Database" FROM pg_database WHERE datistemplate = false'],
            preg_match('/^SHOW\s+GRANTS\b/i', $sql) === 1
                => ["SELECT 'GRANT ALL PRIVILEGES ON *.* TO ''root''@''localhost''' AS \"Grants for root@localhost\""],
            preg_match('/^SHOW\s+CREATE\s+(?:PROCEDURE|FUNCTION)\b/i', $sql) === 1
                => ['SELECT \'\' AS "Procedure", \'\' AS "Create Procedure" WHERE false'],
            preg_match('/^SHOW\s+COUNT\s*\(\s*\*\s*\)\s+(WARNINGS|ERRORS)$/i', $sql, $m) === 1
                => [\sprintf('SELECT 0 AS "@@session.%s"', strtolower($m[1]) === 'errors' ? 'error_count' : 'warning_count')],
            preg_match('/^SHOW\s+(?:FULL\s+)?PROCESSLIST$/i', $sql) === 1
                => [\sprintf('SELECT %s FROM (%s) AS processes ORDER BY "Id"', implode(', ', array_map(
                    static fn(string $name): string => \sprintf('"%s" AS "%s"', $name, $name === 'DB' ? 'db' : ucfirst(strtolower($name))),
                    array_keys(self::INFORMATION_SCHEMA['PROCESSLIST']),
                )), (string) self::informationSchema('PROCESSLIST'))],
            preg_match('/^SHOW\s+(?:STORAGE\s+)?ENGINES$/i', $sql) === 1
                => ["SELECT 'InnoDB' AS \"Engine\", 'DEFAULT' AS \"Support\", '' AS \"Comment\", 'YES' AS \"Transactions\", 'NO' AS \"XA\", 'YES' AS \"Savepoints\""],
            // Those of PostgreSQL cannot be restored from what MySQL shows.
            preg_match('/^SHOW\s+TRIGGERS\b/i', $sql) === 1
                => ['SELECT \'\' AS "Trigger", \'\' AS "Event", \'\' AS "Table", \'\' AS "Statement", \'\' AS "Timing" WHERE false'],
            preg_match('/^SHOW\s+(?:PROCEDURE|FUNCTION)\s+STATUS\b/i', $sql) === 1
                => ['SELECT \'\' AS "Db", \'\' AS "Name", \'\' AS "Type" WHERE false'],
            preg_match('/^SHOW\s+(?:WARNINGS|ERRORS)\b/i', $sql) === 1
                => ['SELECT \'\' AS "Level", 0 AS "Code", \'\' AS "Message" WHERE false'],
            default => null,
        };
    }

    private function columns(string $sql, string $table, string $condition, bool $full): string
    {
        $names = $full
            ? ['Field', 'Type', 'Collation', 'Null', 'Key', 'Default', 'Extra', 'Privileges', 'Comment']
            : ['Field', 'Type', 'Null', 'Key', 'Default', 'Extra'];

        return \sprintf(
            'SELECT %s FROM (%s) AS columns ORDER BY ordinal',
            implode(', ', array_map(static fn(string $name): string => '"' . $name . '"', $names)),
            $this->filter($sql, $this->forTable(self::COLUMNS, $this->unquote($table)), $names, $condition, 'Field'),
        );
    }

    /**
     * Fills in the table; the queries have LIKE patterns with % as well.
     */
    private function forTable(string $query, string $table): string
    {
        $at = (int) strrpos($query, '%s');

        return substr($query, 0, $at) . 't.relname = ' . $this->literal($table) . ' AND pg_table_is_visible(t.oid)' . substr($query, $at + 2);
    }

    /**
     * Applies LIKE or WHERE to a query.
     *
     * @param list<string> $names the columns a condition may refer to
     */
    private function filter(string $sql, string $query, array $names, string $condition, string $likeColumn, string $like = 'ILIKE'): string
    {
        if ($condition === '') {
            return 'SELECT * FROM (' . $query . ') AS source';
        }

        $isLike = preg_match('/^LIKE\b/i', $condition) === 1;
        $columns = array_combine(array_map(strtolower(...), $names), $names);
        $where = $isLike ? '"' . $likeColumn . '" ' . $like . ' ' : '';
        $previous = '';

        foreach ((new Lexer((string) preg_replace('/^(?:LIKE|WHERE)\s+/i', '', $condition)))->list->tokens as $token) {
            if ($token->type === TokenType::Delimiter || $token->type === TokenType::Comment) {
                continue;
            }

            if ($token->type === TokenType::Whitespace) {
                $where .= ' ';

                continue;
            }

            $text = $token->type === TokenType::Symbol && $token->token !== '?' ? $this->unquote($token->token) : $token->token;
            $column = $columns[strtolower($text)] ?? null;

            if (\in_array(strtoupper($text), ['REGEXP', 'RLIKE'], true)) {
                $isNegated = $previous === 'NOT';
                $where = ($isNegated ? (string) preg_replace('/NOT\s*$/i', '', $where) . '!' : $where) . '~*';
                $previous = '';

                continue;
            }

            $where .= match (true) {
                $token->type === TokenType::String => $this->literal((string) $token->value),
                // NULL is a column of these results as well as a keyword.
                $column !== null && !\in_array($previous, ['IS', 'NOT', 'IS NOT'], true) => '"' . $column . '"',
                $token->keyword === 'LIKE' => 'ILIKE',
                $token->type === TokenType::Number, $token->type === TokenType::Operator, $text === '?',
                \in_array($token->keyword, ['AND', 'OR', 'NOT', 'IN', 'IS', 'NULL', 'NOT NULL', 'IS NOT', 'BETWEEN'], true) => $token->token,
                default => throw new UnsupportedFeatureException($sql, 'pgsql', [\sprintf('"%s" is not a column of the result of this SHOW statement.', $text)]),
            };
            $previous = (string) $token->keyword;
        }

        return 'SELECT * FROM (' . $query . ') AS source WHERE ' . trim($where);
    }

    private function createTable(string $table): string
    {
        return \sprintf(
            <<<'SQL'
                SELECT %1$s AS "Table", 'CREATE TABLE `' || %1$s || '` (' || chr(10) || string_agg('  ' || line, ',' || chr(10) ORDER BY part, position, name) || chr(10)
                || ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' AS "Create Table" FROM (
                SELECT 1 AS part, ordinal::int AS position, '' AS name, '`' || "Field" || '` ' || "Type" || CASE WHEN "Null" = 'NO' THEN ' NOT NULL' ELSE '' END
                || CASE WHEN "Default" IS NULL THEN '' WHEN "Default" ~* '^(current_timestamp|now\(\))' THEN ' DEFAULT CURRENT_TIMESTAMP'
                ELSE ' DEFAULT ''' || replace("Default", '''', '''''') || '''' END
                || CASE WHEN "Extra" = 'auto_increment' THEN ' AUTO_INCREMENT' ELSE '' END AS line
                FROM (%2$s) AS columns
                UNION ALL
                SELECT CASE WHEN "Key_name" = 'PRIMARY' THEN 2 ELSE 3 END, min("Non_unique"), "Key_name",
                CASE WHEN "Key_name" = 'PRIMARY' THEN 'PRIMARY KEY' WHEN min("Non_unique") = 0 THEN 'UNIQUE KEY `' || "Key_name" || '`' ELSE 'KEY `' || "Key_name" || '`' END
                || ' (' || string_agg(COALESCE('`' || "Column_name" || '`' || COALESCE('(' || "Sub_part" || ')', ''), '(' || "Expression" || ')'), ',' ORDER BY "Seq_in_index") || ')'
                FROM (%3$s) AS indexes GROUP BY "Key_name"
                ) AS lines HAVING count(*) > 0
                SQL,
            $this->literal($table),
            $this->forTable(self::COLUMNS, $table),
            $this->forTable(self::INDEXES, $table),
        );
    }

    /**
     * A plain list of system variables, or null for other queries with them,
     * which the query translator takes.
     */
    private function systemVariables(string $sql): ?string
    {
        $columns = [];
        foreach (StatementSplitter::list((string) preg_replace('/^SELECT\s+/i', '', $sql)) as $item) {
            if (!preg_match('/^(@@(?:(?:SESSION|GLOBAL)\s*\.\s*)?(\w+))(?:\s+(?:AS\s+)?[`"\']?(\w+)[`"\']?)?(?:\s+LIMIT\s+\d+)?$/i', $item, $m)) {
                return null;
            }

            $columns[] = \sprintf('%s AS "%s"', self::variable($m[2]) ?? "''", ($m[3] ?? '') !== '' ? $m[3] : $m[1]);
        }

        return 'SELECT ' . implode(', ', $columns);
    }

    /**
     * The value of a system variable that is known, as a literal.
     *
     * @internal
     */
    public static function variable(string $name): ?string
    {
        $name = strtolower($name);
        $value = self::VARIABLES[$name] ?? null;

        return match (true) {
            $name === 'hostname' => "COALESCE(HOST(INET_SERVER_ADDR()), 'localhost')",
            $name === 'port' => 'COALESCE(INET_SERVER_PORT(), 5432)',
            $value === null => null,
            default => "'" . str_replace("'", "''", $value) . "'",
        };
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
