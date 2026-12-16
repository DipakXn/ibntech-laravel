<?php

namespace App\Models;

use App\Support\Singleton\SingletonRow;
use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class MediaLibrary extends Model implements HasMedia
{
    use InteractsWithMedia;

    public const SINGLETON_KEY = 'default';

    /** @var list<string> */
    protected $fillable = [
        'singleton_key',
    ];

    public function registerMediaCollections(): void
    {
        $this
            ->addMediaCollection('library')
            ->useDisk((string) config('media-library.disk_name', 'media'));
    }

    public static function singleton(): self
    {
        /** @var self $library */
        $library = SingletonRow::firstOrCreate(self::class);

        return $library;
    }
}
