<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $code
 * @property string|null $note
 * @property int $uses_left
 * @property int $used
 * @property Carbon|null $expires_at
 */
class InviteCode extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    public function usable(): bool
    {
        return $this->uses_left > 0 && ($this->expires_at === null || $this->expires_at->isFuture());
    }
}
