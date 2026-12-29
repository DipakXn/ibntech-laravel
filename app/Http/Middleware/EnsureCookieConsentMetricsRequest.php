<?php

namespace App\Http\Middleware;

use App\Services\CookieConsent\CookieConsentMetricsToken;
use App\Services\CookieConsent\CookieConsentRepository;
use App\Support\Health\ApplicationOrigin;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCookieConsentMetricsRequest
{
    public function __construct(
        private readonly CookieConsentRepository $consent,
        private readonly CookieConsentMetricsToken $metricsToken,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->passesSameOriginCheck($request) || ! $this->passesTokenCheck($request)) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        return $next($request);
    }

    private function passesSameOriginCheck(Request $request): bool
    {
        $applicationOrigin = ApplicationOrigin::fromConfig();

        if (! $applicationOrigin->valid) {
            return false;
        }

        $origin = $request->headers->get('Origin');
        $referer = $request->headers->get('Referer');
        $candidate = is_string($origin) && $origin !== ''
            ? $origin
            : (is_string($referer) && $referer !== '' ? $referer : null);

        if ($candidate === null) {
            return false;
        }

        return $applicationOrigin->isSameOrigin($candidate);
    }

    private function passesTokenCheck(Request $request): bool
    {
        $configVersion = $this->consent->payload()['configVersion'] ?? null;

        if (! is_int($configVersion)) {
            return false;
        }

        $token = $request->input('token');

        return $this->metricsToken->isValid(is_string($token) ? $token : null, $configVersion);
    }
}