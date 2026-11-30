<?php

return [
    /*
    |--------------------------------------------------------------------------
    | EcomSolveBD API
    |--------------------------------------------------------------------------
    */
    'api_base' => rtrim((string) env('ECOMSOLVEBD_API_BASE', 'https://api.ecomsolvebd.com'), '/'),

    /** Tracking public key from Integrations → Laravel (x-merchant-key). */
    'merchant_key' => (string) env('ECOMSOLVEBD_MERCHANT_KEY', ''),

    /** HMAC secret from Integrations → Laravel connect (server-side). */
    'webhook_secret' => (string) env('ECOMSOLVEBD_WEBHOOK_SECRET', ''),

    /** Optional GA4 Measurement ID for Blade gtag base install. */
    'ga4_measurement_id' => (string) env('ECOMSOLVEBD_GA4_MEASUREMENT_ID', ''),

    /** Deploy env header for staging API dual-DB routing (optional). */
    'deploy_env' => (string) env('ECOMSOLVEBD_DEPLOY_ENV', ''),

    /*
    |--------------------------------------------------------------------------
    | First-party tracking (Woo / Shopify / ESB parity)
    |--------------------------------------------------------------------------
    | Auto: same-origin POST /ecomsolvebd/collect until DNS is verified, then
    | custom subdomain CNAME → collect.ecomsolvebd.com.
    | Dashboard Integrations → Laravel can verify DNS; package syncs settings.
    */
    'first_party' => [
        /** auto | custom */
        'mode' => (string) env('ECOMSOLVEBD_FIRST_PARTY_MODE', 'auto'),
        'subdomain_label' => (string) env('ECOMSOLVEBD_TRACKING_SUBDOMAIN_LABEL', 'tracking'),
        'hostname' => (string) env('ECOMSOLVEBD_TRACKING_HOSTNAME', ''),
        'hostname_verified' => filter_var(
            env('ECOMSOLVEBD_TRACKING_HOSTNAME_VERIFIED', false),
            FILTER_VALIDATE_BOOLEAN
        ),
        /** Pull mode/hostname/verified from SaaS (x-merchant-key). */
        'sync_from_saas' => filter_var(env('ECOMSOLVEBD_FIRST_PARTY_SYNC', true), FILTER_VALIDATE_BOOLEAN),
        'sync_ttl_seconds' => (int) env('ECOMSOLVEBD_FIRST_PARTY_SYNC_TTL', 60),
    ],

    /**
     * Order event class names your app dispatches. Defaults are placeholders —
     * map to your domain events (e.g. App\Events\OrderPlaced).
     */
    'order_created_events' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('ECOMSOLVEBD_ORDER_CREATED_EVENTS', '')),
    ))),

    /** Eloquent model used by SaaS → Laravel status push. */
    'order_model' => (string) env('ECOMSOLVEBD_ORDER_MODEL', 'App\\Models\\Order'),

    /** Column that stores the merchant-visible order number (e.g. ORD-…). */
    'order_number_column' => (string) env('ECOMSOLVEBD_ORDER_NUMBER_COLUMN', 'order_number'),

    /*
    |--------------------------------------------------------------------------
    | SaaS Dashboard → Laravel Create Order (v1.0.9+)
    |--------------------------------------------------------------------------
    | POST /ecomsolvebd/order-create (HMAC). Map logical fields → your Order columns.
    | Set a column to "" to skip. Only fillable/forceFill attributes are written.
    */
    'order_create' => [
        /*
         | v1.0.14+: when your latest order number is numeric (e.g. 1132), a Dashboard-created
         | order gets the next one (1133) instead of "ESB-L-…", and EcomSolveBD shows #1133.
         | Non-numeric numbering (e.g. "ORD-…") keeps the ESB-L key. Set false to always keep it.
         */
        'sequential_number' => filter_var(env('ECOMSOLVEBD_ORDER_CREATE_SEQUENTIAL', true), FILTER_VALIDATE_BOOLEAN),
        /*
         | v1.0.18+: the next number follows your latest one's pattern (SR02 → SR03, INV-0099 → INV-0100).
         | Prefix set → only PREFIX+digits numbers count; the first is number_start (default PREFIX01).
         | Your own checkout can share the sequence: EcomSolveBD\LaravelTracker\OrderNumberSequence::next().
         */
        'number_prefix' => (string) env('ECOMSOLVEBD_ORDER_NUMBER_PREFIX', ''),
        'number_start' => (string) env('ECOMSOLVEBD_ORDER_NUMBER_START', ''),
        'columns' => [
            'customer_name' => (string) env('ECOMSOLVEBD_ORDER_COL_NAME', 'customer_name'),
            'customer_phone' => (string) env('ECOMSOLVEBD_ORDER_COL_PHONE', 'customer_phone'),
            'customer_email' => (string) env('ECOMSOLVEBD_ORDER_COL_EMAIL', 'customer_email'),
            'district' => (string) env('ECOMSOLVEBD_ORDER_COL_DISTRICT', 'district'),
            'upazila' => (string) env('ECOMSOLVEBD_ORDER_COL_UPAZILA', 'upazila'),
            'address' => (string) env('ECOMSOLVEBD_ORDER_COL_ADDRESS', 'address'),
            'notes' => (string) env('ECOMSOLVEBD_ORDER_COL_NOTES', 'notes'),
            'currency' => (string) env('ECOMSOLVEBD_ORDER_COL_CURRENCY', 'currency'),
            'subtotal' => (string) env('ECOMSOLVEBD_ORDER_COL_SUBTOTAL', 'subtotal'),
            'shipping_total' => (string) env('ECOMSOLVEBD_ORDER_COL_SHIPPING', 'shipping_total'),
            'total' => (string) env('ECOMSOLVEBD_ORDER_COL_TOTAL', 'total'),
            'status' => (string) env('ECOMSOLVEBD_ORDER_COL_STATUS', 'status'),
            'product_title' => (string) env('ECOMSOLVEBD_ORDER_COL_PRODUCT', 'product_title'),
            'sku' => (string) env('ECOMSOLVEBD_ORDER_COL_SKU', 'sku'),
            'quantity' => (string) env('ECOMSOLVEBD_ORDER_COL_QTY', 'quantity'),
            'unit_price' => (string) env('ECOMSOLVEBD_ORDER_COL_UNIT_PRICE', 'unit_price'),
            'items_json' => (string) env('ECOMSOLVEBD_ORDER_COL_ITEMS_JSON', 'items_json'),
            'source' => (string) env('ECOMSOLVEBD_ORDER_COL_SOURCE', 'source'),
            'status_changed_by' => (string) env('ECOMSOLVEBD_ORDER_COL_STATUS_BY', 'status_changed_by'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Funnel auto-bind (browser → SaaS collect) — v1.0.8+
    |--------------------------------------------------------------------------
    | Auto ON by default for view_item / cart / begin_checkout heuristics.
    | Manual window.esbTrack(...) always available. Form fields: use
    | window.esbBindCheckoutForm('#form') or data-esb-track=\"phone_number_added\".
    */
    'funnel' => [
        'auto' => filter_var(env('ECOMSOLVEBD_FUNNEL_AUTO', true), FILTER_VALIDATE_BOOLEAN),
        'product_selector' => (string) env(
            'ECOMSOLVEBD_FUNNEL_PRODUCT_SELECTOR',
            '[data-esb-product],[data-product-id],.product-card'
        ),
        'add_to_cart_selector' => (string) env(
            'ECOMSOLVEBD_FUNNEL_ADD_SELECTOR',
            '[data-esb-add-to-cart],button.add-to-cart,.add-to-cart,[name="add-to-cart"]'
        ),
        'remove_from_cart_selector' => (string) env(
            'ECOMSOLVEBD_FUNNEL_REMOVE_SELECTOR',
            '[data-esb-remove-from-cart],.remove-from-cart,.cart-remove'
        ),
        'cart_path_contains' => (string) env('ECOMSOLVEBD_FUNNEL_CART_PATH', '/cart'),
        'checkout_path_contains' => (string) env('ECOMSOLVEBD_FUNNEL_CHECKOUT_PATH', '/checkout'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin → SaaS status outbound (v1.0.8+)
    |--------------------------------------------------------------------------
    | When Order status changes in Laravel admin, HMAC POST to SaaS.
    | Skips when status_changed_by = EcomSolveBD (inbound loop guard).
    */
    'status_outbound' => [
        'enabled' => filter_var(env('ECOMSOLVEBD_STATUS_OUTBOUND', true), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    |--------------------------------------------------------------------------
    | Product feeds (Woo /feed/*.xml parity)
    |--------------------------------------------------------------------------
    | Public URLs (auto-registered by the package):
    |   /feed/products.xml  — EcomSolveBD catalog sync
    |   /feed/facebook.xml  — Meta Commerce Manager
    |   /feed/tiktok.xml    — TikTok catalog (RSS/XML + sku_id)
    |   /feed/google.xml    — Google Merchant Center
    |
    | Cost fields are NOT emitted (Woo parity). SaaS preserves buying/packaging/
    | extra cost columns when syncing from products.xml.
    */
    'feeds' => [
        'enabled' => filter_var(env('ECOMSOLVEBD_FEEDS_ENABLED', true), FILTER_VALIDATE_BOOLEAN),

        /** Optional custom ProductFeedProvider class FQCN. Empty = EloquentProductFeedProvider. */
        'provider' => (string) env('ECOMSOLVEBD_FEED_PROVIDER', ''),

        'currency' => strtoupper(substr((string) env('ECOMSOLVEBD_FEED_CURRENCY', 'BDT'), 0, 3)),
        'brand' => (string) env('ECOMSOLVEBD_FEED_BRAND', ''),
        'store_name' => (string) env('ECOMSOLVEBD_FEED_STORE_NAME', ''),

        'product_model' => (string) env('ECOMSOLVEBD_PRODUCT_MODEL', 'App\\Models\\Product'),

        /**
         * Attribute / accessor map on the product model.
         * Demo shop (laravel-ecommerce-bd): name, final_price, thumbnail_url, stock, slug, brand.
         */
        'columns' => [
            'id' => (string) env('ECOMSOLVEBD_FEED_COL_ID', 'id'),
            'title' => (string) env('ECOMSOLVEBD_FEED_COL_TITLE', 'name'),
            'price' => (string) env('ECOMSOLVEBD_FEED_COL_PRICE', 'final_price'),
            'sku' => (string) env('ECOMSOLVEBD_FEED_COL_SKU', 'sku'),
            'image' => (string) env('ECOMSOLVEBD_FEED_COL_IMAGE', 'thumbnail_url'),
            'stock_qty' => (string) env('ECOMSOLVEBD_FEED_COL_STOCK', 'stock'),
            'in_stock' => (string) env('ECOMSOLVEBD_FEED_COL_IN_STOCK', ''),
            'slug' => (string) env('ECOMSOLVEBD_FEED_COL_SLUG', 'slug'),
            'brand' => (string) env('ECOMSOLVEBD_FEED_COL_BRAND', 'brand'),
            'category' => (string) env('ECOMSOLVEBD_FEED_COL_CATEGORY', ''),
        ],

        /** Only include rows where active_column = active_value (empty column = no filter). */
        'active_column' => (string) env('ECOMSOLVEBD_FEED_ACTIVE_COLUMN', 'is_active'),
        'active_value' => filter_var(env('ECOMSOLVEBD_FEED_ACTIVE_VALUE', true), FILTER_VALIDATE_BOOLEAN),

        /** Optional status column + allow-list (in addition to active_column). */
        'status_column' => (string) env('ECOMSOLVEBD_FEED_STATUS_COLUMN', ''),
        'published_statuses' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('ECOMSOLVEBD_FEED_PUBLISHED_STATUSES', 'published,active')),
        ))),

        /** BelongsTo / BelongsToMany relation name for category labels. */
        'category_relation' => (string) env('ECOMSOLVEBD_FEED_CATEGORY_RELATION', 'category'),
        'category_name_column' => (string) env('ECOMSOLVEBD_FEED_CATEGORY_NAME', 'name'),

        /** Product PDP path — placeholders: {slug}, {id} */
        'product_url_pattern' => (string) env('ECOMSOLVEBD_FEED_PRODUCT_URL', '/product/{slug}'),

        /**
         * Variation expand (Woo-like). Empty relation = parent rows only (safe default).
         * When relation exists, each child becomes a feed row; parent skipped if children present.
         */
        'variations' => [
            'relation' => (string) env('ECOMSOLVEBD_FEED_VARIATIONS_RELATION', ''),
            'id_column' => (string) env('ECOMSOLVEBD_FEED_VARIANT_ID', 'id'),
            'title_column' => (string) env('ECOMSOLVEBD_FEED_VARIANT_TITLE', 'name'),
            'price_column' => (string) env('ECOMSOLVEBD_FEED_VARIANT_PRICE', 'price'),
            'sku_column' => (string) env('ECOMSOLVEBD_FEED_VARIANT_SKU', 'sku'),
            'image_column' => (string) env('ECOMSOLVEBD_FEED_VARIANT_IMAGE', ''),
            'stock_column' => (string) env('ECOMSOLVEBD_FEED_VARIANT_STOCK', 'stock'),
            'title_suffix' => filter_var(env('ECOMSOLVEBD_FEED_VARIANT_TITLE_SUFFIX', true), FILTER_VALIDATE_BOOLEAN),
        ],
    ],
];
