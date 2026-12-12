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
     * order the customer placed, with nothing promotional in them, and a body
     * may neither start nor end with a placeholder.
     */
    'templates' => [
        'order_received' => [
            'label' => 'Order received',
            'name' => 'noychoy_order_received',
            'category' => 'UTILITY',
            'body' => 'Hi {{1}}, thank you for your {store} order {{2}}. We have received it: {{3}} item(s), total Tk {{4}}. Our team will call you shortly to confirm it.',
            'params' => ['name', 'order', 'qty', 'total'],
            'example' => ['Rahima', 'NC-10245', '2', '1,850'],
        ],
        'order_shipped' => [
            'label' => 'Order shipped',
            'name' => 'noychoy_order_shipped',
            'category' => 'UTILITY',
            'body' => 'Hi {{1}}, your {store} order {{2}} is on its way with Steadfast Courier. Tracking code: {{3}}. Thank you for shopping with us.',
            'params' => ['name', 'order', 'tracking'],
            'example' => ['Rahima', 'NC-10245', 'SFR1234567890'],
        ],
    ],
];
