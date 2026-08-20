<?php

return [
    'exp_time' => env('JWT_TOKEN_EXP_TIME', 900),
    'algorithm' => env('JWT_ALGO', 'RS256'),
];
