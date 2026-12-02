<?php

return [
    'campaign_max_contacts' => (int) env('CALLFORCE_CAMPAIGN_MAX_CONTACTS', 5000),
    'default_org_concurrency' => (int) env('CALLFORCE_DEFAULT_ORG_CONCURRENCY', 5),
    'finance_report_email' => env('CALLFORCE_FINANCE_REPORT_EMAIL', 'finance-ops@callforce-demo.local'),
    'credit_value_cents' => 1, // 1 credit = $0.01 USD (100 credits = $1.00)
    'stripe' => [
        'key' => env('STRIPE_KEY', ''),
        'secret' => env('STRIPE_SECRET', ''),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET', ''),
    ],
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:5173'),
];

