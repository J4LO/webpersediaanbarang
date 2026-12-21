<?php

return [
    'aging_days' => (int) env('INVENTORY_AGING_DAYS', 90),
    'aging_enabled' => filter_var(env('INVENTORY_AGING_ENABLED', true), FILTER_VALIDATE_BOOL),
    'timezone' => env('INVENTORY_TIMEZONE', 'Asia/Jakarta'),
];
