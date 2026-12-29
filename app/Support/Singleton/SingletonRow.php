<?php

namespace App\Support\Singleton;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class SingletonRow
{
    /**
     * @param  class-string<Model>  $modelClass
     * @param  array<string, mixed>  $attributes
     */
    public static function firstOrCreate(string $modelClass, array $attributes = []): Model
    {
        $singletonKey = defined("{$modelClass}::SINGLETON_KEY")
            ? $modelClass::SINGLETON_KEY
            : 'default';

        return DB::transaction(function () use ($modelClass, $attributes, $singletonKey): Model {
            try {
                /** @var Model $model */
                $model = $modelClass::query()->firstOrCreate(
                    ['singleton_key' => $singletonKey],
                    $attributes,
                );

                return $model;
            } catch (UniqueConstraintViolationException) {
                return $modelClass::query()
                    ->where('singleton_key', $singletonKey)
                    ->firstOrFail();
            }
        });
    }
}
