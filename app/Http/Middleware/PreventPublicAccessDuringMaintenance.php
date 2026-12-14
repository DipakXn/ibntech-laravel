<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\MaintenanceMode;
use App\Support\Maintenance\MaintenanceGuestLivewireAccess;
use App\Support\Maintenance\MaintenanceRouteExclusions;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\MaintenanceModeBypassCookie;
use Illuminate\Http\Request;
use Livewire\Mechanisms\HandleRequests\EndpointResolver;
use Symfony\Component\HttpFoundation\Response;

class PreventPublicAccessDuringMaintenance
{
    public function handle(Request $request, Closure $next): Response
    {
        $maintenance = app(MaintenanceMode::class);

        if (! $maintenance->enabled()) {
            return $next($request);
        }

        if (MaintenanceRouteExclusions::matches($request)) {
            return $next($request);
        }

        $secret = $maintenance->bypassSecret();

        if (is_string($secret) && $secret !== '' && trim($request->path(), '/') === $secret) {
            return redirect()->intended('/')->withCookie(
                MaintenanceModeBypassCookie::create($secret)
            );
        }

        if ($this->allows($request, $secret)) {
            return $next($request);
        }

        return response()
            ->view('maintenance')
            ->setStatusCode(503)
            ->header('Retry-After', (string) MaintenanceMode::RETRY_AFTER)
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex');
    }

    private function allows(Request $request, ?string $secret): bool
    {
        if ($this->hasValidBypassCookie($request, $secret)) {
            return true;
        }

        $user = $request->user();

        if ($user instanceof User && $user->isAdministrator()) {
            return true;
        }

        return $this->isLivewireEndpoint($request) && $this->allowsLivewire($request, $user);
    }

    private function hasValidBypassCookie(Request $request, ?string $secret): bool
    {
        if (! is_string($secret) || $secret === '') {
            return false;
        }

        $cookie = $request->cookie('laravel_maintenance');

        if (! is_string($cookie) || $cookie === '') {
            return false;
        }

        return MaintenanceModeBypassCookie::isValid($cookie, $secret);
    }

    private function allowsLivewire(Request $request, mixed $user): bool
    {
        if ($user instanceof User && $user->canAccessPanel(Filament::getPanel('admin'))) {
            return true;
        }

        return MaintenanceGuestLivewireAccess::allows($request);
    }

    private function isLivewireEndpoint(Request $request): bool
    {
        $path = $request->getPathInfo();
        $prefix = EndpointResolver::prefix();

        if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
            return true;
        }

        return $path === '/livewire' || str_starts_with($path, '/livewire/');
    }
}
