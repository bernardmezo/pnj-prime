<?php

declare(strict_types=1);

// Standalone pure test: no framework bootstrap, environment or database access.
require_once __DIR__.'/../Support/IsolatedPostgresGuard.php';

use Tests\Support\IsolatedPostgresGuard;

$schema = 'pnj_test_'.str_repeat('a', 32);
$valid = [
    'driver' => 'pgsql', 'database' => 'pnj_prime_test', 'host' => '127.0.0.1',
    'server_address' => '127.0.0.1', 'client_address' => '127.0.0.1',
    'server_version' => 'PostgreSQL 17.0, compiled by Visual C++ build 1940, 64-bit',
    'schema' => $schema, 'search_path' => [$schema], 'current_schema' => $schema,
];

$expect = static function (array $target, bool $accepted): void {
    try {
        IsolatedPostgresGuard::assertSafe($target);
        $actual = true;
    } catch (RuntimeException) {
        $actual = false;
    }
    if ($actual !== $accepted) {
        throw new RuntimeException('Guard returned an unexpected decision.');
    }
};

$expect($valid, true);
$expect(array_replace($valid, ['server_version' => 'PostgreSQL 17.12 on x86_64-windows, compiled by msvc-19.44.35230, 64-bit']), true);
foreach ([
    ['driver' => 'sqlite'], ['database' => 'pnj_prime'], ['database' => 'pnj_prime_test '],
    ['host' => 'localhost'], ['host' => '10.0.0.1'], ['server_address' => '10.0.0.1'],
    ['client_address' => '10.0.0.1'], ['server_version' => 'PostgreSQL 17 on x86_64-pc-linux-gnu'],
    ['schema' => 'public'], ['schema' => 'pnj_test_short'],
    ['search_path' => [$schema, 'public']], ['search_path' => []],
    ['current_schema' => 'public'], ['server_address' => null], ['driver' => null],
] as $overrides) {
    $expect(array_replace($valid, $overrides), false);
}
$missing = $valid;
unset($missing['current_schema']);
$expect($missing, false);
$reconnected = array_replace($valid, ['database' => 'pnj_prime']);
$expect($reconnected, false);
echo "Pure guard tests passed (18 cases).\n";
