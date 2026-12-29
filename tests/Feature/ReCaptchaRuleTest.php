<?php

namespace Tests\Feature;

use App\Rules\ReCaptcha;
use App\Support\ReCaptcha\ReCaptchaSiteVerify;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class ReCaptchaRuleTest extends TestCase
{
    /**
     * @var list<MessageLogged>
     */
    private array $logs = [];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.recaptcha.secret_key' => 'test-secret-key',
            'services.recaptcha.minimum_score' => null,
            'services.recaptcha.expected_action' => null,
        ]);

        Log::listen(function (MessageLogged $event): void {
            $this->logs[] = $event;
        });
    }

    public function test_it_passes_when_recaptcha_is_valid(): void
    {
        Http::fake([
            ReCaptchaSiteVerify::VERIFY_URL => Http::response(['success' => true]),
        ]);

        $rule = new ReCaptcha();
        $passed = true;

        $rule->validate('recaptchaToken', 'valid-token', function (string $message) use (&$passed) {
            $passed = false;
        });

        $this->assertTrue($passed);
    }

    public function test_it_fails_when_recaptcha_token_is_missing(): void
    {
        $rule = new ReCaptcha();
        $passed = true;
        $errorMessage = '';

        $rule->validate('recaptchaToken', '', function (string $message) use (&$passed, &$errorMessage) {
            $passed = false;
            $errorMessage = $message;
        });

        $this->assertFalse($passed);
        $this->assertSame('The reCAPTCHA verification is required.', $errorMessage);
    }

    public function test_it_fails_when_api_returns_success_false(): void
    {
        Http::fake([
            ReCaptchaSiteVerify::VERIFY_URL => Http::response(['success' => false]),
        ]);

        $rule = new ReCaptcha();
        $passed = true;
        $errorMessage = '';

        $rule->validate('recaptchaToken', 'invalid-token', function (string $message) use (&$passed, &$errorMessage) {
            $passed = false;
            $errorMessage = $message;
        });

        $this->assertFalse($passed);
        $this->assertSame('The reCAPTCHA verification failed. Please try again.', $errorMessage);
    }

    public function test_it_fails_when_api_request_fails(): void
    {
        Http::fake([
            ReCaptchaSiteVerify::VERIFY_URL => Http::response(null, 500),
        ]);

        $rule = new ReCaptcha();
        $passed = true;
        $errorMessage = '';

        $rule->validate('recaptchaToken', 'some-token', function (string $message) use (&$passed, &$errorMessage) {
            $passed = false;
            $errorMessage = $message;
        });

        $this->assertFalse($passed);
        $this->assertSame('The reCAPTCHA verification failed. Please try again.', $errorMessage);
    }

    public function test_it_passes_when_score_meets_minimum(): void
    {
        config([
            'services.recaptcha.minimum_score' => 0.5,
            'services.recaptcha.expected_action' => 'submit',
        ]);

        Http::fake([
            ReCaptchaSiteVerify::VERIFY_URL => Http::response([
                'success' => true,
                'score' => 0.9,
                'action' => 'submit',
            ]),
        ]);

        $rule = new ReCaptcha();
        $passed = true;

        $rule->validate('recaptchaToken', 'valid-token', function (string $message) use (&$passed) {
            $passed = false;
        });

        $this->assertTrue($passed);
    }

    public function test_it_fails_when_score_is_below_minimum(): void
    {
        config([
            'services.recaptcha.minimum_score' => 0.5,
            'services.recaptcha.expected_action' => 'submit',
        ]);

        Http::fake([
            ReCaptchaSiteVerify::VERIFY_URL => Http::response([
                'success' => true,
                'score' => 0.1,
                'action' => 'submit',
            ]),
        ]);

        $rule = new ReCaptcha();
        $passed = true;
        $errorMessage = '';

        $rule->validate('recaptchaToken', 'low-score-token', function (string $message) use (&$passed, &$errorMessage) {
            $passed = false;
            $errorMessage = $message;
        });

        $this->assertFalse($passed);
        $this->assertSame('The reCAPTCHA verification failed. Please try again.', $errorMessage);

        $warning = collect($this->logs)->first(fn (MessageLogged $event): bool => $event->level === 'warning');
        $this->assertNotNull($warning);
        $this->assertSame('reCAPTCHA site verification failed.', $warning->message);
        $this->assertSame('score_too_low', $warning->context['reason']);
        $this->assertSame(0.5, $warning->context['minimum_score']);
        $this->assertStringNotContainsString('test-secret-key', json_encode($warning->context));
    }

    public function test_it_fails_when_action_does_not_match(): void
    {
        config([
            'services.recaptcha.minimum_score' => 0.5,
            'services.recaptcha.expected_action' => 'submit',
        ]);

        Http::fake([
            ReCaptchaSiteVerify::VERIFY_URL => Http::response([
                'success' => true,
                'score' => 0.9,
                'action' => 'login',
            ]),
        ]);

        $rule = new ReCaptcha();
        $passed = true;
        $errorMessage = '';

        $rule->validate('recaptchaToken', 'wrong-action-token', function (string $message) use (&$passed, &$errorMessage) {
            $passed = false;
            $errorMessage = $message;
        });

        $this->assertFalse($passed);
        $this->assertSame('The reCAPTCHA verification failed. Please try again.', $errorMessage);
    }

    public function test_it_still_passes_v2_style_success_only_when_score_and_action_not_configured(): void
    {
        Http::fake([
            ReCaptchaSiteVerify::VERIFY_URL => Http::response(['success' => true]),
        ]);

        $rule = new ReCaptcha();
        $passed = true;

        $rule->validate('recaptchaToken', 'v2-token', function (string $message) use (&$passed) {
            $passed = false;
        });

        $this->assertTrue($passed);
    }

    public function test_it_fails_safely_on_invalid_json_payload(): void
    {
        Http::fake([
            ReCaptchaSiteVerify::VERIFY_URL => Http::response('not-json', 200),
        ]);

        $rule = new ReCaptcha();
        $passed = true;
        $errorMessage = '';

        $rule->validate('recaptchaToken', 'some-token', function (string $message) use (&$passed, &$errorMessage) {
            $passed = false;
            $errorMessage = $message;
        });

        $this->assertFalse($passed);
        $this->assertSame('The reCAPTCHA verification failed. Please try again.', $errorMessage);
    }
}