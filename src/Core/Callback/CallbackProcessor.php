<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Callback;

use DateTimeImmutable;
use DateTimeZone;
use MohamadZatar\Nafath\Core\Contracts\TransactionRepository;
use MohamadZatar\Nafath\Core\Dto\CallbackRequest;
use MohamadZatar\Nafath\Core\Dto\CallbackResult;
use MohamadZatar\Nafath\Core\Dto\StatusQuery;
use MohamadZatar\Nafath\Core\Dto\StoredTransaction;
use MohamadZatar\Nafath\Core\Enum\Capability;
use MohamadZatar\Nafath\Core\Enum\NafathStatus;
use MohamadZatar\Nafath\Core\Exception\CallbackVerificationException;
use MohamadZatar\Nafath\Core\Exception\ConfigurationException;
use MohamadZatar\Nafath\Core\Exception\TransactionNotFoundException;
use MohamadZatar\Nafath\Core\Exception\TransportException;
use MohamadZatar\Nafath\Core\Nafath;

/**
 * Turns an inbound provider callback into at most one trusted status change.
 *
 * In order:
 *  1. Authenticate: every factor the driver requires, plus any configured extras.
 *  2. Locate: the transaction must have been started by this application.
 *  3. Idempotency: a transaction that is already final is acknowledged and ignored.
 *  4. Bind: the person, service and random number in the callback must match what the
 *     transaction was started with.
 *  5. Deadline: a callback after the transaction's deadline only expires it.
 *  6. Confirm: for providers whose callbacks are unsigned, the outcome is re-read from
 *     the provider and the callback's own status is discarded.
 *  7. Transition atomically, so concurrent deliveries produce one outcome.
 */
final class CallbackProcessor
{
    public function __construct(
        private readonly Nafath $nafath,
        private readonly TransactionRepository $repository,
        private readonly CallbackAuthenticator $authenticator = new CallbackAuthenticator,
    ) {}

    /**
     * @throws CallbackVerificationException when authentication or binding fails.
     * @throws TransactionNotFoundException when the transaction is unknown.
     */
    public function process(string $driverName, CallbackRequest $request): CallbackOutcome
    {
        $driver = $this->nafath->driver($driverName);
        $config = $this->nafath->manager()->callbackConfig($driverName);

        $verified = $this->authenticator->authenticate($driver, $request, $config);
        $result = $driver->parseCallback($verified);

        if ($result->transId === '') {
            throw CallbackVerificationException::reason('the callback does not identify a transaction.');
        }

        $stored = $this->repository->find($driverName, $result->transId);

        if ($stored === null) {
            throw TransactionNotFoundException::for($driverName, $result->transId);
        }

        if ($stored->status->isTerminal()) {
            return new CallbackOutcome($result->transId, $result->ackBody, $stored);
        }

        $this->bind($stored, $result);

        if ($stored->isExpired(new DateTimeImmutable('now', new DateTimeZone('UTC')))) {
            return $this->transition($driverName, $stored, $result, NafathStatus::Expired);
        }

        $status = $result->status;

        if ($driver->callbackPolicy()->confirmStatus) {
            if (! $driver->supports(Capability::Polling)) {
                throw new ConfigurationException(sprintf('The "%s" driver confirms callbacks by polling but has no status endpoint.', $driverName));
            }

            try {
                $status = $driver->status(new StatusQuery($stored->transId, $stored->random, $stored->nationalId))->status;
            } catch (TransportException $e) {
                if (($config['on_confirmation_failure'] ?? 'defer') === 'reject') {
                    throw $e;
                }

                return new CallbackOutcome($result->transId, $result->ackBody, $stored, deferred: true);
            }
        }

        if (! $status->isTerminal()) {
            return new CallbackOutcome($result->transId, $result->ackBody, $stored);
        }

        return $this->transition($driverName, $stored, $result, $status);
    }

    private function bind(StoredTransaction $stored, CallbackResult $result): void
    {
        if ($result->nationalId !== null && ! $this->repository->nationalIdMatches($stored, $result->nationalId)) {
            throw CallbackVerificationException::reason('the callback is for a different person than the transaction.');
        }

        if ($result->service !== null && $stored->service !== null && $result->service !== $stored->service) {
            throw CallbackVerificationException::reason('the callback is for a different service than the transaction.');
        }

        if ($result->random !== null && $stored->random !== null && ! hash_equals($stored->random, $result->random)) {
            throw CallbackVerificationException::reason('the callback random number does not match.');
        }
    }

    private function transition(string $driverName, StoredTransaction $stored, CallbackResult $result, NafathStatus $status): CallbackOutcome
    {
        $won = $this->repository->transitionIfNotTerminal($driverName, $stored->transId, $status);

        return new CallbackOutcome(
            transId: $stored->transId,
            ackBody: $result->ackBody,
            transaction: $stored,
            transitionedTo: $won ? $status : null,
            identity: $won && $status === NafathStatus::Completed ? $result->identity : null,
        );
    }
}
