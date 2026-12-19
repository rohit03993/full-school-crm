<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Optional IP allowlist for the hidden vendor (platform) console.
 * When PLATFORM_ALLOWED_IPS is empty (default), all IPs are permitted so
 * existing deployments are never locked out. When set (comma-separated IPs
 * or CIDRs), only matching IPs can reach the vendor console.
 */
class EnsurePlatformAllowedIp
{
    public function handle(Request $request, Closure $next): Response
    {
        $configured = trim((string) config('license.platform_allowed_ips', env('PLATFORM_ALLOWED_IPS', '')));

        if ($configured === '') {
            return $next($request);
        }

        $allowed = array_values(array_filter(array_map('trim', explode(',', $configured))));

        if ($allowed === []) {
            return $next($request);
        }

        $clientIp = (string) $request->ip();

        abort_unless($clientIp !== '' && IpUtils::checkIp($clientIp, $allowed), 403);

        return $next($request);
    }
}
