<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;
use MohamadZatar\Nafath\Core\DriverManager;
use MohamadZatar\Nafath\Core\Exception\ConfigurationException;
use MohamadZatar\Nafath\Core\Nafath;
use MohamadZatar\Nafath\Laravel\Facades\Nafath as NafathFacade;

it('boots and binds the Nafath entry point', function (): void {
    expect($this->app->make(Nafath::class))->toBeInstanceOf(Nafath::class);
});

it('merges the package config', function (): void {
    expect(config('nafath.polling.max_attempts'))->toBe(40)
        ->and(config('nafath.storage.table'))->toBe('nafath_transactions');
});

it('creates the transactions table', function (): void {
    expect(Schema::hasTable('nafath_transactions'))->toBeTrue();
});

it('resolves the fake driver through the facade and records requests', function (): void {
    $tx = NafathFacade::request('1000000001');

    expect($tx->status->value)->toBe('WAITING');
    NafathFacade::driver('fake')->assertRequested('1000000001');
});

it('refuses the fake driver in production without an explicit opt-in', function (): void {
    $manager = new DriverManager(
        config('nafath'),
        'production',
    );

    expect(fn () => $manager->driver('fake'))
        ->toThrow(ConfigurationException::class);
});

it('registers a POST-only callback route', function (): void {
    $route = app('router')->getRoutes()->getByName('nafath.callback');

    expect($route)->not->toBeNull()
        ->and($route->methods())->toBe(['POST'])
        ->and($route->uri())->toBe('nafath/callback/{driver}');
});
