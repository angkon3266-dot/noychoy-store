<?php

use App\Http\Controllers\Customer\AccountController;
use App\Http\Controllers\Customer\AuthController as CustomerAuthController;
use App\Http\Controllers\Customer\GoogleController;
use App\Http\Controllers\Customer\PasswordResetController;
use App\Http\Controllers\MetaWebhookController;
use App\Http\Controllers\Shop\AssistantController;
use App\Http\Controllers\Shop\CartController;
use App\Http\Controllers\Shop\CatalogController;
use App\Http\Controllers\Shop\CheckoutController;
use App\Http\Controllers\Shop\DiscoverController;
use App\Http\Controllers\Shop\HomeController;
use App\Http\Controllers\Shop\LadderQuoteController;
use App\Http\Controllers\Shop\LandingController;
use App\Http\Controllers\Shop\LeadController;
use App\Http\Controllers\Shop\LoveController;
use App\Http\Controllers\Shop\ManifestController;
use App\Http\Controllers\Shop\MetaIpController;
use App\Http\Controllers\Shop\VisitSeenController;
use App\Http\Controllers\Shop\PageController;
use App\Http\Controllers\Shop\ProductFeedController;
use App\Http\Controllers\Shop\PushController;
use App\Http\Controllers\Shop\ReviewController;
use App\Http\Controllers\Shop\SitemapController;
use App\Http\Controllers\Shop\SpinWheelController;
use App\Http\Controllers\SteadfastWebhookController;
use App\Http\Middleware\ReadOnlySession;
use App\Http\Middleware\TrackVisit;
use App\Services\LoyaltyService;
use App\Support\Locale;
use App\Support\Referral;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

// Steadfast delivery-status webhook (register at steadfast.com.bd/user/webhook/add)
Route::post('/webhooks/steadfast', [SteadfastWebhookController::class, 'handle'])->name('steadfast.webhook');

// Meta (Facebook) webhook — subscription verification (GET) + event delivery (POST).
Route::get('/webhooks/meta', [MetaWebhookController::class, 'verify'])->name('meta.webhook.verify');
Route::post('/webhooks/meta', [MetaWebhookController::class, 'handle'])->name('meta.webhook');

// WhatsApp Cloud API webhook — delivery receipts and customer replies.
Route::get('/webhooks/whatsapp', [\App\Http\Controllers\WhatsAppWebhookController::class, 'verify'])->name('whatsapp.webhook.verify');
Route::post('/webhooks/whatsapp', [\App\Http\Controllers\WhatsAppWebhookController::class, 'handle'])->name('whatsapp.webhook');

// ── Storefront ──────────────────────────────────────────────────────────────
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');
Route::get('/site.webmanifest', ManifestController::class)->name('manifest');

// Marketing landing pages built in the admin section builder.
Route::get('/lp/{slug}', [LandingController::class, 'show'])->name('landing.show');

// A member's invite link: remember the inviter in a cookie, then send a guest
// to register (a member straight to the shop). Unknown codes fall through to
// the home page rather than 404 — a shared link should never dead-end.
Route::get('/invite/{code}', function (string $code) {
    $referrer = Referral::remember(request(), $code);
    if (! $referrer) {
        return redirect()->route('home');
    }
    if (auth('customer')->check()) {
        return redirect()->route('shop')->with('success', $referrer->firstName().' sent you here — happy shopping!');
    }
    $points = app(LoyaltyService::class)->referralPoints();

    return redirect()->route('customer.register')
        ->with('success', $referrer->firstName().' invited you to '.store_name().'. Join free — you both get '.$points.' points after your first delivered order.');
})->where('code', '[A-Za-z0-9]{1,20}')->name('invite');

