<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Database\DatabaseServiceProvider;
use Illuminate\Foundation\Application;
use RuntimeException;

final class DeadlineFullBootstrap
{
    /** Install before bootstrapping, so configured provider registration cannot replace the manager. */
    public static function install(Application $app, DeadlineFullRestrictedDatabaseManager $manager): void
    {
        if ($app->hasBeenBootstrapped() || $app->getProvider(DatabaseServiceProvider::class) !== null) {
            throw new RuntimeException('Database provider must not already be registered.');
        }

        $app->register(DatabaseServiceProvider::class);
        $app->instance('db', $manager);
    }
}
