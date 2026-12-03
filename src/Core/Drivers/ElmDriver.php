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
use MohamadZatar\Nafath\Core\Support\Cast;

/**
 * @experimental Driver for the direct Elm route (nafath.api.elm.sa).
 *
 * Elm's endpoint paths and APP-ID header are publicly reported; request and response
 * schemas are only shared with onboarded service providers. Field names are therefore
 * driven by drivers.elm.field_map, and the outcome of every callback is re-read from
 * the status endpoint. Config shapes may change in a minor release.
 */
final class ElmDriver extends AbstractHttpDriver
{
    private const PATHS = [
        'request' => '/api/v1/mfa/request',
        'status' => '/api/v1/mfa/request/status',
        'info' => '/api/v1/mfa/request/info',
    ];

    public function isExperimental(): bool
    {
        return true;
    }

    public function request(NafathRequest $request): NafathTransaction
    {
        $service = $this->service($request->service);

        $body = [$this->field('national_id', 'nationalId') => $request->nationalId];
        if (($this->config['send_service'] ?? true) !== false) {
            $body[$this->field('service', 'service')] = $service->name;
        }

        $result = $this->postJson('request', $this->url('request'), $body, $this->authHeaders());

        $transId = self::str($result, $this->field('trans_id', 'transId'));

        if ($transId === null) {
            throw ProviderException::from($this->name(), ProviderError::Unknown, null, 'The response did not include a transaction id.');
        }

        return new NafathTransaction(
            transId: $transId,
            random: self::str($result, $this->field('random', 'random')),
            status: NafathStatus::Waiting,
            raw: $result,
            service: $service->name,
        );
    }

    public function status(StatusQuery $query): NafathTransaction
    {
        $result = $this->postJson('status', $this->url('status'), array_filter([
            $this->field('trans_id', 'transId') => $query->transId,
            $this->field('random', 'random') => $query->random,
            $this->field('national_id', 'nationalId') => $query->nationalId,
        ], static fn (?string $v): bool => $v !== null && $v !== ''), $this->authHeaders());

        return new NafathTransaction(
            transId: $query->transId,
            random: $query->random,
            status: NafathStatus::fromProvider(Cast::string($result[$this->field('status', 'status')] ?? 'ERROR')),
            raw: $result,
        );
    }

    public function details(StatusQuery $query): NafathIdentity
    {
        $params = array_filter([
            $this->field('national_id', 'nationalId') => $query->nationalId,
            $this->field('trans_id', 'transId') => $query->transId,
            $this->field('random', 'random') => $query->random,
        ], static fn (?string $v): bool => $v !== null && $v !== '');

        $result = $this->get('details', $this->url('info').'?'.http_build_query($params), $this->authHeaders());

        return new NafathIdentity(
            idNumber: Cast::string($result[$this->field('id_number', 'idNumber')] ?? $query->nationalId ?? ''),
            raw: $result,
        );
    }

    public function parseCallback(VerifiedCallback $callback): CallbackResult
    {
        $payload = $callback->body();

        return new CallbackResult(
            transId: Cast::string($payload[$this->field('trans_id', 'transId')] ?? ''),
            status: NafathStatus::fromProvider(Cast::string($payload[$this->field('status', 'status')] ?? 'ERROR')),
            raw: [],
        );
    }

    public function callbackPolicy(): CallbackPolicy
    {
        return new CallbackPolicy([], confirmStatus: true);
    }

    public function supports(Capability $capability): bool
    {
        return match ($capability) {
            Capability::Polling, Capability::Callback, Capability::Details => true,
            Capability::IdentityInCallback, Capability::StatusRequiresNationalId => false,
        };
    }

    public function name(): string
    {
        return 'elm';
    }

    private function url(string $operation): string
    {
        $base = rtrim($this->configString('base_url', 'https://nafath.api.elm.sa') ?? 'https://nafath.api.elm.sa', '/');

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
        $headers = ['APP-ID' => $this->requiredConfig('app_id', 'NAFATH_ELM_APP_ID')];

        $appKey = $this->configString('app_key');
        if ($appKey !== null) {
            $headers['APP-KEY'] = $appKey;
        }

        return $headers;
    }

    private function field(string $logical, string $default): string
    {
        /** @var array<string, mixed> $map */
        $map = (array) ($this->config['field_map'] ?? []);

        return is_string($map[$logical] ?? null) && $map[$logical] !== '' ? $map[$logical] : $default;
    }
}
