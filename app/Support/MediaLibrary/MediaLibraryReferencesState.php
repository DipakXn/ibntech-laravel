<?php

namespace App\Support\MediaLibrary;

use Illuminate\Support\Facades\Cache;

class MediaLibraryReferencesState
{
    private const BACKFILLED_KEY = 'media_library.references_backfilled';

    private const VERIFIED_KEY = 'media_library.references_verified';

    public static function backfilled(): bool
    {
        return (bool) Cache::get(self::BACKFILLED_KEY, false);
    }

    public static function verified(): bool
    {
        return (bool) Cache::get(self::VERIFIED_KEY, false);
    }

    public static function markBackfilled(): void
    {
        Cache::forever(self::BACKFILLED_KEY, true);
    }

    public static function markVerified(): void
    {
        Cache::forever(self::VERIFIED_KEY, true);
    }

    public static function clearForTesting(): void
    {
        Cache::forget(self::BACKFILLED_KEY);
        Cache::forget(self::VERIFIED_KEY);
    }
}