<?php

namespace Tests\Unit;

use App\Jobs\SendLeadSubmissionNotification;
use App\Mail\LeadReceivedMail;
use App\Models\Lead;
use App\Models\WebsiteSetting;
use App\Services\WebsiteSettingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SendLeadSubmissionNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    public function test_it_queues_mail_when_resolver_returns_a_valid_recipient(): void
    {
        $this->seedWebsiteDefault('default-admin@example.test');

        $lead = $this->createLead('contact');

        (new SendLeadSubmissionNotification($lead->id))->handle();

        Mail::assertQueued(LeadReceivedMail::class, fn (LeadReceivedMail $mail): bool => $mail->hasTo('default-admin@example.test'));
    }

    public function test_constructor_recipient_overrides_resolver(): void
    {
        $this->seedWebsiteDefault('default-admin@example.test');

        $lead = $this->createLead('contact');

        (new SendLeadSubmissionNotification($lead->id, 'override@example.test'))->handle();

        Mail::assertQueued(LeadReceivedMail::class, fn (LeadReceivedMail $mail): bool => $mail->hasTo('override@example.test'));
        Mail::assertNotQueued(LeadReceivedMail::class, fn (LeadReceivedMail $mail): bool => $mail->hasTo('default-admin@example.test'));
    }

    public function test_it_logs_warning_and_skips_mail_when_no_valid_recipient_is_available(): void
    {
        $this->seedWebsiteDefault(null);
        config([
            'mail.lead_notification_to' => null,
            'mail.from.address' => '',
        ]);

        Log::spy();

        $lead = $this->createLead('contact');

        (new SendLeadSubmissionNotification($lead->id))->handle();

        Mail::assertNothingQueued();
        Log::shouldHaveReceived('warning')
            ->once()
            ->withArgs(function (string $message, array $context) use ($lead): bool {
                return str_contains($message, 'no valid recipient')
                    && ($context['submission_id'] ?? null) === $lead->id
                    && ($context['form_name'] ?? null) === 'contact'
                    && ($context['had_explicit_recipient'] ?? null) === false;
            });
    }

    public function test_it_delivers_to_multiple_comma_separated_recipients(): void
    {
        $this->seedWebsiteDefault(null);
        config([
            'mail.lead_notification_to' => 'first@example.test, second@example.test',
            'mail.from.address' => 'from@example.test',
        ]);

        $lead = $this->createLead('contact');

        (new SendLeadSubmissionNotification($lead->id))->handle();

        Mail::assertQueued(
            LeadReceivedMail::class,
            function (LeadReceivedMail $mail): bool {
                return $mail->hasTo('first@example.test') && $mail->hasTo('second@example.test');
            },
        );
    }

    public function test_it_delivers_to_multiple_recipients_from_constructor_override(): void
    {
        $lead = $this->createLead('contact');

        (new SendLeadSubmissionNotification($lead->id, 'a@example.test, b@example.test'))->handle();

        Mail::assertQueued(
            LeadReceivedMail::class,
            function (LeadReceivedMail $mail): bool {
                return $mail->hasTo('a@example.test') && $mail->hasTo('b@example.test');
            },
        );
    }

    public function test_job_remains_queued_with_expected_retry_settings(): void
    {
        $job = new SendLeadSubmissionNotification(1);

        $this->assertInstanceOf(ShouldQueue::class, $job);
        $this->assertSame(3, $job->tries);
        $this->assertSame(30, $job->timeout);
    }

    private function seedWebsiteDefault(?string $email): void
    {
        $attributes = app(WebsiteSettingService::class)->defaultAttributes();
        $attributes['form_notification_to'] = $email;

        WebsiteSetting::query()->create($attributes);
        app(WebsiteSettingService::class)->forget();
    }

    private function createLead(string $formName): Lead
    {
        return Lead::query()->create([
            'name' => 'Jane Doe',
            'email' => 'jane@example.test',
            'form_name' => $formName,
            'page_url' => 'https://example.com/contact',
            'payload' => [],
        ]);
    }
}