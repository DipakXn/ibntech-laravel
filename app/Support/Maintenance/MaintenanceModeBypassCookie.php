<?php

namespace App\Support\Maintenance;

use App\Services\MaintenanceMode;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Cookie;

class MaintenanceModeBypassCookie
{
    public static function create(string $key): Cookie
    {
        $expiresAt = Carbon::now()->addMinutes(MaintenanceMode::BYPASS_COOKIE_TTL_MINUTES);

        return new Cookie(
            'laravel_maintenance',
            base64_encode(json_encode([
                'expires_at' => $expiresAt->getTimestamp(),
                'mac' => hash_hmac('sha256', $expiresAt->getTimestamp(), $key),
            ], JSON_THROW_ON_ERROR)),
            $expiresAt,
            config('session.path'),
            config('session.domain'),
            (bool) config('session.secure'),
            true,
            false,
            self::sameSite(),
        );
    }

    public static function isValid(string $cookie, string $key): bool
    {
        $decoded = base64_decode($cookie, true);

        if ($decoded === false) {
            return false;
        }

        $payload = json_decode($decoded, true);

        if (! is_array($payload)) {
            return false;
        }

        $expiresAt = $payload['expires_at'] ?? null;

        if (! is_numeric($expiresAt) || ! isset($payload['mac'])) {
            return false;
        }

        return hash_equals(
            hash_hmac('sha256', $expiresAt, $key),
            (string) $payload['mac'],
        ) && (int) $expiresAt >= Carbon::now()->getTimestamp();
    }

    private static function sameSite(): ?string
    {
        $sameSite = config('session.same_site');

        if (! is_string($sameSite) || $sameSite === '') {
            return null;
        }

        return strtolower($sameSite);
    }
}