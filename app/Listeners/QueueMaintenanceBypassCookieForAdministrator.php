<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\MaintenanceMode;
use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\Http\MaintenanceModeBypassCookie;
use Illuminate\Support\Facades\Cookie;

class QueueMaintenanceBypassCookieForAdministrator
{
    public function handle(Login $event): void
    {
        $maintenance = app(MaintenanceMode::class);

        if (! $maintenance->enabled()) {
            return;
        }

        $secret = $maintenance->bypassSecret();

        if (! is_string($secret) || $secret === '') {
            return;
        }

        $user = $event->user;

        if (! $user instanceof User || ! $user->isAdministrator()) {
            return;
        }

        Cookie::queue(MaintenanceModeBypassCookie::create($secret));
    }
}
