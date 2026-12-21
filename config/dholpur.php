<?php

return [

    'company_name' => env('COMPANY_NAME', 'BHOLE BABA MILK FOOD INDUSTRIES DHOLPUR PVT LTD'),

    // Vendors with no milk report in this many days are disabled automatically.
    'vendor_inactive_days' => (int) env('VENDOR_INACTIVE_DAYS', 7),

    'otp' => [
        'ttl_minutes' => (int) env('OTP_TTL_MINUTES', 10),
        'resend_cooldown_seconds' => (int) env('OTP_RESEND_COOLDOWN_SECONDS', 60),
        // After this many OTPs are sent, sending is locked for lockout_minutes.
        'max_sends' => (int) env('OTP_MAX_SENDS', 5),
        'lockout_minutes' => (int) env('OTP_LOCKOUT_MINUTES', 15),
        // Wrong codes allowed before the current OTP is invalidated.
        'max_failed_attempts' => (int) env('OTP_MAX_FAILED_ATTEMPTS', 5),
        // Demo accounts (DemoUsersSeeder) are never emailed. They sign in with
        // the fixed code only when APP_ENV=local.
        'demo_domain' => 'dholpurfresh.test',
        // Supervisors and vendors (mobile app) sign in with this code in every
        // environment and are never emailed. Empty = random emailed codes instead.
        'fixed_code' => env('OTP_FIXED_CODE'),
        // Queue connection for the code emails: "deferred" sends right after the
        // response; "database" needs `php artisan queue:work`.
        'mail_connection' => env('OTP_MAIL_CONNECTION', 'deferred'),
    ],

    'super_admin' => [
        'email' => env('SUPER_ADMIN_EMAIL'),
        'name' => env('SUPER_ADMIN_NAME', 'Super Admin'),
        'phone' => env('SUPER_ADMIN_PHONE', '0000000000'),
    ],

    // storage/logs/{year}/{month}/{date}/{module}.log
    'logs' => [
        'path' => env('APP_ENV') === 'testing' ? storage_path('framework/testing/logs') : storage_path('logs'),
        // Older days are deleted automatically (logs:prune, and when a new day starts).
        'keep_days' => (int) env('LOG_KEEP_DAYS', 10),
        // Requests and queries slower than this are also written to slow.log.
        'slow_request_ms' => (int) env('LOG_SLOW_REQUEST_MS', 2000),
        'slow_query_ms' => (int) env('LOG_SLOW_QUERY_MS', 500),
    ],

    'uploads' => [
        'disk' => env('UPLOADS_DISK', 'local'),
        'max_kb' => (int) env('UPLOAD_MAX_KB', 10240),
        // Most rows accepted by one Admin / Sub Admin / Vendor / Supervisor import.
        'import_max_rows' => (int) env('USER_IMPORT_MAX_ROWS', 1000),
    ],

    // Swagger UI at /docs/api. Always open when APP_ENV=local; elsewhere it
    // needs both "enabled" and a password.
    'api_docs' => [
        'enabled' => (bool) env('API_DOCS_ENABLED', false),
        'user' => env('API_DOCS_USER', 'docs'),
        'password' => env('API_DOCS_PASSWORD'),
    ],

];
