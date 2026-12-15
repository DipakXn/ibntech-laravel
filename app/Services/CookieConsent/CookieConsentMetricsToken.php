<?php

namespace App\Services\CookieConsent;

final class CookieConsentMetricsToken
{
    private const PURPOSE = 'cookie-consent-metrics:';

    public function forConfigVersion(int $configVersion): string
    {
        return $this->sign($configVersion);
    }

    public function isValid(?string $token, int $configVersion): bool
    {
        if (! is_string($token) || $token === '') {
            return false;
        }

        return hash_equals($this->sign($configVersion), $token);
    }

    private function sign(int $configVersion): string
    {
        $key = (string) config('app.key');

        if (str_starts_with($key, 'base64:')) {
            $key = base64_decode(substr($key, 7), true) ?: $key;
        }

        return rtrim(strtr(base64_encode(hash_hmac('sha256', self::PURPOSE.$configVersion, $key, true)), '+/', '-_'), '=');
    }
}