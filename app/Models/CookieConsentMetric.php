<?php

namespace App\Models;

use App\Support\Singleton\SingletonRow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CookieConsentMetric extends Model
{
    public const SINGLETON_KEY = 'default';

    protected $fillable = [
        'singleton_key',
        'accept_all_count',
        'reject_all_count',
        'custom_count',
        'withdrawal_count',
    ];

    protected function casts(): array
    {
        return [
            'accept_all_count' => 'integer',
            'reject_all_count' => 'integer',
            'custom_count' => 'integer',
            'withdrawal_count' => 'integer',
        ];
    }

    public static function singleton(): self
    {
        /** @var self $metric */
        $metric = SingletonRow::firstOrCreate(self::class, [
            'accept_all_count' => 0,
            'reject_all_count' => 0,
            'custom_count' => 0,
            'withdrawal_count' => 0,
        ]);

        return $metric;
    }

    public static function record(string $action): void
    {
        $column = match ($action) {
            'accept_all' => 'accept_all_count',
            'reject_all' => 'reject_all_count',
            'custom' => 'custom_count',
            'withdrawal' => 'withdrawal_count',
            default => null,
        };

        if ($column === null) {
            return;
        }

        DB::transaction(function () use ($column): void {
            static::singleton();

            DB::table('cookie_consent_metrics')
                ->where('singleton_key', self::SINGLETON_KEY)
                ->increment($column);
        });
    }
}
