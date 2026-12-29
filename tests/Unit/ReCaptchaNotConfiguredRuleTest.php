<?php

namespace Tests\Unit;

use App\Rules\ReCaptchaNotConfigured;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class ReCaptchaNotConfiguredRuleTest extends TestCase
{
    /**
     * @var list<MessageLogged>
     */
    private array $logs = [];

    protected function setUp(): void
    {
        parent::setUp();
        ReCaptchaNotConfigured::resetLoggedStateForTesting();

        Log::listen(function (MessageLogged $event): void {
            $this->logs[] = $event;
        });
    }

    public function test_it_logs_missing_env_var_names_without_secret_values(): void
    {
        config([
            'services.recaptcha.site_key' => null,
            'services.recaptcha.secret_key' => 'must-not-appear-in-log',
        ]);

        $rule = new ReCaptchaNotConfigured();
        $passed = true;
        $errorMessage = '';

        $rule->validate('recaptchaToken', 'any-token', function (string $message) use (&$passed, &$errorMessage) {
            $passed = false;
            $errorMessage = $message;
        });

        $this->assertFalse($passed);
        $this->assertSame('The reCAPTCHA verification failed. Please try again.', $errorMessage);

        $warning = collect($this->logs)->first(fn (MessageLogged $event): bool => $event->level === 'warning');
        $this->assertNotNull($warning);
        $this->assertSame('reCAPTCHA is not configured for production form submissions.', $warning->message);
        $this->assertSame(['RECAPTCHA_SITE_KEY'], $warning->context['missing_env']);
        $this->assertStringNotContainsString('must-not-appear-in-log', json_encode($warning->context));
    }

    public function test_it_logs_both_env_names_when_both_keys_missing(): void
    {
        config([
            'services.recaptcha.site_key' => null,
            'services.recaptcha.secret_key' => null,
        ]);

        $rule = new ReCaptchaNotConfigured();
        $rule->validate('recaptchaToken', null, function (string $message): void {});

        $warning = collect($this->logs)->first(fn (MessageLogged $event): bool => $event->level === 'warning');
        $this->assertNotNull($warning);
        $this->assertSame(['RECAPTCHA_SITE_KEY', 'RECAPTCHA_SECRET_KEY'], $warning->context['missing_env']);
    }
}