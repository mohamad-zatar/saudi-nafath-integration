<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Callback\Verifiers;

use MohamadZatar\Nafath\Core\Contracts\CallbackVerifier;
use MohamadZatar\Nafath\Core\Dto\CallbackRequest;
use MohamadZatar\Nafath\Core\Exception\CallbackVerificationException;

/**
 * Rejects callbacks whose source IP is outside the allowlist (single IPs or CIDR ranges).
 *
 * Config: allow (list of addresses or ranges). This is an additional factor only; no
 * driver accepts it as sufficient on its own. Behind a load balancer, configure your
 * framework's trusted proxies so the client IP is resolved correctly.
 */
final class IpAllowlistVerifier implements CallbackVerifier
{
    public function verify(CallbackRequest $request, array $config): ?array
    {
        $allow = array_values(array_filter(
            (array) ($config['allow'] ?? []),
            static fn (mixed $entry): bool => is_string($entry) && $entry !== ''
        ));

        if ($allow === []) {
            throw CallbackVerificationException::reason('the ip_allowlist factor has an empty allowlist.');
        }

        foreach ($allow as $entry) {
            /** @var string $entry */
            if (self::matches($request->ip, $entry)) {
                return null;
            }
        }

        throw CallbackVerificationException::reason(sprintf('source IP %s is not allowlisted.', $request->ip));
    }

    public static function matches(string $ip, string $entry): bool
    {
        $address = @inet_pton($ip);

        if ($address === false) {
            return false;
        }

        if (! str_contains($entry, '/')) {
            $candidate = @inet_pton($entry);

            return $candidate !== false && hash_equals($candidate, $address);
        }

        [$subnet, $bits] = explode('/', $entry, 2);
        $network = @inet_pton($subnet);

        if ($network === false || strlen($network) !== strlen($address) || ! ctype_digit($bits)) {
            return false;
        }

        $bits = (int) $bits;
        if ($bits > strlen($address) * 8) {
            return false;
        }

        $fullBytes = intdiv($bits, 8);
        if (substr($address, 0, $fullBytes) !== substr($network, 0, $fullBytes)) {
            return false;
        }

        $remaining = $bits % 8;
        if ($remaining === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $remaining)) & 0xFF;

        return (ord($address[$fullBytes]) & $mask) === (ord($network[$fullBytes]) & $mask);
    }
}
