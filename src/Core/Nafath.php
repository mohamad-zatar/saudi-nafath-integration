<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use MohamadZatar\Nafath\Core\Contracts\Driver;
use MohamadZatar\Nafath\Core\Contracts\TransactionRepository;
use MohamadZatar\Nafath\Core\Dto\NafathIdentity;
use MohamadZatar\Nafath\Core\Dto\NafathRequest;
use MohamadZatar\Nafath\Core\Dto\NafathTransaction;
use MohamadZatar\Nafath\Core\Dto\StatusQuery;
use MohamadZatar\Nafath\Core\Dto\StoredTransaction;
use MohamadZatar\Nafath\Core\Enum\Capability;
use MohamadZatar\Nafath\Core\Enum\NafathStatus;
use MohamadZatar\Nafath\Core\Exception\ConfigurationException;
use MohamadZatar\Nafath\Core\Exception\ProviderException;
use MohamadZatar\Nafath\Core\Exception\UnsupportedCapabilityException;
use MohamadZatar\Nafath\Core\Exception\ValidationException;

/**
 * The framework-agnostic entry point to the SDK.
 *
 * start() is the method most applications want: it sends the request, computes a
 * server-side deadline from the service window, and records the transaction so the
 * callback can be matched to it. request() is the low-level call that does neither.
 */
final class Nafath
{
    public function __construct(
        private readonly DriverManager $manager,
        private readonly ?TransactionRepository $repository = null,
    ) {}

    public function driver(?string $name = null): Driver
    {
        return $this->manager->driver($name);
    }

    public function manager(): DriverManager
    {
        return $this->manager;
    }

    /**
     * Start a verification and record it.
     *
     * Pass a subject (e.g. your user model's type and key) to find the person again
     * from the completion event.
     *
     * @throws ValidationException for a malformed ID or an unknown service.
     * @throws ProviderException when the provider refuses the request.
     */
    public function start(
        string|NafathRequest $request,
        ?string $driver = null,
        ?string $subjectType = null,
        string|int|null $subjectId = null,
    ): NafathTransaction {
        $repository = $this->repository();
        $request = is_string($request) ? new NafathRequest($request) : $request;
        $driverName = $driver ?? $this->manager->defaultDriver();
        $instance = $this->manager->driver($driverName);

        $service = $instance->service($request->service);
        $tx = $instance->request($request);

        if ($tx->expiresAt === null) {
            $timing = $this->manager->transactionConfig();
            $seconds = ($service->timeoutSeconds ?? $timing['default_timeout_seconds']) + $timing['grace_seconds'];
            $tx = $tx->withExpiry(self::now()->add(new DateInterval('PT'.$seconds.'S')));
        }

        if ($tx->service === null) {
            $tx = $tx->withService($service->name);
        }

        $repository->create($driverName, $tx, $request->nationalId, $subjectType, $subjectId === null ? null : (string) $subjectId);

        return $tx;
    }

    /**
     * Send a verification request without recording it. Prefer start().
     */
    public function request(string|NafathRequest $request, ?string $driver = null): NafathTransaction
    {
        $request = is_string($request) ? new NafathRequest($request) : $request;

        return $this->manager->driver($driver)->request($request);
    }

    /**
     * Look up a recorded transaction. Use effectiveStatus() on the result to show the
     * user an up-to-date outcome, including expiry that has not been swept yet.
     */
    public function find(string $transId, ?string $driver = null): ?StoredTransaction
    {
        return $this->repository()->find($driver ?? $this->manager->defaultDriver(), $transId);
    }

    public function status(StatusQuery $query, ?string $driver = null): NafathTransaction
    {
        return $this->manager->driver($driver)->status($query);
    }

    public function details(StatusQuery $query, ?string $driver = null): NafathIdentity
    {
        return $this->manager->driver($driver)->details($query);
    }

    /**
     * Mark every overdue waiting transaction as expired.
     *
     * Needed because some providers send nothing when a request times out. Returns the
     * transactions this call expired, so each can be reported exactly once.
     *
     * @return list<StoredTransaction>
     */
    public function expireOverdue(int $limit = 500): array
    {
        $repository = $this->repository();
        $expired = [];

        foreach ($repository->overdue(self::now(), $limit) as $tx) {
            if ($repository->transitionIfNotTerminal($tx->driver, $tx->transId, NafathStatus::Expired)) {
                $expired[] = $tx;
            }
        }

        return $expired;
    }

    /**
     * Poll until the transaction reaches a final status or polling is exhausted.
     * For CLI and queued jobs; web flows should use callbacks.
     */
    public function await(string $transId, ?string $random = null, ?string $nationalId = null, ?string $driver = null): NafathTransaction
    {
        $instance = $this->manager->driver($driver);

        if (! $instance->supports(Capability::Polling)) {
            throw UnsupportedCapabilityException::for($instance->name(), Capability::Polling);
        }

        $polling = $this->manager->pollingConfig();
        $query = new StatusQuery($transId, $random, $nationalId);
        $last = $instance->status($query);

        for ($attempt = 1; $attempt < $polling['max_attempts'] && ! $last->isTerminal(); $attempt++) {
            sleep($polling['interval']);
            $last = $instance->status($query);
        }

        return $last;
    }

    private function repository(): TransactionRepository
    {
        if ($this->repository === null) {
            throw new ConfigurationException('No transaction repository is configured. Pass one to the Nafath constructor to use start(), find() and callbacks.');
        }

        return $this->repository;
    }

    private static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
}
