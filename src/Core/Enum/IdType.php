<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Enum;

/**
 * The holder category encoded in the first digit of a Saudi identity number.
 */
enum IdType: string
{
    case Citizen = 'citizen';
    case Resident = 'resident';
    case Visitor = 'visitor';
    case UmrahVisitor = 'umrah_visitor';
    case HajjVisitor = 'hajj_visitor';
    case Unknown = 'unknown';

    public static function fromId(string $id): self
    {
        return match ($id[0] ?? '') {
            '1' => self::Citizen,
            '2' => self::Resident,
            '3', '4' => self::Visitor,
            '5' => self::UmrahVisitor,
            '6' => self::HajjVisitor,
            default => self::Unknown,
        };
    }
}
