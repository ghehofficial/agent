<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A set of tools: a sample system, an imported API spec or an MCP server.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $kind
 * @property string $slug
 * @property string $name
 * @property string|null $base_url
 * @property string|null $auth_header
 * @property string|null $auth_value
 */
class System extends Model
{
    protected $guarded = [];

    protected $hidden = ['auth_value'];

    protected function casts(): array
    {
        return ['auth_value' => 'encrypted'];
    }

    /** @return HasMany<Tool, $this> */
    public function tools(): HasMany
    {
        return $this->hasMany(Tool::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isSample(): bool
    {
        return $this->kind === 'sample';
    }
}
