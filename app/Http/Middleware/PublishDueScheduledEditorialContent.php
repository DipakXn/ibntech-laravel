<?php

namespace App\Http\Middleware;

use App\Support\EditorialPublication;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class PublishDueScheduledEditorialContent
{
    private const CACHE_KEY = 'editorial.publish-due-scheduled';

    private const THROTTLE_SECONDS = 60;

    public function handle(Request $request, Closure $next): Response
    {
        if (Cache::add(self::CACHE_KEY, true, self::THROTTLE_SECONDS)) {
            EditorialPublication::publishDueScheduled();
        }

        return $next($request);
    }
}