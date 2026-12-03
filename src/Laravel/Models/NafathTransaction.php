<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Laravel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * Eloquent record of a Nafath transaction.
 *
 * Sensitive columns are hidden from array/JSON serialization so they cannot leak
 * through queue payloads, API responses, or debug output. The raw provider payload is
 * encrypted at rest.
 *
 * @property string $uuid
 * @property string $driver
 * @property string $trans_id
 * @property string|null $service
 * @property string|null $random
 * @property string $status
 * @property Carbon|null $requested_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $expires_at
 */
class NafathTransaction extends Model
{
    protected $guarded = [];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'raw_response',
        'national_id_hash',
        'national_id_encrypted',
        'random',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'raw_response' => 'encrypted:array',
        'national_id_encrypted' => 'encrypted',
        'requested_at' => 'datetime',
        'completed_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function getTable(): string
    {
        $table = config('nafath.storage.table', 'nafath_transactions');

        return is_string($table) ? $table : 'nafath_transactions';
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
