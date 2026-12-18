<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

// Key/value flags the admin can flip without a deploy
class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = Cache::remember('agent.settings', 60, fn () => static::query()->pluck('value', 'key')->all());

        return array_key_exists($key, $all) ? json_decode((string) $all[$key], true) : $default;
    }

    public static function put(string $key, mixed $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => json_encode($value)]);
        Cache::forget('agent.settings');
    }

    public static function flag(string $key): bool
    {
        return (bool) static::get($key, config("agent.$key"));
    }
}
