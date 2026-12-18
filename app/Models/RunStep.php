<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of the audit log.
 *
 * @property int $id
 * @property string $run_id
 * @property string $kind
 * @property string|null $tool
 * @property string|null $system
 * @property string|null $tool_use_id
 * @property array<string, mixed>|null $input
 * @property string|null $output
 * @property string $status
 * @property int|null $ms
 */
class RunStep extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['input' => 'array'];
    }

    /** @return BelongsTo<Run, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(Run::class);
    }
}
