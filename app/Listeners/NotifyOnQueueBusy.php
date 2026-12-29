<?php

namespace App\Listeners;

use App\Filament\Pages\QueueMonitor;
use App\Mail\QueueBacklogAlertMail;
use App\Services\SmtpSettingService;
use App\Support\Queue\QueueBusyAlertRecipients;
use Illuminate\Queue\Events\QueueBusy;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class NotifyOnQueueBusy
{
    public function __construct(
        private readonly QueueBusyAlertRecipients $recipients,
        private readonly SmtpSettingService $smtp,
    ) {}

    public function handle(QueueBusy $event): void
    {
        $connection = (string) $event->connection;
        $queue = (string) $event->queue;
        $threshold = (int) env('QUEUE_MONITOR_MAX', 100);
        $throttleMinutes = max(1, (int) env('QUEUE_BUSY_ALERT_THROTTLE_MINUTES', 30));
        $cacheKey = 'queue-busy-alert:'.$connection.':'.$queue;

        if (! Cache::add($cacheKey, true, now()->addMinutes($throttleMinutes))) {
            return;
        }

        Log::warning('Database queue backlog threshold exceeded.', [
            'connection' => $connection,
            'queue' => $queue,
            'size' => $event->size,
            'threshold' => $threshold,
        ]);

        $to = $this->recipients->resolve();

        if ($to === []) {
            return;
        }

        $this->smtp->applyToRuntimeConfig();

        $monitorUrl = url(QueueMonitor::getUrl());

        Mail::mailer((string) config('mail.default'))
            ->to($to)
            ->send(new QueueBacklogAlertMail(
                connection: $connection,
                queue: $queue,
                size: (int) $event->size,
                threshold: $threshold,
                monitorUrl: $monitorUrl,
            ));
    }
}