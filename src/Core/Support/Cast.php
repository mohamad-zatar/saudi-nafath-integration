<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Support;

/**
 * Coerces loosely-typed config and decoded-JSON values into scalars.
 *
 * Provider payloads and config arrays are `mixed` by nature; these helpers make the
 * coercions explicit and keep static analysis honest at the boundary.
 */
final class Cast
{
    public static function string(mixed $value, string $default = ''): string
    {
        return is_scalar($value) ? (string) $value : $default;
    }

    public static function nullableString(mixed $value): ?string
    {
        return is_scalar($value) ? (string) $value : null;
    }

    public static function int(mixed $value, int $default = 0): int
    {
        return is_numeric($value) ? (int) $value : $default;
    }
}
