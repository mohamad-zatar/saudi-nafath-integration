<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Laravel\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use MohamadZatar\Nafath\Core\Exception\CallbackVerificationException;
use MohamadZatar\Nafath\Core\Exception\TransactionNotFoundException;
use MohamadZatar\Nafath\Laravel\Http\CallbackHandler;
use MohamadZatar\Nafath\Laravel\Http\CallbackRequestFactory;
use Psr\Log\LoggerInterface;

/**
 * Receives provider callbacks on POST /{prefix}/callback/{driver}.
 *
 * Only drivers listed in nafath.routes.drivers are accepted, so a caller cannot pick a
 * driver you never configured. Failures return a bare status with no reason in the
 * body; the reason is logged without the request payload.
 */
final class NafathCallbackController
{
    public function __construct(
        private readonly CallbackHandler $handler,
        private readonly LoggerInterface $logger,
    ) {}

    public function __invoke(Request $request, string $driver): Response
    {
        $enabled = (array) config('nafath.routes.drivers', []);

        if (! in_array($driver, $enabled, true)) {
            return new Response('', 404);
        }

        try {
            $ack = $this->handler->handle($driver, CallbackRequestFactory::fromLaravel($request));
        } catch (TransactionNotFoundException) {
            return new Response('', 404);
        } catch (CallbackVerificationException $e) {
            $this->logger->warning('Nafath callback rejected', ['driver' => $driver, 'reason' => $e->getMessage()]);

            return new Response('', 401);
        }

        return new Response($ack, 200);
    }
}
