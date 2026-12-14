<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class MediaLibraryReference extends Model
{
    public const KIND_COPIED_TO = 'copied_to';

    public const KIND_REFERENCED_IN = 'referenced_in';

    protected $fillable = [
        'media_id',
        'referencer_type',
        'referencer_id',
        'kind',
    ];

    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }

    public function referencer(): MorphTo
    {
        return $this->morphTo()->withTrashed();
    }
}