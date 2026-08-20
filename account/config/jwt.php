<?php


return [
    'jwks_url' => env('JWT_JWKS_URL', 'http://token:8000/api/.well-known/jwks.json'),
    'expected_service_token_sub' => env('JWT_EXPECTED_SERVICE_TOKEN_SUB', 'token-service'),
    'expected_service_token_aud' => env('JWT_EXPECTED_SERVICE_TOKEN_AUD', 'account-service'),
];
