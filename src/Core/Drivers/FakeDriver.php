<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Drivers;

use MohamadZatar\Nafath\Core\Contracts\Driver;
use MohamadZatar\Nafath\Core\Dto\CallbackPolicy;
use MohamadZatar\Nafath\Core\Dto\CallbackRequest;
use MohamadZatar\Nafath\Core\Dto\CallbackResult;
use MohamadZatar\Nafath\Core\Dto\NafathIdentity;
use MohamadZatar\Nafath\Core\Dto\NafathRequest;
use MohamadZatar\Nafath\Core\Dto\NafathTransaction;
use MohamadZatar\Nafath\Core\Dto\Service;
use MohamadZatar\Nafath\Core\Dto\StatusQuery;
use MohamadZatar\Nafath\Core\Dto\VerifiedCallback;
use MohamadZatar\Nafath\Core\Enum\Capability;
use MohamadZatar\Nafath\Core\Enum\NafathStatus;
use MohamadZatar\Nafath\Core\Enum\ProviderError;
use MohamadZatar\Nafath\Core\Exception\ProviderException;
use MohamadZatar\Nafath\Core\Exception\TransportException;
use MohamadZatar\Nafath\Core\Support\Cast;

/**
 * A deterministic, network-free driver for testing applications that use this SDK.
 *
 * Callbacks need no authentication, but their status is ignored: the outcome is read
 * from the scripted status, exactly as for a provider whose callbacks are confirmed
 * out of band. Refused in production unless explicitly allowed.
 */
final class FakeDriver implements Driver
{
    private NafathStatus $nextStatus = NafathStatus::Completed;

    private ?NafathIdentity $identity = null;

    private bool $throwOnStatus = false;

    private ?ProviderError $refusal = null;

    private int $timeout = 60;

    private int $sequence = 0;

    /** @var list<NafathRequest> */
    private array $requests = [];

    /** @var list<string> */
    private array $statusCalls = [];

    public function willComplete(?NafathIdentity $identity = null): static
    {
        $this->nextStatus = NafathStatus::Completed;
        $this->identity = $identity;

        return $this;
    }

    public function willReject(): static
    {
        $this->nextStatus = NafathStatus::Rejected;

        return $this;
    }

    public function willExpire(): static
    {
        $this->nextStatus = NafathStatus::Expired;

        return $this;
    }

    public function willStayWaiting(): static
    {
        $this->nextStatus = NafathStatus::Waiting;

        return $this;
    }

    public function willFail(NafathStatus $status = NafathStatus::Error): static
    {
        $this->nextStatus = $status;

        return $this;
    }

    /**
     * Make the next request() calls fail the way a provider would, e.g. with
     * ProviderError::ActiveTransaction.
     */
    public function willRefuseRequests(ProviderError $error): static
    {
        $this->refusal = $error;

        return $this;
    }

    public function willThrowTransportErrorOnStatus(): static
    {
        $this->throwOnStatus = true;

        return $this;
    }

    public function withTimeout(int $seconds): static
    {
        $this->timeout = $seconds;

        return $this;
    }

    public function request(NafathRequest $request): NafathTransaction
    {
        if ($this->refusal !== null) {
            throw ProviderException::from($this->name(), $this->refusal, 'FAKE');
        }

        $this->requests[] = $request;
        $this->sequence++;

        return new NafathTransaction(
            transId: sprintf('fake-%s-%d', substr(hash('sha256', $request->nationalId), 0, 10), $this->sequence),
            random: (string) (10 + ($this->sequence * 7) % 90),
            status: NafathStatus::Waiting,
            service: $request->service,
        );
    }

    public function status(StatusQuery $query): NafathTransaction
    {
        $this->statusCalls[] = $query->transId;

        if ($this->throwOnStatus) {
            throw TransportException::from('Fake transport error on status().');
        }

        return new NafathTransaction($query->transId, $query->random, $this->nextStatus);
    }

    public function details(StatusQuery $query): NafathIdentity
    {
        return $this->identity ?? new NafathIdentity(idNumber: $query->nationalId ?? '1000000000');
    }

    public function parseCallback(VerifiedCallback $callback): CallbackResult
    {
        $payload = $callback->body();

        return new CallbackResult(
            transId: Cast::string($payload['transId'] ?? ''),
            status: NafathStatus::fromProvider(Cast::string($payload['status'] ?? 'ERROR')),
            identity: $this->identity,
            raw: [],
        );
    }

    public function callbackPolicy(): CallbackPolicy
    {
        return new CallbackPolicy([], confirmStatus: true);
    }

    public function service(string $name): Service
    {
        return new Service($name, $this->timeout);
    }

    /**
     * Build the callback request the fake provider would send for a transaction.
     */
    public function callbackFor(string $transId): CallbackRequest
    {
        return new CallbackRequest(
            method: 'POST',
            query: [],
            headers: ['content-type' => 'application/json'],
            rawBody: json_encode(['transId' => $transId, 'status' => $this->nextStatus->value], JSON_THROW_ON_ERROR),
            ip: '127.0.0.1',
        );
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
        return 'fake';
    }

    public function isExperimental(): bool
    {
        return false;
    }

    /**
     * @return list<NafathRequest>
     */
    public function recordedRequests(): array
    {
        return $this->requests;
    }

    /**
     * @return list<string>
     */
    public function recordedStatusCalls(): array
    {
        return $this->statusCalls;
    }

    public function assertRequested(string $nationalId, ?string $service = null): void
    {
        foreach ($this->requests as $request) {
            if ($request->nationalId === $nationalId && ($service === null || $request->service === $service)) {
                return;
            }
        }

        throw new \RuntimeException(sprintf('Expected a Nafath request for "%s", but none was recorded.', $nationalId));
    }

    public function assertNothingRequested(): void
    {
        if ($this->requests !== []) {
            throw new \RuntimeException(sprintf('Expected no Nafath requests, but %d were recorded.', count($this->requests)));
        }
    }
}
