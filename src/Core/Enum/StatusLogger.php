<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Enum;

use Psr\Log\LoggerInterface;

/**
 * Holds the optional logger used by {@see NafathStatus::fromProvider()}.
 *
 * PHP enums cannot declare properties, so the logger lives here and the enum
 * delegates to it.
 *
 * @internal
 */
final class StatusLogger
{
    private static ?LoggerInterface $logger = null;

    public static function set(?LoggerInterface $logger): void
    {
        self::$logger = $logger;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function warning(string $message, array $context = []): void
    {
        self::$logger?->warning($message, $context);
    }
}
