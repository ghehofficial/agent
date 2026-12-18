<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $system_id
 * @property string $name
 * @property string|null $description
 * @property string|null $method
 * @property string|null $path
 * @property array<string, mixed> $input_schema
 * @property array<string, mixed>|null $meta
 * @property string $rule
 * @property-read System $system
 */
class Tool extends Model
{
    public const RULES = ['allow', 'ask', 'block'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['input_schema' => 'array', 'meta' => 'array'];
    }

    /** @return BelongsTo<System, $this> */
    public function system(): BelongsTo
    {
        return $this->belongsTo(System::class);
    }
}
