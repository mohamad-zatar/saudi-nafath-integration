<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Drivers;

use MohamadZatar\Nafath\Core\Drivers\Tcc\TccErrorCodes;
use MohamadZatar\Nafath\Core\Drivers\Tcc\TccServices;
use MohamadZatar\Nafath\Core\Dto\CallbackPolicy;
use MohamadZatar\Nafath\Core\Dto\CallbackResult;
use MohamadZatar\Nafath\Core\Dto\NafathIdentity;
use MohamadZatar\Nafath\Core\Dto\NafathRequest;
use MohamadZatar\Nafath\Core\Dto\NafathTransaction;
use MohamadZatar\Nafath\Core\Dto\StatusQuery;
use MohamadZatar\Nafath\Core\Dto\VerifiedCallback;
use MohamadZatar\Nafath\Core\Enum\Capability;
use MohamadZatar\Nafath\Core\Enum\NafathStatus;
use MohamadZatar\Nafath\Core\Enum\ProviderError;
use MohamadZatar\Nafath\Core\Exception\CallbackVerificationException;
use MohamadZatar\Nafath\Core\Exception\ConfigurationException;
use MohamadZatar\Nafath\Core\Exception\ProviderException;
use MohamadZatar\Nafath\Core\Exception\UnsupportedCapabilityException;
use MohamadZatar\Nafath\Core\Support\Cast;
use Psr\Http\Message\ResponseInterface;

/**
 * Driver for the TCC Nafath gateway.
 *
 * Flow: request() pushes a prompt and returns {transId, random}. TCC then POSTs
 * {"response": "<JWT>"} to your single registered callback URL, with your API key
 * echoed in "Authorization: apikey <key>". The token is RS256-signed and carries the
 * outcome (COMPLETED or REJECTED), the person's ID and the service name; for
 * OpenBankAccount it also carries identity claims.
 *
 * TCC has no status endpoint and sends no callback when the request times out or the
 * user picks the wrong number, so the SDK expires transactions locally from the
 * service window. Callbacks require both the API key and a valid signature.
 */
final class TccDriver extends AbstractHttpDriver
{
    private const BASE_URLS = [
        'preproduction' => 'https://pre-api.tcc-ltd.sa/nafath-app',
        'production' => 'https://api.tcc-ltd.sa/nafath-app',
    ];

    private const REQUEST_PATH = '/api/v1/client/authorize/';

    public function request(NafathRequest $request): NafathTransaction
    {
        $service = $this->service($request->service);

        $headers = ['Authorization' => 'apikey '.$this->requiredConfig('api_key', 'NAFATH_TCC_API_KEY')];

        if ($request->endUserIp !== null && ($this->config['send_end_user_ip'] ?? true) !== false) {
            $headers['X-USER-IP'] = $request->endUserIp;
        }

        $body = $this->postJson('request', $this->requestUrl(), [
            'id' => $request->nationalId,
            'action' => 'SpRequest',
            'service' => $service->name,
        ], $headers);

        $transId = self::str($body, 'transId');
        $random = self::str($body, 'random');

        if ($transId === null || $random === null) {
            throw ProviderException::from($this->name(), ProviderError::Unknown, null, 'The response did not include transId and random.');
        }

        return new NafathTransaction(
            transId: $transId,
            random: $random,
            status: NafathStatus::Waiting,
            raw: $body,
            service: $service->name,
        );
    }

    public function status(StatusQuery $query): NafathTransaction
    {
        throw UnsupportedCapabilityException::for($this->name(), Capability::Polling);
    }

    public function details(StatusQuery $query): NafathIdentity
    {
        throw UnsupportedCapabilityException::for($this->name(), Capability::Details);
    }

    public function parseCallback(VerifiedCallback $callback): CallbackResult
    {
        if (! $callback->hasSignedClaims()) {
            throw CallbackVerificationException::reason('TCC callbacks must carry a verified signed token.');
        }

        $claims = $callback->claims;
        $transId = self::str($claims, 'transId');

        if ($transId === null) {
            throw CallbackVerificationException::reason('the signed token has no transId claim.');
        }

        $nationalId = self::str($claims, 'PersonId') ?? self::str($claims, 'id');

        return new CallbackResult(
            transId: $transId,
            status: NafathStatus::fromProvider(Cast::string($claims['status'] ?? 'ERROR')),
            identity: self::identity($claims, $nationalId),
            ackBody: $this->configString('ack_body', '') ?? '',
            raw: [],
            nationalId: $nationalId,
            service: self::str($claims, 'ServiceName'),
        );
    }

