<?php

return [
    'exp_time' => (int) env('JWT_TOKEN_EXP_TIME', 900),
    'algorithm' => env('JWT_ALGO', 'RS256'),
    'service_token_sub' => env('JWT_SERVICE_TOKEN_SUB', 'token-service'),
    'service_token_exp_time' => (int) env('JWT_SERVICE_TOKEN_EXP_TIME', 300),
];
