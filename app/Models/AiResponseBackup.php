<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Throwable;

class AiResponseBackup extends Model
{
    protected $fillable = [
        'cache_key',
        'feature',
        'locale',
        'payload',
        'source',
        'last_succeeded_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'last_succeeded_at' => 'datetime',
    ];

    /**
     * Persist the last successful AI response in the database.
     * Wrapped in try/catch so missing migrations or transient DB issues never break requests.
     */
    public static function rememberSuccess(string $cacheKey, string $feature, string $locale, array $payload): void
    {
        if ($payload === []) {
            return;
        }

        try {
            self::updateOrCreate(
                ['cache_key' => $cacheKey],
                [
                    'feature' => $feature,
                    'locale' => $locale,
                    'payload' => $payload,
                    'source' => 'ai',
                    'last_succeeded_at' => now(),
                ]
            );
        } catch (Throwable) {
            // Do not fail API responses if backup table is not migrated yet.
        }
    }

    /**
     * Retrieve the last successful AI payload from the database.
     */
    public static function getBackup(string $cacheKey): ?array
    {
        try {
            $record = self::where('cache_key', $cacheKey)->first();
            $payload = $record?->payload;

            return is_array($payload) && $payload !== [] ? $payload : null;
        } catch (Throwable) {
            return null;
        }
    }
}
