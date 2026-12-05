<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsSellerOrAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user || !$user->isSeller() || !$user->is_active) {
            abort(403, 'Unauthorized. Only Super Admin or verified Wholesalers can manage listings.');
        }

        return $next($request);
    }
}
