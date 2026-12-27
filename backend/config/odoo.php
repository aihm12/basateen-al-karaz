<?php

return [
    'url' => env('ODOO_URL'),
    'database' => env('ODOO_DATABASE'),
    'key' => env('ODOO_API_KEY'),
    'company_id' => (int) env('ODOO_COMPANY_ID', 0),
    'warehouse_id' => (int) env('ODOO_WAREHOUSE_ID', 0),
    'branch_id' => (int) env('ODOO_BRANCH_ID', 0),
    'send_quotes' => env('ODOO_SEND_QUOTES', false) === true,
    'partner_id' => (int) env('ODOO_QUOTE_PARTNER_ID', 0),
    'quote_user_id' => (int) env('ODOO_QUOTE_USER_ID', 0),
    'partner_name' => trim((string) env('ODOO_QUOTE_PARTNER_NAME', '')),
    'kg_categories' => array_filter(array_map('intval', explode(',', (string) env('ODOO_KG_CATEGORIES', '')))),
    'new_after' => (int) env('ODOO_NEW_AFTER', 0),
    'delivery_product_id' => (int) env('ODOO_DELIVERY_PRODUCT_ID', 0),
    'scheduled_sync' => env('ODOO_SCHEDULED_SYNC', false) === true,
    'rotate_keys' => env('ODOO_ROTATE_KEYS', false) === true,
    'key_store' => env('ODOO_KEY_STORE', 'default'),
    'bootstrap_key' => env('ODOO_BOOTSTRAP_KEY'),
];
