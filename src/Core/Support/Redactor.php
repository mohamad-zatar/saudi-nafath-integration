<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Support;

/**
 * Masks sensitive values before they reach logs, exceptions, or storage.
 *
 * redact() preserves keys and masks their values; it never removes keys, so callers
 * asserting on structure keep working. Matching is case-insensitive and recursive.
 */
final class Redactor
{
    public const MASK = '[REDACTED]';

    /**
     * @param  array<array-key, mixed>  $data
     * @param  array<int, string>  $keys  key names whose values should be masked
     * @return array<array-key, mixed>
     */
    public static function redact(array $data, array $keys): array
    {
        $needles = array_map('strtolower', $keys);

        $out = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), $needles, true)) {
                $out[$key] = self::MASK;

                continue;
            }

            $out[$key] = is_array($value) ? self::redact($value, $keys) : $value;
        }

        return $out;
    }

    /**
     * Replace each secret substring found in $subject with the mask. Empty secrets are ignored.
     *
     * @param  array<int, string>  $secrets
     */
    public static function redactString(string $subject, array $secrets): string
    {
        foreach ($secrets as $secret) {
            if ($secret === '') {
                continue;
            }

            $subject = str_replace($secret, self::MASK, $subject);
        }

        return $subject;
    }
}
