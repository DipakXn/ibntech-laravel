<?php

namespace App\Filament\Support;

use Filament\Notifications\Notification;
use Filament\Pages\BasePage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ValidationErrorNotifier
{
    public static function register(): void
    {
        BasePage::$reportValidationErrorUsing = static function (ValidationException $exception): void {
            Notification::make()
                ->danger()
                ->title('Could not save')
                ->body(static::formatBody($exception))
                ->duration(10_000)
                ->send();
        };
    }

    public static function formatBody(ValidationException $exception): string
    {
        $lines = collect($exception->errors())
            ->flatMap(function (array $messages, string $key): array {
                $label = static::humanizeFieldKey($key);

                return collect($messages)->map(
                    fn (string $message): string => $label !== ''
                        ? "{$label}: {$message}"
                        : $message,
                )->all();
            })
            ->filter()
            ->unique()
            ->values();

        if ($lines->isEmpty()) {
            return 'Please review the highlighted fields and try again.';
        }

        return $lines->take(8)->implode("\n");
    }

    protected static function humanizeFieldKey(string $key): string
    {
        $key = preg_replace('/^data\./', '', $key) ?? $key;
        $key = preg_replace('/\.\d+($|\.)/', '.', $key) ?? $key;
        $key = trim($key, '.');

        if ($key === '') {
            return '';
        }

        $segments = explode('.', $key);
        $last = (string) end($segments);

        return Str::of($last)->replace('_', ' ')->title()->toString();
    }
}