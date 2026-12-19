<?php

namespace App\Models;

use App\Policies\SettingPolicy;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

#[UsePolicy(SettingPolicy::class)]
#[Fillable(['key', 'value'])]
class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected static function booted(): void
    {
        static::saved(function (Setting $setting): void {
            Cache::forget(static::cacheKey($setting->key));
        });

        static::deleted(function (Setting $setting): void {
            Cache::forget(static::cacheKey($setting->key));
        });
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return Cache::rememberForever(static::cacheKey($key), function () use ($key, $default): mixed {
            $setting = static::query()->find($key);

            return $setting !== null ? $setting->value : $default;
        });
    }

    public static function set(string $key, mixed $value): static
    {
        $setting = static::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value !== null ? (string) $value : null],
        );

        Cache::forget(static::cacheKey($key));

        return $setting;
    }

    private static function cacheKey(string $key): string
    {
        return "settings.{$key}";
    }
}
