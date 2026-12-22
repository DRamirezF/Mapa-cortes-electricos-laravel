<?php

declare(strict_types=1);

return [
    'max_per_hour' => (int) env('OUTAGES_MAX_PER_HOUR', 5),
    'max_active' => (int) env('OUTAGES_MAX_ACTIVE', 3),
];
