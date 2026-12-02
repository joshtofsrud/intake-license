<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Platform;
use App\Http\Controllers\Tenant as TenantControllers;

$domain = config('intake.domain', 'intake.works');
// =========================================================================
// Platform routes — intake.works
// =========================================================================

Route::domain($domain)->middleware([\App\Http\Middleware\SeoSignals::class, \App\Http\Middleware\OutreachLink::class])->group(function () { // MARKER-EMAIL-OUTREACH: ?p= prospect links

    Route::get('/robots.txt',  [\App\Http\Controllers\SeoController::class, 'robots'])->name('marketing.robots');
    Route::get('/sitemap.xml', [\App\Http\Controllers\SeoController::class, 'sitemap'])->name('marketing.sitemap');
    // MARKER-BG-IMPORT: Find shops > Load a shop list sends big files here in 1 MB pieces
    Route::post('/sales-upload/chunk', [\App\Http\Controllers\ShopListUploadController::class, 'chunk'])->name('sales.shoplist.chunk');

    Route::get('/health', function () {
        try {
            \Illuminate\Support\Facades\DB::select('SELECT 1');
            $db = 'ok';
        } catch (\Exception $e) {
            $db = 'error';
        }
        return response()->json([
            'status'   => $db === 'ok' ? 'ok' : 'degraded',
            'database' => $db,
        ], $db === 'ok' ? 200 : 503);
    });

    // --- Stripe subscription webhooks (addon framework + plan billing) ---
    // Separate from tenant-scoped /webhooks/stripe which handles booking deposits.
    // Stripe signs the request; CSRF exempted via VerifyCsrfToken::$except.
    Route::post('/webhooks/stripe/subscriptions',
        [\App\Http\Controllers\Webhooks\StripeWebhookController::class, 'handle']
    )->name('webhooks.stripe.subscriptions');

    // --- Marketing funnel tracking ---
    // The tenant tracker's /funnel/track lives in the TENANT host group and
    // resolves a tenant from the host, so intake.works could never reach it.
    Route::post('/mkt/track',
        [Platform\MarketingFunnelController::class, 'store']
    )->name('platform.mkt.track');

    // --- Plan quiz analytics (marketing funnel) ---
    // Client-side quiz POSTs here on completion. CSRF exempted so the quiz
    // can run on any cached marketing page without needing a fresh token.
    Route::post('/api/plan-quiz/complete',
        [Platform\PlanQuizController::class, 'complete']
    )->name('platform.plan-quiz.complete');

    // --- Fixed marketing pages (backed by platform tenant's TenantPages) ---
    Route::get('/',         [Platform\MarketingController::class, 'home'])->name('marketing.home');
    Route::get('/pricing',  [Platform\MarketingController::class, 'pricing'])->name('marketing.pricing');
    Route::get('/changelog', [Platform\MarketingController::class, 'changelog'])->name('marketing.changelog');
    Route::get('/roadmap',   [Platform\MarketingController::class, 'roadmap'])->name('marketing.roadmap');
    Route::get('/features', [Platform\MarketingController::class, 'features'])->name('marketing.features');
    Route::get('/why-intake', [Platform\MarketingController::class, 'whyIntake'])->name('marketing.why-intake');
    Route::get('/docs',     [Platform\MarketingController::class, 'docs'])->name('marketing.docs');
    Route::get('/contact',  [Platform\MarketingController::class, 'contact'])->name('marketing.contact');
    // /invest is a real route now, not a builder page.
    // It must stay above the /{slug} fallback or the old page reclaims it.
    Route::get('/invest',  [\App\Http\Controllers\InvestController::class, 'landing'])->name('marketing.invest');
    Route::post('/invest/request', [\App\Http\Controllers\InvestController::class, 'requestAccess'])
        ->middleware('throttle:6,1')->name('invest.request');

    // backing the project, which is not investing in it.
    Route::post('/invest/contribute', [\App\Http\Controllers\ContributionController::class, 'start'])
        ->middleware('throttle:6,1')->name('invest.contribute');
    Route::get('/invest/contributed', [\App\Http\Controllers\ContributionController::class, 'thanks'])
        ->name('invest.contribute.thanks');
    Route::post('/contact', [Platform\MarketingController::class, 'contact'])
        ->middleware('throttle:5,1') // five posts a minute per IP is a person; bots burst
        ->name('marketing.contact.submit');

    // stateless unsubscribe for Intake's own
    // marketing mail. GET asks, POST acts (scanners follow links), and the
    // POST is also what Gmail's one-click unsubscribe header calls.
    Route::get('/platform-email/unsubscribe/{e}/{sig}', [Platform\PlatformUnsubscribeController::class, 'show'])
        ->name('platform.unsubscribe');
    Route::post('/platform-email/unsubscribe/{e}/{sig}', [Platform\PlatformUnsubscribeController::class, 'store'])
        ->name('platform.unsubscribe.confirm');

    // the public way in. Two steps because session cookies
    // are per-subdomain: this hop is signed, the sign-in happens on the demo host.
    Route::get('/demo/{slug?}', [\App\Http\Controllers\DemoEntryController::class, 'start'])
        ->where('slug', '[a-z0-9-]+')->middleware('throttle:30,1')->name('demo.start');

    // booking a call with Intake (master-admin scheduling).
    Route::get('/book/manage/{token}',              [Platform\BookController::class, 'manage'])->name('book.manage');
    Route::post('/book/manage/{token}/cancel',      [Platform\BookController::class, 'cancel'])->middleware('throttle:10,1')->name('book.cancel');
    Route::get('/book/manage/{token}/reschedule',   [Platform\BookController::class, 'rescheduleForm'])->name('book.reschedule.form');
    Route::post('/book/manage/{token}/reschedule',  [Platform\BookController::class, 'reschedule'])->middleware('throttle:10,1')->name('book.reschedule');
    Route::get('/book/manage/{token}/calendar.ics', [Platform\BookController::class, 'ics'])->name('book.ics');
    Route::get('/book/{slug}',        [Platform\BookController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('book.show');
    Route::get('/book/{slug}/slots',  [Platform\BookController::class, 'slots'])->where('slug', '[a-z0-9-]+')->middleware('throttle:60,1')->name('book.slots');
    Route::post('/book/{slug}',       [Platform\BookController::class, 'store'])->where('slug', '[a-z0-9-]+')->middleware('throttle:10,1')->name('book.store');

    // --- Industry landing pages: /for/bike-shops, /for/massage-therapy, etc. ---
    Route::get('/for/{industry}', [Platform\MarketingController::class, 'forIndustry'])
        ->where('industry', '[a-z0-9-]+')
        ->name('marketing.industry');

    // --- Impersonation (owner / admin / support) ---
    // area check; the marketing bridge below stays
    // owner/admin via EnsureMasterAdmin.
    Route::middleware(['auth', \App\Http\Middleware\EnforceAdminArea::class . ':impersonation'])->group(function () {
        Route::post('/admin/impersonate/{tenantId}', [\App\Http\Controllers\Admin\ImpersonationController::class, 'impersonate'])->name('admin.impersonate');
        // MARKER-LIVE-VIEW: the viewer's stream of what the shop's tab sends
        Route::get('/admin/live-view/stream/{id}', [\App\Http\Controllers\Admin\LiveViewStreamController::class, 'stream'])->name('admin.live-view.stream');
    });
    // stopping needs no admin session: it logs the
    // tenant guard out and goes back. Refusing it stranded people inside a
    // tenant they were trying to leave.
    Route::get('/admin/impersonate/stop', [\App\Http\Controllers\Admin\ImpersonationController::class, 'stop'])->name('admin.impersonate.stop');

    // Google Calendar OAuth for scheduling (scheduling area).
    Route::middleware(['auth', \App\Http\Middleware\EnforceAdminArea::class . ':scheduling'])->group(function () {
        Route::get('/admin/scheduling-google/connect',     [\App\Http\Controllers\Admin\SchedulingGoogleController::class, 'connect'])->name('admin.scheduling.google.connect');
        Route::get('/admin/scheduling-google/callback',    [\App\Http\Controllers\Admin\SchedulingGoogleController::class, 'callback'])->name('admin.scheduling.google.callback');
        Route::post('/admin/scheduling-google/disconnect', [\App\Http\Controllers\Admin\SchedulingGoogleController::class, 'disconnect'])->name('admin.scheduling.google.disconnect');
    });

    // MARKER-DASH-PREVIEW: a shop's dashboard as one of its roles sees it,
    // drawn in the Dashboards preview (tenants area, read-only).
    Route::middleware(['auth', \App\Http\Middleware\EnforceAdminArea::class . ':tenants'])->group(function () {
        Route::get('/admin/dashboard-preview/frame', [\App\Http\Controllers\Admin\DashboardPreviewController::class, 'frame'])->name('admin.dashboard-preview.frame');
    });

    // --- Marketing page editor bridge (admin only) ---
    // GET hands off to the tenant page builder view with platform tenant bound.
    // POST handles auto-save (section content, nav, page meta).
    // 'auth' alone also admits rep accounts.
    Route::middleware(['auth', \App\Http\Middleware\EnsureMasterAdmin::class])->group(function () {
        Route::get('/admin/marketing-pages/{pageId}/edit-content',
            [\App\Http\Controllers\Admin\MarketingPageController::class, 'editContent']
        )->name('admin.marketing-pages.edit-content');

        Route::post('/admin/marketing-pages/store',
            [\App\Http\Controllers\Admin\MarketingPageController::class, 'store']
        )->name('admin.marketing-pages.store');

        // full builder parity for the marketing context.
        // /builder (not bare {pageId}) so the Filament resource's own
        // /marketing-pages/{record}/... routes can never be shadowed.
        Route::get('/admin/marketing-pages/{pageId}/builder',
            [\App\Http\Controllers\Admin\MarketingPageController::class, 'edit']
        )->name('admin.marketing-pages.builder');

        Route::patch('/admin/marketing-pages/{pageId}/builder',
            [\App\Http\Controllers\Admin\MarketingPageController::class, 'update']
        )->name('admin.marketing-pages.builder.update');

        Route::get('/admin/navigation/preview',
            [\App\Http\Controllers\Admin\MarketingPageController::class, 'navPreview']
        )->name('admin.navigation.preview');

        Route::get('/admin/marketing-pages/{pageId}/preview',
            [\App\Http\Controllers\Admin\MarketingPageController::class, 'preview']
        )->name('admin.marketing-pages.preview');

        Route::get('/admin/marketing-pages/{pageId}/history',
            [\App\Http\Controllers\Admin\MarketingPageController::class, 'history']
        )->name('admin.marketing-pages.history');

        Route::post('/admin/marketing-pages/{pageId}/history/{revisionId}/restore',
            [\App\Http\Controllers\Admin\MarketingPageController::class, 'historyRestore']
        )->name('admin.marketing-pages.history.restore');

        Route::get('/admin/marketing-media/feed',
            [\App\Http\Controllers\Admin\MarketingPageController::class, 'mediaFeed']
        )->name('admin.marketing-media.feed');

        Route::post('/admin/marketing-uploads',
            [\App\Http\Controllers\Admin\MarketingPageController::class, 'upload']
        )->name('admin.marketing-uploads.store');
    });

    // --- Generic slug fallback: /{slug} → custom marketing pages ---
    // Must be registered last so it doesn't shadow the named routes above.
    Route::get('/{slug}', [Platform\MarketingController::class, 'show'])
        ->where('slug', '^(?!admin|api|up|health|for)[a-z0-9][a-z0-9-]*$')
        ->name('marketing.show');

});

// =========================================================================
// Platform routes — app.intake.works
// =========================================================================

Route::domain('app.' . $domain)->middleware(\App\Http\Middleware\SeoSignals::class)->group(function () {

    Route::get('/robots.txt', [\App\Http\Controllers\SeoController::class, 'robots'])->name('platform.robots');

    Route::get('/',         [Platform\OnboardingController::class, 'index'])->name('platform.home');
    Route::get('/signup',   [Platform\OnboardingController::class, 'signup'])->name('platform.signup');
    Route::post('/signup',  [Platform\OnboardingController::class, 'processSignup'])->name('platform.signup.process');
    Route::get('/signup/payment',  [Platform\OnboardingController::class, 'paymentStep'])->name('platform.signup.payment');
    Route::post('/signup/complete', [Platform\OnboardingController::class, 'completeSignup'])->name('platform.signup.complete');
    // MARKER-POS-CONNECT: the one OAuth return point for every shop's POS connection
    Route::get('/integrations/pos/callback/{adapter?}', Platform\PosOAuthCallbackController::class)->where('adapter', '[a-z0-9-]+')->middleware('throttle:30,1')->name('platform.pos.callback');
    // MARKER-SITE-HEALTH: the one return point for every shop's Google sign-in
    Route::get('/integrations/google/callback', Platform\GoogleOAuthCallbackController::class)->middleware('throttle:30,1')->name('platform.google.callback');
    Route::post('/subdomain/check', [Platform\OnboardingController::class, 'checkSubdomain'])->name('platform.subdomain.check');

    Route::get('/login',    [Platform\OnboardingController::class, 'login'])->name('platform.login');

});

// =========================================================================
// Tenant routes
//
// Tenant-facing routes live inside the $tenantRoutes closure and are
// registered once under the ResolveTenant middleware. The middleware
// identifies the tenant from the request host:
//
//   - {slug}.intake.works  → tenants.subdomain lookup
//   - any other host       → tenant_domains.hostname lookup (active rows)
//
// Unknown hosts 404 via middleware abort. No {subdomain} placeholder is
// declared on the routes themselves, so route() URLs render relative;
// in a tenant request the current host is used naturally.
// =========================================================================

$tenantRoutes = function () {

    Route::get('/',        [TenantControllers\PublicController::class, 'home'])->name('tenant.home');
    // registered before the /{slug} catch-all at the end of this group.
    Route::get('/robots.txt',        [\App\Http\Controllers\SeoController::class, 'robots'])->name('tenant.seo.robots');
    Route::get('/sitemap.xml',       [\App\Http\Controllers\SeoController::class, 'sitemap'])->name('tenant.seo.sitemap');
    Route::get('/sitemap-pages.xml', [\App\Http\Controllers\SeoController::class, 'pages'])->name('tenant.seo.sitemap_pages');
    Route::get('/sitemap-products-{part}.xml', [\App\Http\Controllers\SeoController::class, 'products'])->where('part', '[0-9]+')->name('tenant.seo.sitemap_products');
    Route::get('/feeds/google-{token}.xml', [TenantControllers\GoogleFeedController::class, 'feed'])->where('token', '[A-Za-z0-9]{20,64}')->middleware('throttle:60,1')->name('tenant.feeds.google'); // MARKER-GOOGLE-FEED
    Route::get('/confirm', [TenantControllers\PublicController::class, 'confirm'])->name('tenant.confirm');
    Route::get('/contact', [TenantControllers\PublicController::class, 'contact'])->name('tenant.contact');

    Route::get('/book',                  [TenantControllers\BookingController::class, 'index'])->name('tenant.booking');
    // public delivery-window confirm page (token is the credential)
    Route::get('/d/{token}',             [TenantControllers\DeliveryConfirmController::class, 'show'])->name('tenant.delivery_confirm.show');
    Route::post('/d/{token}',            [TenantControllers\DeliveryConfirmController::class, 'confirm'])->name('tenant.delivery_confirm.save');
    Route::post('/d/{token}/call',       [TenantControllers\DeliveryConfirmController::class, 'requestCall'])->name('tenant.delivery_confirm.call');
    // anonymous funnel event tracking from public pages
    Route::post('/funnel/track',         [TenantControllers\FunnelTrackController::class, 'store'])->name('tenant.funnel.track');
    // customer pay display (token is the credential)
    // stage 2 — branded offline fallback, precached by the SW
    Route::get('/offline-fallback', fn () => view('tenant.offline-fallback'))->name('tenant.offline_fallback');
    Route::get('/pay-display/{token}',            [TenantControllers\RegisterDisplayController::class, 'display'])->name('tenant.pay_display.show');
    Route::get('/pay-display/{token}/state.json', [TenantControllers\RegisterDisplayController::class, 'displayPoll'])->name('tenant.pay_display.poll');
    // customer signs the rental waiver on
    // the paired screen. Token + nonce are the credential (CSRF-exempt: the
    // tablet may sit for hours and a 419 would be an unclearable dead end).
    Route::post('/pay-display/{token}/agreement/sign', [TenantControllers\RegisterDisplayController::class, 'signAgreementFromDisplay'])->name('tenant.pay_display.agreement.sign');
    Route::post('/booking/abandon',      [TenantControllers\AbandonedBookingController::class, 'store'])->name('tenant.booking.abandon');
    Route::get('/book/availability',     [TenantControllers\BookingController::class, 'availability'])->name('tenant.booking.availability');
    Route::post('/book/submit',          [TenantControllers\BookingController::class, 'submit'])->name('tenant.booking.submit');
    Route::post('/book/finalize',        [TenantControllers\BookingController::class, 'finalize'])->name('tenant.booking.finalize');
    Route::post('/book/release-hold',    [TenantControllers\BookingController::class, 'releaseHold'])->name('tenant.booking.release-hold');
    // returning-customer lookup (pre-fills the Bikes step)
    Route::post('/book/customer-lookup', [TenantControllers\BookingLookupController::class, 'lookup'])->name('tenant.booking.customer-lookup');
    // public rental availability browse.
    // Online Retail Wave 2: read-only storefront
    Route::get('/shop',                  [TenantControllers\StorefrontController::class, 'index'])->name('tenant.shop.index');
    Route::get('/shop/search.json',      [TenantControllers\StorefrontController::class, 'searchJson'])->name('tenant.shop.search');
    // MARKER-SHOP-SEARCH-V2: clicks from search, promotion clicks, quick view
    Route::get('/shop/search/click',      [TenantControllers\StorefrontController::class, 'searchClick'])->middleware('throttle:120,1')->name('tenant.shop.search.click');
    Route::get('/shop/search/promo/{id}', [TenantControllers\StorefrontController::class, 'promoClick'])->whereUuid('id')->name('tenant.shop.search.promo');
    Route::get('/shop/quick/{id}',        [TenantControllers\StorefrontController::class, 'quick'])->whereUuid('id')->name('tenant.shop.quick');
    // MARKER-CATALOG-PREVIEW: master admin's signed preview of one catalog row (nothing saved)
    Route::get('/shop/catalog-preview/{catalogId}', [TenantControllers\CatalogPreviewController::class, 'shop'])->middleware('throttle:30,1')->name('tenant.shop.catalog_preview');
    Route::get('/shop/{id}',             [TenantControllers\StorefrontController::class, 'show'])->name('tenant.shop.show');
    // Online Retail Wave 3: cart
    Route::get('/cart',                  [TenantControllers\CartController::class, 'show'])->name('tenant.cart.show');
    Route::post('/cart/items',           [TenantControllers\CartController::class, 'add'])->name('tenant.cart.add');
    Route::patch('/cart/items/{lineId}', [TenantControllers\CartController::class, 'update'])->name('tenant.cart.update');
    Route::delete('/cart/items/{lineId}',[TenantControllers\CartController::class, 'remove'])->name('tenant.cart.remove');
    // validate-only; redemption happens at placement
    Route::post('/cart/discount',        [TenantControllers\CartController::class, 'applyDiscount'])->name('tenant.cart.discount.apply');
    Route::delete('/cart/discount',      [TenantControllers\CartController::class, 'removeDiscount'])->name('tenant.cart.discount.remove');
    // Online Retail Wave 4: checkout + confirmation
    Route::get('/checkout',              [TenantControllers\CheckoutController::class, 'show'])->name('tenant.checkout.show');
    Route::post('/checkout/place',       [TenantControllers\CheckoutController::class, 'place'])->name('tenant.checkout.place');
    Route::post('/checkout/shipping-rates', [TenantControllers\CheckoutController::class, 'shippingRates'])->name('tenant.checkout.shipping_rates')->middleware('throttle:30,1'); // MARKER-SHIPPING-RATES
    Route::get('/checkout/return',       [TenantControllers\CheckoutController::class, 'returnLeg'])->name('tenant.checkout.return');
    Route::get('/order/{token}',         [TenantControllers\CheckoutController::class, 'confirmation'])->name('tenant.order.confirmation');
    // public gift card pages
    Route::get('/gift-cards',                 [TenantControllers\GiftCardPublicController::class, 'buy'])->name('tenant.gift-cards.public.buy');
    Route::post('/gift-cards/purchase',       [TenantControllers\GiftCardPublicController::class, 'purchase'])->name('tenant.gift-cards.public.purchase')->middleware('throttle:10,1');
    Route::get('/gift-cards/return',          [TenantControllers\GiftCardPublicController::class, 'returnLeg'])->name('tenant.gift-cards.public.return');
    Route::get('/gift-cards/thanks',          [TenantControllers\GiftCardPublicController::class, 'thanks'])->name('tenant.gift-cards.public.thanks');
    Route::get('/gift-cards/balance',         [TenantControllers\GiftCardPublicController::class, 'balance'])->name('tenant.gift-cards.public.balance');
    Route::post('/gift-cards/balance',        [TenantControllers\GiftCardPublicController::class, 'balanceCheck'])->name('tenant.gift-cards.public.balance.check')->middleware('throttle:10,1');
    Route::get('/rentals',               [TenantControllers\RentalBrowseController::class, 'index'])->name('tenant.rentals.browse');
    // MARKER-POSTS: public posts
    Route::get('/posts',                 [TenantControllers\PostPublicController::class, 'index'])->name('tenant.posts.public');
    Route::get('/posts/{slug}',          [TenantControllers\PostPublicController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('tenant.posts.show');
    // public reservation checkout.
    Route::get( '/rentals/reserve',          [TenantControllers\RentalReserveController::class, 'show'])->name('tenant.rentals.reserve');
    Route::post('/rentals/reserve',          [TenantControllers\RentalReserveController::class, 'store'])->name('tenant.rentals.reserve.store');
    Route::post('/rentals/reserve/confirm',  [TenantControllers\RentalReserveController::class, 'confirm'])->name('tenant.rentals.reserve.confirm');
    Route::get( '/rentals/reserved',         [TenantControllers\RentalReserveController::class, 'confirmation'])->name('tenant.rentals.reserved');

    Route::get('/waitlist/join',               [TenantControllers\WaitlistPublicController::class, 'join'])->name('tenant.waitlist.join');
    Route::post('/waitlist/join',              [TenantControllers\WaitlistPublicController::class, 'submitJoin'])->name('tenant.waitlist.submit');
    Route::get('/waitlist/my',                 [TenantControllers\WaitlistPublicController::class, 'myEntries'])->name('tenant.waitlist.my');
    Route::post('/waitlist/remove',            [TenantControllers\WaitlistPublicController::class, 'removeEntry'])->name('tenant.waitlist.remove');
    // magic-link extension offer (token is the auth)
    Route::get( '/x/{token}',          [TenantControllers\RentalExtensionOfferController::class, 'show'])->name('tenant.rentals.extension.show');
    Route::post('/x/{token}/decline',  [TenantControllers\RentalExtensionOfferController::class, 'decline'])->name('tenant.rentals.extension.decline');
    Route::post('/x/{token}/pay',      [TenantControllers\RentalExtensionOfferController::class, 'pay'])->name('tenant.rentals.extension.pay');
    Route::post('/x/{token}/confirm',  [TenantControllers\RentalExtensionOfferController::class, 'confirm'])->name('tenant.rentals.extension.confirm');

    Route::get('/waitlist/offer/{token}',      [TenantControllers\WaitlistOfferController::class, 'show'])->name('tenant.waitlist.offer.show');
    Route::post('/waitlist/offer/{token}/accept', [TenantControllers\WaitlistOfferController::class, 'accept'])->name('tenant.waitlist.offer.accept');
    Route::get('/waitlist/offer/{token}/confirmed', [TenantControllers\WaitlistOfferController::class, 'confirmed'])->name('tenant.waitlist.offer.confirmed');
    Route::get('/book/paypal/return',    [TenantControllers\BookingController::class, 'paypalReturn'])->name('tenant.paypal.return');

    // public one-click unsubscribe (HMAC is the auth)
    Route::get('/email/unsubscribe/{customer}/{sig}',  [TenantControllers\EmailPreferencesController::class, 'show'])->name('tenant.email.unsubscribe');
    Route::post('/email/unsubscribe/{customer}/{sig}', [TenantControllers\EmailPreferencesController::class, 'unsubscribe'])->name('tenant.email.unsubscribe.submit')->middleware('throttle:12,1');

    // Customer account — register, login, logout, forgot, reset, portal
    Route::get('/account/register',      [TenantControllers\CustomerAccountController::class, 'showRegister'])->name('tenant.customer.register');
    Route::post('/account/register',     [TenantControllers\CustomerAccountController::class, 'register'])->name('tenant.customer.register.submit')->middleware('throttle:6,1');
    Route::get('/account/login',         [TenantControllers\CustomerAccountController::class, 'showLogin'])->name('tenant.customer.login');
    Route::get('/account/demo',          [TenantControllers\CustomerAccountController::class, 'demoSignIn'])->name('tenant.customer.demo')->middleware('throttle:30,1'); // demo shops only
    Route::post('/account/login',        [TenantControllers\CustomerAccountController::class, 'login'])->name('tenant.customer.login.submit')->middleware('throttle:10,1');
    Route::post('/account/logout',       [TenantControllers\CustomerAccountController::class, 'logout'])->name('tenant.customer.logout');
    Route::get('/account/forgot',        [TenantControllers\CustomerAccountController::class, 'showForgot'])->name('tenant.customer.forgot');
    Route::post('/account/forgot',       [TenantControllers\CustomerAccountController::class, 'sendReset'])->name('tenant.customer.forgot.submit')->middleware('throttle:6,1');
    Route::get('/account/reset',         [TenantControllers\CustomerAccountController::class, 'showReset'])->name('tenant.customer.reset');
    Route::post('/account/reset',        [TenantControllers\CustomerAccountController::class, 'resetPassword'])->name('tenant.customer.reset.submit')->middleware('throttle:6,1');
    // portal sections. The old single-page portal() is
    // superseded; tenant.customer.portal now lands on Home so every existing
    // login/redirect keeps working.
    Route::get('/account',                [TenantControllers\CustomerPortalController::class, 'home'])->name('tenant.customer.portal');
    Route::get('/account/bookings',       [TenantControllers\CustomerPortalController::class, 'bookings'])->name('tenant.customer.portal.bookings');
    Route::get('/account/orders',         [TenantControllers\CustomerPortalController::class, 'orders'])->name('tenant.customer.portal.orders');
    Route::get('/account/rentals',        [TenantControllers\CustomerPortalController::class, 'rentals'])->name('tenant.customer.portal.rentals');
    Route::post('/account/rentals/{id}/extend', [TenantControllers\CustomerPortalController::class, 'extendRental'])->name('tenant.customer.portal.rentals.extend');
    Route::get('/account/messages',       [TenantControllers\CustomerPortalController::class, 'messages'])->name('tenant.customer.portal.messages');
    Route::post('/account/messages',      [TenantControllers\CustomerPortalController::class, 'messagesSend'])->name('tenant.customer.portal.messages.send');
    Route::post('/account/profile',       [TenantControllers\CustomerPortalController::class, 'accountUpdate'])->name('tenant.customer.portal.profile');
    Route::get('/account/settings',       [TenantControllers\CustomerPortalController::class, 'account'])->name('tenant.customer.portal.account');
    Route::post('/account/notifications', [TenantControllers\CustomerPortalController::class, 'notificationsUpdate'])->name('tenant.customer.portal.notifications');
    // MARKER-PORTAL-DETAIL: open a work order or a purchase, print it, message about it
    Route::get('/account/bookings/{id}',          [TenantControllers\CustomerPortalDetailController::class, 'workOrder'])->name('tenant.customer.portal.work_order');
    Route::get('/account/bookings/{id}/print',    [TenantControllers\CustomerPortalDetailController::class, 'workOrderPrint'])->name('tenant.customer.portal.work_order.print');
    Route::post('/account/bookings/{id}/message', [TenantControllers\CustomerPortalDetailController::class, 'workOrderMessage'])->name('tenant.customer.portal.work_order.message')->middleware('throttle:12,1');
    Route::get('/account/purchases/{id}',          [TenantControllers\CustomerPortalDetailController::class, 'sale'])->name('tenant.customer.portal.sale');
    Route::get('/account/purchases/{id}/print',    [TenantControllers\CustomerPortalDetailController::class, 'salePrint'])->name('tenant.customer.portal.sale.print');
    Route::post('/account/purchases/{id}/message', [TenantControllers\CustomerPortalDetailController::class, 'saleMessage'])->name('tenant.customer.portal.sale.message')->middleware('throttle:12,1');
    // MARKER-PORTAL-RENTALS
    Route::get('/account/rentals/{id}',          [TenantControllers\CustomerPortalDetailController::class, 'rental'])->name('tenant.customer.portal.rental');
    Route::post('/account/rentals/{id}/message', [TenantControllers\CustomerPortalDetailController::class, 'rentalMessage'])->name('tenant.customer.portal.rental.message')->middleware('throttle:12,1');

    // Customer-facing class booking. 404 unless the shop has classes on (MARKER-CLASSES-P0).
    Route::middleware([\App\Http\Middleware\RequireClassesActive::class . ':public'])->group(function () {
    // MARKER-CLASSES-P3: buying classes online. Above /classes/{id} so these paths aren't read as a class id.
    Route::get('/classes/passes',                   [TenantControllers\ClassOnlineController::class, 'passes'])->name('tenant.customer.classes.passes');
    Route::get('/classes/waiver',                   [TenantControllers\CustomerClassController::class, 'waiver'])->name('tenant.customer.classes.waiver'); // MARKER-CLASSES-P9
    Route::get('/classes/self-check-in/{token}',    [TenantControllers\ClassKioskController::class, 'index'])->name('tenant.customer.classes.kiosk'); // MARKER-CLASSES-P10
    Route::get('/classes/self-check-in/{token}/{sessionId}', [TenantControllers\ClassKioskController::class, 'session'])->name('tenant.customer.classes.kiosk.session');
    Route::post('/classes/self-check-in/{token}/{sessionId}/{registrationId}', [TenantControllers\ClassKioskController::class, 'in'])->name('tenant.customer.classes.kiosk.in')->middleware('throttle:40,1');
    Route::post('/classes/waiver',                  [TenantControllers\CustomerClassController::class, 'waiverSign'])->name('tenant.customer.classes.waiver.sign')->middleware('throttle:12,1');
    Route::get('/classes/buy/{kind}/{productId}',   [TenantControllers\ClassOnlineController::class, 'buy'])->name('tenant.customer.classes.buy');
    Route::post('/classes/checkout',                [TenantControllers\ClassOnlineController::class, 'start'])->name('tenant.customer.classes.checkout')->middleware('throttle:12,1');
    Route::get('/classes/checkout/return',          [TenantControllers\ClassOnlineController::class, 'returnLeg'])->name('tenant.customer.classes.checkout.return');
    Route::get('/classes/checkout/done',            [TenantControllers\ClassOnlineController::class, 'done'])->name('tenant.customer.classes.checkout.done');
    Route::get('/account/passes',                   [TenantControllers\ClassOnlineController::class, 'myPasses'])->name('tenant.customer.portal.passes');
    Route::get('/account/passes/card',              [TenantControllers\ClassOnlineController::class, 'cardReturn'])->name('tenant.customer.portal.passes.card');
    Route::post('/account/passes/{id}/card',        [TenantControllers\ClassOnlineController::class, 'startCard'])->name('tenant.customer.portal.passes.card.start')->middleware('throttle:12,1');
    Route::get('/classes',                          [TenantControllers\CustomerClassController::class, 'index'])->name('tenant.customer.classes');
    Route::get('/classes/{id}',                     [TenantControllers\CustomerClassController::class, 'show'])->name('tenant.customer.classes.show');
    Route::post('/classes/{id}/register',           [TenantControllers\CustomerClassController::class, 'register'])->name('tenant.customer.classes.register');
    Route::get('/classes/{id}/calendar.ics',        [TenantControllers\CustomerClassController::class, 'calendar'])->name('tenant.customer.classes.calendar'); // MARKER-CLASSES-P5
    Route::get('/classes/confirm/{id}',             [TenantControllers\CustomerClassController::class, 'confirm'])->name('tenant.customer.classes.confirm');
    Route::post('/classes/registrations/{id}/cancel', [TenantControllers\CustomerClassController::class, 'cancelRegistration'])->name('tenant.customer.classes.cancel');
    });

// Cloudflare custom-hostname webhook
Route::post('webhooks/cloudflare', [\App\Http\Controllers\Webhooks\CloudflareWebhookController::class, 'handle'])
    ->name('webhooks.cloudflare');

// Stripe Connect events (account.updated, etc.). Separate
// from platform-billing webhooks; different signing secret.
// Dropbox Sign posts multipart form data, not JSON.
Route::post('webhooks/dropbox-sign',
    [\App\Http\Controllers\Webhooks\DropboxSignWebhookController::class, 'handle']
)->name('webhooks.dropbox-sign');

// its own endpoint and its own signing secret.
Route::post('webhooks/stripe/contributions',
    [\App\Http\Controllers\Webhooks\ContributionWebhookController::class, 'handle']
)->name('webhooks.stripe.contributions');

Route::post('webhooks/stripe-connect',
    [\App\Http\Controllers\Webhooks\StripeConnectWebhookController::class, 'handle']
)->name('webhooks.stripe-connect');

// Direct Payments webhook (per-tenant, path-scoped).
// Each tenant has their own Stripe account so we route by tenant_id in the
// URL and verify against that tenant\'s webhook signing secret.
Route::post('webhooks/stripe-direct/{tenantId}',
    [\App\Http\Controllers\Webhooks\DirectPaymentsWebhookController::class, 'handle']
)->name('webhooks.stripe-direct');

// SES bounce/complaint webhook (signature-verified, public)
Route::post('webhooks/ses-bounce', [\App\Http\Controllers\Webhooks\SesBounceController::class, 'handle'])
    ->name('webhooks.ses-bounce');

// Postmark bounce / spam-complaint webhook (replaces SES path).
Route::post('webhooks/postmark', [\App\Http\Controllers\Webhooks\PostmarkWebhookController::class, 'handle'])
    ->name('webhooks.postmark');

// Postmark inbound email -> unified inbox. Routes by the
// per-thread token carried in MailboxHash. Fail-open posture (always 2xx);
// unroutable mail is logged and dropped. CSRF-exempt (external POST).
Route::post('webhooks/postmark/inbound', [\App\Http\Controllers\Webhooks\PostmarkInboundController::class, 'handle'])
    ->name('webhooks.postmark.inbound');

// Twilio inbound SMS (unified inbox). Signature-validated,
// always answers 2xx (fail-open posture; unprocessable requests are skipped).
Route::post('webhooks/twilio/inbound', [\App\Http\Controllers\Webhooks\TwilioInboundController::class, 'handle'])
    ->name('webhooks.twilio.inbound');

    Route::post('/webhooks/paypal',  [TenantControllers\BookingController::class, 'paypalWebhook'])->name('tenant.webhook.paypal');

    // this was the only public POST without a limit;
    // gift cards, register and login have all had one.
    Route::post('/contact',  [TenantControllers\PublicController::class, 'contact'])->name('tenant.contact.submit')->middleware('throttle:5,1');

    Route::prefix('admin')
        ->name('tenant.')
        ->group(function () {

        Route::get('/login',            [TenantControllers\AuthController::class, 'showLogin'])->name('login');
        Route::post('/login',           [TenantControllers\AuthController::class, 'login'])->name('login.submit');
        Route::get('/forgot-password',  [TenantControllers\AuthController::class, 'showForgot'])->name('forgot');
        // every hit here sends mail, so it is the one
        // that most needed the limit it did not have. 3 per 10 minutes.
        Route::post('/forgot-password', [TenantControllers\AuthController::class, 'sendReset'])->name('forgot.submit')->middleware('throttle:3,10');
        Route::get('/reset-password',   [TenantControllers\AuthController::class, 'showReset'])->name('reset');
        Route::post('/reset-password',  [TenantControllers\AuthController::class, 'resetPassword'])->name('reset.submit')->middleware('throttle:10,10'); // MARKER-SEC-AUDIT A13
        // team-member invite setup (public, tenant-resolved, token-gated)
        Route::get('/team/setup',       [TenantControllers\TeamController::class, 'setupForm'])->name('team.setup');
        Route::post('/team/setup',      [TenantControllers\TeamController::class, 'completeSetup'])->name('team.setup.complete');
        Route::post('/logout',          [TenantControllers\AuthController::class, 'logout'])->name('logout');

        // Customer-facing return pages for the send-payment-
        // link (Stripe Checkout) flow. PUBLIC: the paying customer is anonymous
        // on their own phone, so these must sit OUTSIDE the auth middleware
        // sub-group below. Paths match the success_url/cancel_url baked into
        // DirectPaymentsService so links already issued also resolve.
        Route::get('/register/checkout-success', [TenantControllers\RegisterController::class, 'checkoutSuccess'])->name('register.checkout_success');
        Route::get('/register/checkout-cancel',  [TenantControllers\RegisterController::class, 'checkoutCancel'])->name('register.checkout_cancel');

        // Staff switcher tier — requires trusted device, not signed-in user.
        // Lives between device auth (Layer 1) and user auth (Layer 2 PIN).
        Route::middleware([
            'App\Http\Middleware\EnsureTrustedDevice',
            'App\Http\Middleware\ApplyTenantTheme',
        ])->group(function () {
            Route::get('/switch',             [TenantControllers\StaffSwitchController::class, 'index'])->name('switch');
            Route::post('/pin/verify',        [TenantControllers\StaffSwitchController::class, 'verifyPin'])->name('pin.verify');
            Route::post('/pin/set',           [TenantControllers\StaffSwitchController::class, 'setInitialPin'])->name('pin.set');
            Route::post('/pin/reset-request', [TenantControllers\StaffSwitchController::class, 'requestReset'])->name('pin.reset-request');
        });

        Route::middleware([
            'App\Http\Middleware\ConsumeOnboardingToken',
            'App\Http\Middleware\EnsureTrustedDevice',
            'App\Http\Middleware\RequireTenantAuth',
            // after auth so a locked-out shop still
            // reaches the login screen and can sign out.
            'App\Http\Middleware\EnforceTenantStanding',
            // per-section role enforcement (Roles & access)
            'App\Http\Middleware\EnforceSectionAccess',
            'App\Http\Middleware\EnsurePinFresh',
            'App\Http\Middleware\ApplyTenantTheme',
        ])->group(function () {

            // Multi-location: picker + switch (no RequireCurrentLocation gate; chicken/egg)
            Route::get('/select-location',   [TenantControllers\AuthController::class, 'showLocationPicker'])->name('select-location');
            Route::post('/select-location',  [TenantControllers\AuthController::class, 'selectLocation'])->name('select-location.store');
            Route::post('/switch-location',  [TenantControllers\AuthController::class, 'switchLocation'])->name('switch-location');

            // PIN gate endpoints (chunk 6) - whitelisted by EnsurePinFresh
            // so they work even when the lock overlay is pending.
            Route::post('/pin/heartbeat',    [TenantControllers\PinGateController::class, 'heartbeat'])->name('pin.heartbeat');
            Route::post('/pin/unlock',       [TenantControllers\PinGateController::class, 'unlock'])->name('pin.unlock');
            Route::get('/pin/context',       [TenantControllers\PinGateController::class, 'context'])->name('pin.context');
            // first-time PIN setup from the lock overlay
            Route::post('/pin/setup',        [TenantControllers\PinGateController::class, 'setupPin'])->name('pin.setup');

            // per-person light/dark. Sits above the
            // location gate so the toggle works before a location is picked.
            Route::post('/theme',            [TenantControllers\ThemeController::class, 'set'])->name('theme.set');
            Route::post('/sidebar-style',    [TenantControllers\ThemeController::class, 'sidebar'])->name('sidebar.set');
            Route::post('/nav-pins',         [TenantControllers\ThemeController::class, 'navPins'])->name('nav.pins'); // MARKER-NAV-PINS

            // MARKER-LIVE-VIEW: master admin asking to see a tab. Above the
            // location gate, and allowed through the PIN lock, so a request
            // can be answered (and a session ended) from any screen.
            Route::get('/live-view/pending',     [TenantControllers\LiveViewController::class, 'pending'])->name('live-view.pending');
            Route::post('/live-view/{id}/answer', [TenantControllers\LiveViewController::class, 'answer'])->name('live-view.answer');
            Route::post('/live-view/{id}/events', [TenantControllers\LiveViewController::class, 'events'])->name('live-view.events');
            Route::post('/live-view/{id}/end',    [TenantControllers\LiveViewController::class, 'end'])->name('live-view.end');

            // Everything below requires a current_location_id set in session.
            // Picker routes above are exempt (chicken/egg).
            Route::middleware([\App\Http\Middleware\RequireCurrentLocation::class])->group(function () {

            Route::get('/',                 [TenantControllers\DashboardController::class, 'index'])->name('dashboard');

            // Walk-in screen — quick-actions launcher; open to all tiers.
            // The 'Ring up sale' option inside is gated separately in the view.
            Route::get('/register/walk-in',          [TenantControllers\WalkInController::class, 'index'])->name('register.walk-in');

            Route::middleware([\App\Http\Middleware\RequireRetailCapability::class])->group(function () {
                    // Register (POS) — walk-in retail + service jobs
                Route::get('/register',                  [TenantControllers\RegisterController::class, 'index'])->name('register.index');
                Route::get('/register/appointment-tray', [TenantControllers\RegisterController::class, 'appointmentTray'])->name('register.appointment-tray');
                // dismiss a parked appointment draft from the tray
                Route::post('/register/appointment-tray/dismiss', [TenantControllers\RegisterController::class, 'dismissTraySale'])->name('register.appointment-tray.dismiss');
                Route::get('/register/search',           [TenantControllers\RegisterController::class, 'search'])->name('register.search');
                // MARKER-SUPPLY: star a distributor warehouse from the stock panel
                Route::post('/register/preferred-warehouse', [TenantControllers\SupplierWarehouseController::class, 'toggle'])->name('register.preferred-warehouse');
                // read-only code check against the live cart
                Route::get('/register/discount/validate', [TenantControllers\RegisterController::class, 'validateDiscount'])->name('register.discount.validate');
                Route::get('/register/item/{id}/info',   [TenantControllers\RegisterController::class, 'itemInfo'])->name('register.item_info');
                // register management + display mirroring
                Route::get('/register/registers',                  [TenantControllers\RegisterDisplayController::class, 'registers'])->name('register.registers');
                Route::post('/register/registers',                 [TenantControllers\RegisterDisplayController::class, 'storeRegister'])->name('register.registers.store');
                Route::post('/register/registers/{id}/regenerate', [TenantControllers\RegisterDisplayController::class, 'regenerateToken'])->name('register.registers.regenerate');
                Route::post('/register/registers/{id}/update',     [TenantControllers\RegisterDisplayController::class, 'updateRegister'])->name('register.registers.update');
                Route::post('/register/select',                    [TenantControllers\RegisterDisplayController::class, 'selectRegister'])->name('register.select');
                Route::post('/register/display-state',             [TenantControllers\RegisterDisplayController::class, 'displayState'])->name('register.display_state');
                Route::get('/register/offline-catalog.json',       [TenantControllers\RegisterController::class, 'offlineCatalog'])->name('register.offline_catalog');
                Route::post('/timeclock/sync', [TenantControllers\TimeClockController::class, 'punchSync'])->name('timeclock.sync'); // stage 2

                // Online Retail Wave 5a: orders queue
                Route::get('/orders',            [TenantControllers\OrdersController::class, 'index'])->name('orders.index');
                // MARKER-ORDER-PRINT: pick lists (one or many), bag tag, packing slip
                Route::get('/orders/print/pick-lists', [TenantControllers\OrdersController::class, 'printPickLists'])->name('orders.print_pick_lists');
                Route::get('/orders/{id}/print/{doc}', [TenantControllers\OrdersController::class, 'printDoc'])->whereIn('doc', ['pick-list', 'tag', 'packing-slip'])->name('orders.print');
                Route::get('/orders/{id}',       [TenantControllers\OrdersController::class, 'show'])->name('orders.show');
                Route::post('/orders/{id}',      [TenantControllers\OrdersController::class, 'update'])->name('orders.update');
                Route::post('/orders/{id}/shipments/{shipment}', [TenantControllers\OrdersController::class, 'shipment'])->name('orders.shipment'); // MARKER-SHIPMENT-WORKFLOW

                // Online Retail Wave 5b: storefront settings
                Route::get('/storefront',        [TenantControllers\StorefrontSettingsController::class, 'show'])->name('storefront.settings');
                Route::post('/storefront',       [TenantControllers\StorefrontSettingsController::class, 'update'])->name('storefront.settings.update');
                Route::post('/storefront/bulk',  [TenantControllers\StorefrontSettingsController::class, 'bulk'])->name('storefront.settings.bulk');
                // MARKER-LAUNCH-CHECKLIST: the e-commerce checklist's actions (the checklist itself is the E-commerce page's first tab)
                Route::post('/launch/{module}/go-live', [TenantControllers\LaunchChecklistController::class, 'goLive'])->name('launch.golive')->where('module', 'ecom');
                Route::post('/launch/{module}/offline', [TenantControllers\LaunchChecklistController::class, 'offline'])->name('launch.offline')->where('module', 'ecom');
                Route::post('/launch/{module}/mark',    [TenantControllers\LaunchChecklistController::class, 'mark'])->name('launch.mark')->where('module', 'ecom');
                Route::post('/launch/{module}/recheck', [TenantControllers\LaunchChecklistController::class, 'recheck'])->name('launch.recheck')->where('module', 'ecom');
                Route::get('/storefront/feed-report', [TenantControllers\StorefrontSettingsController::class, 'feedReport'])->name('storefront.settings.feed_report')->middleware('throttle:20,1'); // MARKER-GOOGLE-FEED
                Route::post('/storefront/tax-test', [TenantControllers\StorefrontSettingsController::class, 'testTax'])->name('storefront.settings.tax_test')->middleware('throttle:10,1'); // MARKER-DESTINATION-TAX
                Route::post('/storefront/carrier-test', [TenantControllers\StorefrontSettingsController::class, 'testCarrier'])->name('storefront.settings.carrier_test')->middleware('throttle:10,1'); // MARKER-SHIPPING-RATES
                Route::post('/storefront/item/{id}', [TenantControllers\StorefrontSettingsController::class, 'toggleItem'])->name('storefront.item.toggle');
                // MARKER-CONNECTED-POS-SECTION: E-commerce keeps the one part that is about the online
                // store: sending paid orders to the Connected POS as sales.
                Route::post('/storefront/pos/orders',             [TenantControllers\PosOrdersController::class, 'settings'])->name('storefront.pos.orders');
                Route::post('/storefront/pos/send-recent-orders', [TenantControllers\PosOrdersController::class, 'sendRecentOrders'])->name('storefront.pos.send_recent_orders'); // MARKER-POS-CATCHUP

                // MARKER-CONNECTED-POS-SECTION: the Connected POS section (the shop's own outside POS)
                Route::get('/connected-pos',                  [TenantControllers\PosConnectionController::class, 'home'])->name('cpos.home');
                Route::get('/connected-pos/move',             [TenantControllers\PosConnectionController::class, 'move'])->name('cpos.move');
                Route::get('/connected-pos/status',           [TenantControllers\PosConnectionController::class, 'status'])->name('cpos.status');
                Route::post('/connected-pos/use',             [TenantControllers\PosConnectionController::class, 'setUse'])->name('cpos.use');
                Route::post('/connected-pos/connect/{adapter}', [TenantControllers\PosConnectionController::class, 'connect'])->name('cpos.connect')->where('adapter', '[a-z0-9-]+')->middleware('throttle:10,1');
                Route::post('/connected-pos/check',           [TenantControllers\PosConnectionController::class, 'check'])->name('cpos.check')->middleware('throttle:10,1');
                Route::post('/connected-pos/disconnect',      [TenantControllers\PosConnectionController::class, 'disconnect'])->name('cpos.disconnect');
                Route::post('/connected-pos/settings',        [TenantControllers\PosConnectionController::class, 'settings'])->name('cpos.settings');
                Route::post('/connected-pos/item-settings',   [TenantControllers\PosConnectionController::class, 'itemSettings'])->name('cpos.item_settings');
                Route::post('/connected-pos/read',            [TenantControllers\PosConnectionController::class, 'read'])->name('cpos.read')->middleware('throttle:6,1');
                Route::post('/connected-pos/read-stop',       [TenantControllers\PosConnectionController::class, 'readStop'])->name('cpos.read_stop'); // MARKER-POS-STOP-RESUME
                Route::post('/connected-pos/read-resume',     [TenantControllers\PosConnectionController::class, 'readResume'])->name('cpos.read_resume');
                Route::post('/connected-pos/mark-seen',       [TenantControllers\PosConnectionController::class, 'markSeen'])->name('cpos.mark_seen');
                Route::post('/connected-pos/switch-over',     [TenantControllers\PosConnectionController::class, 'switchOver'])->name('cpos.switch_over');
                Route::post('/connected-pos/switch-back',     [TenantControllers\PosConnectionController::class, 'switchBack'])->name('cpos.switch_back');
                Route::post('/connected-pos/resolve',         [TenantControllers\PosConnectionController::class, 'resolve'])->name('cpos.resolve');
                // MARKER-POS-CUSTOMERS-IN
                Route::post('/connected-pos/customers',        [TenantControllers\PosConnectionController::class, 'customersSettings'])->name('cpos.customers');
                Route::post('/connected-pos/customers/import', [TenantControllers\PosConnectionController::class, 'customersImport'])->name('cpos.customers_import')->middleware('throttle:6,1');
                Route::post('/connected-pos/customers/stop',   [TenantControllers\PosConnectionController::class, 'customersStop'])->name('cpos.customers_stop');
                Route::post('/connected-pos/customers/resume', [TenantControllers\PosConnectionController::class, 'customersResume'])->name('cpos.customers_resume');
                // MARKER-POS-SALES-HISTORY
                Route::post('/connected-pos/sales',            [TenantControllers\PosConnectionController::class, 'sales'])->name('cpos.sales')->middleware('throttle:12,1');
                Route::post('/connected-pos/sales/stop',       [TenantControllers\PosConnectionController::class, 'salesStop'])->name('cpos.sales_stop');
                Route::post('/connected-pos/sales/resume',     [TenantControllers\PosConnectionController::class, 'salesResume'])->name('cpos.sales_resume');
                Route::post('/connected-pos/sales/clear',      [TenantControllers\PosConnectionController::class, 'salesClear'])->name('cpos.sales_clear');
                Route::post('/connected-pos/fill-details',    [TenantControllers\PosConnectionController::class, 'fillDetails'])->name('cpos.fill_details'); // MARKER-POS-ITEM-DETAILS
                Route::post('/connected-pos/stop-sends',      [TenantControllers\PosConnectionController::class, 'stopSends'])->name('cpos.stop_sends'); // MARKER-POS-STOP-SENDS
                Route::post('/connected-pos/sends-resume',    [TenantControllers\PosConnectionController::class, 'sendsResume'])->name('cpos.sends_resume');
                Route::post('/connected-pos/clear-stopped',   [TenantControllers\PosConnectionController::class, 'clearStopped'])->name('cpos.clear_stopped');
                Route::post('/connected-pos/clear-failed',    [TenantControllers\PosConnectionController::class, 'clearFailed'])->name('cpos.clear_failed');
                Route::post('/connected-pos/retry/{push}',    [TenantControllers\PosConnectionController::class, 'retry'])->name('cpos.retry')->whereNumber('push');

                // MARKER-CONNECTED-POS-SECTION: Inventory › Import, with the Connected POS as the source
                Route::get('/inventory-import/connected-pos',          [TenantControllers\PosImportController::class, 'page'])->name('inventory.cpos');
                Route::post('/inventory-import/connected-pos/preview', [TenantControllers\PosImportController::class, 'preview'])->name('inventory.cpos.preview')->middleware('throttle:20,1');
                Route::get('/inventory-import/connected-pos/plan',     [TenantControllers\PosImportController::class, 'plan'])->name('inventory.cpos.plan');
                Route::get('/inventory-import/connected-pos/status',   [TenantControllers\PosImportController::class, 'status'])->name('inventory.cpos.status');
                Route::post('/inventory-import/connected-pos/one',     [TenantControllers\PosImportController::class, 'one'])->name('inventory.cpos.one')->middleware('throttle:120,1');
                Route::post('/inventory-import/connected-pos/run',     [TenantControllers\PosImportController::class, 'run'])->name('inventory.cpos.run');
                Route::post('/inventory-import/connected-pos/stop',    [TenantControllers\PosImportController::class, 'stop'])->name('inventory.cpos.stop');
                Route::post('/inventory-import/connected-pos/resume',  [TenantControllers\PosImportController::class, 'resume'])->name('inventory.cpos.resume');
                // MARKER-POS-CATEGORY-MAP
                Route::post('/inventory-import/connected-pos/category-map',   [TenantControllers\PosImportController::class, 'saveMap'])->name('inventory.cpos.map');
                Route::post('/inventory-import/connected-pos/create-missing', [TenantControllers\PosImportController::class, 'createMissing'])->name('inventory.cpos.map_create');
                Route::post('/inventory-import/connected-pos/remove-out',     [TenantControllers\PosImportController::class, 'removeOut'])->name('inventory.cpos.remove_out');
                Route::post('/inventory-import/connected-pos/settle',         [TenantControllers\PosImportController::class, 'settle'])->name('inventory.cpos.settle');
                // MARKER-ECOM-AVAILABILITY: what is for sale online / may be oversold
                Route::get('/storefront/availability/summary',    [TenantControllers\StorefrontAvailabilityController::class, 'summaryJson'])->name('storefront.availability.summary'); // MARKER-ECOM-FAST-LOAD
                Route::get('/storefront/availability/items',      [TenantControllers\StorefrontAvailabilityController::class, 'items'])->name('storefront.availability.items');
                Route::get('/storefront/availability/categories', [TenantControllers\StorefrontAvailabilityController::class, 'categories'])->name('storefront.availability.categories');
                Route::patch('/storefront/availability/item/{id}', [TenantControllers\StorefrontAvailabilityController::class, 'updateItem'])->name('storefront.availability.item');
                Route::post('/storefront/availability/bulk',      [TenantControllers\StorefrontAvailabilityController::class, 'bulk'])->name('storefront.availability.bulk');
                Route::post('/storefront/availability/undo',      [TenantControllers\StorefrontAvailabilityController::class, 'undo'])->name('storefront.availability.undo');
                Route::post('/register/sales',           [TenantControllers\RegisterController::class, 'storeSale'])->name('register.sales.store');
                // Direct Payments hand-keyed card endpoints
                Route::post('/register/payment-intent',   [TenantControllers\RegisterController::class, 'createPaymentIntent'])->name('register.payment_intent.create');
                Route::post('/register/payment-intent/confirm', [TenantControllers\RegisterController::class, 'confirmPaymentIntent'])->name('register.payment_intent.confirm');
                // auto-refund when commit fails after charge succeeds
                Route::post('/register/payment-intent/auto-refund', [TenantControllers\RegisterController::class, 'autoRefundPaymentIntent'])->name('register.payment_intent.auto_refund');
                // send-payment-link (Stripe Checkout)
                Route::post('/register/checkout-session',         [TenantControllers\RegisterController::class, 'createCheckoutSession'])->name('register.checkout_session.create');
                Route::post('/register/checkout-session/check',   [TenantControllers\RegisterController::class, 'checkCheckoutSession'])->name('register.checkout_session.check');
                Route::post('/register/checkout-session/cancel',  [TenantControllers\RegisterController::class, 'cancelCheckoutSession'])->name('register.checkout_session.cancel');
                Route::get('/register/drafts',            [TenantControllers\RegisterController::class, 'listDrafts'])->name('register.drafts.index');
                Route::post('/register/drafts/{id}/hold',  [TenantControllers\RegisterController::class, 'holdDraft'])->name('register.drafts.hold');
                Route::post('/register/drafts/cleanup',    [TenantControllers\RegisterController::class, 'saveDraftCleanup'])->name('register.drafts.cleanup');
                Route::post('/register/payments',          [TenantControllers\RegisterController::class, 'recordCartPayment'])->name('register.payments.record');
                Route::post('/register/payments/void',     [TenantControllers\RegisterController::class, 'voidCartPayment'])->name('register.payments.void');
                Route::post('/register/sale/void',         [TenantControllers\RegisterController::class, 'voidCartSale'])->name('register.sale.void');
                Route::post('/register/drafts',           [TenantControllers\RegisterController::class, 'storeDraft'])->name('register.drafts.store');
                Route::get('/register/drafts/{id}',        [TenantControllers\RegisterController::class, 'showDraft'])->name('register.drafts.show');
                Route::delete('/register/drafts/{id}',     [TenantControllers\RegisterController::class, 'discardDraft'])->name('register.drafts.destroy');
                Route::post('/register/drafts/{id}/commit',[TenantControllers\RegisterController::class, 'commitDraft'])->name('register.drafts.commit');
                Route::get( '/register/layaways',                 [TenantControllers\RegisterController::class, 'layawaysIndex'])->name('register.layaways.index');
                Route::get( '/register/layaways/{plan}',          [TenantControllers\RegisterController::class, 'layawayShow'])->name('register.layaways.show');
                Route::post('/register/layaways/{plan}/cancel',   [TenantControllers\RegisterController::class, 'layawayCancel'])->name('register.layaways.cancel');
                Route::get('/register/quotes',           [TenantControllers\RegisterController::class, 'quotesIndex'])->name('register.quotes.index');
                Route::post('/register/quotes',          [TenantControllers\RegisterController::class, 'storeQuote'])->name('register.quotes.store');
                // register settings tab
                Route::get('/register/settings',         [TenantControllers\RegisterController::class, 'settingsPage'])->name('register.settings');
                Route::post('/register/settings',        [TenantControllers\RegisterController::class, 'settingsSave'])->name('register.settings.save');
                Route::get('/register/lookup-sale',       [TenantControllers\RegisterController::class, 'lookupSaleForRefund'])->name('register.lookup-sale');
                Route::get('/register/gift-cards/lookup', [TenantControllers\RegisterController::class, 'giftCardLookup'])->name('register.gift-cards.lookup');
                // staff gift card manager
                Route::get('/gift-cards',                     [TenantControllers\GiftCardController::class, 'index'])->name('gift-cards.index');
                Route::post('/gift-cards',                    [TenantControllers\GiftCardController::class, 'store'])->name('gift-cards.store');
                Route::get('/gift-cards/{cardId}',            [TenantControllers\GiftCardController::class, 'show'])->name('gift-cards.show');
                Route::post('/gift-cards/{cardId}/adjust',    [TenantControllers\GiftCardController::class, 'adjust'])->name('gift-cards.adjust');
                Route::post('/gift-cards/{cardId}/deactivate',[TenantControllers\GiftCardController::class, 'deactivate'])->name('gift-cards.deactivate');
                // bind a preprinted card at pickup
                Route::post('/gift-cards/{cardId}/bind-code', [TenantControllers\GiftCardController::class, 'bindCode'])->name('gift-cards.bind-code');
                Route::post('/register/transactions',     [TenantControllers\RegisterController::class, 'storeTransaction'])->name('register.transactions.store');
                Route::get( '/register/customers/{customer}/open',  [TenantControllers\RegisterController::class, 'customerOpen'])->name('register.customer.open');
                Route::post('/register/layaway',                     [TenantControllers\RegisterController::class, 'openLayaway'])->name('register.layaway.open');
                Route::post('/register/layaway/{plan}/pay',          [TenantControllers\RegisterController::class, 'payLayaway'])->name('register.layaway.pay');
                Route::post('/register/layaway/{plan}/complete',     [TenantControllers\RegisterController::class, 'completeLayaway'])->name('register.layaway.complete');
                Route::get('/register/history',          [TenantControllers\RegisterController::class, 'historyIndex'])->name('register.history.index');
                // MARKER-CUSTOM-ITEMS: what was rung up by hand, to sort into inventory
                Route::get('/register/custom-items',          [TenantControllers\CustomItemsController::class, 'index'])->name('register.custom-items');
                Route::get('/register/custom-items/search',   [TenantControllers\CustomItemsController::class, 'search'])->name('register.custom-items.search');
                Route::post('/register/custom-items/resolve', [TenantControllers\CustomItemsController::class, 'resolve'])->name('register.custom-items.resolve');
                Route::post('/register/custom-items/undo',    [TenantControllers\CustomItemsController::class, 'undo'])->name('register.custom-items.undo');
                Route::get('/register/sales/{id}/json',  [TenantControllers\RegisterController::class, 'showSaleJson'])->name('register.sales.show');
                // printable 80mm sales receipt
                Route::get('/register/sales/{id}/receipt', [TenantControllers\RegisterController::class, 'printReceipt'])->name('register.sales.receipt');
                Route::get('/register/sales/{id}/view',  [TenantControllers\RegisterController::class, 'showSalePage'])->name('register.sales.page');
                // Stripe-vs-ledger reconciliation.
                Route::get('/register/reconciliation',   [TenantControllers\RegisterController::class, 'reconciliation'])->name('register.reconciliation');
                Route::post('/register/reconciliation/record', [TenantControllers\RegisterController::class, 'reconcilePayment'])->name('register.reconciliation.record');
                // delete a single ledger payment (data correction).
                Route::post('/register/sales/payment/delete', [TenantControllers\RegisterController::class, 'deleteSalePayment'])->name('register.sales.payment.delete');
                // delete an empty sale (data correction).
                Route::post('/register/sales/delete', [TenantControllers\RegisterController::class, 'deleteSale'])->name('register.sales.delete');
                Route::get('/register/refunds/search',   [TenantControllers\RegisterController::class, 'searchRefundables'])->name('register.refunds.search');
                Route::post('/register/refunds',         [TenantControllers\RegisterController::class, 'storeRefund'])->name('register.refunds.store');
                // standalone refund (customer + amount, no sale)
                Route::post('/register/refunds/standalone', [TenantControllers\RegisterController::class, 'storeStandaloneRefund'])->name('register.refunds.standalone');

                // record an appointment overage refund (overage_refund ledger row + paid-cache cascade)
                Route::post('/register/appointment-overage-refund', [TenantControllers\RegisterController::class, 'recordAppointmentOverageRefund'])->name('register.appointment-overage-refund');
                // MARKER-WORK-ORDER-REFUND: any part of what was paid on a work order
                Route::post('/register/appointment-refund', [TenantControllers\RegisterController::class, 'recordAppointmentRefund'])->name('register.appointment-refund');

                // patch-100a oversell actions — register cart buttons that
                // create a transfer request or a special order when staff
                // rings up a line that exceeds available stock at the
                // current location.
                Route::post('/register/oversell/transfer-request', [TenantControllers\RegisterController::class, 'storeOversellTransferRequest'])->name('register.oversell.transfer-request');
                Route::post('/register/oversell/special-order',    [TenantControllers\RegisterController::class, 'storeOversellSpecialOrder'])->name('register.oversell.special-order');

                // patch-100b transfer-requests — admin UI for browsing and acting on
                // transfer requests created by the register cart (patch-100a).
                Route::get( '/transfer-requests',                   [TenantControllers\TransferRequestController::class, 'index'])->name('transfer-requests.index');
                Route::get( '/transfer-requests/{id}',              [TenantControllers\TransferRequestController::class, 'show'])->name('transfer-requests.show');
                Route::post('/transfer-requests/{id}/fulfill',      [TenantControllers\TransferRequestController::class, 'fulfill'])->name('transfer-requests.fulfill');
                // patch-102 transfer send/receive — three-stage flow
                Route::post('/transfer-requests/{id}/send',          [TenantControllers\TransferRequestController::class, 'send'])->name('transfer-requests.send');
                Route::post('/transfer-requests/{id}/receive',       [TenantControllers\TransferRequestController::class, 'receive'])->name('transfer-requests.receive');
                Route::post('/transfer-requests/{id}/cancel',       [TenantControllers\TransferRequestController::class, 'cancel'])->name('transfer-requests.cancel');
            }); // close RequireRetailCapability group

            // Rentals. Always a la carte (never tier-
            // included), tier floor branded. Group-level gate: every rental
            // route added inside inherits it by construction.
            Route::middleware([\App\Http\Middleware\RequireRentalCapability::class])->group(function () {
                Route::get('/rentals', [TenantControllers\RentalDeskController::class, 'index'])->name('rentals.desk');

                // Fleet admin (categories, units,
                // condition templates). Inline-edit protocol: PATCH with
                // JSON {field, value}; archives, never hard-deletes.
                Route::get('/rentals/fleet',                            [TenantControllers\RentalFleetController::class, 'index'])->name('rentals.fleet');
                Route::post('/rentals/fleet/categories',                [TenantControllers\RentalFleetController::class, 'storeCategory'])->name('rentals.fleet.categories.store');
                Route::patch('/rentals/fleet/categories/{id}',          [TenantControllers\RentalFleetController::class, 'updateCategory'])->name('rentals.fleet.categories.update');
                Route::delete('/rentals/fleet/categories/{id}',         [TenantControllers\RentalFleetController::class, 'destroyCategory'])->name('rentals.fleet.categories.destroy');
                Route::post('/rentals/fleet/units',                     [TenantControllers\RentalFleetController::class, 'storeUnit'])->name('rentals.fleet.units.store');
                Route::patch('/rentals/fleet/units/{id}',               [TenantControllers\RentalFleetController::class, 'updateUnit'])->name('rentals.fleet.units.update');
                Route::delete('/rentals/fleet/units/{id}',              [TenantControllers\RentalFleetController::class, 'destroyUnit'])->name('rentals.fleet.units.destroy');
                // unit detail page ('/detail' keeps clear of the inline-edit PATCH/DELETE URLs).
                Route::get('/rentals/fleet/units/{id}/detail',          [TenantControllers\RentalFleetController::class, 'showUnit'])->name('rentals.fleet.units.show');
                Route::post('/rentals/fleet/condition-templates',       [TenantControllers\RentalFleetController::class, 'storeConditionTemplate'])->name('rentals.fleet.ct.store');
                Route::patch('/rentals/fleet/condition-templates/{id}', [TenantControllers\RentalFleetController::class, 'updateConditionTemplate'])->name('rentals.fleet.ct.update');
                Route::delete('/rentals/fleet/condition-templates/{id}',[TenantControllers\RentalFleetController::class, 'destroyConditionTemplate'])->name('rentals.fleet.ct.destroy');
                // model layer + bulk add.
                Route::post('/rentals/fleet/models',           [TenantControllers\RentalFleetController::class, 'storeModel'])->name('rentals.fleet.models.store');
                Route::patch('/rentals/fleet/models/{id}',     [TenantControllers\RentalFleetController::class, 'updateModel'])->name('rentals.fleet.models.update');
                Route::delete('/rentals/fleet/models/{id}',    [TenantControllers\RentalFleetController::class, 'destroyModel'])->name('rentals.fleet.models.destroy');
                Route::post('/rentals/fleet/units/bulk',       [TenantControllers\RentalFleetController::class, 'bulkAddUnits'])->name('rentals.fleet.units.bulk');

                // rental bookings. store/check-out/
                // check-in/cancel mutate under the tenant rental write lock.
                // rentals settings (season window + leasing toggle).
                Route::get('/rentals/extension-offers', [TenantControllers\RentalExtensionActivityController::class, 'index'])->name('rentals.extension.activity');
                Route::get('/rentals/settings',  [TenantControllers\RentalSettingsController::class, 'index'])->name('rentals.settings');
                // MARKER-LAUNCH-CHECKLIST: the rentals checklist
                Route::get('/rentals/launch',                  [TenantControllers\LaunchChecklistController::class, 'rentals'])->name('launch.rentals');
                Route::post('/rentals/launch/{module}/go-live', [TenantControllers\LaunchChecklistController::class, 'goLive'])->name('launch.rent.golive')->where('module', 'rent');
                Route::post('/rentals/launch/{module}/offline', [TenantControllers\LaunchChecklistController::class, 'offline'])->name('launch.rent.offline')->where('module', 'rent');
                Route::post('/rentals/launch/{module}/mark',    [TenantControllers\LaunchChecklistController::class, 'mark'])->name('launch.rent.mark')->where('module', 'rent');
                Route::post('/rentals/launch/{module}/recheck', [TenantControllers\LaunchChecklistController::class, 'recheck'])->name('launch.rent.recheck')->where('module', 'rent');
                Route::post('/rentals/settings', [TenantControllers\RentalSettingsController::class, 'save'])->name('rentals.settings.save');
                // versioned agreement templates (publish-only).
                Route::post('/rentals/settings/agreement-templates', [TenantControllers\RentalSettingsController::class, 'storeAgreementTemplate'])->name('rentals.settings.agreements.store');

                // lease packages (the tier builder). Gated
                // in-controller on leases_enabled.
                Route::get( '/rentals/leases/packages',                 [TenantControllers\LeasePackageController::class, 'index'])->name('rentals.leases.packages');
                Route::post('/rentals/leases/packages',                 [TenantControllers\LeasePackageController::class, 'store'])->name('rentals.leases.packages.store');
                Route::patch('/rentals/leases/packages/{id}',           [TenantControllers\LeasePackageController::class, 'update'])->name('rentals.leases.packages.update');
                Route::delete('/rentals/leases/packages/{id}',          [TenantControllers\LeasePackageController::class, 'destroy'])->name('rentals.leases.packages.destroy');
                Route::post('/rentals/leases/packages/{id}/slots',      [TenantControllers\LeasePackageController::class, 'addSlot'])->name('rentals.leases.packages.slots.add');
                Route::delete('/rentals/leases/packages/{id}/slots/{slotId}', [TenantControllers\LeasePackageController::class, 'removeSlot'])->name('rentals.leases.packages.slots.remove');

                // lease transactions + fulfillment.
                Route::get( '/rentals/leases',            [TenantControllers\LeaseController::class, 'index'])->name('rentals.leases.index');
                Route::get( '/rentals/leases/new',        [TenantControllers\LeaseController::class, 'create'])->name('rentals.leases.create');
                Route::post('/rentals/leases',            [TenantControllers\LeaseController::class, 'store'])->name('rentals.leases.store');
                Route::get( '/rentals/leases/{id}',       [TenantControllers\LeaseController::class, 'show'])->name('rentals.leases.show');

                // fleet-wide availability timeline.
                Route::get('/rentals/availability-timeline',     [TenantControllers\RentalAvailabilityTimelineController::class, 'index'])->name('rentals.availability.timeline');
                Route::get('/rentals/bookings',                  [TenantControllers\RentalBookingController::class, 'index'])->name('rentals.bookings.index');
                Route::get('/rentals/bookings/new',              [TenantControllers\RentalBookingController::class, 'create'])->name('rentals.bookings.create');
                Route::post('/rentals/bookings',                 [TenantControllers\RentalBookingController::class, 'store'])->name('rentals.bookings.store');
                Route::get('/rentals/availability-check',        [TenantControllers\RentalBookingController::class, 'availability'])->name('rentals.availability');
                Route::get('/rentals/bookings/{id}',             [TenantControllers\RentalBookingController::class, 'show'])->name('rentals.bookings.show');
                Route::post('/rentals/bookings/{id}/extension-offer', [TenantControllers\RentalBookingController::class, 'sendExtensionOffer'])->name('rentals.bookings.extension.send');
                Route::post('/rentals/bookings/{id}/discount',   [TenantControllers\RentalBookingController::class, 'applyDiscount'])->name('rentals.bookings.discount.apply');
                Route::delete('/rentals/bookings/{id}/discount', [TenantControllers\RentalBookingController::class, 'removeDiscount'])->name('rentals.bookings.discount.remove');
                Route::post('/rentals/bookings/{id}/rent-to-buy', [TenantControllers\RentalBookingController::class, 'issueRentToBuy'])->name('rentals.bookings.rtb.issue'); // MARKER-RENT-TO-BUY
                Route::post('/rentals/bookings/{id}/check-out',  [TenantControllers\RentalBookingController::class, 'checkOut'])->name('rentals.bookings.checkout');
                // guided check-out flow.
                Route::get( '/rentals/bookings/{id}/check-out-flow',   [TenantControllers\RentalBookingController::class, 'checkOutFlow'])->name('rentals.bookings.checkout.flow');
                Route::post('/rentals/bookings/{id}/agreement/sign',   [TenantControllers\RentalBookingController::class, 'signAgreement'])->name('rentals.bookings.agreement.sign');
                // waiver on the paired customer screen.
                Route::post('/rentals/bookings/{id}/agreement/send-to-display', [TenantControllers\RentalBookingController::class, 'sendAgreementToDisplay'])->name('rentals.bookings.agreement.send_display');
                Route::post('/rentals/bookings/{id}/agreement/recall-display',  [TenantControllers\RentalBookingController::class, 'recallAgreementFromDisplay'])->name('rentals.bookings.agreement.recall_display');
                Route::get( '/rentals/bookings/{id}/agreement/status.json',     [TenantControllers\RentalBookingController::class, 'agreementStatus'])->name('rentals.bookings.agreement.status');
                Route::post('/rentals/bookings/{id}/condition-check',  [TenantControllers\RentalBookingController::class, 'storeConditionCheck'])->name('rentals.bookings.condition.store');
                Route::post('/rentals/bookings/{id}/check-out-complete', [TenantControllers\RentalBookingController::class, 'completeCheckOut'])->name('rentals.bookings.checkout.complete');
                // guided return flow.
                Route::get( '/rentals/bookings/{id}/return-flow',     [TenantControllers\RentalBookingController::class, 'returnFlow'])->name('rentals.bookings.return.flow');
                Route::post('/rentals/bookings/{id}/return-charges',  [TenantControllers\RentalBookingController::class, 'addReturnCharges'])->name('rentals.bookings.return.charges');
                Route::post('/rentals/bookings/{id}/return-complete', [TenantControllers\RentalBookingController::class, 'completeReturn'])->name('rentals.bookings.return.complete');
                Route::post('/rentals/bookings/{id}/check-in',   [TenantControllers\RentalBookingController::class, 'checkIn'])->name('rentals.bookings.checkin');
                Route::post('/rentals/bookings/{id}/cancel',     [TenantControllers\RentalBookingController::class, 'cancel'])->name('rentals.bookings.cancel');
                Route::post('/rentals/bookings/{id}/collect-payment', [TenantControllers\RentalBookingController::class, 'collectPayment'])->name('rentals.bookings.collect');
                // deposit holds (manual-capture intents).
                Route::post('/rentals/bookings/{id}/deposit/intent',  [TenantControllers\RentalBookingController::class, 'createDepositIntent'])->name('rentals.bookings.deposit.intent');
                Route::post('/rentals/bookings/{id}/deposit/confirm', [TenantControllers\RentalBookingController::class, 'confirmDepositIntent'])->name('rentals.bookings.deposit.confirm');
                Route::post('/rentals/bookings/{id}/deposit/release', [TenantControllers\RentalBookingController::class, 'releaseDeposit'])->name('rentals.bookings.deposit.release');
                Route::post('/rentals/bookings/{id}/deposit/capture', [TenantControllers\RentalBookingController::class, 'captureDeposit'])->name('rentals.bookings.deposit.capture');
            }); // close RequireRentalCapability group

            // global search.
            Route::get('/search', [TenantControllers\GlobalSearchController::class, 'search'])->name('search');
            // the full results surface behind the modal.
            Route::get('/search/all', [TenantControllers\GlobalSearchController::class, 'page'])->name('search.page');

            // notifications full page.
            Route::get('/notifications', [TenantControllers\StaffAlertController::class, 'page'])->name('notifications');

            // staff alerts: bell feed + per-user prefs.
            Route::get('/alerts/feed',           [TenantControllers\StaffAlertController::class, 'feed'])->name('alerts.feed');
            Route::post('/alerts/{id}/read',     [TenantControllers\StaffAlertController::class, 'markRead'])->name('alerts.read');
            Route::post('/alerts/read-all',      [TenantControllers\StaffAlertController::class, 'markAllRead'])->name('alerts.read-all');
            // shop-wide announcement send.
            Route::post('/alerts/broadcasts',    [TenantControllers\StaffAlertController::class, 'storeBroadcast'])->name('alerts.broadcasts.store');
            Route::post('/alerts/broadcasts/{id}/dismiss', [TenantControllers\StaffAlertController::class, 'dismissBroadcast'])->name('alerts.broadcasts.dismiss');
            Route::get('/settings/alerts',       [TenantControllers\StaffAlertController::class, 'prefs'])->name('alerts.prefs');
            Route::post('/settings/alerts',      [TenantControllers\StaffAlertController::class, 'savePrefs'])->name('alerts.prefs.save');
            // restored: a substring match while
            // removing the EmailController routes deleted this one too.
            Route::post('/settings/email/test', [TenantControllers\TestEmailController::class, 'sendSettingsTest'])->name('settings.email.test');

            // unified inbox. Gated in the controller on
            // the unified_inbox addon (403 + nav hidden when absent).
            Route::get('/inbox',                        [TenantControllers\InboxController::class, 'index'])->name('inbox.index');
            Route::post('/inbox/start',                 [TenantControllers\InboxController::class, 'start'])->name('inbox.start');
            Route::post('/inbox/threads/{id}/messages', [TenantControllers\InboxController::class, 'send'])->name('inbox.send');
            Route::post('/inbox/threads/{id}/status',   [TenantControllers\InboxController::class, 'toggleStatus'])->name('inbox.status');
            Route::post('/inbox/messages/{id}/delete',  [TenantControllers\InboxController::class, 'deleteMessage'])->name('inbox.message.delete');

            Route::post('/onboarding/branding', [TenantControllers\OnboardingModalController::class, 'saveBranding'])->name('onboarding.branding');
            Route::post('/onboarding/services', [TenantControllers\OnboardingModalController::class, 'saveServices'])->name('onboarding.services');
            Route::post('/onboarding/hours',    [TenantControllers\OnboardingModalController::class, 'saveHours'])->name('onboarding.hours');
            Route::post('/onboarding/dismiss',  [TenantControllers\OnboardingModalController::class, 'dismiss'])->name('onboarding.dismiss');
            Route::post('/onboarding/complete', [TenantControllers\OnboardingModalController::class, 'complete'])->name('onboarding.complete');

            // 8-step onboarding wizard (replaces the modal for new tenants).
            // Per-step submit: GET shows the screen, POST saves + bumps
            // tenant.onboarding_step + returns JSON with next_url.
            // Gated by RequireOnboardingIncomplete: completed tenants get
            // bounced to the dashboard so they can't re-run the wizard and
            // clobber their data via idempotent saves.
            Route::middleware('App\Http\Middleware\RequireOnboardingIncomplete')
                ->prefix('onboarding/wizard')
                ->name('onboarding.wizard.')
                ->group(function () {
                Route::get('/industry',    [TenantControllers\OnboardingWizardController::class, 'showIndustry'])->name('industry');
                Route::post('/industry',   [TenantControllers\OnboardingWizardController::class, 'saveIndustry'])->name('industry.save');
                Route::get('/identity',    [TenantControllers\OnboardingWizardController::class, 'showIdentity'])->name('identity');
                Route::post('/identity',   [TenantControllers\OnboardingWizardController::class, 'saveIdentity'])->name('identity.save');
                Route::get('/booking',     [TenantControllers\OnboardingWizardController::class, 'showBooking'])->name('booking');
                Route::post('/booking',    [TenantControllers\OnboardingWizardController::class, 'saveBooking'])->name('booking.save');
                Route::get('/hours',       [TenantControllers\OnboardingWizardController::class, 'showHours'])->name('hours');
                Route::post('/hours',      [TenantControllers\OnboardingWizardController::class, 'saveHours'])->name('hours.save');
                Route::get('/services',    [TenantControllers\OnboardingWizardController::class, 'showServices'])->name('services');
                Route::post('/services',   [TenantControllers\OnboardingWizardController::class, 'saveServices'])->name('services.save');
                Route::get('/team',        [TenantControllers\OnboardingWizardController::class, 'showTeamOrSkip'])->name('team');
                Route::post('/team',       [TenantControllers\OnboardingWizardController::class, 'saveTeam'])->name('team.save');
                Route::get('/payment',     [TenantControllers\OnboardingWizardController::class, 'showPayment'])->name('payment');
                Route::post('/payment',    [TenantControllers\OnboardingWizardController::class, 'savePayment'])->name('payment.save');
                Route::get('/done',        [TenantControllers\OnboardingWizardController::class, 'showDone'])->name('done');
                Route::post('/done',       [TenantControllers\OnboardingWizardController::class, 'complete'])->name('complete');
                Route::post('/ai-prefill', [TenantControllers\OnboardingWizardController::class, 'saveAiPrefill'])->name('ai-prefill');
            });

            // Calendar (admin) — day/week/month views of the tenant's schedule.
            Route::get('/calendar',             [TenantControllers\CalendarController::class, 'index'])->name('calendar.index');

            // Deliveries (internal pickup/dropoff schedule)
            Route::get('/deliveries',                           [TenantControllers\DeliveriesController::class, 'index'])->name('deliveries.index');
            // printable 80mm pickup/delivery slips for a day
            Route::get('/deliveries/slips',                     [TenantControllers\DeliveriesController::class, 'printSlips'])->name('deliveries.slips');
            Route::get('/deliveries/customer-assets',           [TenantControllers\DeliveriesController::class, 'customerAssets'])->name('deliveries.customer-assets');
            // route windows edited from the calendar (Schedule access)
            Route::post('/deliveries/windows',                   [TenantControllers\RouteWindowsController::class, 'store'])->name('deliveries.windows.store');
            Route::post('/deliveries/windows/close-day',         [TenantControllers\RouteWindowsController::class, 'closeDay'])->name('deliveries.windows.close_day');
            Route::delete('/deliveries/windows/closures/{id}',   [TenantControllers\RouteWindowsController::class, 'reopen'])->name('deliveries.windows.reopen');
            Route::patch('/deliveries/windows/{id}',             [TenantControllers\RouteWindowsController::class, 'update'])->name('deliveries.windows.update');
            Route::delete('/deliveries/windows/{id}',            [TenantControllers\RouteWindowsController::class, 'destroy'])->name('deliveries.windows.destroy');
            // single delivery receipt
            Route::get('/deliveries/{id}/slip',                 [TenantControllers\DeliveriesController::class, 'printSlip'])->name('deliveries.slip');
            // create + edit + complete + cancel
            Route::post('/deliveries',                           [TenantControllers\DeliveriesController::class, 'store'])->name('deliveries.store');
            Route::patch('/deliveries/{id}',                     [TenantControllers\DeliveriesController::class, 'update'])->name('deliveries.update');
            Route::patch('/deliveries/{id}/complete',            [TenantControllers\DeliveriesController::class, 'complete'])->name('deliveries.complete');
            // schedule the return leg from the appointment
            Route::post('/deliveries/schedule-return/{appointmentId}', [TenantControllers\DeliveriesController::class, 'scheduleReturn'])->name('deliveries.schedule_return');
            Route::patch('/deliveries/{id}/cancel',              [TenantControllers\DeliveriesController::class, 'cancel'])->name('deliveries.cancel');
            Route::get('/deliveries/resources',                 [TenantControllers\DeliveryResourcesController::class, 'index'])->name('deliveries.resources.index');
            Route::post('/deliveries/resources',                [TenantControllers\DeliveryResourcesController::class, 'store'])->name('deliveries.resources.store');
            Route::patch('/deliveries/resources/{id}',          [TenantControllers\DeliveryResourcesController::class, 'update'])->name('deliveries.resources.update');
            Route::delete('/deliveries/resources/{id}',         [TenantControllers\DeliveryResourcesController::class, 'destroy'])->name('deliveries.resources.destroy');

            Route::get('/reports',              [TenantControllers\ReportsController::class, 'index'])->name('reports.index');
            Route::post('/reports/targets', [TenantControllers\ReportsController::class, 'saveTargets'])->name('reports.targets');
            Route::get('/reports/customers',    [TenantControllers\ReportsController::class, 'customers'])->name('reports.customers');
            Route::get('/reports/services',     [TenantControllers\ReportsController::class, 'services'])->name('reports.services');
            Route::get('/reports/retail',       [TenantControllers\ReportsController::class, 'retail'])->name('reports.retail');
            Route::get('/reports/online',       [TenantControllers\ReportsController::class, 'online'])->name('reports.online');
            Route::get('/reports/money',        [TenantControllers\ReportsController::class, 'money'])->name('reports.money');
            Route::get('/reports/staff',        [TenantControllers\ReportsController::class, 'staff'])->name('reports.staff');
            // MARKER-REPORT-BUILDER-CORE
            Route::get('/reports/custom',               [TenantControllers\CustomReportsController::class, 'index'])->name('reports.custom');
            Route::get('/reports/custom/export',        [TenantControllers\CustomReportsController::class, 'export'])->name('reports.custom.export');
            Route::post('/reports/custom/save',         [TenantControllers\CustomReportsController::class, 'save'])->name('reports.custom.save');
            Route::post('/reports/custom/{id}/delete',  [TenantControllers\CustomReportsController::class, 'destroy'])->name('reports.custom.delete');
            // MARKER-REPORT-BUILDER-V2
            Route::post('/reports/custom/data',         [TenantControllers\CustomReportsController::class, 'data'])->name('reports.custom.data');
            Route::post('/reports/custom/{id}/opened',  [TenantControllers\CustomReportsController::class, 'opened'])->name('reports.custom.opened');
            Route::get('/reports/custom/customers',     [TenantControllers\CustomReportsController::class, 'customers'])->name('reports.custom.customers');
            Route::post('/reports/custom/timeline',     [TenantControllers\CustomReportsController::class, 'timeline'])->name('reports.custom.timeline');
            Route::post('/reports/custom/calcs',        [TenantControllers\CustomReportsController::class, 'calcs'])->name('reports.custom.calcs');
            // MARKER-REPORT-DELIVERY: emailed reports, alerts, dashboard pins
            Route::post('/reports/custom/{id}/delivery', [TenantControllers\CustomReportsController::class, 'delivery'])->name('reports.custom.delivery');
            Route::post('/reports/custom/{id}/test',     [TenantControllers\CustomReportsController::class, 'test'])->name('reports.custom.test');
            Route::post('/reports/custom/{id}/pin',      [TenantControllers\CustomReportsController::class, 'pin'])->name('reports.custom.pin');
            // MARKER-REPORT-EXPLAIN: Explain this (Claude, with a built-in fallback)
            Route::post('/reports/custom/explain',      [TenantControllers\CustomReportsController::class, 'explain'])->name('reports.custom.explain');
            Route::get('/reports/data-quality',        [TenantControllers\ReportsController::class, 'dataQuality'])->name('reports.data_quality');
            Route::get('/reports/data-quality/export', [TenantControllers\ReportsController::class, 'dataQualityExport'])->name('reports.data_quality.export');
            // Traffic tab
            Route::get('/reports/traffic',      [TenantControllers\ReportsController::class, 'traffic'])->name('reports.traffic');
            // Daily ops (end of day)
            Route::get('/reports/daily',                 [TenantControllers\DailyOpsController::class, 'endOfDay'])->name('reports.daily');
            Route::post('/reports/daily/drawer',         [TenantControllers\DailyOpsController::class, 'saveDrawer'])->name('reports.daily.drawer');
            Route::post('/reports/daily/close',          [TenantControllers\DailyOpsController::class, 'closeDay'])->name('reports.daily.close');
            Route::post('/reports/daily/reopen',         [TenantControllers\DailyOpsController::class, 'reopenDay'])->name('reports.daily.reopen');
            Route::get('/reports/daily/print',           [TenantControllers\DailyOpsController::class, 'printDay'])->name('reports.daily.print');
            Route::get('/reports/daily/exports',         [TenantControllers\DailyOpsController::class, 'exports'])->name('reports.daily.exports');
            Route::get('/reports/daily/export/qb',       [TenantControllers\DailyOpsController::class, 'exportQbJournal'])->name('reports.daily.export.qb');
            Route::get('/reports/daily/export/detail',   [TenantControllers\DailyOpsController::class, 'exportDetail'])->name('reports.daily.export.detail');
            Route::get('/reports/daily/export/tax',      [TenantControllers\DailyOpsController::class, 'exportTax'])->name('reports.daily.export.tax');
            Route::get('/reports/daily/recon',           [TenantControllers\DailyOpsController::class, 'reconciliation'])->name('reports.daily.recon');
            Route::post('/reports/daily/recon/refresh',  [TenantControllers\DailyOpsController::class, 'reconciliationRefresh'])->name('reports.daily.recon.refresh');
            Route::get('/reports/daily/export/xero',     [TenantControllers\DailyOpsController::class, 'exportXero'])->name('reports.daily.export.xero');
            // MARKER-SHOP-SEARCH-V2: Reports › Search (also Website › Search in the menu)
            Route::get('/reports/search',                          [TenantControllers\SearchReportController::class, 'index'])->name('reports.search');
            Route::get('/reports/search/items',                    [TenantControllers\SearchReportController::class, 'items'])->name('reports.search.items');
            Route::post('/reports/search/rules',                   [TenantControllers\SearchReportController::class, 'ruleSave'])->name('reports.search.rule');
            Route::post('/reports/search/rules/{id}/delete',       [TenantControllers\SearchReportController::class, 'ruleDelete'])->whereUuid('id')->name('reports.search.rule.delete');
            Route::post('/reports/search/defaults',                [TenantControllers\SearchReportController::class, 'defaultsSave'])->name('reports.search.defaults');
            Route::post('/reports/search/dismiss',                 [TenantControllers\SearchReportController::class, 'dismiss'])->name('reports.search.dismiss');
            Route::post('/reports/search/promotions',              [TenantControllers\SearchReportController::class, 'promoSave'])->name('reports.search.promo');
            Route::post('/reports/search/promotions/{id}/delete',  [TenantControllers\SearchReportController::class, 'promoDelete'])->whereUuid('id')->name('reports.search.promo.delete');
            Route::post('/reports/search/display',                 [TenantControllers\SearchReportController::class, 'displaySave'])->name('reports.search.display');
            Route::post('/reports/search-rules',            [TenantControllers\SearchRulesController::class, 'store'])->name('reports.search-rules.store');
            Route::post('/reports/search-rules/{ruleId}/delete', [TenantControllers\SearchRulesController::class, 'destroy'])->name('reports.search-rules.delete');
            Route::post('/calendar/dropoff/reschedule', [TenantControllers\CalendarController::class, 'dropOffReschedule'])->name('calendar.dropoff.reschedule');
            Route::post('/calendar/claim', [TenantControllers\CalendarController::class, 'claim'])->name('calendar.claim'); // MARKER-RESOURCE-TYPES
            Route::get('/calendar/quick-book',  [TenantControllers\QuickBookController::class, 'picker'])->name('calendar.quick-book.picker');
            Route::post('/calendar/quick-book', [TenantControllers\QuickBookController::class, 'store'])->name('calendar.quick-book.store');
            Route::post('/calendar/breaks',     [TenantControllers\QuickBookController::class, 'storeBreak'])->name('calendar.breaks.store');
            Route::delete('/calendar/breaks/{id}', [TenantControllers\QuickBookController::class, 'destroyBreak'])->name('calendar.breaks.destroy');
            Route::delete('/calendar/holds/{id}',  [TenantControllers\QuickBookController::class, 'destroyHold'])->name('calendar.holds.destroy');

            // Resources (staff / benches / spaces) — calendar's column source
            Route::get('/resources',            [TenantControllers\ResourceController::class, 'index'])->name('resources.index');
            Route::post('/resources',           [TenantControllers\ResourceController::class, 'store'])->name('resources.store');
            Route::patch('/resources/{id}',     [TenantControllers\ResourceController::class, 'update'])->name('resources.update');
            Route::delete('/resources/{id}',    [TenantControllers\ResourceController::class, 'destroy'])->name('resources.destroy');
            Route::post('/resources/reorder',   [TenantControllers\ResourceController::class, 'reorder'])->name('resources.reorder');
            Route::post('/resources/{id}/invite', [TenantControllers\ResourceController::class, 'invite'])->name('resources.invite'); // MARKER-RESOURCE-TYPES
            Route::post('/resources/{id}/link',   [TenantControllers\ResourceController::class, 'link'])->name('resources.link'); // MARKER-RESOURCE-LINK

            Route::get('/receiving-methods',          [TenantControllers\ReceivingMethodController::class, 'index'])->name('receiving-methods.index');
            Route::post('/receiving-methods',         [TenantControllers\ReceivingMethodController::class, 'store'])->name('receiving-methods.store');
            Route::patch('/receiving-methods/{id}',   [TenantControllers\ReceivingMethodController::class, 'update'])->name('receiving-methods.update');
            Route::delete('/receiving-methods/{id}',  [TenantControllers\ReceivingMethodController::class, 'destroy'])->name('receiving-methods.destroy');
            Route::post('/receiving-methods/reorder', [TenantControllers\ReceivingMethodController::class, 'reorder'])->name('receiving-methods.reorder');

            Route::get('/appointments',         [TenantControllers\AppointmentController::class, 'index'])->name('appointments.index');
            Route::get('/appointments/picker-data', [TenantControllers\AppointmentController::class, 'pickerData'])->name('appointments.picker-data');
            Route::get('/appointments/customer-assets', [TenantControllers\AppointmentController::class, 'customerAssets'])->name('appointments.customer-assets');
            Route::get('/appointments/day-strip',   [TenantControllers\AppointmentController::class, 'dayStrip'])->name('appointments.day-strip');
            // SEQUENTIAL-PICKER-ROUTES v1
            Route::get('/appointments/eligible-resources', [TenantControllers\AppointmentController::class, 'eligibleResources'])->name('appointments.eligible-resources');
            Route::get('/appointments/week-times',         [TenantControllers\AppointmentController::class, 'weekTimes'])->name('appointments.week-times');
            Route::get('/appointments/day-times',   [TenantControllers\AppointmentController::class, 'dayTimes'])->name('appointments.day-times');
            Route::get('/appointments/resolve-resource', [TenantControllers\AppointmentController::class, 'resolveResource'])->name('appointments.resolve-resource');
            Route::post('/appointments',        [TenantControllers\AppointmentController::class, 'store'])->name('appointments.store');
            // day capacity for the staff day picker.
            Route::get('/appointments/day-load', [TenantControllers\AppointmentController::class, 'dayLoad'])->name('appointments.day_load');
            // send a confirmation deliberately, after the
            // appointment has been saved and looked at.
            Route::post('/appointments/{id}/notify', [TenantControllers\AppointmentController::class, 'notify'])->name('appointments.notify');
            Route::get('/appointments/{id}',    [TenantControllers\AppointmentController::class, 'show'])->name('appointments.show');
            Route::patch('/appointments/{id}',  [TenantControllers\AppointmentController::class, 'update'])->name('appointments.update');
            Route::get('/appointments/{id}/drawer', [TenantControllers\AppointmentController::class, 'drawer'])->name('appointments.drawer');
            // printable work-order service tag (80mm thermal)
            Route::get('/appointments/{id}/tag', [TenantControllers\AppointmentController::class, 'printTag'])->name('appointments.tag');
            // unified print (parallel path)
            Route::get('/print/appointment/{id}', [TenantControllers\PrintController::class, 'appointment'])->name('print.appointment');
            Route::get('/print/sale/{id}',        [TenantControllers\PrintController::class, 'sale'])->name('print.sale');
            Route::get('/print/{source}/{id}/meta', [TenantControllers\PrintController::class, 'meta'])->name('print.meta');
            Route::post('/print/{source}/{id}/email', [TenantControllers\PrintController::class, 'email'])->name('print.email');
            // work-order invoice export (PDF print + email)
            Route::match(['get','post'], '/appointments/{id}/invoice/preview',  [TenantControllers\InvoiceExportController::class, 'preview'])->name('appointments.invoice.preview');
            Route::match(['get','post'], '/appointments/{id}/invoice/download', [TenantControllers\InvoiceExportController::class, 'download'])->name('appointments.invoice.download');
            Route::post('/appointments/{id}/invoice/email',                     [TenantControllers\InvoiceExportController::class, 'email'])->name('appointments.invoice.email');
            // live HTML preview for the composer pane (no PDF, no DB write)
            Route::match(['get','post'], '/appointments/{id}/invoice/preview-html', [TenantControllers\InvoiceExportController::class, 'previewHtml'])->name('appointments.invoice.preview-html');
            Route::get('/appointments-inventory-search', [TenantControllers\AppointmentController::class, 'searchInventoryItems'])->name('appointments.inventory-search');

            // CSV import wizard (capability-gated in the controller)
            Route::get('/imports',                      [TenantControllers\ImportController::class, 'index'])->name('imports.index');
            Route::get('/imports/new',                  [TenantControllers\ImportController::class, 'create'])->name('imports.create');
            Route::post('/imports',                     [TenantControllers\ImportController::class, 'store'])->name('imports.store');
            Route::get('/imports/{id}/map',             [TenantControllers\ImportController::class, 'map'])->name('imports.map');
            Route::post('/imports/{id}/map',            [TenantControllers\ImportController::class, 'saveMapping'])->name('imports.mapping');
            Route::get('/imports/{id}/preview',         [TenantControllers\ImportController::class, 'preview'])->name('imports.preview');
            Route::post('/imports/{id}/run',            [TenantControllers\ImportController::class, 'run'])->name('imports.run');
            Route::get('/imports/template/{type}',      [TenantControllers\ImportController::class, 'template'])->name('imports.template');
            // merge review. Declared above /imports/{id}
            // or 'conflicts' is swallowed as an id, same trap as 'template'.
            Route::get('/imports/{id}/conflicts',              [TenantControllers\ImportController::class, 'conflicts'])->name('imports.conflicts');
            Route::post('/imports/{id}/conflicts',             [TenantControllers\ImportController::class, 'saveConflicts'])->name('imports.conflicts.save');
            // saved column mappings.
            Route::post('/imports/{id}/preset/apply',          [TenantControllers\ImportController::class, 'applyPreset'])->name('imports.preset.apply');
            Route::post('/imports/{id}/preset/save',           [TenantControllers\ImportController::class, 'savePreset'])->name('imports.preset.save');
            Route::patch('/import-mappings/{mappingId}',       [TenantControllers\ImportController::class, 'renamePreset'])->name('imports.preset.rename');
            Route::delete('/import-mappings/{mappingId}',      [TenantControllers\ImportController::class, 'deletePreset'])->name('imports.preset.delete');
            Route::get('/imports/{id}/conflicts/{field}',      [TenantControllers\ImportController::class, 'conflictField'])->name('imports.conflict.field');
            Route::post('/imports/{id}/conflicts/{field}',     [TenantControllers\ImportController::class, 'saveConflictField'])->name('imports.conflict.field.save');
    // possible-duplicate decisions and the row ledger.
    Route::post('/imports/{id}/matches', [TenantControllers\ImportController::class, 'resolveMatches'])->name('imports.matches.save');
    Route::get('/imports/{id}/ledger',   [TenantControllers\ImportController::class, 'ledger'])->name('imports.ledger');
    // what the progress modal polls, and its cancel.
    Route::get('/imports/{id}/progress', [TenantControllers\ImportController::class, 'progress'])->name('imports.progress');
    Route::post('/imports/{id}/cancel',  [TenantControllers\ImportController::class, 'cancelRun'])->name('imports.cancel');
    // create / map / leave off, per category path.
    Route::post('/imports/{id}/categories', [TenantControllers\ImportController::class, 'resolveCategories'])->name('imports.categories.save');
            Route::get('/imports/{id}',                 [TenantControllers\ImportController::class, 'show'])->name('imports.show');
            // what's behind a result number
            Route::get('/imports/{id}/detail',  [TenantControllers\ImportController::class, 'detail'])->name('imports.detail');
            Route::get('/imports/{id}/errors',          [TenantControllers\ImportController::class, 'errors'])->name('imports.errors');
            Route::post('/imports/{id}/reverse',        [TenantControllers\ImportController::class, 'reverse'])->name('imports.reverse');
            // template must be declared BEFORE /imports/{id},
            // or 'template' would be swallowed as an id.
            Route::delete('/imports/{id}',              [TenantControllers\ImportController::class, 'destroy'])->name('imports.destroy');

            Route::get('/customers',            [TenantControllers\CustomerController::class, 'index'])->name('customers.index');
            Route::get('/customers/search',     [TenantControllers\CustomerController::class, 'search'])->name('customers.search');
            Route::get('/customers/{id}',       [TenantControllers\CustomerController::class, 'show'])->name('customers.show');
            Route::post('/customers',           [TenantControllers\CustomerController::class, 'store'])->name('customers.store');
            Route::patch('/customers/{id}',     [TenantControllers\CustomerController::class, 'update'])->name('customers.update');

            // customer asset CRUD (gated by multi_asset_enabled in controller)
            // people at a business customer
            // capability-gated inside the controller.
            Route::post('/customers/{id}/account-link',                    [TenantControllers\CustomerController::class, 'sendAccountLink'])->name('customers.account_link');
            Route::post('/customers/{id}/marketing-toggle', [TenantControllers\CustomerController::class, 'toggleMarketing'])->name('customers.marketing-toggle');
            Route::post('/customers/{id}/tags',              [TenantControllers\CustomerController::class, 'addTag'])->name('customers.tags.add');
            Route::post('/customers/{id}/tags/{tagId}/remove', [TenantControllers\CustomerController::class, 'removeTag'])->name('customers.tags.remove');
            Route::get('/customers/{id}/removal-preview', [TenantControllers\CustomerController::class, 'removalPreview'])->name('customers.removal-preview');
            Route::post('/customers/{id}/remove', [TenantControllers\CustomerController::class, 'remove'])->name('customers.remove');
            Route::post('/customers/{customerId}/contacts',                [TenantControllers\CustomerController::class, 'storeContact'])->name('customers.contacts.store');
            Route::patch('/customers/{customerId}/contacts/{contactId}',   [TenantControllers\CustomerController::class, 'updateContact'])->name('customers.contacts.update');
            Route::delete('/customers/{customerId}/contacts/{contactId}',  [TenantControllers\CustomerController::class, 'destroyContact'])->name('customers.contacts.destroy');
            Route::post('/customers/{customerId}/assets',                  [TenantControllers\CustomerAssetsController::class, 'store'])->name('customers.assets.store');
            Route::patch('/customers/{customerId}/assets/{id}',            [TenantControllers\CustomerAssetsController::class, 'update'])->name('customers.assets.update');
            Route::post('/customers/{customerId}/assets/{id}/archive',     [TenantControllers\CustomerAssetsController::class, 'archive'])->name('customers.assets.archive');
            Route::post('/customers/{customerId}/assets/{id}/unarchive',   [TenantControllers\CustomerAssetsController::class, 'unarchive'])->name('customers.assets.unarchive');

            // Inventory (POS Phase 1) — gated by `retail` capability via FeatureAccessService
            Route::prefix('inventory')->name('inventory.')->group(function () {
                Route::get('/',                  [TenantControllers\InventoryController::class, 'index'])->name('index');
                // MARKER-CATALOG-PREVIEW: master admin's signed preview of one catalog row (nothing saved)
                Route::get('/catalog-preview/{catalogId}', [TenantControllers\CatalogPreviewController::class, 'inventory'])->middleware('throttle:30,1')->name('catalog_preview');
                // must precede /{id} below.
                Route::get('/reports',           [TenantControllers\InventoryReportController::class, 'index'])->name('reports');
                Route::get('/create',            [TenantControllers\InventoryController::class, 'create'])->name('create');
                // scoped to the shop's own active
                // subscriptions inside the controller.
                Route::get('/catalog-lookup',    [TenantControllers\InventoryController::class, 'catalogLookup'])->name('catalog-lookup');

                // capability checked in the controller.
                Route::post('/merge/preview',    [TenantControllers\InventoryController::class, 'mergePreview'])->name('merge.preview');
                Route::post('/merge',            [TenantControllers\InventoryController::class, 'mergeCommit'])->name('merge.commit');
                // asked by the item forms as each identifier field is left.
                Route::get('/identify',          [TenantControllers\ItemIdentifyController::class, 'check'])->name('identify');
                // the next free SKU on the shop's prefix (MARKER-SKU-GEN)
                Route::get('/sku/next',          [TenantControllers\ItemIdentifyController::class, 'nextSku'])->name('sku.next');

                // duplicate items; capability checked in the controller.
                Route::get('/duplicates',                [TenantControllers\DuplicateItemsController::class, 'index'])->name('duplicates');
                Route::get('/duplicates/list.csv',       [TenantControllers\DuplicateItemsController::class, 'download'])->name('duplicates.download');
                Route::post('/duplicates/merge-all',     [TenantControllers\DuplicateItemsController::class, 'mergeAll'])->name('duplicates.merge-all');
                Route::post('/duplicates/{id}/merge',    [TenantControllers\DuplicateItemsController::class, 'merge'])->name('duplicates.merge');
                Route::post('/duplicates/{id}/dismiss',  [TenantControllers\DuplicateItemsController::class, 'dismiss'])->name('duplicates.dismiss');

                Route::post('/{item}/images',                 [TenantControllers\InventoryImageController::class, 'upload'])->name('images.upload');
                Route::delete('/{item}/images/{join}',        [TenantControllers\InventoryImageController::class, 'detach'])->name('images.detach');
                Route::post('/{item}/images/reorder',         [TenantControllers\InventoryImageController::class, 'reorder'])->name('images.reorder');
                Route::post('/{item}/images/toggle-catalog',  [TenantControllers\InventoryImageController::class, 'toggleCatalogImage'])->name('images.toggle-catalog');
                Route::post('/',                 [TenantControllers\InventoryController::class, 'store'])->name('store');
                Route::get('/categories',        [TenantControllers\InventoryCategoryController::class, 'index'])->name('categories.index');
                Route::post('/categories',       [TenantControllers\InventoryCategoryController::class, 'store'])->name('categories.store');
                Route::post('/categories/quick',        [TenantControllers\InventoryCategoryController::class, 'quickStore'])->name('categories.quick');
                Route::patch('/categories/{id}/parent', [TenantControllers\InventoryCategoryController::class, 'reparent'])->name('categories.reparent');
                // capability-checked inside the controller,
                // because a hidden button is not a permission.
                Route::patch('/categories/{id}',        [TenantControllers\InventoryCategoryController::class, 'rename'])->name('categories.rename');
                Route::delete('/categories/{id}',       [TenantControllers\InventoryCategoryController::class, 'destroy'])->name('categories.destroy');
                // serial tracking on a category, and a serial for a piece already on hand
                Route::patch('/categories/{id}/serials', [TenantControllers\InventoryUnitController::class, 'categorySerials'])->name('categories.serials');
                Route::post('/{item}/serials',          [TenantControllers\InventoryUnitController::class, 'store'])->name('units.store');
                Route::get('/uncategorized',         [TenantControllers\InventoryController::class, 'uncategorized'])->name('uncategorized');
                Route::post('/uncategorized/assign', [TenantControllers\InventoryController::class, 'uncategorizedAssign'])->name('uncategorized.assign');
                Route::post('/uncategorized/undo/{id}', [TenantControllers\InventoryController::class, 'uncategorizedUndo'])->name('uncategorized.undo');
                Route::get('/uncategorized/assignments/{id}/items', [TenantControllers\InventoryController::class, 'uncategorizedAssignmentItems'])->name('uncategorized.assignment.items');
// Receiving — POS Phase 1, gated by retail capability
                Route::prefix('receiving')->name('receiving.')->group(function () {
                    Route::get('/',                              [TenantControllers\ReceiveShipmentController::class, 'index'])->name('index');
                    Route::post('/create',                       [TenantControllers\ReceiveShipmentController::class, 'create'])->name('create');
                    Route::get('/new',                           [TenantControllers\ReceiveShipmentController::class, 'newForm'])->name('new'); // MARKER-PO
                    Route::get('/open-pos',                      [TenantControllers\ReceiveShipmentController::class, 'openPos'])->name('open-pos');
                    Route::post('/{id}/pull-po',                 [TenantControllers\ReceiveShipmentController::class, 'pullPo'])->name('pull-po');
                    Route::post('/{id}/items/{itemId}/reject',   [TenantControllers\ReceiveShipmentController::class, 'rejectItem'])->name('items.reject');
                    Route::post('/',                             [TenantControllers\ReceiveShipmentController::class, 'store'])->name('store');
                    Route::get('/{id}',                          [TenantControllers\ReceiveShipmentController::class, 'show'])->name('show');
                    Route::get('/{id}/edit',                     [TenantControllers\ReceiveShipmentController::class, 'edit'])->name('edit');
                    Route::patch('/{id}',                        [TenantControllers\ReceiveShipmentController::class, 'update'])->name('update');
                    Route::delete('/{id}',                       [TenantControllers\ReceiveShipmentController::class, 'destroy'])->name('destroy');
                    Route::post('/{id}/items',                   [TenantControllers\ReceiveShipmentController::class, 'addItem'])->name('items.store');
                    Route::patch('/{id}/items/{itemId}',         [TenantControllers\ReceiveShipmentController::class, 'updateItem'])->name('items.update');
                    Route::delete('/{id}/items/{itemId}',        [TenantControllers\ReceiveShipmentController::class, 'removeItem'])->name('items.destroy');
                    Route::post('/{id}/commit',                  [TenantControllers\ReceiveShipmentController::class, 'commit'])->name('commit');
                    // serials on draft lines
                    Route::get('/{id}/serials',                     [TenantControllers\InventoryUnitController::class, 'receivingSerials'])->name('serials');
                    Route::post('/{id}/items/{itemId}/serials',     [TenantControllers\InventoryUnitController::class, 'receivingAddSerial'])->name('serials.add');
                    Route::delete('/{id}/items/{itemId}/serials',   [TenantControllers\InventoryUnitController::class, 'receivingRemoveSerial'])->name('serials.remove');
                    Route::post('/{id}/items/new-inventory-item', [TenantControllers\ReceiveShipmentController::class, 'quickCreateItem'])->name('items.quick.create');
                    Route::get('/items/{id}/quick',     [TenantControllers\ReceiveShipmentController::class, 'quickShowItem'])->name('items.quick.show');
                    Route::patch('/items/{id}/quick',   [TenantControllers\ReceiveShipmentController::class, 'quickUpdateItem'])->name('items.quick.update');
                    Route::get('/categories/list',      [TenantControllers\ReceiveShipmentController::class, 'categoriesForModal'])->name('categories.list');
                });

                // Item search (used by receiving line-add modal, will be reused by register UI)
                Route::get('/items/search', [TenantControllers\ReceiveShipmentController::class, 'searchItems'])->name('items.search');


                // MARKER-LABELS: barcode labels (InventoryLabelController)
                Route::get('/labels/data',       [TenantControllers\InventoryLabelController::class, 'data'])->name('labels.data');
                Route::post('/labels/sheet',     [TenantControllers\InventoryLabelController::class, 'sheet'])->name('labels.sheet');
                Route::post('/labels/prefs',     [TenantControllers\InventoryLabelController::class, 'savePrefs'])->name('labels.prefs');
                // MARKER-INV-BULK: the list's selection bar
                Route::post('/bulk',             [TenantControllers\InventoryController::class, 'bulk'])->name('bulk');
                Route::post('/{id}/pos-send',    [TenantControllers\InventoryController::class, 'posSend'])->name('pos_send'); // MARKER-POS-ITEM-SEND
                Route::post('/bulk/undo',        [TenantControllers\InventoryController::class, 'bulkUndo'])->name('bulk.undo');
                Route::get('/{id}',              [TenantControllers\InventoryController::class, 'show'])->name('show');
                Route::get('/{id}/edit',         [TenantControllers\InventoryController::class, 'edit'])->name('edit');
                Route::patch('/{id}',            [TenantControllers\InventoryController::class, 'update'])->name('update');
                Route::post('/{id}/stock',       [TenantControllers\InventoryController::class, 'adjustStock'])->name('stock');
                Route::delete('/{id}',           [TenantControllers\InventoryController::class, 'destroy'])->name('destroy');
                Route::post('/{id}/restore',     [TenantControllers\InventoryController::class, 'restore'])->name('restore');
            });

            // Vendors — added in patch 86 (Special Orders Stage 4a).
            // Tenant-scoped vendor catalog. Distinct from
            // platform_distributor_catalogs which is the global sync source.
            // the pad.
            Route::prefix('notes')->name('notes.')->group(function () {
                Route::get('/',              [TenantControllers\NoteController::class, 'index'])->name('index');
                Route::post('/',             [TenantControllers\NoteController::class, 'store'])->name('store');
                Route::post('/{id}/toggle',  [TenantControllers\NoteController::class, 'toggle'])->name('toggle');
                Route::delete('/{id}',       [TenantControllers\NoteController::class, 'destroy'])->name('destroy');
            });

            Route::prefix('vendors')->name('vendors.')->group(function () {
                Route::get('/',           [TenantControllers\VendorController::class, 'index'])->name('index');
                Route::post('/',          [TenantControllers\VendorController::class, 'store'])->name('store');
                Route::get('/{id}',       [TenantControllers\VendorController::class, 'show'])->name('show');
                Route::get('/{id}/edit',  [TenantControllers\VendorController::class, 'edit'])->name('edit');
                Route::patch('/{id}',     [TenantControllers\VendorController::class, 'update'])->name('update');
                Route::delete('/{id}',    [TenantControllers\VendorController::class, 'destroy'])->name('destroy');
            });

            // Special Orders — added in patch 87 (Stage 4b).
            // Reads + writes scoped to tenant. State transitions go
            // through SpecialOrderService for validation + audit notes.
            // MARKER-BUYING: the page is open so it can explain a lock; actions are section-enforced (tenant.buying.*)
            Route::get('/buying',                                  [TenantControllers\BuyingController::class, 'index'])->name('buying');
            Route::prefix('buying')->name('buying.')->group(function () {
                Route::get('/export',                              [TenantControllers\BuyingController::class, 'export'])->name('export');
                Route::get('/drafts',                              [TenantControllers\BuyingController::class, 'drafts'])->name('drafts');
                Route::post('/add-to-po',                          [TenantControllers\BuyingController::class, 'addToPo'])->name('add-to-po');
                Route::post('/searches/dismiss',                   [TenantControllers\BuyingController::class, 'dismiss'])->name('dismiss');
                Route::post('/goals',                              [TenantControllers\BuyingController::class, 'saveGoals'])->name('goals');
            });
            Route::post('/buying-access',                          [TenantControllers\BuyingController::class, 'requestAccess'])->name('buying-access');

            // MARKER-PO: purchase orders
            Route::prefix('purchase-orders')->name('purchase-orders.')->group(function () {
                Route::get('/',                                    [TenantControllers\PurchaseOrderController::class, 'index'])->name('index');
                Route::post('/',                                   [TenantControllers\PurchaseOrderController::class, 'store'])->name('store');
                Route::post('/from-special-orders',                [TenantControllers\PurchaseOrderController::class, 'fromSpecialOrders'])->name('from-special-orders');
                Route::get('/{id}',                                [TenantControllers\PurchaseOrderController::class, 'show'])->name('show');
                Route::patch('/{id}',                              [TenantControllers\PurchaseOrderController::class, 'update'])->name('update');
                Route::delete('/{id}',                             [TenantControllers\PurchaseOrderController::class, 'destroy'])->name('destroy');
                Route::get('/{id}/items',                          [TenantControllers\PurchaseOrderController::class, 'searchItems'])->name('items');
                Route::post('/{id}/lines',                         [TenantControllers\PurchaseOrderController::class, 'addLine'])->name('lines.store');
                Route::patch('/{id}/lines/{lineId}',               [TenantControllers\PurchaseOrderController::class, 'updateLine'])->name('lines.update');
                Route::delete('/{id}/lines/{lineId}',              [TenantControllers\PurchaseOrderController::class, 'removeLine'])->name('lines.destroy');
                Route::post('/{id}/lines/{lineId}/date',           [TenantControllers\PurchaseOrderController::class, 'setDate'])->name('lines.date');
                Route::post('/{id}/lines/{lineId}/cancel-rest',    [TenantControllers\PurchaseOrderController::class, 'cancelRest'])->name('lines.cancel-rest');
                Route::post('/{id}/place',                         [TenantControllers\PurchaseOrderController::class, 'place'])->name('place');
                Route::post('/{id}/email',                         [TenantControllers\PurchaseOrderController::class, 'email'])->name('email');
                Route::post('/{id}/told',                          [TenantControllers\PurchaseOrderController::class, 'told'])->name('told');
                Route::post('/{id}/close-short',                   [TenantControllers\PurchaseOrderController::class, 'closeShort'])->name('close-short');
                Route::post('/{id}/cancel',                        [TenantControllers\PurchaseOrderController::class, 'cancel'])->name('cancel');
                Route::post('/{id}/receive',                       [TenantControllers\PurchaseOrderController::class, 'receive'])->name('receive');
                Route::get('/{id}/pdf',                            [TenantControllers\PurchaseOrderController::class, 'pdf'])->name('pdf');
                Route::get('/{id}/csv',                            [TenantControllers\PurchaseOrderController::class, 'csv'])->name('csv');
            });

            Route::prefix('special-orders')->name('special-orders.')->group(function () {
                Route::get('/',                                    [TenantControllers\SpecialOrderController::class, 'index'])->name('index');
                Route::post('/cleanup',                            [TenantControllers\SpecialOrderController::class, 'saveCleanup'])->name('cleanup');
                Route::post('/clear-orphans',                      [TenantControllers\SpecialOrderController::class, 'clearOrphans'])->name('clear-orphans');
                Route::post('/',                                   [TenantControllers\SpecialOrderController::class, 'store'])->name('store');
                Route::get('/appointments-for-customer',           [TenantControllers\SpecialOrderController::class, 'appointmentsForCustomer'])->name('appointments-for-customer');
                Route::get('/vendors-for-item',                    [TenantControllers\SpecialOrderController::class, 'vendorsForItem'])->name('vendors-for-item'); // MARKER-SO-REPAIRS
                Route::get('/{id}',                                [TenantControllers\SpecialOrderController::class, 'show'])->name('show');
                Route::post('/{id}/mark-ordered',                  [TenantControllers\SpecialOrderController::class, 'markOrdered'])->name('mark-ordered');
                Route::post('/{id}/mark-arrived',                  [TenantControllers\SpecialOrderController::class, 'markArrived'])->name('mark-arrived');
                Route::post('/{id}/mark-pulled',                   [TenantControllers\SpecialOrderController::class, 'markPulled'])->name('mark-pulled');
                Route::post('/{id}/cancel',                        [TenantControllers\SpecialOrderController::class, 'cancel'])->name('cancel');
                // MARKER-SO-HANDOVER
                Route::post('/notify/rows',                        [TenantControllers\SpecialOrderController::class, 'notifyRows'])->name('notify-rows');
                Route::post('/notify',                             [TenantControllers\SpecialOrderController::class, 'notify'])->name('notify');
                Route::post('/{id}/hand-over',                     [TenantControllers\SpecialOrderController::class, 'handOver'])->name('hand-over');
                Route::post('/{id}/hold-now',                      [TenantControllers\SpecialOrderController::class, 'holdNow'])->name('hold-now');
                Route::post('/{id}/missing',                       [TenantControllers\SpecialOrderController::class, 'markMissing'])->name('missing');
                Route::post('/{id}/remove-from-sale',              [TenantControllers\SpecialOrderController::class, 'removeFromSale'])->name('remove-from-sale');
                Route::post('/{id}/attach-to-sale',                [TenantControllers\SpecialOrderController::class, 'attachToSale'])->name('attach-to-sale');
                Route::post('/{id}/confirm-source',                [TenantControllers\SpecialOrderController::class, 'confirmSource'])->name('confirm-source');
                Route::post('/{id}/assign-vendor',                 [TenantControllers\SpecialOrderController::class, 'assignVendor'])->name('assign-vendor');
                Route::post('/{id}/notes',                         [TenantControllers\SpecialOrderController::class, 'addNote'])->name('notes.store');
            });

            Route::get('/waitlist',                    [TenantControllers\WaitlistAdminController::class, 'index'])->name('waitlist.index');
            Route::get('/waitlist/settings',           [TenantControllers\WaitlistAdminController::class, 'settings'])->name('waitlist.settings');
            Route::patch('/waitlist/settings',         [TenantControllers\WaitlistAdminController::class, 'updateSettings'])->name('waitlist.settings.update');
            Route::post('/waitlist/similar',           [TenantControllers\WaitlistAdminController::class, 'addSimilarMapping'])->name('waitlist.similar.add');
            Route::delete('/waitlist/similar/{id}',    [TenantControllers\WaitlistAdminController::class, 'removeSimilarMapping'])->name('waitlist.similar.remove');
            Route::delete('/waitlist/entries/{id}',    [TenantControllers\WaitlistAdminController::class, 'cancelEntry'])->name('waitlist.cancel');
            // Feature-addon catalog (tenant-facing purchase + manage).
            // Classes — templates, sessions, registrations, memberships, packs
            // Gated: classes add-on AND switched on (MARKER-CLASSES-P0).
            Route::middleware([\App\Http\Middleware\RequireClassesActive::class])->group(function () {
            Route::get('/classes/templates',                    [TenantControllers\ClassController::class, 'templates'])->name('classes.templates');
            Route::post('/classes/templates',                   [TenantControllers\ClassController::class, 'storeTemplate'])->name('classes.templates.store');
            Route::patch('/classes/templates/{id}',             [TenantControllers\ClassController::class, 'updateTemplate'])->name('classes.templates.update');
            Route::delete('/classes/templates/{id}',            [TenantControllers\ClassController::class, 'destroyTemplate'])->name('classes.templates.destroy');

            Route::get('/classes/sessions',                     [TenantControllers\ClassController::class, 'sessions'])->name('classes.sessions');
            Route::post('/classes/sessions',                    [TenantControllers\ClassController::class, 'storeSession'])->name('classes.sessions.store');
            Route::get('/classes/sessions/{id}',                [TenantControllers\ClassController::class, 'showSession'])->name('classes.sessions.show');
            Route::patch('/classes/sessions/{id}',              [TenantControllers\ClassController::class, 'updateSession'])->name('classes.sessions.update');
            Route::delete('/classes/sessions/{id}',             [TenantControllers\ClassController::class, 'destroySession'])->name('classes.sessions.destroy');
            Route::post('/classes/sessions/{id}/edit',          [TenantControllers\ClassController::class, 'editSession'])->name('classes.sessions.edit'); // MARKER-CLASSES-P7
            Route::get('/classes/schedules',                    [TenantControllers\ClassController::class, 'schedules'])->name('classes.schedules'); // MARKER-CLASSES-UI1
            Route::post('/classes/schedules/{id}/stop',         [TenantControllers\ClassController::class, 'stopSchedule'])->name('classes.schedules.stop'); // MARKER-CLASSES-P7

            Route::post('/classes/sessions/{id}/register',      [TenantControllers\ClassController::class, 'registerCustomer'])->name('classes.sessions.register');
            Route::post('/classes/registrations/{id}/cancel',   [TenantControllers\ClassController::class, 'cancelRegistration'])->name('classes.registrations.cancel');
            Route::post('/classes/registrations/{id}/checkin',  [TenantControllers\ClassController::class, 'checkIn'])->name('classes.registrations.checkin');
            Route::get('/classes/checkin',                      [TenantControllers\ClassController::class, 'checkinScreen'])->name('classes.checkin'); // MARKER-CLASSES-P9
            Route::get('/classes/mine',                         [TenantControllers\ClassController::class, 'mine'])->name('classes.mine'); // MARKER-CLASSES-P10
            Route::get('/classes/import',                       [TenantControllers\ClassController::class, 'import'])->name('classes.import'); // MARKER-CLASSES-P12
            Route::post('/classes/import',                      [TenantControllers\ClassController::class, 'importUpload'])->name('classes.import.upload');
            Route::post('/classes/mine/claim',                  [TenantControllers\ClassController::class, 'mineClaim'])->name('classes.mine.claim');
            Route::post('/classes/mine/release',                [TenantControllers\ClassController::class, 'mineRelease'])->name('classes.mine.release');
            Route::get('/classes/self-check-in/open',           [TenantControllers\ClassController::class, 'kioskOpen'])->name('classes.kiosk.open');
            Route::post('/classes/self-check-in/new-link',      [TenantControllers\ClassController::class, 'kioskNewLink'])->name('classes.kiosk.new-link');
            Route::post('/classes/checkin/{id}/waiver',         [TenantControllers\ClassController::class, 'checkinWaiver'])->name('classes.checkin.waiver');
            Route::post('/classes/checkin/session/{id}/all',    [TenantControllers\ClassController::class, 'checkinAll'])->name('classes.checkin.all');
            Route::post('/classes/registrations/{id}/noshow',   [TenantControllers\ClassController::class, 'markNoShow'])->name('classes.registrations.noshow');

            Route::get('/classes/memberships',                  [TenantControllers\ClassController::class, 'membershipProducts'])->name('classes.memberships');
            Route::post('/classes/memberships',                 [TenantControllers\ClassController::class, 'storeMembershipProduct'])->name('classes.memberships.store');
            Route::patch('/classes/memberships/{id}',           [TenantControllers\ClassController::class, 'updateMembershipProduct'])->name('classes.memberships.update');

            Route::get('/classes/packs',                        [TenantControllers\ClassController::class, 'packProducts'])->name('classes.packs');
            Route::post('/classes/packs',                       [TenantControllers\ClassController::class, 'storePackProduct'])->name('classes.packs.store');
            Route::patch('/classes/packs/{id}',                 [TenantControllers\ClassController::class, 'updatePackProduct'])->name('classes.packs.update');
            Route::get('/classes/settings',                    [TenantControllers\ClassController::class, 'settings'])->name('classes.settings'); // MARKER-CLASSES-P8
            Route::post('/classes/settings',                   [TenantControllers\ClassController::class, 'saveSettings'])->name('classes.settings.save'); // MARKER-CLASSES-P8

            // Customer-side grant/revoke for memberships and packs. Comp/manual
            // for v1 — Stripe purchase flow comes later. Endpoints are POST
            // (create) and DELETE (cancel). Routed under /customers/{id}/...
            // so they appear naturally on the customer detail page.
            Route::post('/customers/{customerId}/memberships',                [TenantControllers\ClassController::class, 'grantCustomerMembership'])->name('customers.memberships.grant');
            Route::delete('/customers/{customerId}/memberships/{id}',         [TenantControllers\ClassController::class, 'revokeCustomerMembership'])->name('customers.memberships.revoke');
            Route::post('/customers/{customerId}/packs',                      [TenantControllers\ClassController::class, 'grantCustomerPack'])->name('customers.packs.grant');
            Route::delete('/customers/{customerId}/packs/{id}',               [TenantControllers\ClassController::class, 'revokeCustomerPack'])->name('customers.packs.revoke');
            // MARKER-CLASSES-P2
            Route::post('/customers/{customerId}/memberships/{id}/billing',   [TenantControllers\ClassController::class, 'membershipAction'])->name('customers.memberships.billing');
            Route::post('/customers/{customerId}/memberships/{id}/renew',     [TenantControllers\ClassController::class, 'renewMembershipAtRegister'])->name('customers.memberships.renew');

            // Classes reports — panel page + CSV exports per panel
            Route::get('/classes/reports',                                    [TenantControllers\ClassController::class, 'reports'])->name('classes.reports');
            Route::get('/classes/reports/export/{panel}',                     [TenantControllers\ClassController::class, 'reportExport'])->name('classes.reports.export');
            });

            // Note: 'feature-addons' path avoids collision with existing service-addon routes below.
            Route::get('/feature-addons',             [TenantControllers\AddonCatalogController::class, 'index'])->name('feature_addons.index');
            Route::post('/feature-addons/activate',   [TenantControllers\AddonCatalogController::class, 'activate'])->name('feature_addons.activate');
            Route::post('/feature-addons/cancel',     [TenantControllers\AddonCatalogController::class, 'cancel'])->name('feature_addons.cancel');
            Route::get('/services',             [TenantControllers\ServiceController::class, 'index'])->name('services.index');
            Route::post('/services',            [TenantControllers\ServiceController::class, 'store'])->name('services.store');
            Route::patch('/services/{id}',      [TenantControllers\ServiceController::class, 'update'])->name('services.update');
            Route::delete('/services/{id}',     [TenantControllers\ServiceController::class, 'destroy'])->name('services.destroy');
            Route::get('/work-order-fields',             [TenantControllers\WorkOrderFieldsController::class, 'index'])->name('work-order-fields.index');
            Route::post('/work-order-fields',            [TenantControllers\WorkOrderFieldsController::class, 'store'])->name('work-order-fields.store');
            Route::patch('/work-order-fields/{id}',      [TenantControllers\WorkOrderFieldsController::class, 'update'])->name('work-order-fields.update');
            Route::delete('/work-order-fields/{id}',     [TenantControllers\WorkOrderFieldsController::class, 'destroy'])->name('work-order-fields.destroy');
            Route::post('/dashboard/wof-banner/dismiss', [TenantControllers\DashboardController::class, 'dismissWorkOrderBanner'])->name('dashboard.wof-banner.dismiss');
            Route::post('/dashboard/view',        [TenantControllers\DashboardController::class, 'setView'])->name('dashboard.view');
            Route::post('/dashboard/tiles',       [TenantControllers\DashboardController::class, 'saveTiles'])->name('dashboard.tiles.save');
            Route::post('/dashboard/customize',   [TenantControllers\DashboardController::class, 'saveCustomize'])->name('dashboard.customize'); // MARKER-DASH-AUDIENCE
            Route::post('/dashboard/tiles/reset', [TenantControllers\DashboardController::class, 'resetTiles'])->name('dashboard.tiles.reset');

            Route::post('/addons',              [TenantControllers\AddonController::class, 'store'])->name('addons.store');
            Route::patch('/addons/{id}',        [TenantControllers\AddonController::class, 'update'])->name('addons.update');
            Route::delete('/addons/{id}',       [TenantControllers\AddonController::class, 'destroy'])->name('addons.destroy');

            Route::get('/capacity',             [TenantControllers\CapacityController::class, 'index'])->name('capacity.index');
            Route::post('/capacity',            [TenantControllers\CapacityController::class, 'store'])->name('capacity.store');

            Route::get('/booking-editor',       [TenantControllers\BookingEditorController::class, 'index'])->name('booking-editor.index');
            Route::post('/booking-editor',      [TenantControllers\BookingEditorController::class, 'store'])->name('booking-editor.store');

            // time clock
            Route::get('/timeclock',            [TenantControllers\TimeClockController::class, 'index'])->name('timeclock.index');
            Route::post('/timeclock/in',        [TenantControllers\TimeClockController::class, 'punchIn'])->name('timeclock.in');
            Route::post('/timeclock/out',       [TenantControllers\TimeClockController::class, 'punchOut'])->name('timeclock.out');
            Route::get('/timeclock/timesheet',  [TenantControllers\TimeClockController::class, 'timesheet'])->name('timeclock.timesheet');
            Route::post('/timeclock/timesheet/email', [TenantControllers\TimeClockController::class, 'emailTimesheet'])->name('timeclock.timesheet.email');
            Route::get('/timeclock/team',       [TenantControllers\TimeClockController::class, 'team'])->name('timeclock.team');
            Route::post('/timeclock/punch',     [TenantControllers\TimeClockController::class, 'createPunch'])->name('timeclock.punch.create');
            Route::post('/timeclock/punch/{punchId}', [TenantControllers\TimeClockController::class, 'editPunch'])->name('timeclock.punch.edit');
            Route::get('/timeclock/reports',       [TenantControllers\TimeClockController::class, 'reports'])->name('timeclock.reports');
            Route::get('/timeclock/reports/csv',   [TenantControllers\TimeClockController::class, 'reportsCsv'])->name('timeclock.reports.csv');
            Route::get('/timeclock/reports/print', [TenantControllers\TimeClockController::class, 'reportPrint'])->name('timeclock.reports.print');
            Route::post('/timeclock/reports/email',[TenantControllers\TimeClockController::class, 'reportEmail'])->name('timeclock.reports.email');
            Route::get('/timeclock/approvals',     [TenantControllers\TimeClockController::class, 'approvals'])->name('timeclock.approvals');
            Route::post('/timeclock/approve',      [TenantControllers\TimeClockController::class, 'approvePerson'])->name('timeclock.approve');
            Route::post('/timeclock/period/lock',  [TenantControllers\TimeClockController::class, 'lockPeriod'])->name('timeclock.period.lock');
            Route::post('/timeclock/period/reopen',[TenantControllers\TimeClockController::class, 'reopenPeriod'])->name('timeclock.period.reopen');
            Route::post('/timeclock/settings',     [TenantControllers\TimeClockController::class, 'saveSettings'])->name('timeclock.settings');

            // staff scheduling phase 1
            Route::get('/scheduling',                    [TenantControllers\SchedulingController::class, 'index'])->name('scheduling.index');
            Route::post('/scheduling/shift',             [TenantControllers\SchedulingController::class, 'storeShift'])->name('scheduling.shift.store');
            Route::get('/scheduling/shift-check',        [TenantControllers\SchedulingController::class, 'shiftCheck'])->name('scheduling.shift.check');
            Route::post('/scheduling/shift/{shiftId}/delete', [TenantControllers\SchedulingController::class, 'deleteShift'])->name('scheduling.shift.delete');
            Route::post('/scheduling/copy-week',         [TenantControllers\SchedulingController::class, 'copyLastWeek'])->name('scheduling.copy-week');
            Route::post('/scheduling/publish',           [TenantControllers\SchedulingController::class, 'publish'])->name('scheduling.publish');
            Route::get('/scheduling/timeoff',            [TenantControllers\SchedulingController::class, 'timeOff'])->name('scheduling.timeoff');
            Route::post('/scheduling/timeoff',           [TenantControllers\SchedulingController::class, 'timeOffStore'])->name('scheduling.timeoff.store');
            Route::post('/scheduling/timeoff/{requestId}/review', [TenantControllers\SchedulingController::class, 'timeOffReview'])->name('scheduling.timeoff.review');
            Route::get('/scheduling/mine',               [TenantControllers\SchedulingController::class, 'mine'])->name('scheduling.mine');
            Route::get('/scheduling/availability',       [TenantControllers\SchedulingController::class, 'availability'])->name('scheduling.availability');
            Route::post('/scheduling/availability',      [TenantControllers\SchedulingController::class, 'availabilityStore'])->name('scheduling.availability.store');
            Route::get('/scheduling/settings',           [TenantControllers\SchedulingController::class, 'settingsPage'])->name('scheduling.settings');
            Route::post('/scheduling/settings',          [TenantControllers\SchedulingController::class, 'saveSettings'])->name('scheduling.settings.save');
            Route::post('/scheduling/template',          [TenantControllers\SchedulingController::class, 'saveTemplate'])->name('scheduling.template.save');
            Route::post('/scheduling/template/{templateId}/apply', [TenantControllers\SchedulingController::class, 'applyTemplate'])->name('scheduling.template.apply');
            Route::delete('/scheduling/template/{templateId}', [TenantControllers\SchedulingController::class, 'deleteTemplate'])->name('scheduling.template.delete');

            Route::post('/uploads', [TenantControllers\UploadController::class, 'store'])->name('uploads.store');

            // MARKER-SITE-HEALTH: what to fix so more people find the shop
            Route::get('/site-health',                       [TenantControllers\SiteHealthController::class, 'index'])->name('site_health.index');
            Route::get('/site-health/status',                [TenantControllers\SiteHealthController::class, 'status'])->name('site_health.status');
            Route::post('/site-health/check',                [TenantControllers\SiteHealthController::class, 'check'])->name('site_health.check')->middleware('throttle:6,1');
            Route::post('/site-health/stop',                 [TenantControllers\SiteHealthController::class, 'stop'])->name('site_health.stop');
            Route::post('/site-health/resume',               [TenantControllers\SiteHealthController::class, 'resume'])->name('site_health.resume');
            Route::get('/site-health/fix/{issue}/items',     [TenantControllers\SiteHealthController::class, 'items'])->name('site_health.items')->whereNumber('issue');
            Route::post('/site-health/fix/{issue}/save',     [TenantControllers\SiteHealthController::class, 'save'])->name('site_health.save')->whereNumber('issue');
            Route::post('/site-health/fix/{issue}/undo',     [TenantControllers\SiteHealthController::class, 'undo'])->name('site_health.undo')->whereNumber('issue');
            Route::post('/site-health/fix/{issue}/hide',     [TenantControllers\SiteHealthController::class, 'hide'])->name('site_health.hide')->whereNumber('issue');
            Route::post('/site-health/fix/{issue}/restore',  [TenantControllers\SiteHealthController::class, 'restore'])->name('site_health.restore')->whereNumber('issue');
            Route::post('/site-health/google/connect',       [TenantControllers\SiteHealthController::class, 'googleConnect'])->name('site_health.google.connect')->middleware('throttle:10,1');
            Route::post('/site-health/google/disconnect',    [TenantControllers\SiteHealthController::class, 'googleDisconnect'])->name('site_health.google.disconnect');
            Route::post('/site-health/google/refresh',       [TenantControllers\SiteHealthController::class, 'googleRefresh'])->name('site_health.google.refresh')->middleware('throttle:6,1');
            Route::post('/site-health/google/pick',          [TenantControllers\SiteHealthController::class, 'googlePick'])->name('site_health.google.pick');
            Route::post('/site-health/google/reply',         [TenantControllers\SiteHealthController::class, 'googleReply'])->name('site_health.google.reply')->middleware('throttle:20,1');

            // media library
            Route::get('/media',            [TenantControllers\MediaLibraryController::class, 'index'])->name('media.index');
            Route::get('/media/feed',       [TenantControllers\MediaLibraryController::class, 'feed'])->name('media.feed');
            Route::post('/media/{id}/archive', [TenantControllers\MediaLibraryController::class, 'archive'])->name('media.archive');
            Route::delete('/media/{id}',       [TenantControllers\MediaLibraryController::class, 'destroy'])->name('media.destroy');

            // MARKER-POSTS: dated posts grouped into feeds
            Route::get('/posts',            [TenantControllers\PostController::class, 'index'])->name('posts.index');
            Route::post('/posts',           [TenantControllers\PostController::class, 'store'])->name('posts.store');
            Route::get('/posts/{id}/edit',  [TenantControllers\PostController::class, 'edit'])->whereUuid('id')->name('posts.edit');
            Route::patch('/posts/{id}',     [TenantControllers\PostController::class, 'update'])->whereUuid('id')->name('posts.update');
            Route::delete('/posts/{id}',    [TenantControllers\PostController::class, 'destroy'])->whereUuid('id')->name('posts.destroy');

            Route::get('/help', [TenantControllers\HelpController::class, 'index'])->name('help.index');
            // gated articles under the existing help page.
            // Distinct names: help.index above already exists and is untouched.
            Route::get('/help/for/{key}',       [TenantControllers\HelpController::class, 'forKey'])->name('help.for');
            Route::get('/help/article/{slug}',  [TenantControllers\HelpController::class, 'show'])->name('help.article');

            Route::get('/whats-new', [TenantControllers\WhatsNewController::class, 'changelog'])->name('whats_new.changelog');
            Route::get('/whats-coming', [TenantControllers\WhatsNewController::class, 'roadmap'])->name('whats_new.roadmap');

            Route::get('/pages',                [TenantControllers\PageBuilderController::class, 'index'])->name('pages.index');
            // MARKER-MOVING-FAST: the builder popup for the Moving fast section
            Route::get('/pages/moving-fast/items',  [TenantControllers\MovingFastController::class, 'items'])->name('pages.moving-fast.items');
            Route::get('/pages/moving-fast/detail', [TenantControllers\MovingFastController::class, 'detail'])->name('pages.moving-fast.detail');
            Route::post('/pages/moving-fast/add',   [TenantControllers\MovingFastController::class, 'add'])->middleware('throttle:60,1')->name('pages.moving-fast.add');
            Route::get('/pages/{id}',           [TenantControllers\PageBuilderController::class, 'edit'])->name('pages.edit');
            Route::post('/pages/welcome',        [TenantControllers\PageBuilderController::class, 'saveWelcome'])->name('pages.welcome');
            Route::get('/pages/welcome/preview', [TenantControllers\PageBuilderController::class, 'previewWelcome'])->name('pages.welcome.preview');
            Route::get('/pages/{id}/preview',   [TenantControllers\PageBuilderController::class, 'preview'])->name('pages.preview');
            Route::post('/pages',               [TenantControllers\PageBuilderController::class, 'store'])->name('pages.store');
            Route::post('/pages/brand-kit',     [TenantControllers\PageBuilderController::class, 'saveBrandKit'])->name('pages.brand-kit.save');
            Route::post('/pages/splash',        [TenantControllers\PageBuilderController::class, 'saveSplash'])->name('pages.splash.save');
            Route::patch('/pages/{id}',         [TenantControllers\PageBuilderController::class, 'update'])->name('pages.update');
            Route::delete('/pages/{id}',        [TenantControllers\PageBuilderController::class, 'destroy'])->name('pages.destroy');
            Route::post('/pages/{id}/sections',           [TenantControllers\PageBuilderController::class, 'addSection'])->name('pages.sections.add');
            Route::patch('/pages/{id}/sections/{sid}',    [TenantControllers\PageBuilderController::class, 'updateSection'])->name('pages.sections.update');
            Route::delete('/pages/{id}/sections/{sid}',   [TenantControllers\PageBuilderController::class, 'deleteSection'])->name('pages.sections.delete');
            Route::post('/pages/{id}/sections/reorder',   [TenantControllers\PageBuilderController::class, 'reorderSections'])->name('pages.sections.reorder');
            Route::get('/pages/{id}/history',                        [TenantControllers\PageRevisionController::class, 'index'])->name('pages.history');
            Route::post('/pages/{id}/history/{revisionId}/restore',  [TenantControllers\PageRevisionController::class, 'restore'])->name('pages.history.restore');

            // site template gallery
            // MARKER-WEB-TEMPLATES
            Route::get('/website/templates',               [TenantControllers\SiteTemplateController::class, 'index'])->name('templates.index');
            Route::post('/website/templates/preview',      [TenantControllers\SiteTemplateController::class, 'preview'])->name('templates.preview');
            Route::post('/website/templates/apply',        [TenantControllers\SiteTemplateController::class, 'apply'])->name('templates.apply');

            // Communication Center (unified comms surface)
            Route::get('/communication',        [TenantControllers\CommunicationController::class, 'index'])->name('communication.index');
            Route::patch('/communication',      [TenantControllers\CommunicationController::class, 'updateToggles'])->name('communication.toggles');
            Route::patch('/communication/template/{type}', [TenantControllers\CommunicationController::class, 'saveTemplate'])->name('communication.template');
            Route::post('/communication/test/{type}', [TenantControllers\CommunicationController::class, 'sendTest'])->name('communication.test');
            // re-send a receipt from sale-detail (also accepts ?email= for "send to another")
            Route::post('/sales/{id}/resend-receipt',
                [TenantControllers\RegisterController::class, 'resendReceipt'])
                ->name('sales.resend_receipt');
            // emails.settings.update route removed (receipt options in Communication Center)
            // MUST register before /campaigns/{id},
            // or the wildcard swallows /campaigns/contacts into show('contacts').
            Route::get('/campaigns/contacts',          [TenantControllers\ConsentAdminController::class, 'index'])->name('consent.index');
            Route::post('/campaigns/contacts/attest',  [TenantControllers\ConsentAdminController::class, 'attest'])->name('consent.attest');
            Route::post('/customers/{id}/consent',     [TenantControllers\ConsentAdminController::class, 'customerConsent'])->name('customers.consent');
            Route::post('/appointments/{id}/discount',        [TenantControllers\AppointmentController::class, 'applyDiscount'])->name('appointments.discount.apply');
            Route::delete('/appointments/{id}/discount',      [TenantControllers\AppointmentController::class, 'removeDiscount'])->name('appointments.discount.remove');

            Route::get('/discounts',                [TenantControllers\DiscountAdminController::class, 'index'])->name('discounts.index');
            Route::post('/discounts',               [TenantControllers\DiscountAdminController::class, 'store'])->name('discounts.store');
            Route::patch('/discounts/{id}',         [TenantControllers\DiscountAdminController::class, 'update'])->name('discounts.update');
            Route::post('/discounts/{id}/toggle',   [TenantControllers\DiscountAdminController::class, 'toggle'])->name('discounts.toggle');
            Route::delete('/discounts/{id}',        [TenantControllers\DiscountAdminController::class, 'destroy'])->name('discounts.destroy');
            Route::post('/discounts/{id}/tags',     [TenantControllers\DiscountAdminController::class, 'tags'])->name('discounts.tags');
            Route::post('/discounts/{id}/campaign', [TenantControllers\DiscountAdminController::class, 'campaign'])->name('discounts.campaign');

            Route::get('/campaigns',            [TenantControllers\CampaignController::class, 'index'])->name('campaigns.index');
            Route::get('/campaigns/{id}',       [TenantControllers\CampaignController::class, 'show'])->name('campaigns.show');
            Route::post('/campaigns',           [TenantControllers\CampaignController::class, 'store'])->name('campaigns.store');
            Route::patch('/campaigns/{id}',     [TenantControllers\CampaignController::class, 'update'])->name('campaigns.update');
            Route::get('/campaigns/{id}/results', [TenantControllers\CampaignController::class, 'results'])->name('campaigns.results');
            Route::post('/campaigns/{id}/discount', [TenantControllers\CampaignController::class, 'setDiscount'])->name('campaigns.discount');
            Route::post('/campaigns/{id}/send', [TenantControllers\CampaignController::class, 'send'])->name('campaigns.send');
            Route::post('/campaigns/{id}/preview', [TenantControllers\CampaignController::class, 'preview'])->name('campaigns.preview');
            Route::post('/campaigns/{id}/test', [TenantControllers\CampaignController::class, 'testSend'])->name('campaigns.test');
            Route::get('/campaigns/{id}/checks',      [TenantControllers\CampaignController::class, 'checks'])->name('campaigns.checks');
            Route::post('/campaigns/{id}/schedule',   [TenantControllers\CampaignController::class, 'schedule'])->name('campaigns.schedule');
            Route::post('/campaigns/{id}/unschedule', [TenantControllers\CampaignController::class, 'unschedule'])->name('campaigns.unschedule');
            Route::get('/campaign-catalog-search', [TenantControllers\CampaignController::class, 'catalogSearch'])->name('campaigns.catalog-search');
            // these sit under /campaign-audience, NOT
            // /campaigns/..., so the /campaigns/{id} wildcard cannot swallow them.
            Route::post('/campaign-audience/count',       [TenantControllers\CampaignController::class, 'audienceCount'])->name('campaigns.audience.count');
            Route::post('/campaign-audience/save',        [TenantControllers\CampaignController::class, 'audienceSave'])->name('campaigns.audience.save');
            Route::delete('/campaign-audience/{id}',      [TenantControllers\CampaignController::class, 'audienceDelete'])->name('campaigns.audience.delete');

            // Engage -> Recovery (abandoned-booking worklist + funnel)
            Route::get('/recovery',         [TenantControllers\RecoveryController::class, 'index'])->name('recovery.index');
            // settings PATCH before the {id} PATCH so it matches first.
            Route::patch('/recovery/settings', [TenantControllers\RecoveryController::class, 'updateSettings'])->name('recovery.settings.update');
            Route::patch('/recovery/{id}',  [TenantControllers\RecoveryController::class, 'updateStatus'])->name('recovery.update');

            // Booking Mode admin (flow mode + Simple-menu curation)
            Route::get('/booking-modes',  [TenantControllers\BookingModesController::class, 'index'])->name('booking_modes.index');
            Route::post('/booking-modes', [TenantControllers\BookingModesController::class, 'save'])->name('booking_modes.save');
            // Pickup & delivery: route windows + knobs
            Route::post('/booking-modes/route-windows',              [TenantControllers\RouteWindowsController::class, 'store'])->name('route_windows.store');
            Route::patch('/booking-modes/route-windows/settings',    [TenantControllers\RouteWindowsController::class, 'saveSettings'])->name('route_windows.settings');
            Route::patch('/booking-modes/route-windows/{id}',        [TenantControllers\RouteWindowsController::class, 'update'])->name('route_windows.update');
            Route::delete('/booking-modes/route-windows/{id}',       [TenantControllers\RouteWindowsController::class, 'destroy'])->name('route_windows.destroy');
            Route::post('/booking-modes/route-windows/close-day',    [TenantControllers\RouteWindowsController::class, 'closeDay'])->name('route_windows.close_day');
            Route::delete('/booking-modes/route-closures/{id}',      [TenantControllers\RouteWindowsController::class, 'reopen'])->name('route_windows.reopen');

            // Campaign image library
            Route::get('/campaign-images',           [TenantControllers\CampaignImageController::class, 'index'])->name('campaign-images.index');
            Route::get('/campaign-images/usage',     [TenantControllers\CampaignImageController::class, 'usage'])->name('campaign-images.usage');
            Route::post('/campaign-images',          [TenantControllers\CampaignImageController::class, 'upload'])->name('campaign-images.upload');
            Route::delete('/campaign-images/{id}',   [TenantControllers\CampaignImageController::class, 'destroy'])->name('campaign-images.destroy');

            // tenant distributor surface
            Route::prefix('distributors')->name('distributors.')->group(function () {
                // confirm before absorbing a vendor.
                Route::get('/vendor-merge',  [TenantControllers\DistributorController::class, 'vendorMerge'])->name('vendor_merge');
                Route::post('/vendor-merge', [TenantControllers\DistributorController::class, 'vendorMergeRun'])->name('vendor_merge.run');
                Route::get('/import',             [TenantControllers\DistributorController::class, 'import'])->name('import');
                Route::get('/import/categories',  [TenantControllers\DistributorController::class, 'importCategories'])->name('import.categories');
                // which brands the shop is offered on import.
                Route::get('/brands',             [TenantControllers\DistributorController::class, 'brands'])->name('brands');
                Route::post('/brands',            [TenantControllers\DistributorController::class, 'saveBrands'])->name('brands.save');
                Route::get('/attention',          [TenantControllers\DistributorController::class, 'attention'])->name('attention');
                Route::post('/attention/resolve', [TenantControllers\DistributorController::class, 'attentionResolve'])->name('attention.resolve');
                Route::post('/attention/sync',    [TenantControllers\DistributorController::class, 'attentionSync'])->name('attention.sync');
                Route::get('/attention/history',                     [TenantControllers\DistributorController::class, 'catalogHistory'])->name('attention.history');
                Route::get('/attention/history/{batchId}',           [TenantControllers\DistributorController::class, 'catalogHistoryShow'])->name('attention.history.show');
                Route::post('/attention/history/{batchId}/undo',     [TenantControllers\DistributorController::class, 'catalogUndo'])->name('attention.history.undo');
                Route::post('/attention/history/{batchId}/undo/{itemId}', [TenantControllers\DistributorController::class, 'catalogUndoItem'])->name('attention.history.undo.item');
                Route::post('/import/run',        [TenantControllers\DistributorController::class, 'importRun'])->name('import.run');
                // the preview's row-by-row list, and importing one row from it
                Route::get('/import/plan',        [TenantControllers\DistributorController::class, 'importPlan'])->name('import.plan');
                Route::post('/import/one',        [TenantControllers\DistributorController::class, 'importOne'])->middleware('throttle:120,1')->name('import.one');
                Route::get('/connection',         [TenantControllers\DistributorController::class, 'connection'])->name('connection');
                Route::post('/connection/key',    [TenantControllers\DistributorController::class, 'saveKey'])->name('connection.key');
                Route::post('/connection/toggle', [TenantControllers\DistributorController::class, 'toggleDistributor'])->name('connection.toggle');
                // its own route so a reorder never
                // travels through the credential form, where a blank field
                // means "keep the saved key".
                Route::post('/connection/priority', [TenantControllers\DistributorController::class, 'movePriority'])->name('connection.priority');
                Route::post('/connection/test',   [TenantControllers\DistributorController::class, 'testConnection'])->name('connection.test');
                // the pricing rule and its check, per distributor.
                Route::post('/connection/pricing',       [TenantControllers\DistributorController::class, 'savePricing'])->name('connection.pricing');
                // switches that are not credentials (JBI's closeout warehouse)
                Route::post('/connection/option',        [TenantControllers\DistributorController::class, 'saveOption'])->name('connection.option');
                Route::get('/connection/pricing-check',  [TenantControllers\DistributorController::class, 'pricingCheck'])->name('connection.pricing.check');
                Route::post('/connection/pricing-sweep', [TenantControllers\DistributorController::class, 'pricingSweep'])->name('connection.pricing.sweep');
                Route::post('/connection/refresh',[TenantControllers\DistributorController::class, 'refreshSync'])->name('connection.refresh');
                // MARKER-SYNC-PROGRESS: the live progress line in a box and on Catalog attention
                Route::get('/connection/progress', [TenantControllers\DistributorController::class, 'syncProgress'])->name('connection.progress');
                // MARKER-BOX-WAREHOUSES: the Warehouses list in each box
                Route::post('/connection/warehouse/count', [TenantControllers\DistributorController::class, 'warehouseCount'])->name('connection.warehouse.count');
                Route::post('/connection/warehouse/ship',  [TenantControllers\DistributorController::class, 'warehouseShip'])->name('connection.warehouse.ship');
            });

            Route::get('/settings',             [TenantControllers\SettingsController::class, 'index'])->name('settings.index');
            Route::patch('/settings',           [TenantControllers\SettingsController::class, 'update'])->name('settings.update');
            // unified payment methods
            Route::post('/settings/payment-methods',                    [TenantControllers\PaymentMethodsController::class, 'storeCustom'])->name('settings.payment-methods.store');
            Route::post('/settings/payment-methods/{methodId}',         [TenantControllers\PaymentMethodsController::class, 'update'])->name('settings.payment-methods.update');
            Route::post('/settings/payment-methods/{methodId}/delete',  [TenantControllers\PaymentMethodsController::class, 'destroyCustom'])->name('settings.payment-methods.delete');
            Route::post('/settings/payment-methods-qb',                 [TenantControllers\PaymentMethodsController::class, 'saveQbAccounts'])->name('settings.payment-methods.qb');

            // verify a tenant's Square connection
            Route::post('/settings/square/verify', [TenantControllers\SettingsController::class, 'verifySquareConnection'])->name('settings.square.verify');

            // toggle asset tracking from the Services-page banner
            Route::patch('/services/asset-tracking', [TenantControllers\SettingsController::class, 'toggleAssetTracking'])->name('services.asset-tracking.toggle');

            // Stripe Connect Session A: tenant payments settings
            // Settings -> Messaging (owns all tenant SMS config).
            Route::get( '/settings/messaging',               [TenantControllers\Settings\MessagingController::class, 'index'])->name('settings.messaging');
            Route::get( '/settings/email-charges',           [TenantControllers\Settings\EmailChargesController::class, 'index'])->name('settings.email_charges');
            Route::post('/settings/email-charges/cap',       [TenantControllers\Settings\EmailChargesController::class, 'updateCap'])->name('settings.email_charges.cap');
            // saving a card for later, unattended charging.
            Route::get( '/settings/billing-card',            [TenantControllers\Settings\BillingCardController::class, 'index'])->name('settings.billing_card');
            Route::post('/settings/billing-card/intent',     [TenantControllers\Settings\BillingCardController::class, 'intent'])->name('settings.billing_card.intent');
            Route::get( '/settings/billing-card/complete',   [TenantControllers\Settings\BillingCardController::class, 'complete'])->name('settings.billing_card.complete');
            Route::post('/settings/billing-card/forget',     [TenantControllers\Settings\BillingCardController::class, 'forget'])->name('settings.billing_card.forget');
            Route::post('/settings/billing-card/email',      [TenantControllers\Settings\BillingCardController::class, 'billingEmail'])->name('settings.billing_card.email');
            Route::post('/settings/billing-card/address',    [TenantControllers\Settings\BillingCardController::class, 'billingAddress'])->name('settings.billing_card.address');
            // a receipt a bookkeeper will accept.
            Route::get('/settings/receipt/{run}', [TenantControllers\Settings\ChargeReceiptController::class, 'show'])->name('settings.charge_receipt');
            Route::post('/settings/messaging/search',        [TenantControllers\Settings\MessagingController::class, 'search'])->name('settings.messaging.search');
            Route::post('/settings/messaging/claim',         [TenantControllers\Settings\MessagingController::class, 'claim'])->name('settings.messaging.claim');
            Route::post('/settings/messaging/byo',           [TenantControllers\Settings\MessagingController::class, 'saveByo'])->name('settings.messaging.byo');
            Route::post('/settings/messaging/sync-webhook',  [TenantControllers\Settings\MessagingController::class, 'syncWebhook'])->name('settings.messaging.sync');
            Route::get( '/settings/layaway',             [TenantControllers\Settings\LayawayController::class, 'index'])->name('settings.layaway.index');
            Route::post('/settings/layaway',             [TenantControllers\Settings\LayawayController::class, 'save'])->name('settings.layaway.save');
            Route::get( '/settings/payments',            [TenantControllers\Settings\PaymentsController::class, 'index'])->name('settings.payments.index');
            Route::post('/settings/payments/connect',    [TenantControllers\Settings\PaymentsController::class, 'connect'])->name('settings.payments.connect');
            Route::post('/settings/payments/resume',     [TenantControllers\Settings\PaymentsController::class, 'resume'])->name('settings.payments.resume');
            Route::post('/settings/payments/disconnect', [TenantControllers\Settings\PaymentsController::class, 'disconnect'])->name('settings.payments.disconnect');

            // Custom domain management
            Route::get('/settings/domains',                [TenantControllers\DomainController::class, 'index'])->name('domains.index');
            Route::post('/settings/domains',               [TenantControllers\DomainController::class, 'store'])->name('domains.store');
            Route::get('/settings/domains/{id}',           [TenantControllers\DomainController::class, 'show'])->name('domains.show');
            Route::delete('/settings/domains/{id}',        [TenantControllers\DomainController::class, 'destroy'])->name('domains.destroy');
            Route::post('/settings/domains/{id}/sync',     [TenantControllers\DomainController::class, 'sync'])->name('domains.sync');

            // Sign-in security admin (chunk 8) — owner-only enforced in the controller.
            // Locations admin (patch 109) — owner-only enforced in controller.
            Route::get('/locations',                      [TenantControllers\LocationController::class, 'index'])->name('locations.index');
            Route::post('/locations',                     [TenantControllers\LocationController::class, 'store'])->name('locations.store');
            Route::patch('/locations/{id}',               [TenantControllers\LocationController::class, 'update'])->name('locations.update');
            Route::post('/locations/{id}/set-default',    [TenantControllers\LocationController::class, 'setDefault'])->name('locations.set-default');
            Route::post('/locations/{id}/toggle-active',  [TenantControllers\LocationController::class, 'toggleActive'])->name('locations.toggle-active');
            Route::delete('/locations/{id}',              [TenantControllers\LocationController::class, 'destroy'])->name('locations.destroy');

            // old /admin/security/* URLs redirect to /admin/team/*
            Route::get('/security',                  fn() => redirect()->route('tenant.team.index'))->name('security.index');
            Route::get('/security/devices',          fn() => redirect()->route('tenant.team.devices'));
            Route::get('/security/policy',           fn() => redirect()->route('tenant.team.policy'));
            Route::post('/settings/test-sms',   [TenantControllers\SettingsController::class, 'sendTestSms'])->name('settings.test-sms');

            // consolidated Team & Access
            Route::get('/team',                            [TenantControllers\TeamController::class, 'index'])->name('team.index');
            Route::post('/team',                           [TenantControllers\TeamController::class, 'store'])->name('team.store');
            Route::get('/team/devices',                    [TenantControllers\TeamController::class, 'devices'])->name('team.devices');
            Route::post('/team/devices/{id}/revoke',       [TenantControllers\TeamController::class, 'revokeDevice'])->name('team.devices.revoke');
            Route::post('/team/devices/revoke-all',        [TenantControllers\TeamController::class, 'revokeAllDevices'])->name('team.devices.revoke-all');
            Route::get('/team/policy',                     [TenantControllers\TeamController::class, 'policy'])->name('team.policy');
            Route::patch('/team/policy',                   [TenantControllers\TeamController::class, 'updatePolicy'])->name('team.policy.update');
            // Roles & access (custom named roles). Must sit
            // BEFORE /team/{id} or 'roles' gets swallowed as a member id.
            Route::get('/team/roles',                      [TenantControllers\TeamController::class, 'rolesIndex'])->name('team.roles');
            Route::post('/team/roles',                     [TenantControllers\TeamController::class, 'storeRole'])->name('team.roles.store');
            Route::patch('/team/roles/{roleId}',           [TenantControllers\TeamController::class, 'updateRole'])->name('team.roles.update');
            Route::delete('/team/roles/{roleId}',          [TenantControllers\TeamController::class, 'destroyRole'])->name('team.roles.destroy');
            Route::get('/team/{id}',                       [TenantControllers\TeamController::class, 'show'])->name('team.show');
            Route::patch('/team/{id}',                     [TenantControllers\TeamController::class, 'update'])->name('team.update');
            Route::delete('/team/{id}',                    [TenantControllers\TeamController::class, 'destroy'])->name('team.destroy');
            Route::post('/team/{id}/resend-invite',        [TenantControllers\TeamController::class, 'resendInvite'])->name('team.resend-invite');
            Route::post('/team/{id}/calendar',             [TenantControllers\TeamController::class, 'calendar'])->name('team.calendar'); // MARKER-RESOURCE-TYPES

            // Test email send endpoint (settings card)
            // Web analytics settings (GA-4 etc)
            Route::post('/settings/analytics', [TenantControllers\AnalyticsSettingsController::class, 'update'])->name('settings.analytics.update');

            // Tenant suppression list
            // it lives in the Communication Center now.
            Route::get('/email/suppressions', fn () => redirect()->route('tenant.communication.index', ['tab' => 'suppressions']))->name('suppressions.index');
            Route::post('/email/suppressions',        [TenantControllers\SuppressionController::class, 'store'])->name('suppressions.store');
            Route::delete('/email/suppressions/{id}', [TenantControllers\SuppressionController::class, 'destroy'])->name('suppressions.destroy');

            // Self-service account surfaces (current user only)
            Route::get('/account',                         [TenantControllers\AccountController::class, 'index'])->name('account.index');
            Route::patch('/account/name',                  [TenantControllers\AccountController::class, 'updateName'])->name('account.name');
            Route::patch('/account/password',              [TenantControllers\AccountController::class, 'updatePassword'])->name('account.password');
            Route::patch('/account/timeclock-exempt',      [TenantControllers\AccountController::class, 'updateTimeclockExempt'])->name('account.timeclock-exempt');
            Route::patch('/account/pin',                   [TenantControllers\AccountController::class, 'setPin'])->name('account.pin');
            Route::patch('/account/pin/clear',             [TenantControllers\AccountController::class, 'clearPin'])->name('account.pin.clear');
            // per-user device + sign-out-everywhere routes removed

            // Stripe billing portal (card update, invoices, cancel).
            // Plan changes happen in-app, not via the portal.
            Route::get('/billing/portal',       [TenantControllers\BillingController::class, 'portal'])->name('billing.portal');

            }); // close RequireCurrentLocation group

        });

    });

    Route::get('/{slug}', [TenantControllers\PublicController::class, 'page'])->name('tenant.page');

};

// ─────────────────────────────────────────────────────────────────────
// Single tenant route registration. ResolveTenant
// middleware identifies the tenant from the request host, supporting
// both {slug}.intake.works subdomains and custom domains (Cloudflare
// for SaaS). Routes carry no {subdomain} placeholder; controllers
// resolve the current tenant via the tenant() helper / app('tenant').
// ─────────────────────────────────────────────────────────────────────
Route::middleware([
        'App\Http\Middleware\ResolveTenant',
        // MARKER-SEC-AUDIT A06: a signed-in customer must belong to this shop. The login
        // cookie is shared across *.intake.works (impersonation needs that), so this is the wall.
        'App\Http\Middleware\EnsureCustomerTenant',
        // after tenant resolution, before anything renders.
        'App\Http\Middleware\ShowWelcomePage',
        // after ResolveTenant, so tenant() is available.
        'App\Http\Middleware\DemoBanner',
        // noindex / canonical / structured data on shop sites.
        'App\Http\Middleware\SeoSignals',
    ])
    ->group($tenantRoutes);


// shareable, rotatable investment page (not linked, not indexed)
Route::prefix('invest/{token}')->group(function () {
    Route::get('/', [\App\Http\Controllers\InvestController::class, 'show'])->name('invest.show');
    Route::get('/doc/{doc}', [\App\Http\Controllers\InvestController::class, 'document'])->name('invest.doc');
    Route::post('/lead', [\App\Http\Controllers\InvestController::class, 'lead'])
        ->middleware('throttle:10,1')
        ->name('invest.lead');
});

// one investor's own position, no login, token in the URL
Route::get('/invest/i/{token}', [\App\Http\Controllers\InvestorPortalController::class, 'show'])
    ->name('invest.portal');
// the round's shared documents, on the investor's own link.
Route::get('/invest/i/{token}/proposal/{doc}', [\App\Http\Controllers\InvestorPortalController::class, 'proposal'])
    ->name('invest.portal.proposal');

// the investor states their own amount and entity.
Route::post('/invest/i/{token}/commit', [\App\Http\Controllers\InvestorPortalController::class, 'commit'])
    ->middleware('throttle:12,1')
    ->name('invest.portal.commit');
Route::get('/invest/i/{token}/doc/{documentId}', [\App\Http\Controllers\InvestorPortalController::class, 'document'])
    ->whereNumber('documentId')
    ->name('invest.portal.doc');

// runs on the demo tenant's own host (demo.intake.works).
// Signed, five-minute link minted by /demo on the marketing site. ResolveTenant
// is required here: without it tenant() is null and the entry 404s.
Route::middleware(['App\Http\Middleware\ResolveTenant'])->group(function () {
    Route::get('/demo/enter', [\App\Http\Controllers\DemoEntryController::class, 'enter'])
        ->middleware('throttle:30,1')->name('demo.enter');
});