// The visitor's language (English / বাংলা): a cookie for everyone, and the
// customer record for members. The assistant sets it too when someone writes
// in Bangla.
Route::post('/lang', function () {
    Locale::remember((string) request('lang'));

    return back();
})->name('lang')->middleware('throttle:30,1');
// Honours System Config → SEO. Both settings existed but were ignored here,
// so switching the shop to "noindex" (a staging copy, a store not open yet)
// silently did nothing at all — the worst kind of setting.
Route::get('/robots.txt', function () {
    $private = config('seo.robots') === 'noindex';

    // Utility paths only. Filtered and sorted catalog URLs (?sort=, ?colors[]=,
    // ?q=) are deliberately NOT blocked here: they carry `noindex, follow` from
    // App\Support\Seo\Meta, and a page Google is forbidden to fetch is a page
    // whose noindex Google never reads. On a catalogue this size crawl budget is
    // not the constraint, so letting the crawler in and telling it plainly beats
    // slamming the door and hoping.
    $disallow = [
        '/admin', '/cart', '/checkout', '/account', '/login', '/register',
        '/logout', '/password/', '/order/', '/track', '/t/', '/search/suggest', '/assistant/',
    ];

    $body = $private
        ? "User-agent: *\nDisallow: /\n"
        : "User-agent: *\n"
            .collect($disallow)->map(fn ($p) => "Disallow: {$p}\n")->implode('')
            ."Allow: /\n";

    // A sitemap line pointing at a disabled (404) sitemap is a crawl error, and
    // there is nothing to advertise on a site asking not to be indexed.
    if (! $private && config('seo.sitemap_enabled', true)) {
        $body .= "\nSitemap: ".route('sitemap')."\n";
    }

    return response($body, 200, ['Content-Type' => 'text/plain']);
})->name('robots');
Route::get('/shop', [CatalogController::class, 'index'])->name('shop');
Route::get('/best-sellers', [CatalogController::class, 'bestSellers'])->name('best-sellers');
// Printed on the thank-you card as a QR code: this address must keep working.
Route::get('/pre-book', [CatalogController::class, 'preBook'])->name('pre-book');

// Web-push subscription (public — works for guests and members).
Route::middleware('throttle:20,1')->group(function () {
    Route::post('/push/subscribe', [PushController::class, 'subscribe'])->name('push.subscribe');
    Route::post('/push/unsubscribe', [PushController::class, 'unsubscribe'])->name('push.unsubscribe');
    Route::post('/push/watch-stock', [PushController::class, 'watchStock'])->name('push.watch-stock');
});
Route::get('/search/suggest', [CatalogController::class, 'suggest'])->middleware(ReadOnlySession::class)->name('search.suggest');

// The browser's own IPv6 address, reported once an hour by the Pixel snippet
// so server events can carry the address the Pixel's copy arrives from.
// Read-only session: it fires as the page loads, alongside any cart change.
Route::post('/meta/ip6', [MetaIpController::class, 'store'])
    ->middleware([ReadOnlySession::class, 'throttle:20,1'])
    ->name('meta.ip6');

// A page's script reporting that a real browser loaded it: until then its
// pageviews are held and Meta's landing events wait (VisitSeenController).
Route::post('/visit/seen', [VisitSeenController::class, 'store'])
    ->middleware([ReadOnlySession::class, 'throttle:20,1'])
    ->name('visit.seen');

