<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Drivers\Tcc;

use MohamadZatar\Nafath\Core\Dto\Service;

/**
 * The service names accepted by the TCC Nafath gateway.
 *
 * Names are case-sensitive and sent verbatim. Biometric services ask the user for a
 * face match in the Nafath app; OpenBankAccount also returns identity claims in the
 * signed callback token. TCC publishes request windows for Login (60 s) and
 * OpenBankAccount (180 s); other windows are unpublished and fall back to the
 * configured default. Override any of them under drivers.tcc.services.
 */
final class TccServices
{
    public const LOGIN = 'Login';

    public const OPEN_BANK_ACCOUNT = 'OpenBankAccount';

    private const BIOMETRIC = [
        'VerifyUsedDevice', 'OpenAccount', 'MoneyTransfer', 'AddPrecipitant',
        'RequestDigitalServicesEnrollment', 'CreateCreditCard', 'PersonalLoan', 'RealEstateLoan',
        'RentalLoan', 'VehicleLoan', 'ConsumerismLoan', 'HouseDevicesLoan',
    ];

    private const NON_BIOMETRIC = [
        'RecipientApproval', 'DeviceVerificationWithoutBio', 'MoneyTransferWithoutBio',
        'AddRecipientWithoutBio', 'DigitalServiceEnrollmentWithoutBio', 'CreateCreditCardWithoutBio',
        'PersonalLoanWithoutBio', 'RealEstateLoanWithoutBio', 'RentalLoanWithoutBio',
        'VehicleLoanWithoutBio', 'ConsumerismLoanWithoutBio', 'HouseDevicesLoanWithoutBio',
    ];

    /**
     * @return array<string, Service>
     */
    public static function catalogue(?int $defaultTimeout = null): array
    {
        $services = [
            self::LOGIN => new Service(self::LOGIN, 60),
            self::OPEN_BANK_ACCOUNT => new Service(self::OPEN_BANK_ACCOUNT, 180, biometric: true, returnsIdentity: true),
        ];

        foreach (self::BIOMETRIC as $name) {
            $services[$name] = new Service($name, $defaultTimeout, biometric: true);
        }

        foreach (self::NON_BIOMETRIC as $name) {
            $services[$name] = new Service($name, $defaultTimeout);
        }

        return $services;
    }
}
