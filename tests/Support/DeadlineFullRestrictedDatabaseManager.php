<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Database\Connectors\ConnectionFactory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\PostgresConnection;
use PDO;
use RuntimeException;
use UnitEnum;

/** Test-only manager bound to one already-created PDO; never creates connections. */
final class DeadlineFullRestrictedDatabaseManager extends DatabaseManager
{
    public function __construct($app, private readonly PostgresConnection $isolated, private readonly PDO $pdo, private readonly string $schema)
    {
        parent::__construct($app, new ConnectionFactory($app));
        $isolated->setReconnector(static function (): never {
            throw new RuntimeException('Reconnect forbidden by full deadline harness.');
        });
    }

    private function deny(): never
    {
        throw new RuntimeException('Database operation forbidden by full deadline harness.');
    }

    public function connection($name = null)
    {
        if ($name !== null && $name !== 'deadline-full') {
            $this->deny();
        }
        if ($this->isolated->getRawPdo() !== $this->pdo || $this->isolated->getReadPdo() !== $this->pdo) {
            throw new RuntimeException('Connection changed.');
        }
        DeadlineFullPostgresPdoGuard::assertSafe($this->pdo, $this->schema);

        return $this->isolated;
    }

    public function getDefaultConnection()
    {
        return 'deadline-full';
    }

    public function setDefaultConnection($name)
    {
        if ($name !== 'deadline-full') {
            $this->deny();
        }
    }

    public function build(array $config)
    {
        $this->deny();
    }

    public function connectUsing(UnitEnum|string $name, array $config, bool $force = false)
    {
        $this->deny();
    }

    public function reconnect($name = null)
    {
        $this->deny();
    }

    public function disconnect($name = null)
    {
        $this->deny();
    }

    public function purge($name = null)
    {
        $this->deny();
    }

    public function extend($name, callable $resolver)
    {
        $this->deny();
    }

    public function forgetExtension($name)
    {
        $this->deny();
    }

    public function setReconnector(callable $reconnector)
    {
        $this->deny();
    }

    public function setApplication($app)
    {
        $this->deny();
    }
}
