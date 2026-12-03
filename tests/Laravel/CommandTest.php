<?php

declare(strict_types=1);
use MohamadZatar\Nafath\Core\DriverManager;
use MohamadZatar\Nafath\Laravel\Facades\Nafath;
use MohamadZatar\Nafath\Laravel\Models\NafathTransaction;

it('fails doctor for a TCC setup missing its keys', function (): void {
    config()->set('nafath.drivers.tcc', ['driver' => 'tcc', 'callback' => []]);

    $this->artisan('nafath:doctor', ['--driver' => 'tcc'])
        ->expectsOutputToContain('NAFATH_TCC_API_KEY')
        ->expectsOutputToContain('api_key: the expected API key is not set')
        ->expectsOutputToContain('jwt: no public key is set')
        ->assertExitCode(1);
});

it('passes doctor for a complete TCC setup', function (): void {
    config()->set('nafath.drivers.tcc', tccConfig());

    $this->artisan('nafath:doctor', ['--driver' => 'tcc'])->assertExitCode(0);
});

it('passes doctor for the fake driver', function (): void {
    $this->artisan('nafath:doctor', ['--driver' => 'fake'])->assertExitCode(0);
});

it('starts a request from the command line', function (): void {
    $this->artisan('nafath:request', ['nationalId' => '1000000001', '--driver' => 'fake'])
        ->expectsOutputToContain('Transaction started')
        ->assertExitCode(0);
});

it('reports a malformed ID instead of crashing', function (): void {
    $this->artisan('nafath:request', ['nationalId' => '123', '--driver' => 'fake'])->assertExitCode(1);
});

it('refuses an erasure with only one subject option', function (): void {
    $this->artisan('nafath:prune', ['--subject-type' => 'users'])->assertExitCode(1);
});

it('erases every transaction for one subject', function (): void {
    Nafath::start('1000000001', subjectType: 'users', subjectId: '01JD2X5YQ3V6N8K4ZC7W9B1TRA');
    Nafath::start('1000000002', subjectType: 'users', subjectId: 9);

    $this->artisan('nafath:prune', ['--subject-type' => 'users', '--subject-id' => '01JD2X5YQ3V6N8K4ZC7W9B1TRA'])->assertExitCode(0);

    expect(NafathTransaction::query()->pluck('subject_id')->all())->toBe(['9']);
});

it('adds global callback factors to the driver factors', function (): void {
    config()->set('nafath.callback.factors', ['ip_allowlist']);
    config()->set('nafath.drivers.tcc.callback.factors', ['basic']);

    $manager = new DriverManager(config('nafath'));

    expect($manager->callbackConfig('tcc')['factors'])->toBe(['ip_allowlist', 'basic']);
});
