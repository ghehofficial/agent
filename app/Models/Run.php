<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property int|null $user_id
 * @property string|null $visitor
 * @property string $source
 * @property string|null $task
 * @property string $title
 * @property list<int>|null $system_ids
 * @property array<string, mixed>|null $context
 * @property string $status
 * @property list<array<string, mixed>> $messages
 * @property list<array<string, mixed>>|null $pending
 * @property string $model
 * @property string $effort
 * @property string $key_source
 * @property int $steps
 * @property int $input_tokens
 * @property int $output_tokens
 * @property string|null $error
 */
class Run extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'system_ids' => 'array',
            'context' => 'array',
            'messages' => 'array',
            'pending' => 'array',
        ];
    }

    /** @return HasMany<RunStep, $this> */
    public function runSteps(): HasMany
    {
        return $this->hasMany(RunStep::class)->orderBy('id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return Collection<int, System> */
    public function systems(): Collection
    {
        return System::query()->whereIn('id', $this->system_ids ?? [])->get();
    }
}
