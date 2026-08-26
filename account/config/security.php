<?php

return [
    'login_rate_limit' => [
        'account_attempt_limit' => env('LOGIN_ACCOUNT_ATTEMPT_LIMIT', 5),
        'account_attempt_window' => env('LOGIN_ACCOUNT_ATTEMPT_WINDOW', 900), // 秒，15 分鐘
        'ip_attempt_limit' => env('LOGIN_IP_ATTEMPT_LIMIT', 50),
        'ip_attempt_window' => env('LOGIN_IP_ATTEMPT_WINDOW', 3600), // 秒，1 小時
        'account_lock_duration' => env('LOGIN_ACCOUNT_LOCK_DURATION', 900), // 秒，15 分鐘
    ],
    'register_rate_limit' => [
        'ip_usage_limit' => env('REGISER_IP_USAGE_LIMIT', 50),
        'rate_window' => env('REGISER_RATE_WINDOW', 3600),
    ],
    'bcrypt_cost' => env('BCRYPT_COST', 12),
];
