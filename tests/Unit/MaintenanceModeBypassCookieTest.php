<?php

namespace Tests\Unit;

use App\Services\MaintenanceMode;
use App\Support\Maintenance\MaintenanceModeBypassCookie;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

class MaintenanceModeBypassCookieTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_create_returns_named_cookie_with_one_hour_lifetime(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-01-01 12:00:00'));

        $cookie = MaintenanceModeBypassCookie::create('test-secret');

        $this->assertInstanceOf(Cookie::class, $cookie);
        $this->assertSame('laravel_maintenance', $cookie->getName());
        $this->assertTrue(MaintenanceModeBypassCookie::isValid($cookie->getValue(), 'test-secret'));
        $this->assertSame(
            now()->addMinutes(MaintenanceMode::BYPASS_COOKIE_TTL_MINUTES)->getTimestamp(),
            $cookie->getExpiresTime(),
        );
    }

    public function test_is_valid_rejects_tampered_mac(): void
    {
        $cookie = MaintenanceModeBypassCookie::create('test-secret');
        $payload = json_decode(base64_decode($cookie->getValue(), true), true);
        $this->assertIsArray($payload);
        $payload['mac'] = str_repeat('a', 64);
        $tampered = base64_encode(json_encode($payload, JSON_THROW_ON_ERROR));

        $this->assertFalse(MaintenanceModeBypassCookie::isValid($tampered, 'test-secret'));
    }

    public function test_is_valid_rejects_malformed_payload(): void
    {
        $this->assertFalse(MaintenanceModeBypassCookie::isValid('not-valid-base64!!!', 'test-secret'));
        $this->assertFalse(MaintenanceModeBypassCookie::isValid(base64_encode('plain-text'), 'test-secret'));
    }
}