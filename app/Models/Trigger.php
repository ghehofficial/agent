<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $event
 * @property string $task
 * @property list<int>|null $system_ids
 * @property string $secret
 * @property bool $enabled
 * @property Carbon|null $last_run_at
 * @property string|null $last_status
 */
class Trigger extends Model
{
    protected $guarded = [];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return ['system_ids' => 'array', 'secret' => 'encrypted', 'enabled' => 'boolean', 'last_run_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