// Session recordings: a shopper's tab uploading its rrweb events every few
// seconds (SessionRecordingController). Read-only session, like the report
// above — an upload racing a cart change must never write the session back.
// Generous throttle: one tab sends ~8 a minute and carrier NAT puts many
// shoppers behind one address.
Route::post('/rec/{uuid}/{seq}', [\App\Http\Controllers\Shop\SessionRecordingController::class, 'store'])
    ->where(['uuid' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}', 'seq' => '[0-9]{1,5}'])
    ->middleware([ReadOnlySession::class, 'throttle:600,1'])
    ->name('session-recording.store');

// Meta (Facebook/Instagram) product catalog feed for Commerce Manager
Route::get('/feed/meta.csv', [ProductFeedController::class, 'meta'])->name('feed.meta');
// Google Shopping feed for Merchant Center's scheduled file fetch
Route::get('/feed/google.xml', [ProductFeedController::class, 'google'])->name('feed.google');
// Throttled: order numbers are sequential, so an unthrottled lookup would let
// someone who knows a phone number enumerate their way to the matching order.
Route::get('/track', [CheckoutController::class, 'track'])->name('track')->middleware('throttle:20,1');
// The WhatsApp "Track order" button: a signed per-order link to the page above.
Route::get('/t/{ref}', \App\Http\Controllers\Shop\TrackLinkController::class)->name('track.link')
    ->where('ref', '[A-Za-z0-9._-]{18,80}')->middleware('throttle:20,1');

// Cart
Route::controller(CartController::class)->group(function () {
    Route::get('/cart', 'index')->name('cart');
    // Read-only session: the bag drawer asks for this while a cart change may
    // be in flight, and saving its older copy back would undo that change.
    Route::get('/cart/mini', 'mini')->middleware(ReadOnlySession::class)->name('cart.mini');
    // Write endpoints are throttled generously (anti-spam, not anti-human).
    //
    // Each one rewrites the whole cart from the copy it read, so two at once —
    // a quick double tap on + in the bag, an add while a remove is in flight —
    // used to end with the slower one's stale copy saved over the faster one.
    // The session lock makes them take turns (16 Dec 2026 review); checkout,
    // lead capture, the wheel and the exit offer already held it.
    Route::middleware('throttle:60,1')->group(function () {
        Route::post('/cart/add/{product:slug}', 'add')->name('cart.add')->block(10, 10);
        Route::post('/cart/add-many', 'addMany')->name('cart.add-many')->block(10, 10);
        Route::post('/cart/buy-now/{product:slug}', 'buyNow')->name('cart.buynow')->block(10, 10);
        Route::patch('/cart/update', 'update')->name('cart.update')->block(10, 10);
        Route::delete('/cart/remove', 'remove')->name('cart.remove')->block(10, 10);
        Route::post('/cart/coupon', 'applyCoupon')->name('cart.coupon')->block(10, 10);
        Route::delete('/cart/coupon', 'removeCoupon')->name('cart.coupon.remove')->block(10, 10);
        Route::post('/cart/points', 'applyPoints')->name('cart.points')->block(10, 10);
        Route::delete('/cart/points', 'removePoints')->name('cart.points.remove')->block(10, 10);
    });
});
// The product page's reward-ladder quote, refreshed after the cart changes
// (17 Sep 2026). A read with no side effects, so it is kept out of the pageview
// count too. Throttled in its own bucket: a bare throttle:60,1 shares one
// counter per IP with the cart writes above, and shoppers behind one carrier
// NAT would spend each other's add-to-cart allowance on quotes.
//
// It never writes the session either (ReadOnlySession): the quote is fetched
// right after a cart change, and saving its copy of the session at the end
// could undo a remove that landed meanwhile. That switch has to run before the
// throttle, or a 429 would still be saved. Laravel sorts the throttle ahead of
// SubstituteBindings and so past any unlisted middleware such as this one; the
// route binds nothing, so SubstituteBindings is dropped and the two keep the
// order written here. LadderQuoteTest pins that order.
Route::get('/cart/ladder-quote', LadderQuoteController::class)
    ->name('cart.ladder-quote')
    ->middleware([ReadOnlySession::class, 'throttle:120,1,ladder-quote'])
    ->withoutMiddleware([
        TrackVisit::class,
        SubstituteBindings::class,
    ]);

// Checkout
//
// Placing an order and capturing the lead both hold the session for one
// request at a time (block: the lock lasts 15s at most, and a waiting request
// gives up after 20s, so it always outlives a stuck holder). A session is read
// whole at the start of a request and written whole at the end, so two at once
// each wrote back the cart they started with:
//  - Place order pressed twice sent two requests that both saw the full cart
//    and could both place it. Now the second sees the cart the first emptied,
//    and DuplicateOrders shows it that order.
//  - The lead capture fires on blur — which tapping Place order causes — and a
//    lead finishing after the order put the cart back and dropped the "placed
//    here" mark, so the confirmation page refused her and the full cart invited
//    her to order again.
//
// Each throttle here counts only its own route (ThrottlePerRoute). Until
// 4 Dec 2026 they shared one counter per visitor with every other throttled
// route, so a minute of session-recording uploads used up Place order's ten.
// Place order and the lead save carry a bot-only ceiling (120/min per
// address, owner, 4 Dec 2026: "I don't want this limit"): no shopper, nor a
// carrier NAT full of them, gets near it, while a script flooding fake
// cash-on-delivery orders still stops. The lock above stops a double order.
Route::get('/checkout', [CheckoutController::class, 'show'])->name('checkout');
// The same checkout as JSON, for the pop-up (QuickCheckout.jsx). It may put a
// won prize back on the cart, so it takes its turn with the cart writes.
Route::get('/checkout/quick', [CheckoutController::class, 'quick'])->name('checkout.quick')
    ->middleware('throttle:120,1')->block(10, 10);
// 40 s: placing an order now asks BDCourier first and waits up to twelve
// seconds for it (OrderScreening). At 15 the lock could lapse mid-order and
// let a second press through beside the first.
Route::post('/checkout', [CheckoutController::class, 'store'])->name('checkout.store')
    ->middleware('throttle:120,1')->block(40, 45);
Route::post('/checkout/lead', [LeadController::class, 'capture'])->name('checkout.lead')
    ->middleware('throttle:120,1')->block(15, 20);
// The spin wheel holds the session like the two above: a double tap must
// not spin twice and mint two prizes.
Route::post('/checkout/spin', SpinWheelController::class)->name('checkout.spin')
    ->middleware('throttle:10,10')->block(15, 20);
// The last-chance offer: claimed once, and like the wheel it must not mint
// twice on a double tap.
Route::post('/checkout/exit-offer', \App\Http\Controllers\Shop\ExitOfferController::class)->name('checkout.exit-offer')
    ->middleware('throttle:10,10')->block(15, 20);

// The girl's gift to a shopper who has looked round a while with an empty
// bag (Support/MascotGift): minted once, so a double tap must not mint two.
Route::post('/gift/claim', \App\Http\Controllers\Shop\MascotGiftController::class)->name('mascot.gift')
    ->middleware('throttle:6,10')->block(15, 20);
// Free delivery when she makes it so: a shopper back from the checkout, or
// one she has led to the necklaces (Support/MascotDelivery).
Route::post('/gift/delivery', [\App\Http\Controllers\Shop\MascotGiftController::class, 'delivery'])->name('mascot.delivery')
    ->middleware('throttle:6,10');
// Her tip to a shopper who swings her, once; and her small fine for being
// pulled down, which only ever comes out of what she gave (MascotGift).
Route::get('/gift/picks', [\App\Http\Controllers\Shop\MascotGiftController::class, 'picks'])
    ->middleware(ReadOnlySession::class)->name('mascot.picks');
// The best sellers she pulls up from below on a rope when she is tapped.
Route::get('/gift/best', [\App\Http\Controllers\Shop\MascotGiftController::class, 'best'])
    ->middleware(ReadOnlySession::class)->name('mascot.best');
Route::post('/gift/tip', [\App\Http\Controllers\Shop\MascotGiftController::class, 'tip'])->name('mascot.tip')
    ->middleware('throttle:6,10')->block(15, 20);
Route::post('/gift/fine', [\App\Http\Controllers\Shop\MascotGiftController::class, 'fine'])->name('mascot.fine')
    ->middleware('throttle:12,10')->block(15, 20);

// Rebuilds a saved cart from the abandoned-cart reminder SMS. Signed, because
// a cart's contents are the shopper's business and the id is guessable.
Route::get('/cart/restore/{cart}', [CartController::class, 'restore'])
    ->name('cart.restore')->middleware('throttle:20,10');

// Product reviews (photo uploads — keep tight)
Route::post('/product/{product:slug}/review', [ReviewController::class, 'store'])->name('review.store')->middleware('throttle:5,10');

// Love / heart reaction (anonymous, per-browser cookie)
Route::post('/product/{product:slug}/love', [LoveController::class, 'toggle'])->name('product.love')->middleware('throttle:60,1');
Route::get('/order/{orderNumber}/confirmation', [CheckoutController::class, 'confirmation'])->name('order.confirmation');
// Where the post-delivery review request lands. Declared here, above the
// /product/{slug} catch-all, and gated by a signature rather than a login —
// this store is COD and most buyers never register.
Route::get('/order/{orderNumber}/review', [ReviewController::class, 'invite'])->name('order.review');
// The short form of the same link, for SMS — a signed URL's 64-character
// signature is most of a 160-character message. Throttled because its token is
// shorter than a full signature, so guessing must stay expensive.
// The thank-you card's QR codes add a product id, so the page opens on the
// piece that was scanned (owner, 2026-11-29).
Route::get('/r/{orderNumber}/{token}/{product?}', [ReviewController::class, 'shortInvite'])
    ->name('order.review.short')->whereNumber('product')->middleware('throttle:20,1');
// Turns the guest customer row a checkout created into a real login. Gated by
// proof the order is yours, never by the phone number alone.
Route::post('/order/{orderNumber}/claim', [CheckoutController::class, 'claimAccount'])
    ->name('order.claim')->middleware('throttle:10,10');

// ── Customer accounts (optional) ─────────────────────────────────────────────
Route::middleware('guest:customer')->group(function () {
    Route::get('/login', [CustomerAuthController::class, 'showLogin'])->name('customer.login');
    Route::post('/login', [CustomerAuthController::class, 'login'])->name('customer.login.post')->middleware('throttle:login');
    Route::get('/register', [CustomerAuthController::class, 'showRegister'])->name('customer.register');
    Route::post('/register', [CustomerAuthController::class, 'register'])->name('customer.register.post')->middleware('throttle:5,1');

    // Continue with Google (OAuth2, no Socialite)
    Route::get('/auth/google', [GoogleController::class, 'redirect'])->name('customer.google');

    // Forgot password via SMS OTP (throttled per phone + IP — sends paid SMS)
    Route::get('/password/forgot', [PasswordResetController::class, 'showForgot'])->name('customer.password.forgot');
    Route::post('/password/forgot', [PasswordResetController::class, 'sendOtp'])->name('customer.password.send')->middleware('throttle:otp');
    Route::get('/password/reset', [PasswordResetController::class, 'showReset'])->name('customer.password.reset');
    Route::post('/password/reset', [PasswordResetController::class, 'reset'])->name('customer.password.update')->middleware('throttle:10,1');

    // Forgot password via email link
    Route::post('/password/email', [PasswordResetController::class, 'sendEmailLink'])->name('customer.password.email')->middleware('throttle:otp');
    Route::get('/password/reset-email', [PasswordResetController::class, 'showEmailReset'])->name('customer.password.email.form');
    Route::post('/password/reset-email', [PasswordResetController::class, 'resetViaEmail'])->name('customer.password.email.update')->middleware('throttle:10,1');
});

// Google OAuth callback (outside guest group so it works mid-session)
Route::get('/auth/google/callback', [GoogleController::class, 'callback'])->name('customer.google.callback');
Route::post('/logout', [CustomerAuthController::class, 'logout'])->name('customer.logout');

Route::middleware('auth:customer')->group(function () {
    Route::get('/account', [AccountController::class, 'index'])->name('account');
    Route::get('/account/notifications', [AccountController::class, 'notifications'])->name('account.notifications');
    Route::post('/account/notifications/read', [AccountController::class, 'markNotificationsRead'])->name('account.notifications.read');
    Route::get('/account/n/{notification}', [AccountController::class, 'trackNotification'])->name('account.notifications.go');
    Route::post('/account/push/subscribe', [AccountController::class, 'subscribePush'])->name('account.push.subscribe');
    Route::post('/account/push/unsubscribe', [AccountController::class, 'unsubscribePush'])->name('account.push.unsubscribe');
    Route::get('/account/orders', [AccountController::class, 'orders'])->name('account.orders');
    Route::get('/account/orders/{orderNumber}', [AccountController::class, 'order'])->name('account.order');
    Route::post('/account/orders/{orderNumber}/reorder', [AccountController::class, 'reorder'])->name('account.reorder');

    // Profile & security
    Route::get('/account/profile', [AccountController::class, 'profile'])->name('account.profile');
    Route::patch('/account/profile', [AccountController::class, 'updateProfile'])->name('account.profile.update');
    Route::patch('/account/password', [AccountController::class, 'updatePassword'])->name('account.password.update');

    // Addresses
    Route::get('/account/addresses', [AccountController::class, 'addresses'])->name('account.addresses');
    Route::post('/account/addresses', [AccountController::class, 'storeAddress'])->name('account.addresses.store');
    Route::patch('/account/addresses/{address}', [AccountController::class, 'updateAddress'])->name('account.addresses.update');
    Route::delete('/account/addresses/{address}', [AccountController::class, 'deleteAddress'])->name('account.addresses.delete');
    Route::post('/account/addresses/{address}/default', [AccountController::class, 'setDefaultAddress'])->name('account.addresses.default');

    // Reviews & loved
    Route::get('/account/reviews', [AccountController::class, 'reviews'])->name('account.reviews');
    Route::get('/account/loved', [AccountController::class, 'loved'])->name('account.loved');

    // Invite friends (referral program)
    Route::get('/account/referrals', [AccountController::class, 'referrals'])->name('account.referrals');

});

Route::get('/discover', [DiscoverController::class, 'index'])->name('discover');

// The shareable wishlist (Nov 2026): for everyone, since guests love pieces
// too, plus a share link for whoever is buying the gift.
Route::get('/wishlist', [\App\Http\Controllers\Shop\WishlistController::class, 'show'])->name('wishlist');
// The header heart's pop-up (LovedItems.jsx). Reads only, so it never holds up
// or overwrites a cart change made beside it.
Route::get('/wishlist/mini', [\App\Http\Controllers\Shop\WishlistController::class, 'mini'])
    ->middleware(ReadOnlySession::class)->name('wishlist.mini');
// The pieces in the pop-up on the edge of the page (SidePop.jsx).
Route::get('/side-pop', \App\Http\Controllers\Shop\SidePopController::class)
    ->middleware(ReadOnlySession::class)->name('side-pop');
Route::post('/wishlist/share', [\App\Http\Controllers\Shop\WishlistController::class, 'share'])->name('wishlist.share')->middleware('throttle:10,1');
Route::get('/wishlist/{code}', [\App\Http\Controllers\Shop\WishlistController::class, 'shared'])->where('code', '[a-z0-9]{6,16}')->name('wishlist.shared');

// The proof of ownership Bing asks for (App\Services\IndexNow). One address,
// so any other .txt is still a 404.
Route::get('/{key}.txt', fn (string $key) => $key === \App\Services\IndexNow::key()
    ? response($key, 200, ['Content-Type' => 'text/plain; charset=UTF-8']) : abort(404))
    ->where('key', '[a-f0-9]{32}')->withoutMiddleware('web')->name('indexnow.key');

// The shop in plain text for AI assistants (LlmsController).
Route::get('/llms.txt', \App\Http\Controllers\Shop\LlmsController::class)->withoutMiddleware('web')->name('llms');

// Addresses from the WordPress shop that stood here before; Google still asks.
Route::permanentRedirect('/home', '/');
Route::permanentRedirect('/all-category', '/shop');
Route::permanentRedirect('/wishlist-2', '/wishlist');
Route::get('/product-category/{path?}', [\App\Http\Controllers\Shop\OldShopController::class, 'category'])->where('path', '.*');
Route::get('/womens/{path?}', [\App\Http\Controllers\Shop\OldShopController::class, 'category'])->where('path', '.*');

// Buying guides, written in Admin → Guides.
Route::get('/guides', [\App\Http\Controllers\Shop\GuideController::class, 'index'])->name('guides');
Route::get('/guides/{slug}', [\App\Http\Controllers\Shop\GuideController::class, 'show'])->name('guide.show');

// Footer content pages (about / privacy / terms / refund) + contact.
Route::get('/about', [PageController::class, 'legal'])->defaults('page', 'about')->name('page.about');
Route::get('/privacy-policy', [PageController::class, 'legal'])->defaults('page', 'privacy')->name('page.privacy');
Route::get('/terms-and-conditions', [PageController::class, 'legal'])->defaults('page', 'terms')->name('page.terms');
Route::get('/refund-policy', [PageController::class, 'legal'])->defaults('page', 'refund')->name('page.refund');
Route::get('/contact', [PageController::class, 'contact'])->name('page.contact');
// Five messages in ten minutes from one address: a form anyone can post to
// was otherwise a way to fill the admin's inbox table without limit.
Route::post('/contact', [PageController::class, 'submitContact'])->name('page.contact.submit')->middleware('throttle:5,10');

// The chat assistant. Every call costs money at OpenAI, so it sits behind the
// `assistant` limiter (per IP, minute / hour / day) as well as the session.
Route::post('/assistant/chat', [AssistantController::class, 'chat'])
    ->middleware('throttle:assistant')->name('assistant.chat');

// Feeds the storefront chrome fetches after load: the mega-menu's pictures
// and the "just purchased" pop-up (ChromeFeedController).
Route::get('/menu/visuals', [\App\Http\Controllers\Shop\ChromeFeedController::class, 'menuVisuals'])
    ->middleware([ReadOnlySession::class, 'throttle:60,1'])->withoutMiddleware(SubstituteBindings::class)->name('menu.visuals');
Route::get('/recent-purchases', [\App\Http\Controllers\Shop\ChromeFeedController::class, 'recentPurchases'])
    ->middleware([ReadOnlySession::class, 'throttle:60,1'])->withoutMiddleware(SubstituteBindings::class)->name('recent-purchases');

// Catalog (slug routes last so they don't shadow the above)
Route::get('/collection/{collection:slug}', [CatalogController::class, 'collection'])->name('collection.show');
Route::get('/category/{category:slug}', [CatalogController::class, 'category'])->name('category.show');
// withTrashed: an archived product's old links redirect to the shop, not a 404.
Route::get('/product/{product:slug}', [CatalogController::class, 'show'])->withTrashed()->name('product.show');
// The "Choose" pop-up's options and prices (QuickPickData): a piece with sizes
// goes in the bag from a card or the bag's pairs row without opening its page.
Route::get('/product/{product:slug}/options', [CatalogController::class, 'options'])
    ->middleware([ReadOnlySession::class, 'throttle:120,1'])->name('product.options');
