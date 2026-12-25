<?php

return [
    // Server-Sent Events: seconds one stream request is held open (0 = answer once, the client then polls). Keep < PHP max_execution_time.
    'sse_seconds' => (int) env('IMS_SSE_SECONDS', 25),
    // Streams held at the same time on this server; more browsers simply poll every 25 s. Keep well below PHP-FPM pm.max_children (Herd: 5).
    'sse_max' => (int) env('IMS_SSE_MAX', 2),
    'sse_interval' => (int) env('IMS_SSE_INTERVAL', 2),

    // Retention for `ims:notifications:prune` (days).
    'keep_read_days' => 45,
    'keep_unread_days' => 180,

    // A slot counts as "almost full" at this many free seats or fewer (scan, looks 14 days ahead).
    'low_seats' => 2,
];
