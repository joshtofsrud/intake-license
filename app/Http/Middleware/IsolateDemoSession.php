<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * MARKER-DEMO-OWN-SESSION: a demo host keeps its own session.
 *
 * Runs at the front of the web group, before the session starts, because the
 * cookie name is read when the session store is built. On a demo subdomain the
 * session cookie gets its own name and no shared Domain, so nothing the demo
 * does (sign-in, the hourly reset's flush) can touch the session that master
 * admin and real shops share.
 */
class IsolateDemoSession
{
    public const CACHE_KEY = 'demo-subdomains';

    public function handle(Request $request, Closure $next)
    {
        $host = strtolower($request->getHost());
        $root = strtolower((string) config('intake.domain', 'intake.works'));

        if ($root !== '' && str_ends_with($host, '.' . $root)) {
            $sub = substr($host, 0, -strlen($root) - 1);
            if ($sub !== '' && ! str_contains($sub, '.') && in_array($sub, self::demoSubdomains(), true)) {
                config([
                    'session.domain' => null,
                    'session.cookie' => config('session.cookie') . '_demo',
                ]);
            }
        }

        return $next($request);
    }

    /** Subdomains of every demo tenant, cached for five minutes. */
    public static function demoSubdomains(): array
    {
        return Cache::remember(self::CACHE_KEY, 300, function () {
            return Tenant::where('is_demo', true)
                ->pluck('subdomain')
                ->filter()
                ->map(fn ($s) => strtolower((string) $s))
                ->values()
                ->all();
        });
    }
}
