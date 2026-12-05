<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * ApplyTenantTheme
 *
 * MARKER-UNIFIED-ADMIN: every shop and every person gets the one Intake admin
 * look. The shop-level and per-person light/dark choices are gone; the stored
 * values (tenants.settings.admin_theme, tenant_users.admin_theme) are left in
 * place and simply no longer read.
 *
 * The body class stays `ia-theme-c` because a great deal of CSS is written
 * against it. Colours come from public/css/tenant/theme-c.css and can be
 * changed in master admin (Theme editor).
 */
class ApplyTenantTheme
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('tenant')->user();

        View::share('adminTheme', 'c');
        // MARKER-FLOAT-SIDEBAR: the person's sidebar style; locked unless they picked floating
        View::share('adminSidebar', $user && $user->admin_sidebar === 'float' ? 'float' : 'locked');

        return $next($request);
    }
}
