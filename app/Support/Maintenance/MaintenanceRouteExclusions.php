<?php

namespace App\Support\Maintenance;

use App\Filament\Auth\Login;
use Illuminate\Http\Request;

class MaintenanceRouteExclusions
{
    /**
     * @return list<string>
     */
    public static function paths(): array
    {
        return [
            'up',
            'admin',
            'admin/*',
            'api',
            'api/*',
            Login::ROUTE_PATH,
        ];
    }

    public static function matches(Request $request): bool
    {
        foreach (self::paths() as $pattern) {
            if ($request->is($pattern)) {
                return true;
            }
        }

        $path = '/'.trim($request->getPathInfo(), '/');

        return str_contains($path, '/password-reset');
    }
}
