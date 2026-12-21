<?php

return [
    'tile_url' => env('MAP_TILE_URL', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
    'attribution' => env('MAP_ATTRIBUTION', '&copy; OpenStreetMap'),
    'tile_key' => env('MAP_TILE_KEY'),
    'poll_interval' => (int) env('MAP_POLL_INTERVAL', 30),
    'default_lat' => (float) env('MAP_DEFAULT_LAT', -34.6037),
    'default_lng' => (float) env('MAP_DEFAULT_LNG', -58.3816),
    'default_zoom' => (int) env('MAP_DEFAULT_ZOOM', 12),
];
