<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CustomerPortalSessionExpiry
{
    public function handle(Request $request, Closure $next): Response
    {
        // Tidak ada batas waktu sesi untuk portal pelanggan
        return $next($request);
    }
}
