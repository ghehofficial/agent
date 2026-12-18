<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property string $public_key
 * @property string $title
 * @property list<string> $origins
 * @property list<int>|null $system_ids
 * @property list<string>|null $tasks
 * @property bool $enabled
 */
class Embed extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['origins' => 'array', 'system_ids' => 'array', 'tasks' => 'array', 'enabled' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function allows(?string $origin): bool
    {
        return $origin !== null && in_array(rtrim($origin, '/'), $this->origins, true);
    }
}