    public function callbackPolicy(): CallbackPolicy
    {
        return new CallbackPolicy(['api_key', 'jwt'], confirmStatus: false);
    }

    public function supports(Capability $capability): bool
    {
        return match ($capability) {
            Capability::Callback, Capability::IdentityInCallback => true,
            Capability::Polling, Capability::Details, Capability::StatusRequiresNationalId => false,
        };
    }

    public function name(): string
    {
        return 'tcc';
    }

    protected function defaultServices(): array
    {
        return TccServices::catalogue($this->defaultServiceTimeout());
    }

    protected function acceptsUnknownServices(): bool
    {
        return false;
    }

    protected function assertSuccessful(ResponseInterface $response, array $body): void
    {
        if (TccErrorCodes::isError($body)) {
            $code = Cast::string($body['status'] ?? '');
            $message = Cast::string($body['message'] ?? '');

            throw ProviderException::from(
                $this->name(),
                TccErrorCodes::categorize($code, $message),
                $code,
                $message !== '' ? $message : null,
                self::str($body, 'trace'),
            );
        }

        parent::assertSuccessful($response, $body);
    }

    private function requestUrl(): string
    {
        return rtrim($this->baseUrl(), '/').'/'.ltrim($this->configString('request_path', self::REQUEST_PATH) ?? self::REQUEST_PATH, '/');
    }

    private function baseUrl(): string
    {
        $explicit = $this->configString('base_url');
        if ($explicit !== null) {
            return $explicit;
        }

        $environment = $this->configString('environment', 'preproduction') ?? 'preproduction';

        if (! isset(self::BASE_URLS[$environment])) {
            throw new ConfigurationException(sprintf(
                'Unknown TCC environment "%s". Use "preproduction" or "production", or set drivers.tcc.base_url.',
                $environment
            ));
        }

        return self::BASE_URLS[$environment];
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private static function identity(array $claims, ?string $nationalId): ?NafathIdentity
    {
        $id = self::str($claims, 'id') ?? $nationalId;

        $hasIdentity = isset($claims['full_name#ar']) || isset($claims['full_name#en'])
            || isset($claims['first_name#ar']) || isset($claims['first_name#en']);

        if ($id === null || ! $hasIdentity) {
            return null;
        }

        return new NafathIdentity(
            idNumber: $id,
            firstNameAr: self::str($claims, 'first_name#ar'),
            firstNameEn: self::str($claims, 'first_name#en'),
            fatherNameAr: self::str($claims, 'father_name#ar'),
            fatherNameEn: self::str($claims, 'father_name#en'),
            grandfatherNameAr: self::str($claims, 'grand_name#ar'),
            grandfatherNameEn: self::str($claims, 'grand_name#en'),
            familyNameAr: self::str($claims, 'family_name#ar'),
            familyNameEn: self::str($claims, 'family_name#en'),
            fullNameAr: self::str($claims, 'full_name#ar'),
            fullNameEn: self::str($claims, 'full_name#en'),
            dateOfBirthGregorian: self::str($claims, 'dob#g'),
            dateOfBirthHijri: self::str($claims, 'dob#h'),
            gender: self::str($claims, 'gender'),
            nationalityCode: self::str($claims, 'nationality'),
            nationalityAr: self::str($claims, 'nationality#ar'),
            nationalityEn: self::str($claims, 'nationality#en'),
            idIssueDateGregorian: self::str($claims, 'id_issue_date#g'),
            idIssueDateHijri: self::str($claims, 'id_issue_date#h'),
            idExpiryDateGregorian: self::str($claims, 'id_expiry_date#g'),
            idExpiryDateHijri: self::str($claims, 'id_expiry_date#h'),
            idVersion: self::str($claims, 'id_version'),
            idIssuePlaceAr: self::str($claims, 'card_issue_place#ar'),
            idIssuePlaceEn: self::str($claims, 'card_issue_place#en'),
            preferredLanguage: self::str($claims, 'language'),
            raw: $claims,
        );
    }
}
