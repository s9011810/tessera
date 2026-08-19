<?php

return [
    'jwt' => [
        'exp_time' => env('JWT_TOKEN_EXP_TIME', 900),
        'algorithm' => env('JWT_ALGO', 'RS256'),
        'key_id' => env('JWT_KEY_ID', 'key-2026-08'),
    ]
];
