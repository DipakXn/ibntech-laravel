<?php

namespace App\Support\ReCaptcha;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ReCaptchaSiteVerify
{
    public const VERIFY_URL = 'https://www.google.com/recaptcha/api/siteverify';

    public function __construct(
        private ?float $minimumScore = null,
        private ?string $expectedAction = null,
    ) {
        if ($this->minimumScore === null) {
            $configured = config('services.recaptcha.minimum_score');
            $this->minimumScore = is_numeric($configured) ? (float) $configured : null;
        }

        if ($this->expectedAction === null) {
            $action = config('services.recaptcha.expected_action');
            $this->expectedAction = is_string($action) && $action !== '' ? $action : null;
        }
    }

    public function verify(string $token, ?string $remoteIp = null): ReCaptchaVerifyResult
    {
        $response = Http::asForm()->post(self::VERIFY_URL, [
            'secret' => config('services.recaptcha.secret_key'),
            'response' => $token,
            'remoteip' => $remoteIp ?? request()->ip(),
        ]);

        if (! $response->successful()) {
            return $this->failed('http_error', [
                'status' => $response->status(),
            ]);
        }

        $body = $response->json();

        if (! is_array($body)) {
            return $this->failed('invalid_payload');
        }

        if (! ($body['success'] ?? false)) {
            return $this->failed('success_false', $this->errorCodesContext($body));
        }

        if ($this->minimumScore !== null) {
            if (! isset($body['score']) || ! is_numeric($body['score'])) {
                return $this->failed('missing_score', [
                    'minimum_score' => $this->minimumScore,
                ]);
            }

            if ((float) $body['score'] < $this->minimumScore) {
                return $this->failed('score_too_low', [
                    'minimum_score' => $this->minimumScore,
                ]);
            }
        }

        if ($this->expectedAction !== null) {
            if (! isset($body['action']) || ! is_string($body['action'])) {
                return $this->failed('missing_action', [
                    'expected_action' => $this->expectedAction,
                ]);
            }

            if ($body['action'] !== $this->expectedAction) {
                return $this->failed('action_mismatch', [
                    'expected_action' => $this->expectedAction,
                ]);
            }
        }

        return new ReCaptchaVerifyResult(passed: true);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function failed(string $reason, array $context = []): ReCaptchaVerifyResult
    {
        $logContext = array_merge(['reason' => $reason], $context);

        Log::warning('reCAPTCHA site verification failed.', $logContext);

        return new ReCaptchaVerifyResult(
            passed: false,
            failureReason: $reason,
            logContext: $logContext,
        );
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function errorCodesContext(array $body): array
    {
        $codes = $body['error-codes'] ?? null;

        if (! is_array($codes)) {
            return [];
        }

        return ['error_codes' => $codes];
    }
}