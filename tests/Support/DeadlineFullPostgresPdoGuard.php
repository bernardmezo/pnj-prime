<?php

declare(strict_types=1);

namespace Tests\Support;

use PDO;
use RuntimeException;

/** Checks the actual PDO, not Laravel configuration or a separate connection. */
final class DeadlineFullPostgresPdoGuard
{
    /** Reject effective object privileges outside the disposable schema, including PUBLIC grants. */
    private static function assertNoOutsideObjectAccess(PDO $pdo, string $schema = ''): void
    {
        $statement = $pdo->prepare(<<<'SQL'
            SELECT
                (SELECT count(*) FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
                 WHERE n.nspname NOT LIKE 'pg_%' AND n.nspname <> 'information_schema'
                   AND n.nspname <> :relation_schema AND c.relkind IN ('r','p','v','m','f')
                   AND (has_table_privilege(current_user, c.oid, 'INSERT,UPDATE,DELETE,TRUNCATE,REFERENCES,TRIGGER')
                        OR pg_has_role(current_user, c.relowner, 'MEMBER'))) AS writable_relations,
                (SELECT count(*) FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
                 WHERE n.nspname NOT LIKE 'pg_%' AND n.nspname <> 'information_schema'
                   AND n.nspname <> :sequence_schema AND c.relkind = 'S'
                   AND (has_sequence_privilege(current_user, c.oid, 'USAGE,UPDATE')
                        OR pg_has_role(current_user, c.relowner, 'MEMBER'))) AS writable_sequences,
                (SELECT count(*) FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace
                 WHERE n.nspname NOT LIKE 'pg_%' AND n.nspname <> 'information_schema'
                   AND n.nspname <> :function_schema
                   AND has_schema_privilege(current_user, n.oid, 'USAGE')
                   AND has_function_privilege(current_user, p.oid, 'EXECUTE')) AS executable_functions,
                (SELECT count(*) FROM pg_roles r WHERE r.rolname <> current_user
                   AND pg_has_role(current_user, r.oid, 'MEMBER')) AS other_roles
            SQL);
        $statement->execute(['relation_schema' => $schema, 'sequence_schema' => $schema, 'function_schema' => $schema]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (! is_array($row) || array_sum(array_map('intval', $row)) !== 0) {
            throw new RuntimeException('Outside-schema object privileges or role membership forbidden.');
        }
    }

    /** Check the connection before creating even a disposable schema. */
    public static function assertCanCreateSchema(PDO $pdo): void
    {
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'pgsql') {
            throw new RuntimeException('PostgreSQL PDO required.');
        }

        $row = $pdo->query(<<<'SQL'
            SELECT current_database() AS database, current_user AS username,
                session_user AS session_username, inet_server_addr()::text AS server,
                inet_client_addr()::text AS client, inet_server_port() AS port, version() AS version,
                has_database_privilege(current_user, 'pnj_prime', 'CONNECT') AS production_connect,
                has_database_privilege(current_user, current_database(), 'CREATE') AS can_create,
                (SELECT rolsuper OR rolcreatedb OR rolcreaterole OR rolreplication OR rolbypassrls
                 FROM pg_roles WHERE rolname = current_user) AS elevated,
                (SELECT count(*) FROM pg_namespace WHERE nspname NOT LIKE 'pg_%'
                 AND nspname <> 'information_schema'
                 AND (has_schema_privilege(current_user, oid, 'CREATE')
                   OR (nspname <> 'public' AND has_schema_privilege(current_user, oid, 'USAGE')))) AS accessible_schemas
            SQL)->fetch(PDO::FETCH_ASSOC);

        if (! is_array($row) || $row['database'] !== 'pnj_deadline_full_test'
            || $row['username'] !== 'pnj_deadline_test' || $row['session_username'] !== 'pnj_deadline_test'
            || $row['server'] !== '127.0.0.1/32' || $row['client'] !== '127.0.0.1/32'
            || (int) $row['port'] !== 5432 || ! preg_match('/\APostgreSQL 17\..*(?:windows|mingw|visual c\+\+)/i', $row['version'])
            || $row['production_connect'] !== false || $row['can_create'] !== true
            || $row['elevated'] !== false || (int) $row['accessible_schemas'] !== 0) {
            throw new RuntimeException('Unsafe PostgreSQL schema creation target.');
        }
        self::assertNoOutsideObjectAccess($pdo);
    }

    public static function assertSafe(PDO $pdo, string $schema): void
    {
        if (! preg_match('/\Apnj_deadline_[a-f0-9]{32}\z/D', $schema)) {
            throw new RuntimeException('Invalid isolated schema name.');
        }

        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'pgsql') {
            throw new RuntimeException('PostgreSQL PDO required.');
        }

        $statement = $pdo->prepare(<<<'SQL'
            SELECT current_database() AS database, current_user AS username,
                session_user AS session_username, inet_server_addr()::text AS server,
                inet_client_addr()::text AS client, inet_server_port() AS port,
                version() AS version, current_schema() AS schema,
                current_schemas(false) = ARRAY[CAST(:schema AS name)] AS exact_path,
                (SELECT pg_get_userbyid(nspowner) FROM pg_namespace WHERE nspname = :owner_schema) AS schema_owner,
                has_database_privilege(current_user, 'pnj_prime', 'CONNECT') AS production_connect,
                (SELECT rolsuper OR rolcreatedb OR rolcreaterole OR rolreplication OR rolbypassrls
                 FROM pg_roles WHERE rolname = current_user) AS elevated,
                (SELECT count(*) FROM pg_namespace WHERE nspname NOT LIKE 'pg_%'
                 AND nspname <> 'information_schema' AND nspname <> :isolated_schema
                 AND (has_schema_privilege(current_user, oid, 'CREATE')
                   OR (nspname <> 'public' AND has_schema_privilege(current_user, oid, 'USAGE')))) AS other_schemas
            SQL);
        $statement->execute(['schema' => $schema, 'owner_schema' => $schema, 'isolated_schema' => $schema]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (! is_array($row)) {
            throw new RuntimeException('Cannot establish PostgreSQL identity.');
        }
        DeadlineFullPostgresIdentity::assertSafe([
            'driver' => $pdo->getAttribute(PDO::ATTR_DRIVER_NAME),
            'database' => $row['database'], 'user' => $row['username'],
            'server' => $row['server'], 'client' => $row['client'], 'version' => $row['version'],
            'schema' => $row['schema'], 'schema_owner' => $row['schema_owner'],
            'exclusive' => $row['exact_path'] === true && (int) $row['other_schemas'] === 0,
            'production_connect' => $row['production_connect'], 'elevated' => $row['elevated'],
        ], $schema);
        if ($row['session_username'] !== 'pnj_deadline_test' || (int) $row['port'] !== 5432) {
            throw new RuntimeException('PostgreSQL session identity mismatch.');
        }
        self::assertNoOutsideObjectAccess($pdo, $schema);
    }
}
