<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Http;

use Http\Discovery\Psr18ClientDiscovery;
use MohamadZatar\Nafath\Core\Exception\ConfigurationException;
use Psr\Http\Client\ClientInterface;

/**
 * Resolves a PSR-18 HTTP client.
 *
 * Accepts an explicit client (the Laravel bridge injects one built on Guzzle) or
 * discovers one via php-http/discovery when the host provides no client of its own.
 */
final class PsrClientFactory
{
    public function __construct(
        private readonly ?ClientInterface $client = null,
    ) {}

    public function make(): ClientInterface
    {
        if ($this->client instanceof ClientInterface) {
            return $this->client;
        }

        if (class_exists(Psr18ClientDiscovery::class)) {
            /** @var ClientInterface $discovered */
            $discovered = Psr18ClientDiscovery::find();

            return $discovered;
        }

        throw new ConfigurationException(
            'No PSR-18 HTTP client available. Install one (e.g. symfony/http-client + nyholm/psr7, '
            .'or guzzlehttp/guzzle) or pass a client explicitly.'
        );
    }
}
