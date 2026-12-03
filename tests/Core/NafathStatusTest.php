<?php

declare(strict_types=1);

use MohamadZatar\Nafath\Core\Enum\NafathStatus;

it('maps a provider vocabulary onto the normalized enum', function (): void {
    expect(NafathStatus::fromProvider('PENDING', ['PENDING' => 'WAITING']))->toBe(NafathStatus::Waiting);
});

it('maps an unknown provider status to Error', function (): void {
    expect(NafathStatus::fromProvider('SOMETHING_NEW'))->toBe(NafathStatus::Error);
});

it('recognizes native values case-insensitively', function (): void {
    expect(NafathStatus::fromProvider(' completed '))->toBe(NafathStatus::Completed);
});

it('treats every status except Waiting as terminal', function (): void {
    expect(NafathStatus::Waiting->isTerminal())->toBeFalse()
        ->and(NafathStatus::Completed->isTerminal())->toBeTrue()
        ->and(NafathStatus::Rejected->isTerminal())->toBeTrue()
        ->and(NafathStatus::Expired->isTerminal())->toBeTrue()
        ->and(NafathStatus::Error->isTerminal())->toBeTrue()
        ->and(NafathStatus::terminalValues())->toBe(['COMPLETED', 'REJECTED', 'EXPIRED', 'ERROR']);
});
