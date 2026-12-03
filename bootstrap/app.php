<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // every listener is registered by hand in AppServiceProvider. Laravel's
    // automatic discovery of app/Listeners registered them a second time, so
    // each login, mail send and queue job was logged twice and every
    // MessageSending listener ran twice.
    ->withEvents(discover: false)
    ->withMiddleware(function (Middleware $middleware) {
        // where an unauthenticated request goes. There
        // is no route named 'login' in this app, so without this every `auth`
        // route 500'd with "Route [login] not defined" the moment a session
        // expired. Platform domain → Filament's login; anything else → the
        // tenant login on that subdomain.
        $middleware->redirectGuestsTo(function ($request) {
            $host = strtolower($request->getHost());
            $platform = strtolower(parse_url((string) config('app.url'), PHP_URL_HOST) ?: '');

            if ($host === $platform || $host === 'www.' . $platform) {
                return \Illuminate\Support\Facades\Route::has('filament.admin.auth.login')
                    ? route('filament.admin.auth.login')
                    : '/admin/login';
            }

            return \Illuminate\Support\Facades\Route::has('tenant.login')
                ? route('tenant.login')
                : '/admin/login';
        });

        // Append LogRequests to every web + api request so we capture the
        // full request lifecycle including the terminate() write. Runs last
        // in the stack so it sees the real response status.
        $middleware->append(\App\Http\Middleware\LogRequests::class);

        // MARKER-DEMO-OWN-SESSION: demo hosts get their own session cookie, set
        // before the session starts, so the demo can't sign anyone out of master admin.
        $middleware->web(prepend: [\App\Http\Middleware\IsolateDemoSession::class]);

        // verify a signed-in customer belongs to the tenant
        // being served. Appended globally rather than pinned to the account
        // routes so it also covers every portal page, present and future.
        // MARKER-SEC-AUDIT A06: moved to the shop route group (routes/web.php). As global
        // middleware it ran before the session started, so it never saw a customer.
        // MARKER-SEC-UPLOADS: every uploaded SVG is cleaned before a controller stores it.
        $middleware->append(\App\Http\Middleware\SanitizeUploads::class);

        // MARKER-WEB-TEMPLATES: Match visitor's device. The page's own script writes the
        // visitor's light/dark scheme to this cookie, so it is read as plain text; it holds
        // only "light" or "dark". The headers ask Chrome to send the scheme up front.
        $middleware->encryptCookies(except: [\App\Support\SiteLook::SCHEME_COOKIE]);
        $middleware->append(\App\Http\Middleware\SiteSchemeHints::class);

        // DemoBanner used to be appended here, but global
        // middleware runs BEFORE route middleware, so ResolveTenant had not run
        // and tenant() was always null. It lives in the tenant route group now.

        // Exclude Stripe webhook from CSRF — Stripe signs the request body.
        // Tenant booking webhook (/webhooks/stripe) and addon subscription
        // webhook (/webhooks/stripe/subscriptions) both need this.
        $middleware->validateCsrfTokens(except: [
            'mkt/track', // beacon from cached marketing pages
            'email/unsubscribe/*', // Gmail/Yahoo one-click POST; HMAC sig is the auth
            'platform-email/unsubscribe/*', // one-click POST, HMAC is the auth
            'webhooks/stripe',
            'webhooks/stripe/*',
            'webhooks/dropbox-sign',
            'webhooks/cloudflare',
            'webhooks/ses-bounce',
            'webhooks/postmark',
            'webhooks/postmark/inbound',
            'webhooks/twilio/inbound',
            'webhooks/stripe-connect', // (Stripe Connect, patch 168)
            'webhooks/stripe-direct/*', // (Direct Payments, patch 170)
            'api/plan-quiz/*',
            'booking/abandon', // partial booking capture
            'funnel/track', // anonymous analytics beacon
            'pay-display/*/agreement/sign',
            'book/release-hold', // payment-failure beacon; token-authenticated, capacity-freeing only
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Route unhandled exceptions into the debug panel.
        // Runs in addition to Laravel's normal logging — doesn't replace it.
        $exceptions->report(function (\Throwable $e) {
            if (app()->bound(\App\Services\DebugLogService::class)) {
                app(\App\Services\DebugLogService::class)->error($e);
            }
        });

        // 500 error reference ID (patch #43)
        // Stamp a short reference ID on every 5xx so support can grep logs.
        // Also passes the ID into the 500 view as $errorRefId. The ID is
        // written into the log message via the report() hook above when
        // the exception bubbles up — same ID in both places.
        // MARKER-ADMIN-EXPIRED: master admin left open overnight. The page's
        // security token went stale with the session, so instead of a 419
        // page, go to the login screen and come back to the same page after.
        // In-page (Livewire) clicks are handled by the panel's script instead.
        // (Laravel has already turned the token mismatch into an HTTP 419 by the time this runs.)
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e, \Illuminate\Http\Request $request) {
            if ($e->getStatusCode() !== 419) return null;
            $master = strcasecmp($request->getHost(), (string) config('intake.domain', 'intake.works')) === 0;
            if (! $master || ! $request->is('admin', 'admin/*') || $request->expectsJson() || $request->hasHeader('X-Livewire')) {
                return null;
            }
            $back = $request->isMethod('GET') ? $request->fullUrl() : url()->previous();
            if (str_contains($back, '/admin/login') || ! str_contains($back, '/admin')) $back = url('/admin');
            $request->session()->put('url.intended', $back);
            return redirect('/admin/login')->with('admin_expired', true);
        });

        $exceptions->render(function (\Throwable $e, \Illuminate\Http\Request $request) {
            // patch #45c: bail early for exceptions that Laravel handles
            // natively with redirects (auth, validation). Without this, the
            // render hook below would catch AuthenticationException and show
            // a 500 page instead of redirecting to login.
            if ($e instanceof \Illuminate\Auth\AuthenticationException) return null;
            if ($e instanceof \Illuminate\Auth\Access\AuthorizationException) return null;
            if ($e instanceof \Illuminate\Validation\ValidationException) return null;
            if ($e instanceof \Illuminate\Session\TokenMismatchException) return null;

            // Only intercept 5xx-class errors. Symfony HttpException carries
            // its own status code; other Throwables default to 500.
            $status = method_exists($e, 'getStatusCode') ? $e->getStatusCode() : 500;
            if ($status < 500 || $status > 599) {
                return null; // let Laravel render normally (404, 419, etc.)
            }

            $refId = 'ERR-' . strtoupper(\Illuminate\Support\Str::random(8));

            // Surface the ref id in the log line so it can be grepped.
            \Illuminate\Support\Facades\Log::error('500 with refId: ' . $refId, [
                'exception' => $e->getMessage(),
                'file'      => $e->getFile(),
                'line'      => $e->getLine(),
                'url'       => \App\Services\DebugLogService::safeUrl($request), // MARKER-SEC-AUDIT A03
            ]);

            // email each 5xx to the address set on the
            // master admin dashboard, when the toggle there is on. Throttled
            // to one email per unique error site (class+file+line) per 15
            // minutes; sent synchronously (queued mail vanishes exactly when
            // the queue is what broke); swallowed on any failure so the alert
            // can never 500 the 500. DB unreachable simply means no email.
            try {
                $alertOn = false;
                $alertTo = null;
                try {
                    $ps = \App\Models\PlatformSettings::current();
                    $alertOn = (bool) ($ps->alert_500_enabled ?? false);
                    $alertTo = $ps->alert_500_email ?: null;
                } catch (\Throwable $ignored) {
                }
                $sig = 'err500:' . md5(get_class($e) . '|' . $e->getFile() . '|' . $e->getLine());
                if ($alertOn && $alertTo && \Illuminate\Support\Facades\Cache::add($sig, 1, 900)) {
                    $body = "Ref: {$refId}\n"
                        . 'Time: ' . now()->toDateTimeString() . " UTC\n"
                        . 'URL: ' . \App\Services\DebugLogService::safeUrl($request) . "\n"
                        . 'Exception: ' . get_class($e) . "\n"
                        . 'Message: ' . $e->getMessage() . "\n"
                        . 'At: ' . $e->getFile() . ':' . $e->getLine() . "\n\n"
                        . "Log line (server):\ngrep \"{$refId}\" /var/www/intake-shared/storage/logs/laravel-" . now()->toDateString() . ".log\n\n"
                        . '(Repeats of this exact error site are muted for 15 minutes. Switch lives on the master admin dashboard.)';
                    \Illuminate\Support\Facades\Mail::raw($body, function ($m) use ($alertTo, $refId, $request) {
                        $m->to($alertTo)->subject('[Intake 500] ' . $refId . ' — ' . $request->getHost() . $request->getPathInfo());
                    });
                }
            } catch (\Throwable $mailFail) {
                \Illuminate\Support\Facades\Log::warning('500 alert email failed: ' . $mailFail->getMessage());
            }

            // AJAX callers get JSON, not the HTML page.
            // Without this every fetch() in the app treats a server fault as
            // a network failure, because res.json() throws on an HTML body.
            // Shape matches what the register already reads: ok:false + error.
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'ok'     => false,
                    'error'  => "Something went wrong on our end ({$refId}). We couldn’t confirm whether that went through — check before trying again, and quote that code if it keeps happening.", // MARKER-SEC-AUDIT A17
                    'ref_id' => $refId,
                ], 500);
            }

            return response()->view('errors.500', [
                'errorRefId' => $refId,
                'exception'  => $e,
            ], 500);
        });
    })
    ->withSchedule(function (\Illuminate\Console\Scheduling\Schedule $schedule) {
        $schedule->command('waitlist:expire')->dailyAt('02:15');
        $schedule->command('addons:expire')->dailyAt('02:30');
    })
    ->create();
