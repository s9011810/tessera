<?php

return [
    'expires_in_days' => (int) env('REFRESH_TOKEN_EXPIRES_IN_DAYS', 7),
    'reuse_grace_period_seconds' => (int) env('REFRESH_TOKEN_REUSE_GRACE_PERIOD_SECONDS', 10),
    'family_cap_expires_in_days' => (int) env('REFRESH_TOKEN_FAMILY_CAP_EXPIRES_IN_DAYS', 14),
    'cleanup_retention_days' => (int) env('REFRESH_TOKEN_CLEANUP_RETENTION_DAYS', 14),
];
