<?php

declare(strict_types=1);

// Read-only connection preflight. This is NOT a write guard or integration harness.
// libpq reads its normal password file; no credentials are read or printed here.
try {
    $pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=pnj_prime_test', 'pnj_deadline_test', null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $row = $pdo->query("SELECT current_database() AS db, current_user AS role, inet_server_addr()::text AS server, inet_client_addr()::text AS client, version() AS version, has_database_privilege(current_user, current_database(), 'CREATE') AS create_schema, has_database_privilege(current_user, 'pnj_prime', 'CONNECT') AS app_connect, (SELECT rolsuper OR rolcreatedb OR rolcreaterole OR rolreplication OR rolbypassrls FROM pg_roles WHERE rolname = current_user) AS elevated, (SELECT count(*) FROM pg_namespace WHERE nspname NOT LIKE 'pg_%' AND nspname <> 'information_schema' AND (has_schema_privilege(current_user, oid, 'CREATE') OR (nspname <> 'public' AND has_schema_privilege(current_user, oid, 'USAGE')))) AS accessible_schemas")->fetch(PDO::FETCH_ASSOC);
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'pgsql' || $row['db'] !== 'pnj_prime_test' || $row['role'] !== 'pnj_deadline_test' || $row['server'] !== '127.0.0.1/32' || $row['client'] !== '127.0.0.1/32' || ! str_starts_with($row['version'], 'PostgreSQL 17.') || ! $row['create_schema'] || $row['app_connect'] || $row['elevated'] || (int) $row['accessible_schemas'] !== 0) {
        throw new RuntimeException('One or more target or privilege checks failed.');
    }
    fwrite(STDOUT, "PASS: read-only PDO target and privilege checks; no schema created.\n");
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: read-only PDO preflight: ".$e->getMessage()."\n");
    exit(1);
}
