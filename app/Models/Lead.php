<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $channel
 * @property string|null $name
 * @property string|null $phone
 * @property string|null $external_id
 * @property string|null $rating
 * @property string $status
 * @property string|null $summary
 * @property string|null $crm_contact_id
 * @property bool $sheet_logged
 * @property bool $opted_out
 * @property Carbon|null $last_in_at
 * @property int|null $drafts_count
 */
class Lead extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['sheet_logged' => 'boolean', 'opted_out' => 'boolean', 'last_in_at' => 'datetime'];
    }

    /** @return HasMany<LeadMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(LeadMessage::class)->orderBy('id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // WhatsApp allows free-form replies only within 24 hours of the customer's last message
    public function windowOpen(): bool
    {
        return $this->last_in_at !== null && $this->last_in_at->gt(now()->subDay());
    }
}
