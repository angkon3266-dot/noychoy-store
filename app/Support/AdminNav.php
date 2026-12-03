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
    /** @return array<int, array{key: string, label: ?string, items: array<int, array{0: string, 1: string, 2: string}>}> */
    public static function groups(): array
    {
        return [
            ['key' => 'home', 'label' => null, 'items' => [
                ['dashboard', 'Dashboard', 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6'],
            ]],
            ['key' => 'orders', 'label' => 'Orders', 'items' => [
                ['orders.index', 'Orders', 'M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z'],
                ['abandoned.index', 'Abandoned carts', 'M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z'],
                ['recordings.index', 'Session recordings', 'M15.75 10.5l4.72-4.72a.75.75 0 011.28.53v11.38a.75.75 0 01-1.28.53l-4.72-4.72M4.5 18.75h9a2.25 2.25 0 002.25-2.25v-9a2.25 2.25 0 00-2.25-2.25h-9A2.25 2.25 0 002.25 7.5v9a2.25 2.25 0 002.25 2.25z'],
                ['reminders.index', 'Call reminders', 'M20.25 3.75v4.5m0-4.5h-4.5m4.5 0l-6 6m3 12c-8.284 0-15-6.716-15-15V4.5A2.25 2.25 0 014.5 2.25h1.372c.516 0 .966.351 1.091.852l1.106 4.423c.11.44-.054.902-.417 1.173l-1.293.97a1.062 1.062 0 00-.38 1.21 12.035 12.035 0 007.143 7.143c.441.162.928-.004 1.21-.38l.97-1.293a1.125 1.125 0 011.173-.417l4.423 1.106c.5.125.852.575.852 1.091V19.5a2.25 2.25 0 01-2.25 2.25h-2.25z'],
            ]],
            ['key' => 'products', 'label' => 'Products', 'items' => [
                ['products.index', 'Products', 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4'],
                ['categories.index', 'Categories', 'M2.25 12.75V12A2.25 2.25 0 014.5 9.75h15A2.25 2.25 0 0121.75 12v.75m-8.69-6.44l-2.12-2.12a1.5 1.5 0 00-1.061-.44H4.5A2.25 2.25 0 002.25 6v12a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18V9a2.25 2.25 0 00-2.25-2.25h-5.379a1.5 1.5 0 01-1.06-.44z'],
                ['collections.index', 'Collections', 'M3.75 6A2.25 2.25 0 016 3.75h2.25A2.25 2.25 0 0110.5 6v2.25a2.25 2.25 0 01-2.25 2.25H6A2.25 2.25 0 013.75 8.25V6zM13.5 6a2.25 2.25 0 012.25-2.25H18A2.25 2.25 0 0120.25 6v2.25A2.25 2.25 0 0118 10.5h-2.25A2.25 2.25 0 0113.5 8.25V6zM3.75 15.75A2.25 2.25 0 016 13.5h2.25a2.25 2.25 0 012.25 2.25V18A2.25 2.25 0 018.25 20.25H6A2.25 2.25 0 013.75 18v-2.25zM13.5 15.75a2.25 2.25 0 012.25-2.25H18a2.25 2.25 0 012.25 2.25V18A2.25 2.25 0 0118 20.25h-2.25A2.25 2.25 0 0113.5 18v-2.25z'],
                ['media.index', 'Media', 'M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 001.5-1.5V6a1.5 1.5 0 00-1.5-1.5H3.75A1.5 1.5 0 002.25 6v12a1.5 1.5 0 001.5 1.5zm10.5-11.25h.008v.008h-.008V8.25zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0z'],
                ['reviews.index', 'Reviews', 'M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.196-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z'],
            ]],
            ['key' => 'customers', 'label' => 'Customers', 'items' => [
                ['customers.index', 'Customers', 'M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z'],
                ['segments.index', 'Customer groups', 'M18 18.72a9.094 9.094 0 003.741-.479 3 3 0 00-4.682-2.72m.94 3.198l.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0112 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 016 18.719m12 0a5.971 5.971 0 00-.941-3.197m0 0A5.995 5.995 0 0012 12.75a5.995 5.995 0 00-5.058 2.772m0 0a3 3 0 00-4.681 2.72 8.986 8.986 0 003.74.477m.94-3.197a5.971 5.971 0 00-.94 3.197M15 6.75a3 3 0 11-6 0 3 3 0 016 0zm6 3a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0zm-13.5 0a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0z'],
                ['conversations.index', 'Chat history', 'M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.86 9.86 0 01-4-.8L3 21l1.8-3.6A8 8 0 013 12c0-4.418 4.03-8 9-8s9 3.582 9 8z'],
            ]],
            ['key' => 'marketing', 'label' => 'Marketing', 'items' => [
                ['offers.index', 'Offers', 'M21 11.25v8.25a1.5 1.5 0 01-1.5 1.5H5.25a1.5 1.5 0 01-1.5-1.5v-8.25M12 4.875A2.625 2.625 0 109.375 7.5H12m0-2.625V7.5m0-2.625A2.625 2.625 0 1114.625 7.5H12m0 0V21m-8.625-9.75h18c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125h-18c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z'],
                ['coupons.index', 'Coupons', 'M16.5 6v.75m0 3v.75m0 3v.75m0 3V18m-9-5.25h5.25M7.5 15h3M3.375 5.25c-.621 0-1.125.504-1.125 1.125v3.026a2.999 2.999 0 010 5.198v3.026c0 .621.504 1.125 1.125 1.125h17.25c.621 0 1.125-.504 1.125-1.125v-3.026a2.999 2.999 0 010-5.198V6.375c0-.621-.504-1.125-1.125-1.125H3.375z'],
                ['marketing.index', 'Marketing', 'M10.34 15.84c-.688-.06-1.386-.09-2.09-.09H7.5a4.5 4.5 0 110-9h.75c.704 0 1.402-.03 2.09-.09m0 9.18c.253.962.584 1.892.985 2.783.247.55.06 1.21-.463 1.511l-.657.38c-.551.318-1.26.117-1.527-.461a20.845 20.845 0 01-1.44-4.282m3.102.069a18.03 18.03 0 01-.59-4.59c0-1.586.205-3.124.59-4.59m0 9.18a23.848 23.848 0 018.835 2.535M10.34 6.66a23.847 23.847 0 008.835-2.535m0 0A23.74 23.74 0 0018.795 3m.38 1.125a23.91 23.91 0 011.014 5.395m-1.014 8.855c-.118.38-.245.754-.38 1.125m.38-1.125a23.91 23.91 0 001.014-5.395m0-3.46c.495.413.811 1.035.811 1.73 0 .695-.316 1.317-.811 1.73m0-3.46a24.347 24.347 0 010 3.46'],
                ['drips.index', 'Drip campaigns', 'M12 3v2.25m6.364.386l-1.591 1.591M21 12h-2.25m-.386 6.364l-1.591-1.591M12 18.75V21m-4.773-4.227l-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0z'],
                ['sms.index', 'SMS', 'M10.5 1.5H8.25A2.25 2.25 0 006 3.75v16.5a2.25 2.25 0 002.25 2.25h7.5A2.25 2.25 0 0018 20.25V3.75a2.25 2.25 0 00-2.25-2.25H13.5m-3 0V3h3V1.5m-3 0h3m-3 18.75h3'],
                ['notifications.index', 'Notifications', 'M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0'],
                ['landing.index', 'Landing pages', 'M3 8.25V18a2.25 2.25 0 002.25 2.25h13.5A2.25 2.25 0 0021 18V8.25m-18 0V6a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 6v2.25m-18 0h18M5.25 6h.008v.008H5.25V6zM7.5 6h.008v.008H7.5V6zm2.25 0h.008v.008H9.75V6z'],
            ]],
            ['key' => 'store', 'label' => 'Online store', 'items' => [
                ['appearance', 'Appearance', 'M9.53 16.122a3 3 0 00-5.78 1.128 2.25 2.25 0 01-2.4 2.245 4.5 4.5 0 008.4-2.245c0-.399-.078-.78-.22-1.128zm0 0a15.998 15.998 0 003.388-1.62m-5.043-.025a15.994 15.994 0 011.622-3.395m3.42 3.42a15.995 15.995 0 004.764-4.648l3.876-5.814a1.151 1.151 0 00-1.597-1.597L14.146 6.32a15.996 15.996 0 00-4.649 4.763m3.42 3.42a6.776 6.776 0 00-3.42-3.42'],
                ['menu', 'Menu', 'M3.75 12h16.5m-16.5 3.75h16.5M3.75 19.5h16.5M5.625 4.5h12.75a1.875 1.875 0 010 3.75H5.625a1.875 1.875 0 010-3.75z'],
                ['pages', 'Pages', 'M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z'],
                ['content-templates.index', 'Story templates', 'M3.75 3v11.25A2.25 2.25 0 006 16.5h2.25M3.75 3h-1.5m1.5 0h16.5m0 0h1.5m-1.5 0v11.25A2.25 2.25 0 0118 16.5h-2.25m-7.5 0h7.5m-7.5 0l-1 3m8.5-3l1 3m0 0l.5 1.5m-.5-1.5h-9.5m0 0l-.5 1.5M9 11.25v1.5M12 9v3.75m3-6v6'],
                ['knowledge.index', 'Knowledge', 'M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18a8.967 8.967 0 00-6 2.292m0-14.25v14.25'],
            ]],
            ['key' => 'purchasing', 'label' => 'Purchasing', 'items' => [
                ['suppliers.index', 'Suppliers', 'M8.25 18.75a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 01-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 00-3.213-9.193 2.056 2.056 0 00-1.58-.86H14.25M16.5 18.75h-2.25m0-11.177v-.958c0-.568-.422-1.048-.987-1.106a48.554 48.554 0 00-10.026 0 1.106 1.106 0 00-.987 1.106v7.635m12-6.677v6.677m0 4.5v-4.5m0 0h-12'],
                ['purchase-orders.index', 'Purchase orders', 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
                ['expenses.index', 'Expenses', 'M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 00-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 01-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 003 15h-.75M15 10.5a3 3 0 11-6 0 3 3 0 016 0zm3 0h.008v.008H18V10.5zm-12 0h.008v.008H6V10.5z'],
            ]],
            ['key' => 'settings', 'label' => 'Settings', 'items' => [
                ['settings', 'Settings', 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z'],
                ['system-config.index', 'System Config', 'M5.25 8.25h15m-16.5 7.5h15m-1.8-13.5l-3.9 19.5m-2.1-19.5l-3.9 19.5'],
                ['api-tokens', 'Claude connector', 'M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09zM18.259 8.715L18 9.75l-.259-1.035a3.375 3.375 0 00-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 002.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 002.456 2.456L21.75 6l-1.035.259a3.375 3.375 0 00-2.456 2.456z'],
                ['users.index', 'Staff & roles', 'M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z'],
                ['profile', 'My profile', 'M17.982 18.725A7.488 7.488 0 0012 15.75a7.488 7.488 0 00-5.982 2.975m11.963 0a9 9 0 10-11.963 0m11.963 0A8.966 8.966 0 0112 21a8.966 8.966 0 01-5.982-2.275M15 9.75a3 3 0 11-6 0 3 3 0 016 0z'],
            ]],
        ];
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

    public static function allowed(?User $user, string $route): bool
    {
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
        ['customers.occasions', 'Birthdays & anniversaries', 'Customers', 'occasion dates'],
        ['customers.import', 'Import customers', 'Customers', 'csv upload'],
        ['messages', 'Contact messages', 'Customers', 'inbox contact form email'],
        ['offers.spin-report', 'Spin wheel report', 'Marketing', 'spin win prizes discount report'],
        ['meta.index', 'Meta catalogue', 'Marketing', 'facebook instagram catalog products sync'],
        ['meta.tracking', 'Meta Pixel & tracking', 'Marketing', 'facebook pixel capi conversions events'],
        ['system-config.integrations', 'Integrations', 'Settings', 'steadfast courier sms google whatsapp feed api keys'],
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
        ['settings', 'Store settings', 'Settings', 'store name currency phone address email contact', 'find=Store settings', null],
        ['settings', 'Email (SMTP)', 'Settings', 'mail smtp email sending', 'find=Email (SMTP)', null],
        ['appearance', 'Branding & logo', 'Appearance', 'logo colours colors brand favicon', 'find=Branding', 'branding'],
        ['appearance', 'Fonts', 'Appearance', 'font typeface heading body', 'find=Fonts', 'branding'],
        ['appearance', 'Announcement top bar', 'Appearance', 'announcement ticker top bar message', 'find=Announcement top bar', 'branding'],
        ['appearance', 'Pinned message', 'Appearance', 'pinned bar banner countdown', 'find=Pinned message', 'branding'],
        ['appearance', 'Registered-customer offer bar', 'Appearance', 'member bar register offer', 'find=Registered-customer offer bar', 'branding'],
        ['appearance', 'Floating contact buttons', 'Appearance', 'whatsapp messenger call button', 'find=Floating contact buttons', 'branding'],
        ['appearance', 'Recent purchase pop-ups', 'Appearance', 'social proof someone purchased popup notification sales', 'find=Recent purchase pop-ups', 'branding'],
        ['appearance', 'Marketing & tracking', 'Appearance', 'pixel google analytics gtag tracking code', 'find=Marketing & tracking', 'branding'],
        ['appearance', 'Footer', 'Appearance', 'footer social links about copyright', 'find=Footer', 'branding'],
        ['appearance', 'Product page points', 'Appearance', 'product page bullet points pdp', 'find=Product page points', 'branding'],
        ['appearance', 'Product page care instructions', 'Appearance', 'care instructions product page', 'find=Product page care instructions', 'branding'],
        ['appearance', 'Trust badges', 'Appearance', 'trust badges icons guarantee', 'find=Trust badges', 'branding'],
        ['appearance', 'Homepage sections', 'Appearance', 'homepage builder hero sections order slides', null, 'homepage'],
        ['appearance', 'Conversion features', 'Appearance', 'sticky buy bar low stock urgency recently viewed exit intent', 'find=Conversion features', 'homepage'],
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
        ['system-config.integrations', 'Send a test SMS', 'Integrations', 'test sms', 'find=Send a test SMS', null],
        ['system-config.integrations', 'Meta product catalog feed', 'Integrations', 'facebook catalogue feed csv', 'find=Meta product catalog feed', null],
        ['system-config.integrations', 'Google Shopping feed', 'Integrations', 'google merchant shopping feed', 'find=Google Shopping feed', null],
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
