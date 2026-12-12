<?php

/*
 * WhatsApp Cloud API (Meta) — sending order updates from the shop's own
 * WhatsApp Business number, and receiving delivery receipts and replies.
 *
 * The credentials live in the admin (Settings → WhatsApp), stored under the
 * `whatsapp` setting; nothing here is secret. Every message the shop starts is
 * a template Meta approved beforehand, and Meta bills each delivered one
 * (utility ≈ $0.0037 to a Bangladeshi number, Oct 2026 rate card).
 */
return [
    // Graph API version for the WhatsApp calls. Overridable in the admin.
    'graph_version' => env('WHATSAPP_GRAPH_VERSION', 'v24.0'),

    'graph_url' => env('WHATSAPP_GRAPH_URL', 'https://graph.facebook.com'),

    // Seconds. A Graph call that hangs must not hold the queue worker.
    'connect_timeout' => 5,
    'timeout' => 15,

    // Language every template is created and sent in.
    'language' => 'en',

    /*
     * The templates the shop sends. `name` is the template's name at Meta
     * (lower case and underscores); the owner can point a key at a template
     * of her own instead in the admin. `body` uses Meta's {{1}}, {{2}} …
     * placeholders, filled in the order of `params`. {store} is replaced with
     * the store's name when the template is submitted to Meta.
     *
     * Meta's rules the wording follows: utility templates must be about an
     * order the customer placed, with nothing promotional in them (a "shop
     * now" button would make Meta bill them as marketing, ~20× the price), and
     * a body may neither start nor end with a placeholder.
     *
     * Meta never changes an approved template in place for us, so a change is
     * a new name (…_v2, …_v3). `previous` is the version Meta already
     * approved: it keeps being sent until the new one is approved, then the
     * new one takes over by itself. Each button is a URL button whose last
     * part is per order (`param`), so `path` is the address before it.
     */
    'templates' => [
        'order_received' => [
            'label' => 'Order received',
            'name' => 'noychoy_order_received_v2',
            'category' => 'UTILITY',
            'body' => 'Hi {{1}}, thank you for your {store} order {{2}}. We have received it: {{3}} item(s), total Tk {{4}}. You can follow your order with the button below.',
            'params' => ['name', 'order', 'qty', 'total'],
            'buttons' => [
                ['text' => 'Track order', 'path' => '/t', 'param' => 'track_ref'],
            ],
            'previous' => [
                'name' => 'noychoy_order_received',
                'body' => 'Hi {{1}}, thank you for your {store} order {{2}}. We have received it: {{3}} item(s), total Tk {{4}}. Our team will call you shortly to confirm it.',
            ],
            'example' => ['name' => 'Rahima', 'order' => 'NC-10245', 'qty' => '2', 'total' => '1,850', 'track_ref' => 'NC-10245-3f9a1c2b7d4e6a80'],
        ],
        'order_shipped' => [
            'label' => 'Order shipped',
            'name' => 'noychoy_order_shipped_v2',
            'category' => 'UTILITY',
            'body' => 'Hi {{1}}, your {store} order {{2}} is on its way with Steadfast Courier. Tracking code: {{3}}. You can follow your parcel with the button below.',
            'params' => ['name', 'order', 'tracking'],
            'buttons' => [
                ['text' => 'Track order', 'path' => '/t', 'param' => 'track_ref'],
            ],
            'previous' => [
                'name' => 'noychoy_order_shipped',
                'body' => 'Hi {{1}}, your {store} order {{2}} is on its way with Steadfast Courier. Tracking code: {{3}}. Thank you for shopping with us.',
            ],
            'example' => ['name' => 'Rahima', 'order' => 'NC-10245', 'tracking' => 'SFR1234567890', 'track_ref' => 'NC-10245-3f9a1c2b7d4e6a80'],
        ],
    ],
];
