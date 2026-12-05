<?php

namespace App\Http\Middleware;

use App\Support\DeviceApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class DeviceApiSecurity
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('api/v1/*')) {
            return $next($request);
        }

        $request->headers->set('Accept', 'application/json');

        // Plain HTTP is allowed only for an explicitly opted-in local development
        // server (the Android emulator reaches it at http://10.0.2.2). Never in production.
        $localHttp = app()->environment('local') && config('app.device_api_allow_local_http') === true;

        if (! $request->isSecure() && ! $localHttp) {
            return DeviceApiResponse::error('HTTPS is required.', 426);
        }

        $response = $next($request);
        $response->headers->add(DeviceApiResponse::headers());

        return $response;
    }
}
