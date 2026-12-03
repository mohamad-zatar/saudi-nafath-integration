<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Tests\Laravel;

use MohamadZatar\Nafath\Core\Callback\CallbackProcessor;
use MohamadZatar\Nafath\Core\DriverManager;
use MohamadZatar\Nafath\Core\Nafath;
use MohamadZatar\Nafath\Laravel\Http\CallbackHandler;
use MohamadZatar\Nafath\Laravel\NafathServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Psr\Http\Client\ClientInterface;
use Psr\Log\NullLogger;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [NafathServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);

        $app['config']->set('nafath.default', 'fake');
        $app['config']->set('nafath.routes.enabled', true);
        $app['config']->set('nafath.routes.drivers', ['fake', 'tcc', 'azakaw']);
        $app['config']->set('nafath.schedule', false);
        $app['config']->set('nafath.storage.hash_key', 'test-hash-key');
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../../src/Laravel/database/migrations');
    }

    /**
     * Route every provider HTTP call through the given client.
     */
    protected function useHttpClient(ClientInterface $client): void
    {
        /** @var array<string, mixed> $config */
        $config = config('nafath');
        $factory = nafathPsr17();

        $this->app->instance(DriverManager::class, new DriverManager($config, 'testing', $client, new NullLogger, $factory, $factory));

        foreach ([Nafath::class, CallbackProcessor::class, CallbackHandler::class] as $abstract) {
            $this->app->forgetInstance($abstract);
        }
    }
}
