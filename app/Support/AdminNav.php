<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * The admin sidebar and its search (owner, 2026-11-30: "too many menus …
 * club things together … add a search option").
 *
 * Thirty-two links in one flat list became eight sections, the way Shopify's
 * admin groups its own: a section opens by itself when you are inside it, and
 * stays as you left it otherwise. The search (Ctrl+K, or the box at the top of
 * the sidebar) finds every page and the settings inside them — "abandoned SMS",
 * "steadfast", "spin wheel" — and lands on the setting itself.
 *
 * Every entry is an admin route name without its "admin." prefix; the part
 * before the first dot is the section a role needs (User::canAccess), the same
 * rule the sidebar has always used.
 */
class AdminNav
{
    /** @return array<int, array{key: string, label: ?string, icon?: string, items: array<int, array{0: string, 1: string, 2: string, 3?: array<int, string>}>}> */
    public static function groups(): array
    {
        return [
            ['key' => 'home', 'label' => null, 'items' => [
                ['dashboard', 'Dashboard', 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6'],
            ]],
            ['key' => 'orders', 'label' => 'Orders', 'items' => [
                ['orders.index', 'Orders', 'M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z'],
                ['orders.held', 'Waiting for approval', 'M12 6v6l4 2m6-2a10 10 0 11-20 0 10 10 0 0120 0z'],
                ['abandoned.index', 'Abandoned carts', 'M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z'],
                ['recordings.index', 'Session recordings', 'M15.75 10.5l4.72-4.72a.75.75 0 011.28.53v11.38a.75.75 0 01-1.28.53l-4.72-4.72M4.5 18.75h9a2.25 2.25 0 002.25-2.25v-9a2.25 2.25 0 00-2.25-2.25h-9A2.25 2.25 0 002.25 7.5v9a2.25 2.25 0 002.25 2.25z'],
            ]],
            ['key' => 'products', 'label' => 'Catalogue', 'items' => [
                ['products.index', 'Products', 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4'],
                ['products.returns', 'Returns', 'M9 15L3 9m0 0l6-6M3 9h12a6 6 0 010 12h-3'],
                ['categories.index', 'Categories', 'M2.25 12.75V12A2.25 2.25 0 014.5 9.75h15A2.25 2.25 0 0121.75 12v.75m-8.69-6.44l-2.12-2.12a1.5 1.5 0 00-1.061-.44H4.5A2.25 2.25 0 002.25 6v12a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18V9a2.25 2.25 0 00-2.25-2.25h-5.379a1.5 1.5 0 01-1.06-.44z'],
                ['collections.index', 'Collections', 'M3.75 6A2.25 2.25 0 016 3.75h2.25A2.25 2.25 0 0110.5 6v2.25a2.25 2.25 0 01-2.25 2.25H6A2.25 2.25 0 013.75 8.25V6zM13.5 6a2.25 2.25 0 012.25-2.25H18A2.25 2.25 0 0120.25 6v2.25A2.25 2.25 0 0118 10.5h-2.25A2.25 2.25 0 0113.5 8.25V6zM3.75 15.75A2.25 2.25 0 016 13.5h2.25a2.25 2.25 0 012.25 2.25V18A2.25 2.25 0 018.25 20.25H6A2.25 2.25 0 013.75 18v-2.25zM13.5 15.75a2.25 2.25 0 012.25-2.25H18a2.25 2.25 0 012.25 2.25V18A2.25 2.25 0 0118 20.25h-2.25A2.25 2.25 0 0113.5 18v-2.25z'],
                ['reviews.index', 'Reviews', 'M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.196-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z'],
                ['media.index', 'Media', 'M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 001.5-1.5V6a1.5 1.5 0 00-1.5-1.5H3.75A1.5 1.5 0 002.25 6v12a1.5 1.5 0 001.5 1.5zm10.5-11.25h.008v.008h-.008V8.25zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0z'],
                ['content-templates.index', 'Story templates', 'M3.75 3v11.25A2.25 2.25 0 006 16.5h2.25M3.75 3h-1.5m1.5 0h16.5m0 0h1.5m-1.5 0v11.25A2.25 2.25 0 0118 16.5h-2.25m-7.5 0h7.5m-7.5 0l-1 3m8.5-3l1 3m0 0l.5 1.5m-.5-1.5h-9.5m0 0l-.5 1.5M9 11.25v1.5M12 9v3.75m3-6v6'],
            ]],
            ['key' => 'customers', 'label' => 'Customers', 'items' => [
                ['customers.index', 'Customers', 'M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z'],
                ['conversations.index', 'Chat history', 'M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.86 9.86 0 01-4-.8L3 21l1.8-3.6A8 8 0 013 12c0-4.418 4.03-8 9-8s9 3.582 9 8z'],
            ]],
            ['key' => 'marketing', 'label' => 'Marketing', 'icon' => 'M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z', 'items' => [
                ['ads.index', 'Meta ads', 'M10.34 15.84c-.688-.06-1.386-.09-2.09-.09H7.5a4.5 4.5 0 110-9h.75c.704 0 1.402-.03 2.09-.09m0 9.18c.253.962.584 1.892.985 2.783.247.55.06 1.21-.463 1.511l-.657.38c-.551.318-1.26.117-1.527-.461a20.845 20.845 0 01-1.44-4.282m3.102.069a18.03 18.03 0 01-.59-4.59c0-1.586.205-3.124.59-4.59m0 9.18a23.848 23.848 0 018.835 2.535M10.34 6.66a23.847 23.847 0 008.835-2.535m0 0A23.74 23.74 0 0018.795 3m.38 1.125a23.91 23.91 0 011.014 5.395m-1.014 8.855c-.118.38-.245.754-.38 1.125m.38-1.125a23.91 23.91 0 001.014-5.395m0-3.46c.495.413.811 1.035.811 1.73 0 .695-.316 1.317-.811 1.73m0-3.46a24.347 24.347 0 010 3.46'],
                ['offers.index', 'Offers', 'M21 11.25v8.25a1.5 1.5 0 01-1.5 1.5H5.25a1.5 1.5 0 01-1.5-1.5v-8.25M12 4.875A2.625 2.625 0 109.375 7.5H12m0-2.625V7.5m0-2.625A2.625 2.625 0 1114.625 7.5H12m0 0V21m-8.625-9.75h18c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125h-18c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z'],
                ['coupons.index', 'Coupons', 'M16.5 6v.75m0 3v.75m0 3v.75m0 3V18m-9-5.25h5.25M7.5 15h3M3.375 5.25c-.621 0-1.125.504-1.125 1.125v3.026a2.999 2.999 0 010 5.198v3.026c0 .621.504 1.125 1.125 1.125h17.25c.621 0 1.125-.504 1.125-1.125v-3.026a2.999 2.999 0 010-5.198V6.375c0-.621-.504-1.125-1.125-1.125H3.375z'],
                ['notifications.index', 'Notifications', 'M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0'],
                ['sms.index', 'SMS', 'M10.5 1.5H8.25A2.25 2.25 0 006 3.75v16.5a2.25 2.25 0 002.25 2.25h7.5A2.25 2.25 0 0018 20.25V3.75a2.25 2.25 0 00-2.25-2.25H13.5m-3 0V3h3V1.5m-3 0h3m-3 18.75h3'],
                ['landing.index', 'Landing pages', 'M3 8.25V18a2.25 2.25 0 002.25 2.25h13.5A2.25 2.25 0 0021 18V8.25m-18 0V6a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 6v2.25m-18 0h18M5.25 6h.008v.008H5.25V6zM7.5 6h.008v.008H7.5V6zm2.25 0h.008v.008H9.75V6z'],
                ['segments.index', 'Customer groups', 'M18 18.72a9.094 9.094 0 003.741-.479 3 3 0 00-4.682-2.72m.94 3.198l.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0112 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 016 18.719m12 0a5.971 5.971 0 00-.941-3.197m0 0A5.995 5.995 0 0012 12.75a5.995 5.995 0 00-5.058 2.772m0 0a3 3 0 00-4.681 2.72 8.986 8.986 0 003.74.477m.94-3.197a5.971 5.971 0 00-.94 3.197M15 6.75a3 3 0 11-6 0 3 3 0 016 0zm6 3a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0zm-13.5 0a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0z'],
            ]],
            ['key' => 'store', 'label' => 'Online store', 'icon' => 'M13.5 21v-7.5a.75.75 0 01.75-.75h3a.75.75 0 01.75.75V21m-4.5 0H2.36m11.14 0H18m0 0h3.64m-1.39 0V9.349M3.75 21V9.349m0 0a3.001 3.001 0 003.75-.615A2.993 2.993 0 009.75 9.75c.896 0 1.7-.393 2.25-1.016a2.993 2.993 0 002.25 1.016c.896 0 1.7-.393 2.25-1.015a3.001 3.001 0 003.75.614m-16.5 0a3.004 3.004 0 01-.621-4.72l1.189-1.19A1.5 1.5 0 015.378 3h13.243a1.5 1.5 0 011.06.44l1.19 1.189a3 3 0 01-.621 4.72M6.75 18h3.75a.75.75 0 00.75-.75V13.5a.75.75 0 00-.75-.75H6.75a.75.75 0 00-.75.75v3.75c0 .414.336.75.75.75z', 'items' => [
                ['appearance', 'Appearance', 'M9.53 16.122a3 3 0 00-5.78 1.128 2.25 2.25 0 01-2.4 2.245 4.5 4.5 0 008.4-2.245c0-.399-.078-.78-.22-1.128zm0 0a15.998 15.998 0 003.388-1.62m-5.043-.025a15.994 15.994 0 011.622-3.395m3.42 3.42a15.995 15.995 0 004.764-4.648l3.876-5.814a1.151 1.151 0 00-1.597-1.597L14.146 6.32a15.996 15.996 0 00-4.649 4.763m3.42 3.42a6.776 6.776 0 00-3.42-3.42'],
                ['appearance.text-size', 'Text size', 'M3.75 18.75l4.5-12 4.5 12M5.25 14.75h6M14.25 18.75l3-8 3 8M15.2 16.25h4.1'],
                ['appearance.side-pop', 'Side pop-up', 'M3 4.5h18v15H3v-15zM8.25 4.5v15M12 9h5.25M12 12.75h5.25'],
                ['menu', 'Menu', 'M3.75 12h16.5m-16.5 3.75h16.5M3.75 19.5h16.5M5.625 4.5h12.75a1.875 1.875 0 010 3.75H5.625a1.875 1.875 0 010-3.75z'],
                ['pages', 'Pages', 'M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z'],
                ['guides.index', 'Buying guides', 'M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18a8.967 8.967 0 00-6 2.292m0-14.25v14.25'],
            ]],
            ['key' => 'purchasing', 'label' => 'Buying & costs', 'items' => [
                ['purchase-orders.index', 'Purchase orders', 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
                ['restock.index', 'Restock list', 'M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z'],
                ['suppliers.index', 'Suppliers', 'M8.25 18.75a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 01-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 00-3.213-9.193 2.056 2.056 0 00-1.58-.86H14.25M16.5 18.75h-2.25m0-11.177v-.958c0-.568-.422-1.048-.987-1.106a48.554 48.554 0 00-10.026 0 1.106 1.106 0 00-.987 1.106v7.635m12-6.677v6.677m0 4.5v-4.5m0 0h-12'],
                ['expenses.index', 'Expenses', 'M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 00-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 01-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 003 15h-.75M15 10.5a3 3 0 11-6 0 3 3 0 016 0zm3 0h.008v.008H18V10.5zm-12 0h.008v.008H6V10.5z'],
            ]],
            // One door to everything set once and rarely touched (2026-12-05):
            // the Settings page lists them as cards. It stays lit on any of them.
            ['key' => 'settings', 'label' => null, 'items' => [
                ['settings.hub', 'Settings', 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z', ['settings', 'system-config', 'users', 'api-tokens', 'knowledge', 'meta', 'profile']],
            ]],
        ];
    }

    /**
     * The cards on the Settings page (2026-12-05): everything that is set up
     * once and then left alone, moved off the sidebar so the sidebar is the
     * day-to-day work. [route, title, one line on what it holds, icon]. Each
     * card shows only to someone who may open it.
     *
     * @return array<int, array{route: string, title: string, blurb: string, icon: string, url: string}>
     */
    public static function settingsCards(?User $user): array
    {
        $cards = [
            ['settings', 'Store settings', 'Name, phone, address, shipping charges and email sending.', 'M13.5 21v-7.5a.75.75 0 01.75-.75h3a.75.75 0 01.75.75V21m-4.5 0H2.36m11.14 0H18m0 0h3.64m-1.39 0V9.349M3.75 21V9.349m0 0a3.001 3.001 0 003.75-.615A2.993 2.993 0 009.75 9.75c.896 0 1.7-.393 2.25-1.016a2.993 2.993 0 002.25 1.016c.896 0 1.7-.393 2.25-1.015a3.001 3.001 0 003.75.614m-16.5 0a3.004 3.004 0 01-.621-4.72l1.189-1.19A1.5 1.5 0 015.378 3h13.243a1.5 1.5 0 011.06.44l1.19 1.189a3 3 0 01-.621 4.72M6.75 18h3.75a.75.75 0 00.75-.75V13.5a.75.75 0 00-.75-.75H6.75a.75.75 0 00-.75.75v3.75c0 .414.336.75.75.75z'],
            ['system-config.integrations', 'Integrations', 'Steadfast, BDCourier, SMS gateway, Google login and product feeds.', 'M13.19 8.688a4.5 4.5 0 011.242 7.244l-4.5 4.5a4.5 4.5 0 01-6.364-6.364l1.757-1.757m13.35-.622l1.757-1.757a4.5 4.5 0 00-6.364-6.364l-4.5 4.5a4.5 4.5 0 001.242 7.244'],
            ['system-config.whatsapp', 'WhatsApp', 'Order messages on WhatsApp, templates, delivery receipts and replies.', 'M8.625 12a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H8.25m4.125 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H12m4.125 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0h-.375M21 12c0 4.556-4.03 8.25-9 8.25a9.764 9.764 0 01-2.555-.337A5.972 5.972 0 015.41 20.97a5.969 5.969 0 01-.474-.065 4.48 4.48 0 00.978-2.025c.09-.457-.133-.901-.467-1.226C3.93 16.178 3 14.189 3 12c0-4.556 4.03-8.25 9-8.25s9 3.694 9 8.25z'],
            ['meta.index', 'Meta catalogue', 'Facebook and Instagram product catalogue sync.', 'M6.5 8.5c1.5-3 4-3 5.5 0s4 3 5.5 0M3 12a9 9 0 1018 0 9 9 0 00-18 0z'],
            ['meta.tracking', 'Meta Pixel & tracking', 'Pixel, Conversions API and what Meta received.', 'M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z'],
            ['system-config.index', 'System config', 'Site address, SEO, Google tags and the chat assistant.', 'M10.5 6h9.75M10.5 6a1.5 1.5 0 11-3 0m3 0a1.5 1.5 0 10-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-9.75 0h9.75'],
            ['system-config.history', 'History, backups & audit', 'Every settings change, who made it, and restore points.', 'M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z'],
            ['knowledge.index', 'Knowledge', 'What the chat assistant knows about the shop.', 'M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18a8.967 8.967 0 00-6 2.292m0-14.25v14.25'],
            ['users.index', 'Staff & roles', 'Who can sign in, and what each role can open.', 'M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z'],
            ['api-tokens', 'Claude connector', 'Let Claude read and manage the shop for you.', 'M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09z'],
            ['profile', 'My profile', 'Your name, email, password and two-step sign-in.', 'M17.982 18.725A7.488 7.488 0 0012 15.75a7.488 7.488 0 00-5.982 2.975m11.963 0a9 9 0 10-11.963 0m11.963 0A8.966 8.966 0 0112 21a8.966 8.966 0 01-5.982-2.275M15 9.75a3 3 0 11-6 0 3 3 0 016 0z'],
        ];

        return collect($cards)
            ->filter(fn ($c) => static::allowed($user, $c[0]) && \Illuminate\Support\Facades\Route::has('admin.'.$c[0]))
            ->map(fn ($c) => ['route' => $c[0], 'title' => $c[1], 'blurb' => $c[2], 'icon' => $c[3], 'url' => route('admin.'.$c[0])])
            ->values()->all();
    }

    /** Only the sections and links this person may open. */
    public static function visibleGroups(?User $user): array
    {
        return collect(static::groups())
            ->map(function (array $g) use ($user) {
                $g['items'] = array_values(array_filter($g['items'], fn ($i) => static::allowed($user, $i[0])));

                return $g;
            })
            ->filter(fn ($g) => $g['items'] !== [])
            ->values()->all();
    }

    /** Pages only an administrator may open, whatever their section allows. */
    public const ADMIN_ONLY = ['orders.held'];

    public static function allowed(?User $user, string $route): bool
    {
        if (in_array($route, self::ADMIN_ONLY, true) && ! $user?->isAdmin()) {
            return false;
        }

        return (bool) $user?->canAccess(Str::before($route, '.'));
    }

    /**
     * Pages that are not in the sidebar but are worth finding by name.
     * [route, label, where, keywords]
     */
    protected const PAGES = [
        ['orders.create', 'New order', 'Orders', 'manual phone order add create'],
        ['orders.cards', 'Print thank-you cards', 'Orders', 'card print parcel insert qr'],
        ['orders.card-templates', 'Thank-you card text & quotes', 'Orders', 'quotes care facebook website card'],
        ['orders.labels', 'Shipping labels', 'Orders', 'label print courier sticker'],
        ['abandoned.anonymous', 'Carts with no contact details', 'Orders', 'abandoned anonymous insight'],
        ['products.create', 'New product', 'Products', 'add create item'],
        ['products.import', 'Import products', 'Products', 'csv upload bulk'],
        ['products.export', 'Export products', 'Products', 'csv download'],
        ['products.size-chart', 'Size chart', 'Products', 'ring bangle size guide'],
        ['reviews.import', 'Import reviews', 'Products', 'csv upload'],
        ['customers.blocked', 'Blocked numbers', 'Customers', 'block ban fake fraud phone'],
        ['customers.wallets', 'Wallets', 'Customers', 'store credit balance money'],
        ['customers.outreach.templates', 'Message templates', 'Customers', 'whatsapp sms promotional promo message template campaign'],
        ['customers.occasions', 'Birthdays & anniversaries', 'Customers', 'occasion dates'],
        ['customers.import', 'Import customers', 'Customers', 'csv upload'],
        ['guides.create', 'New buying guide', 'Online store', 'blog article seo guide write google'],
        ['messages', 'Contact messages', 'Customers', 'inbox contact form email'],
        ['offers.spin-report', 'Spin wheel report', 'Marketing', 'spin win prizes discount report'],
        ['ads.analysis', 'Meta ads analysis', 'Marketing', 'facebook ads analysis audience age gender region placement funnel creative fatigue hook roas cost per purchase cancellations campaign ad set date range'],
        ['meta.connection', 'Meta connection', 'Marketing', 'facebook login oauth token connect authorize'],
        ['meta.index', 'Meta catalogue', 'Marketing', 'facebook instagram catalog products sync'],
        ['meta.tracking', 'Meta Pixel & tracking', 'Marketing', 'facebook pixel capi conversions events'],
        ['settings', 'Store settings', 'Settings', 'store name phone address email shipping'],
        ['system-config.index', 'System Config', 'Settings', 'configuration env app url seo ai google'],
        ['users.index', 'Staff & roles', 'Settings', 'users staff manager admin login access'],
        ['api-tokens', 'Claude connector', 'Settings', 'claude mcp token api connector'],
        ['knowledge.index', 'Knowledge', 'Settings', 'assistant ai knowledge base answers faq'],
        ['profile', 'My profile', 'Settings', 'password email name account two-step sign-in security'],
        ['system-config.integrations', 'Integrations', 'Settings', 'steadfast courier sms google whatsapp feed api keys'],
        ['system-config.whatsapp', 'WhatsApp', 'Settings', 'whatsapp cloud api business messages templates replies order updates'],
        ['system-config.backups', 'Backups', 'Settings', 'restore backup'],
        ['system-config.history', 'Settings history', 'Settings', 'versions changes undo'],
        ['system-config.audit', 'Audit log', 'Settings', 'who changed log'],
    ];

    /**
     * Settings inside pages: [route, label, where, keywords, anchor, appearance tab].
     * The anchor is the card's id where the page has one (Offers opens it), else
     * the heading's own words, which the page scrolls to and lights up.
     */
    protected const SETTINGS = [
        ['ads.index', 'Ad guards (auto-pause rules)', 'Meta ads', 'facebook meta ads guards rules stop loss auto pause automation too dear', 'guards', null],
        ['ads.index', 'Ad changes and undo', 'Meta ads', 'facebook meta ads log history undo changes budget paused', 'log', null],
        ['settings', 'Store settings', 'Settings', 'store name currency phone address email contact', 'find=Store settings', null],
        ['settings', 'Email (SMTP)', 'Settings', 'mail smtp email sending', 'find=Email (SMTP)', null],
        ['appearance', 'Branding & logo', 'Appearance', 'logo colours colors brand favicon', 'find=Branding', 'branding'],
        ['appearance', 'Button colours', 'Appearance', 'button colour color gradient solid text font orange buy now cart badge', 'find=Button colours', 'branding'],
        ['appearance', 'Product page: what opens first', 'Appearance', 'product page tab description reviews first default open', 'find=Product page: what opens first', 'branding'],
        ['appearance', 'Changing product photos', 'Appearance', 'product thumbnail photo image second change speed slider fast slow', 'find=Changing product photos', 'branding'],
        ['appearance', 'Fonts', 'Appearance', 'font typeface heading body', 'find=Fonts', 'branding'],
        ['appearance', 'Announcement top bar', 'Appearance', 'announcement ticker top bar message', 'find=Announcement top bar', 'branding'],
        ['appearance', 'Pinned message', 'Appearance', 'pinned bar banner countdown', 'find=Pinned message', 'branding'],
        ['appearance', 'Registered-customer offer bar', 'Appearance', 'member bar register offer', 'find=Registered-customer offer bar', 'branding'],
        ['appearance', 'Floating contact buttons', 'Appearance', 'whatsapp messenger call button', 'find=Floating contact buttons', 'branding'],
        ['appearance', 'Recent purchase pop-ups', 'Appearance', 'social proof someone purchased popup notification sales', 'find=Recent purchase pop-ups', 'branding'],
        ['appearance', 'Marketing & tracking', 'Appearance', 'pixel google analytics gtag tracking code', 'find=Marketing & tracking', 'branding'],
        ['menu', 'Floating buttons', 'Menu', 'floating sticky bag cart loved heart menu button hamburger', 'find=Floating buttons', null],
        ['appearance.side-pop', 'New arrivals pop-up', 'Side pop-up', 'popup pop up side panel drawer deal message picture', null, null],
        ['appearance.text-size', 'Font size', 'Text size', 'font size text bigger smaller larger mobile phone auto adjust fit buy now add to cart button title heading price', null, null],
        ['appearance.text-size', 'Font for each page', 'Text size', 'font family typeface per page product shop homepage checkout', null, null],
        ['appearance', 'Footer', 'Appearance', 'footer social links about copyright', 'find=Footer', 'branding'],
        ['appearance', 'Product page points', 'Appearance', 'product page bullet points pdp', 'find=Product page points', 'branding'],
        ['appearance', 'Product page care instructions', 'Appearance', 'care instructions product page', 'find=Product page care instructions', 'branding'],
        ['appearance', 'Promises under the buy buttons', 'Appearance', 'cash on delivery 3 days return exchange quality promises product page', 'find=Promises under the buy buttons', 'branding'],
        ['appearance', 'Trust badges', 'Appearance', 'trust badges icons guarantee', 'find=Trust badges', 'branding'],
        ['appearance', 'Homepage sections', 'Appearance', 'homepage builder hero sections order slides', null, 'homepage'],
        ['appearance', 'The cart\'s bag gets heavier', 'Appearance', 'cart bag heavy weight ojon full animation items', 'find=The cart\'s bag gets heavier', 'homepage'],
        ['appearance', 'Conversion features', 'Appearance', 'sticky buy bar low stock urgency recently viewed exit intent', 'find=Conversion features', 'homepage'],
        ['appearance', 'Animated characters', 'Appearance', 'mascot girl character animation checkout bag thank you party dancing confetti gift 50 taka coin long browsing phones only', 'find=Animated characters', 'homepage'],
        ['appearance', 'What the mascot says, and how often', 'Appearance', 'mascot girl speech lines talk say teach her per page per product category gap seconds times visit small talk best seller tap rope', 'find=What she says, and how often', 'homepage'],
        ['appearance', 'Gift orders', 'Appearance', 'gift message wrap', 'find=Gift orders', 'homepage'],
        ['appearance', 'Discover page', 'Appearance', 'discover tiles', 'find=Discover page', 'homepage'],
        ['appearance', 'Storefront filters', 'Appearance', 'filters price colour material', 'find=Storefront filters', 'filters'],
        ['offers.index', 'Reward ladder', 'Offers', 'ladder rungs add more save more free gift tiers', 'ladder', null],
        ['offers.index', 'Spin & win wheel', 'Offers', 'spin wheel prizes slices', 'spin-wheel', null],
        ['offers.index', 'Last-chance offer at checkout', 'Offers', 'exit intent leave popup save offer stay', 'exit-offer', null],
        ['offers.index', 'Register-for-discount offer', 'Offers', 'register sign up discount member', 'register-offer', null],
        ['offers.index', 'Loyalty & points', 'Offers', 'points loyalty rewards earn redeem', 'loyalty', null],
        ['offers.index', 'Birthday & anniversary messages', 'Offers', 'birthday anniversary occasion sms', 'occasions', null],
        ['notifications.index', 'Send a web push', 'Notifications', 'push notification broadcast', 'find=Send a web push', null],
        ['notifications.index', 'Win-back automation', 'Notifications', 'win back inactive customers', 'find=Win-back automation', null],
        ['notifications.index', 'Review requests after delivery', 'Notifications', 'review request sms after delivery', 'find=Post-delivery review requests', null],
        ['notifications.index', 'Abandoned-cart SMS', 'Notifications', 'abandoned cart sms reminder recovery', 'find=Abandoned-cart SMS', null],
        ['notifications.index', 'Product announcements', 'Notifications', 'new product announcement push', 'find=Product announcements', null],
        ['notifications.index', 'Automated order push', 'Notifications', 'order status push', 'find=Automated order push', null],
        ['system-config.integrations', 'Steadfast Courier', 'Integrations', 'steadfast courier api key booking', 'find=Steadfast Courier', null],
        ['system-config.integrations', 'BDCourier COD risk check', 'Integrations', 'bdcourier fraud cod risk check', 'find=BDCourier', null],
        ['system-config.integrations', 'SMS gateway (KhudeBarta)', 'Integrations', 'sms gateway khudebarta api', 'find=KhudeBarta SMS', null],
        ['system-config.integrations', 'Google login', 'Integrations', 'google sign in oauth', 'find=Google login', null],
        ['system-config.integrations', 'SMS templates', 'Integrations', 'sms text template order received', 'find=SMS templates', null],
        ['system-config.integrations', 'WhatsApp message', 'Integrations', 'whatsapp message template', 'find=WhatsApp message', null],
        ['system-config.whatsapp', 'WhatsApp order messages', 'WhatsApp', 'whatsapp order received shipped automatic', 'find=Automatic order messages', null],
        ['system-config.whatsapp', 'WhatsApp webhook', 'WhatsApp', 'whatsapp webhook verify token callback', 'find=Webhook', null],
        ['system-config.whatsapp', 'WhatsApp test message', 'WhatsApp', 'whatsapp test hello world', 'find=Send a test message', null],
        ['system-config.integrations', 'Send a test SMS', 'Integrations', 'test sms', 'find=Send a test SMS', null],
        ['orders.held', 'Fake order check: parcels and success rate', 'Orders', 'held hold fake spam approve reject bdcourier courier check screening fraud threshold', 'order-check', null],
        ['orders.held', 'Rejected orders: make one live again', 'Orders', 'rejected reject restore undo bring back live again recover cancelled fake order', 'rejected-orders', null],
        ['system-config.integrations', 'Meta product catalog feed', 'Integrations', 'facebook catalogue feed csv', 'find=Meta product catalog feed', null],
        ['system-config.integrations', 'Google Shopping feed', 'Integrations', 'google merchant shopping feed', 'find=Google Shopping feed', null],
        ['profile', 'Two-step sign-in', 'My profile', 'two step factor 2fa authenticator app code backup codes sign in login security phone otp', 'two-step', null],
    ];

    /**
     * Everything the search can find, for this person.
     *
     * @return array<int, array{label: string, where: string, url: string, keywords: string, kind: string, tab: ?string}>
     */
    public static function searchIndex(?User $user): array
    {
        $out = [];
        $add = function (string $route, string $label, string $where, string $keywords, string $kind, ?string $anchor = null, ?string $tab = null) use (&$out, $user) {
            if (! static::allowed($user, $route) || ! \Illuminate\Support\Facades\Route::has('admin.'.$route)) {
                return;
            }
            $url = route('admin.'.$route);
            if ($anchor !== null) {
                $url .= '#'.(str_starts_with($anchor, 'find=') ? 'find='.rawurlencode(substr($anchor, 5)) : $anchor);
            }
            $out[] = compact('label', 'where', 'url', 'keywords', 'kind', 'tab');
        };

        foreach (static::groups() as $g) {
            foreach ($g['items'] as [$route, $label]) {
                $add($route, $label, $g['label'] ?? 'Home', '', 'page');
            }
        }
        foreach (static::PAGES as [$route, $label, $where, $keywords]) {
            $add($route, $label, $where, $keywords, 'page');
        }
        foreach (static::SETTINGS as [$route, $label, $where, $keywords, $anchor, $tab]) {
            $add($route, $label, $where, $keywords, 'setting', $anchor, $tab);
        }

        // Each collection's and category's own shopper filters live on its
        // edit page, so the search lists one entry per page ("filters premium"
        // lands on Premium Collections' card).
        $own = [
            ['collections.edit', \App\Models\Collection::class, 'Collections'],
            ['categories.edit', \App\Models\Category::class, 'Categories'],
        ];
        foreach ($own as [$route, $model, $where]) {
            if (! static::allowed($user, $route) || ! \Illuminate\Support\Facades\Route::has('admin.'.$route)) {
                continue;
            }
            foreach ($model::orderBy('name')->get() as $row) {
                $out[] = [
                    'label' => 'Shopper filters · '.$row->name,
                    'where' => $where,
                    'url' => route('admin.'.$route, $row).'#find='.rawurlencode('Shopper filters'),
                    'keywords' => 'filter filters sidebar facets refine '.Str::lower($row->name),
                    'kind' => 'setting',
                    'tab' => null,
                ];
            }
        }

        return $out;
    }
}
