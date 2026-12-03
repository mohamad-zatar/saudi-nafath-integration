<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Drivers;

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
use MohamadZatar\Nafath\Core\Exception\ProviderException;
use MohamadZatar\Nafath\Core\Exception\ValidationException;
use MohamadZatar\Nafath\Core\Support\Cast;
use Psr\Http\Message\ResponseInterface;

/**
 * Driver for the azakaw aggregator (ExtNafath API).
 *
 * Responses are wrapped in a "result" envelope that this driver unwraps. Status
 * vocabulary: WAITING, COMPLETED, REJECTED, EXPIRED, ERROR. Callbacks are unsigned JSON
 * authenticated by an "apiKey" header, so the SDK treats them only as a trigger and
 * re-reads the outcome from the status endpoint, which needs the national ID.
 *
 * @see https://documentation.azakaw.com/docs/apis/core/nafath
 */
final class AzakawDriver extends AbstractHttpDriver
{
    private const PATHS = [
        'request' => '/ExtNafath/request',
        'status' => '/ExtNafath/status',
        'details' => '/ExtNafath/details/{transId}',
    ];

    public function request(NafathRequest $request): NafathTransaction
    {
        $service = $this->service($request->service);

        $result = $this->unwrap($this->postJson('request', $this->url('request'), [
            'nationalId' => $request->nationalId,
        ], $this->authHeaders()));

        $transId = self::str($result, 'transId');

        if ($transId === null) {
            throw ProviderException::from($this->name(), ProviderError::Unknown, null, 'The response did not include a transId.');
        }

        return new NafathTransaction(
            transId: $transId,
            random: self::str($result, 'random'),
            status: NafathStatus::Waiting,
            raw: $result,
            service: $service->name,
        );
    }

    public function status(StatusQuery $query): NafathTransaction
    {
        if ($query->nationalId === null || $query->nationalId === '') {
            throw new ValidationException(
                'The azakaw driver needs the national ID to query status. Keep storage.retain_national_id enabled or pass it explicitly.'
            );
        }

        $result = $this->unwrap($this->postJson('status', $this->url('status'), [
            'transId' => $query->transId,
            'random' => $query->random,
            'nationalId' => $query->nationalId,
        ], $this->authHeaders()));

        return new NafathTransaction(
            transId: $query->transId,
            random: $query->random,
            status: NafathStatus::fromProvider(Cast::string($result['status'] ?? 'ERROR')),
            raw: $result,
        );
    }

    public function details(StatusQuery $query): NafathIdentity
    {
        $result = $this->unwrap($this->get(
            'details',
            str_replace('{transId}', rawurlencode($query->transId), $this->url('details')),
            $this->authHeaders(),
        ));

        return new NafathIdentity(
            idNumber: Cast::string($result['idNumber'] ?? $query->nationalId ?? ''),
            firstNameEn: self::str($result, 'englishFirstName'),
            fatherNameEn: self::str($result, 'englishSecondName'),
            grandfatherNameEn: self::str($result, 'englishThirdName'),
            familyNameEn: self::str($result, 'englishLastName'),
            dateOfBirthGregorian: self::str($result, 'dateOfBirthG'),
            gender: self::str($result, 'gender'),
            nationalityCode: self::str($result, 'nationalityCode'),
            nationalityEn: self::str($result, 'nationalityDesc'),
            idExpiryDateGregorian: self::str($result, 'idExpiryDateG'),
            nationalAddress: self::str($result, 'nationalAddress'),
            raw: $result,
        );
    }

    public function parseCallback(VerifiedCallback $callback): CallbackResult
    {
        $payload = $callback->body();

        return new CallbackResult(
            transId: Cast::string($payload['transId'] ?? $payload['TransId'] ?? ''),
            status: NafathStatus::fromProvider(Cast::string($payload['status'] ?? $payload['Status'] ?? 'ERROR')),
            raw: [],
            random: self::str($payload, 'random'),
        );
    }

    public function callbackPolicy(): CallbackPolicy
    {
        return new CallbackPolicy(['api_key'], confirmStatus: true);
    }

    public function supports(Capability $capability): bool
    {
        return $capability !== Capability::IdentityInCallback;
    }

    public function name(): string
    {
        return 'azakaw';
    }

    protected function assertSuccessful(ResponseInterface $response, array $body): void
    {
        if ($response->getStatusCode() === 429) {
            throw ProviderException::from($this->name(), ProviderError::RateLimited, '429');
        }

        parent::assertSuccessful($response, $body);
    }

    /**
     * @param  array<string, mixed>  $response
     * @return array<string, mixed>
     */
    private function unwrap(array $response): array
    {
        if (isset($response['result']) && is_array($response['result'])) {
            /** @var array<string, mixed> $result */
            $result = $response['result'];

            return $result;
        }

        return $response;
    }

    private function url(string $operation): string
    {
        $base = rtrim($this->requiredConfig('base_url', 'NAFATH_AZAKAW_BASE_URL'), '/');

        /** @var array<string, mixed> $paths */
        $paths = (array) ($this->config['paths'] ?? []);
        $path = is_string($paths[$operation] ?? null) && $paths[$operation] !== '' ? $paths[$operation] : self::PATHS[$operation];

        return $base.'/'.ltrim($path, '/');
    }

    /**
     * @return array<string, string>
     */
    private function authHeaders(): array
    {
        return ['Authorization' => 'Bearer '.$this->requiredConfig('token', 'NAFATH_AZAKAW_TOKEN')];
    }
}
