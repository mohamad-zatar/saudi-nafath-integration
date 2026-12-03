<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Laravel;

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Log\LogManager;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use MohamadZatar\Nafath\Core\Callback\CallbackAuthenticator;
use MohamadZatar\Nafath\Core\Callback\CallbackProcessor;
use MohamadZatar\Nafath\Core\Callback\VerifierFactory;
use MohamadZatar\Nafath\Core\Contracts\TransactionRepository;
use MohamadZatar\Nafath\Core\DriverManager;
use MohamadZatar\Nafath\Core\Nafath;
use MohamadZatar\Nafath\Laravel\Commands\AwaitCommand;
use MohamadZatar\Nafath\Laravel\Commands\DoctorCommand;
use MohamadZatar\Nafath\Laravel\Commands\ExpireCommand;
use MohamadZatar\Nafath\Laravel\Commands\PruneCommand;
use MohamadZatar\Nafath\Laravel\Commands\RequestCommand;
use MohamadZatar\Nafath\Laravel\Commands\StatusCommand;
use MohamadZatar\Nafath\Laravel\Http\CallbackHandler;
use MohamadZatar\Nafath\Laravel\Http\Controllers\NafathCallbackController;
use MohamadZatar\Nafath\Laravel\Repositories\EloquentTransactionRepository;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Log\LoggerInterface;

final class NafathServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/config/nafath.php', 'nafath');

        $this->app->singleton(DriverManager::class, function (Application $app): DriverManager {
            /** @var array<string, mixed> $config */
            $config = (array) $this->configRepo($app)->get('nafath', []);

            return new DriverManager(
                $config,
                (string) $app->environment(),
                $this->resolvePsrClient($app),
                $this->resolveLogger($app),
                $this->resolvePsrFactory(),
                $this->resolvePsrFactory(),
            );
        });

        $this->app->singleton(TransactionRepository::class, function (Application $app): TransactionRepository {
            /** @var array<string, mixed> $storage */
            $storage = (array) $this->configRepo($app)->get('nafath.storage', []);

            return new EloquentTransactionRepository($storage);
        });

        $this->app->singleton(Nafath::class, fn (Application $app): Nafath => new Nafath(
            $app->make(DriverManager::class),
            $app->make(TransactionRepository::class),
        ));

        $this->app->singleton(VerifierFactory::class, fn (): VerifierFactory => new VerifierFactory);

        $this->app->singleton(CallbackProcessor::class, fn (Application $app): CallbackProcessor => new CallbackProcessor(
            $app->make(Nafath::class),
            $app->make(TransactionRepository::class),
            new CallbackAuthenticator($app->make(VerifierFactory::class)),
        ));

        $this->app->singleton(CallbackHandler::class, fn (Application $app): CallbackHandler => new CallbackHandler(
            $app->make(CallbackProcessor::class),
        ));

        $this->app->when(NafathCallbackController::class)
            ->needs(LoggerInterface::class)
            ->give(fn (Application $app): LoggerInterface => $this->resolveLogger($app));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/config/nafath.php' => $this->app->configPath('nafath.php')], 'nafath-config');
            $this->publishes([__DIR__.'/database/migrations' => $this->app->databasePath('migrations')], 'nafath-migrations');

            $this->commands([
                RequestCommand::class,
                StatusCommand::class,
                AwaitCommand::class,
                ExpireCommand::class,
                PruneCommand::class,
                DoctorCommand::class,
            ]);

            $this->schedule();
        }

        $this->loadMigrationsFrom(__DIR__.'/database/migrations');
        $this->registerRoutes();
    }

    private function registerRoutes(): void
    {
        if (! (bool) $this->configRepo($this->app)->get('nafath.routes.enabled', false)) {
            return;
        }

        /** @var array<string, mixed> $routes */
        $routes = (array) $this->configRepo($this->app)->get('nafath.routes', []);

        Route::group([
            'prefix' => is_string($routes['prefix'] ?? null) ? $routes['prefix'] : 'nafath',
            'middleware' => (array) ($routes['middleware'] ?? ['api']),
        ], function (): void {
            $this->loadRoutesFrom(__DIR__.'/routes/nafath.php');
        });
    }

    private function schedule(): void
    {
        if (! (bool) $this->configRepo($this->app)->get('nafath.schedule', true)) {
            return;
        }

        $this->app->booted(function (): void {
            /** @var Schedule $schedule */
            $schedule = $this->app->make(Schedule::class);
            $schedule->command('nafath:expire')->everyMinute()->withoutOverlapping();
            $schedule->command('nafath:prune')->daily();
        });
    }

    private function configRepo(Application $app): ConfigRepository
    {
        /** @var ConfigRepository $config */
        $config = $app->make('config');

        return $config;
    }

    private function resolveLogger(Application $app): LoggerInterface
    {
        $channel = $this->configRepo($app)->get('nafath.logging.channel');

        /** @var LogManager $log */
        $log = $app->make('log');

        return is_string($channel) && $channel !== '' ? $log->channel($channel) : $log;
    }

    private function resolvePsrClient(Application $app): ?ClientInterface
    {
        if (! class_exists(Client::class)) {
            return null;
        }

        /** @var array<string, mixed> $http */
        $http = (array) $this->configRepo($app)->get('nafath.http', []);

        return new Client([
            'timeout' => is_numeric($http['timeout'] ?? null) ? (float) $http['timeout'] : 15.0,
            'connect_timeout' => is_numeric($http['connect_timeout'] ?? null) ? (float) $http['connect_timeout'] : 5.0,
            'http_errors' => false,
        ]);
    }

    /**
     * @return (RequestFactoryInterface&StreamFactoryInterface)|null
     */
    private function resolvePsrFactory(): ?object
    {
        return class_exists(HttpFactory::class) ? new HttpFactory : null;
    }
}
