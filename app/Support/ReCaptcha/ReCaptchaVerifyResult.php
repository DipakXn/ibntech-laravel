<?php

namespace App\Support\ReCaptcha;

class ReCaptchaVerifyResult
{
    /**
     * @param  array<string, mixed>  $logContext
     */
    public function __construct(
        public readonly bool $passed,
        public readonly ?string $failureReason = null,
        public readonly array $logContext = [],
    ) {}
}