<?php

namespace App\Support\Queue;

use App\Models\User;
use Illuminate\Support\Str;

class QueueBusyAlertRecipients
{
    /**
     * @return list<string>
     */
    public function resolve(): array
    {
        $configured = Str::of((string) env('QUEUE_BUSY_ALERT_TO', ''))
            ->explode(',')
            ->map(fn (string $email): string => trim($email))
            ->filter(fn (string $email): bool => $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false)
            ->unique()
            ->values()
            ->all();

        if ($configured !== []) {
            return $configured;
        }

        return User::query()
            ->where('role', User::ROLE_ADMINISTRATOR)
            ->where('is_active', true)
            ->whereNotNull('email')
            ->pluck('email')
            ->map(fn (mixed $email): string => trim((string) $email))
            ->filter(fn (string $email): bool => $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false)
            ->unique()
            ->values()
            ->all();
    }
}