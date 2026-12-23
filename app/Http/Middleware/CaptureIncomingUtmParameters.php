<?php

namespace App\Http\Middleware;

use App\Services\Analytics\PublicPageViewGate;
use App\Support\UtmParameters;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CaptureIncomingUtmParameters
{
    public function __construct(
        private readonly PublicPageViewGate $gate,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->gate->allows($request)) {
            UtmParameters::remember(UtmParameters::fromQuery($request->query()));
        }

        return $next($request);
    }
}
