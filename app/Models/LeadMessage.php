<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $lead_id
 * @property string $direction
 * @property string $body
 * @property string|null $kind
 * @property string $status
 * @property string|null $reason
 * @property string|null $external_id
 * @property string|null $run_id
 * @property-read Lead $lead
 */
class LeadMessage extends Model
{
    protected $guarded = [];

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }
}
