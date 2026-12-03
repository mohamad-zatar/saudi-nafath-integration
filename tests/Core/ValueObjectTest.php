<?php

declare(strict_types=1);

use MohamadZatar\Nafath\Core\Drivers\Tcc\TccErrorCodes;
use MohamadZatar\Nafath\Core\Dto\NafathIdentity;
use MohamadZatar\Nafath\Core\Dto\NafathRequest;
use MohamadZatar\Nafath\Core\Dto\Service;
use MohamadZatar\Nafath\Core\Dto\StoredTransaction;
use MohamadZatar\Nafath\Core\Enum\IdType;
use MohamadZatar\Nafath\Core\Enum\NafathStatus;
use MohamadZatar\Nafath\Core\Enum\ProviderError;
use MohamadZatar\Nafath\Core\Exception\ValidationException;
use MohamadZatar\Nafath\Core\Support\ServiceCatalogue;

it('accepts only 10-digit IDs', function (string $id): void {
    expect(fn () => new NafathRequest($id))->toThrow(ValidationException::class);
})->with(['123456789', '12345678901', '10000000O1', ' 1000000001', '']);

it('rejects a malformed end-user IP', function (): void {
    expect(fn () => new NafathRequest('1000000001', 'Login', '999.1.1.1'))->toThrow(ValidationException::class);
});

it('derives the holder type from the first digit', function (string $id, IdType $type): void {
    expect((new NafathRequest($id))->idType())->toBe($type);
})->with([
    ['1000000001', IdType::Citizen],
    ['2000000001', IdType::Resident],
    ['3000000001', IdType::Visitor],
    ['4000000001', IdType::Visitor],
    ['5000000001', IdType::UmrahVisitor],
    ['6000000001', IdType::HajjVisitor],
    ['9000000001', IdType::Unknown],
]);

it('assembles full names from their parts', function (): void {
    $identity = new NafathIdentity(idNumber: '1000000001', firstNameEn: 'A', fatherNameEn: 'B', familyNameEn: 'D', firstNameAr: 'أ', familyNameAr: 'د');

    expect($identity->fullNameEn())->toBe('A B D')->and($identity->fullNameAr())->toBe('أ د');
});

it('reports a waiting transaction past its deadline as expired', function (): void {
    $past = new DateTimeImmutable('-1 minute');
    $future = new DateTimeImmutable('+1 minute');

    $overdue = new StoredTransaction('tcc', 'tx', '1', NafathStatus::Waiting, null, $past);
    $live = new StoredTransaction('tcc', 'tx', '1', NafathStatus::Waiting, null, $future);
    $done = new StoredTransaction('tcc', 'tx', '1', NafathStatus::Completed, null, $past);

    expect($overdue->effectiveStatus())->toBe(NafathStatus::Expired)
        ->and($live->effectiveStatus())->toBe(NafathStatus::Waiting)
        ->and($done->effectiveStatus())->toBe(NafathStatus::Completed);
});

it('closes or opens a service catalogue', function (): void {
    $closed = new ServiceCatalogue('x', ['Login' => new Service('Login', 60)]);
    $open = new ServiceCatalogue('x', [], [], open: true, defaultTimeout: 120);

    expect(fn () => $closed->get('Other'))->toThrow(ValidationException::class)
        ->and($open->get('Anything')->timeoutSeconds)->toBe(120);
});

it('categorizes TCC error codes, falling back to the message', function (string $code, string $message, ProviderError $expected): void {
    expect(TccErrorCodes::categorize($code, $message))->toBe($expected);
})->with([
    ['400-N100', '', ProviderError::ActiveTransaction],
    ['400-N021', '', ProviderError::RateLimited],
    ['400-N069', '', ProviderError::Expired],
    ['400-N005', '', ProviderError::Unauthorized],
    ['500-S911', '', ProviderError::Unavailable],
    ['400-N777', 'NAFATH: THERE IS AN ACTIVE TRANSACTION', ProviderError::ActiveTransaction],
    ['500-X001', '', ProviderError::Unavailable],
    ['400-Z001', '', ProviderError::Unknown],
]);

it('recognizes the TCC error envelope only when no transaction was returned', function (): void {
    expect(TccErrorCodes::isError(['status' => '400-N100', 'message' => 'x']))->toBeTrue()
        ->and(TccErrorCodes::isError(['transId' => 'tx', 'random' => '1']))->toBeFalse()
        ->and(TccErrorCodes::isError(['status' => 'COMPLETED']))->toBeFalse();
});
