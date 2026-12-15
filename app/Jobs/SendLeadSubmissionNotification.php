<?php

namespace App\Jobs;

use App\Mail\LeadReceivedMail;
use App\Models\Lead;
use App\Services\FormRecipientResolver;
use App\Services\SmtpSettingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendLeadSubmissionNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(
        public int $submissionId,
        public ?string $recipient = null,
    ) {}

    public function handle(): void
    {
        $submission = Lead::query()->find($this->submissionId);

        if (! $submission) {
            return;
        }

        $hadExplicitRecipient = filled($this->recipient);

        $raw = $hadExplicitRecipient
            ? trim((string) $this->recipient)
            : app(FormRecipientResolver::class)->adminTo($submission->form_name);

        $recipients = $this->parseRecipientList($raw);

        if ($recipients === []) {
            Log::warning('Lead form notification skipped: no valid recipient configured.', [
                'submission_id' => $this->submissionId,
                'form_name' => $submission->form_name,
                'had_explicit_recipient' => $hadExplicitRecipient,
            ]);

            return;
        }

        $smtp = app(SmtpSettingService::class);
        $smtp->applyToRuntimeConfig();

        Mail::mailer((string) config('mail.default'))
            ->to($recipients)
            ->queue(new LeadReceivedMail($submission));
    }

    /**
     * @return list<string>
     */
    private function parseRecipientList(?string $raw): array
    {
        if (! filled($raw)) {
            return [];
        }

        $seen = [];

        return array_values(array_filter(
            preg_split('/\s*,\s*/', $raw) ?: [],
            function (string $email) use (&$seen): bool {
                $email = trim($email);

                if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                    return false;
                }

                if (isset($seen[$email])) {
                    return false;
                }

                $seen[$email] = true;

                return true;
            },
        ));
    }
}