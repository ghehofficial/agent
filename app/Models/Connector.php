<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A ready-made connector with the business's own keys.
 *
 * @property string $id
 * @property int $user_id
 * @property string $kind
 * @property array<string, string> $secrets
 * @property array<string, mixed>|null $settings
 * @property string $status
 * @property string|null $last_error
 * @property Carbon|null $verified_at
 */
class Connector extends Model
{
    use HasUlids;

    public const KINDS = ['whatsapp', 'ghl', 'sheets', 'shopify'];

    protected $guarded = [];

    protected $hidden = ['secrets'];

    protected function casts(): array
    {
        return ['secrets' => 'encrypted:array', 'settings' => 'array', 'verified_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function secret(string $key): ?string
    {
        $value = $this->secrets[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
