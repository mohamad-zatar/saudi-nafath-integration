<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Dto;

use JsonException;

/**
 * A framework-neutral representation of an inbound provider callback.
 *
 * The Laravel bridge builds this from an Illuminate request; a Symfony or plain-PHP
 * host can build it from its own request object. $rawBody is the untouched request
 * bytes and is the input for HMAC verification — never re-encode it.
 */
final class CallbackRequest
{
    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, string|array<int, string>>  $headers  header names should be lower-cased
     */
    public function __construct(
        public readonly string $method,
        public readonly array $query,
        public readonly array $headers,
        public readonly string $rawBody,
        public readonly string $ip,
    ) {}

    /**
     * Decode the JSON body.
     *
     * @return array<string, mixed>
     *
     * @throws JsonException when the body is not valid JSON.
     */
    public function json(): array
    {
        if ($this->rawBody === '') {
            return [];
        }

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($this->rawBody, true, 512, JSON_THROW_ON_ERROR);

        return $decoded;
    }

    public function header(string $name): ?string
    {
        $value = $this->headers[strtolower($name)] ?? null;

        if (is_array($value)) {
            return $value[0] ?? null;
        }

        return $value;
    }
}
