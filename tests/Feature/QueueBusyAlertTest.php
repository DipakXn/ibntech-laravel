<?php

namespace Tests\Feature;

use App\Mail\QueueBacklogAlertMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\QueueBusy;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class QueueBusyAlertTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Mail::fake();
    }

    public function test_queue_busy_alerts_are_throttled_per_connection_and_queue(): void
    {
        User::factory()->create([
            'role' => User::ROLE_ADMINISTRATOR,
            'email' => 'ops@example.test',
            'is_active' => true,
        ]);

        Log::shouldReceive('warning')->once();

        $event = new QueueBusy('database', 'default', 150);

        Event::dispatch($event);
        Event::dispatch($event);

        Mail::assertSent(QueueBacklogAlertMail::class, 1);
        Mail::assertSent(QueueBacklogAlertMail::class, function (QueueBacklogAlertMail $mail): bool {
            return $mail->connection === 'database'
                && $mail->queue === 'default'
                && $mail->size === 150;
        });
    }

    public function test_different_queues_receive_separate_alerts(): void
    {
        $this->setQueueBusyAlertRecipients('alerts@example.test');

        Log::shouldReceive('warning')->twice();

        Event::dispatch(new QueueBusy('database', 'default', 120));
        Event::dispatch(new QueueBusy('database', 'media', 200));

        Mail::assertSent(QueueBacklogAlertMail::class, 2);
        Mail::assertSent(QueueBacklogAlertMail::class, fn (QueueBacklogAlertMail $mail): bool => $mail->queue === 'default');
        Mail::assertSent(QueueBacklogAlertMail::class, fn (QueueBacklogAlertMail $mail): bool => $mail->queue === 'media');
    }

    public function test_queue_busy_logs_but_skips_mail_when_no_recipients(): void
    {
        $this->setQueueBusyAlertRecipients('');

        Log::shouldReceive('warning')->once();

        Event::dispatch(new QueueBusy('database', 'default', 99));

        Mail::assertNothingSent();
    }

    private function setQueueBusyAlertRecipients(string $value): void
    {
        if ($value === '') {
            putenv('QUEUE_BUSY_ALERT_TO');
            unset($_ENV['QUEUE_BUSY_ALERT_TO'], $_SERVER['QUEUE_BUSY_ALERT_TO']);

            return;
        }

        putenv('QUEUE_BUSY_ALERT_TO='.$value);
        $_ENV['QUEUE_BUSY_ALERT_TO'] = $value;
        $_SERVER['QUEUE_BUSY_ALERT_TO'] = $value;
    }
}