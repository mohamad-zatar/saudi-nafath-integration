<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Laravel\Http;

use Illuminate\Http\Request;
use MohamadZatar\Nafath\Core\Dto\CallbackRequest;

/**
 * Builds a framework-neutral {@see CallbackRequest} from a Laravel request.
 *
 * Uses the raw request content (never a re-encoded body) so HMAC verification operates
 * on exactly the bytes the provider signed.
 */
final class CallbackRequestFactory
{
    public static function fromLaravel(Request $request): CallbackRequest
    {
        $headers = [];
        foreach ($request->headers->all() as $name => $values) {
            $headers[strtolower($name)] = is_array($values) ? array_map('strval', $values) : (string) $values;
        }

        return new CallbackRequest(
            method: $request->getMethod(),
            query: self::stringKeys($request->query->all()),
            headers: $headers,
            rawBody: $request->getContent(),
            ip: (string) ($request->ip() ?? ''),
        );
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<string, mixed>
     */
    private static function stringKeys(array $values): array
    {
        $out = [];
        foreach ($values as $key => $value) {
            $out[(string) $key] = $value;
        }

        return $out;
    }
}
