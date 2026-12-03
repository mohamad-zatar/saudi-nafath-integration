<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Laravel\Http;

use MohamadZatar\Nafath\Core\Callback\CallbackProcessor;
use MohamadZatar\Nafath\Core\Dto\CallbackRequest;
use MohamadZatar\Nafath\Core\Exception\CallbackVerificationException;
use MohamadZatar\Nafath\Core\Exception\TransactionNotFoundException;
use MohamadZatar\Nafath\Laravel\Jobs\ConfirmNafathCallback;
use MohamadZatar\Nafath\Laravel\Support\TerminalEvents;

/**
 * Runs the core callback pipeline and turns its outcome into Laravel events and jobs.
 */
final class CallbackHandler
{
    public function __construct(private readonly CallbackProcessor $processor) {}

    /**
     * @return string the acknowledgement body to return with HTTP 200
     *
     * @throws CallbackVerificationException when authentication or binding fails.
     * @throws TransactionNotFoundException when the transaction is unknown.
     */
    public function handle(string $driver, CallbackRequest $request): string
    {
        $outcome = $this->processor->process($driver, $request);

        if ($outcome->deferred) {
            ConfirmNafathCallback::dispatch($driver, $outcome->transId);
        }

        if ($outcome->transitionedTo !== null) {
            TerminalEvents::dispatch($driver, $outcome->transId, $outcome->transitionedTo, $outcome->identity);
        }

        return $outcome->ackBody;
    }
}
