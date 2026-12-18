<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $user_id
 * @property string $level
 * @property array<string, string> $rules
 * @property string|null $business_info
 * @property string|null $handoff_contact
 * @property string $stop_word
 * @property bool $enabled
 */
class LeadSetting extends Model
{
    public const LEVELS = ['draft', 'safe', 'full'];

    public const KINDS = [
        'greeting' => 'Greeting and hours',
        'faq' => 'FAQ answer',
        'link' => 'Booking or order link',
        'price' => 'Prices and discounts',
        'refund' => 'Refunds and complaints',
        'other' => 'Anything else',
    ];

    public const DEFAULT_RULES = [
        'greeting' => 'send', 'faq' => 'send', 'link' => 'send',
        'price' => 'ask', 'refund' => 'ask', 'other' => 'ask',
    ];

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['rules' => 'array', 'enabled' => 'boolean'];
    }

    public static function for(User $user): self
    {
        // Defaults set here too: a just-created model lacks the DB defaults
        return static::query()->firstOrCreate(['user_id' => $user->id], [
            'rules' => self::DEFAULT_RULES, 'level' => 'draft', 'stop_word' => 'STOP', 'enabled' => true,
        ]);
    }
}
