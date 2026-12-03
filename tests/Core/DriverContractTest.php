<?php

declare(strict_types=1);

use MohamadZatar\Nafath\Core\Contracts\Driver;
use MohamadZatar\Nafath\Core\Enum\Capability;

/*
 * Invariants every driver must hold. Add a new driver to the dataset to check it.
 */

dataset('drivers', [
    'tcc' => fn (): Driver => tccDriver(new FakeHttpClient),
    'azakaw' => fn (): Driver => azakawDriver(new FakeHttpClient),
    'elm' => fn (): Driver => elmDriver(new FakeHttpClient),
    'fake' => fn (): Driver => nafathFakeDriver(),
]);

it('never trusts an unconfirmed callback without a signed token', function (Driver $driver): void {
    $policy = $driver->callbackPolicy();

    if (! $policy->confirmStatus) {
        expect($policy->requiredFactors)->toContain('jwt');
    }

    expect(true)->toBeTrue();
})->with('drivers');

it('can poll whenever it confirms callbacks by polling', function (Driver $driver): void {
    if ($driver->callbackPolicy()->confirmStatus) {
        expect($driver->supports(Capability::Polling))->toBeTrue();
    }

    expect(true)->toBeTrue();
})->with('drivers');

it('resolves the Login service', function (Driver $driver): void {
    expect($driver->service('Login')->name)->toBe('Login');
})->with('drivers');

it('has a stable lower-case name', function (Driver $driver): void {
    expect($driver->name())->toMatch('/^[a-z0-9_-]+$/');
})->with('drivers');
