<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireVerifiedCustomer
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(config('autosphere.require_verified_email') && !$request->isMethodSafe()
            && $request->user()->role === 'customer' && !$request->user()->email_verified_at, 403, 'Verify your email address before making changes.');
        return $next($request);
    }
}
