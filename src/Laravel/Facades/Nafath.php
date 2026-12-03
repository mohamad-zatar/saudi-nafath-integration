<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Laravel\Facades;

use Illuminate\Support\Facades\Facade;
use MohamadZatar\Nafath\Core\Nafath as NafathManager;

/**
 * @method static \MohamadZatar\Nafath\Core\Dto\NafathTransaction start(string|\MohamadZatar\Nafath\Core\Dto\NafathRequest $request, ?string $driver = null, ?string $subjectType = null, string|int|null $subjectId = null)
 * @method static \MohamadZatar\Nafath\Core\Dto\StoredTransaction|null find(string $transId, ?string $driver = null)
 * @method static \MohamadZatar\Nafath\Core\Dto\NafathTransaction request(string|\MohamadZatar\Nafath\Core\Dto\NafathRequest $request, ?string $driver = null)
 * @method static \MohamadZatar\Nafath\Core\Dto\NafathTransaction status(\MohamadZatar\Nafath\Core\Dto\StatusQuery $query, ?string $driver = null)
 * @method static \MohamadZatar\Nafath\Core\Dto\NafathIdentity details(\MohamadZatar\Nafath\Core\Dto\StatusQuery $query, ?string $driver = null)
 * @method static \MohamadZatar\Nafath\Core\Dto\NafathTransaction await(string $transId, ?string $random = null, ?string $nationalId = null, ?string $driver = null)
 * @method static list<\MohamadZatar\Nafath\Core\Dto\StoredTransaction> expireOverdue(int $limit = 500)
 * @method static \MohamadZatar\Nafath\Core\Contracts\Driver driver(?string $name = null)
 * @method static \MohamadZatar\Nafath\Core\DriverManager manager()
 *
 * @see NafathManager
 */
final class Nafath extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return NafathManager::class;
    }
}
