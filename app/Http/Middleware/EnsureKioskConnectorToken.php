<?php

namespace App\Http\Middleware;

use App\Services\KioskConnectorToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureKioskConnectorToken
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! app(KioskConnectorToken::class)->matches($request->header('X-QMS-Kiosk-Token'))) {
            abort(401, 'Peranti kiosk tidak dibenarkan.');
        }

        return $next($request);
    }
}
