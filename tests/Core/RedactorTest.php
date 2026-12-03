<?php

declare(strict_types=1);

use MohamadZatar\Nafath\Core\Support\Redactor;

it('masks values for matching keys while preserving the keys', function (): void {
    $result = Redactor::redact(
        ['idNumber' => '1234567890', 'status' => 'COMPLETED'],
        ['idNumber']
    );

    expect($result)->toHaveKey('idNumber')
        ->and($result['idNumber'])->toBe(Redactor::MASK)
        ->and($result['status'])->toBe('COMPLETED');
});

it('redacts nested arrays recursively and case-insensitively', function (): void {
    $result = Redactor::redact(
        ['result' => ['IdNumber' => '1234567890', 'gender' => 'M']],
        ['idnumber']
    );

    expect($result['result']['IdNumber'])->toBe(Redactor::MASK)
        ->and($result['result']['gender'])->toBe('M');
});

it('masks secret substrings inside a string', function (): void {
    $masked = Redactor::redactString('Authorization: Bearer top-secret-token', ['top-secret-token']);

    expect($masked)->not->toContain('top-secret-token')
        ->and($masked)->toContain(Redactor::MASK);
});
