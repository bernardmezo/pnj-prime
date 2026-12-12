<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Database\Connectors\ConnectionFactory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\PostgresConnection;
use RuntimeException;
use UnitEnum;

/** Test-only manager: it never invokes Laravel's connection factory. */
final class DeadlineRestrictedDatabaseManager extends DatabaseManager
{
    public function __construct($app, private readonly PostgresConnection $isolated, private readonly string $schema)
    {
        parent::__construct($app, new ConnectionFactory($app));
    }

    private function deny(): never
    {
        throw new RuntimeException('Database operation forbidden by deadline harness.');
    }

    public function connection($name = null)
    {
        if ($name !== null && $name !== 'deadline-isolated') {
            $this->deny();
        }
        DeadlinePostgresPdoGuard::assertSafe($this->isolated->getPdo(), $this->schema);

        return $this->isolated;
    }

    public function getDefaultConnection() { return 'deadline-isolated'; }
    public function setDefaultConnection($name) { if ($name !== 'deadline-isolated') { $this->deny(); } }
    public function build(array $config) { $this->deny(); }
    public function connectUsing(UnitEnum|string $name, array $config, bool $force = false) { $this->deny(); }
    public function reconnect($name = null) { $this->deny(); }
    public function disconnect($name = null) { $this->deny(); }
    public function purge($name = null) { $this->deny(); }
    public function extend($name, callable $resolver) { $this->deny(); }
    public function forgetExtension($name) { $this->deny(); }
    public function setReconnector(callable $reconnector) { $this->deny(); }
    public function setApplication($app) { $this->deny(); }
}
