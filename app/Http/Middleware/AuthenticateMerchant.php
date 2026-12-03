<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class AuthenticateMerchant
{
    public function handle(Request $request, Closure $next): Response
    {
        $configured = config('paymenthub.api_token');
        $merchant = config('paymenthub.merchant');
        if (! is_string($configured) || strlen($configured) < 32
            || ! is_string($merchant) || ! preg_match('/\A[a-z0-9][a-z0-9_-]{0,63}\z/', $merchant)
            || ! hash_equals($configured, (string) $request->bearerToken())) {
            return response()->json(['error' => 'unauthorized'], 401);
        }

        $request->attributes->set('merchant', $merchant);

        return $next($request);
    }
}
