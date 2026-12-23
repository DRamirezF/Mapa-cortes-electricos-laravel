<?php

return [
    'tile_url' => env('MAP_TILE_URL', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
    'attribution' => env('MAP_ATTRIBUTION', '&copy; OpenStreetMap'),
    'tile_key' => env('MAP_TILE_KEY'),
    'poll_interval' => (int) env('MAP_POLL_INTERVAL', 30),
    // Valencia, Venezuela (sede de la empresa): centro inicial del mapa.
    'default_lat' => (float) env('MAP_DEFAULT_LAT', 10.1620),
    'default_lng' => (float) env('MAP_DEFAULT_LNG', -68.0077),
    'default_zoom' => (int) env('MAP_DEFAULT_ZOOM', 12),

    // Public map API (M06): bbox validation caps, row cap, cache TTL and
    // per-minute request limit.
    'max_results' => (int) env('MAP_MAX_RESULTS', 500),
    'max_bbox_area' => (float) env('MAP_MAX_BBOX_AREA', 4.0),
    'max_bbox_span' => (float) env('MAP_MAX_BBOX_SPAN', 2.0),
    'cache_ttl' => (int) env('MAP_CACHE_TTL', 10),
    'throttle_per_minute' => (int) env('MAP_THROTTLE_PER_MINUTE', 60),
];
