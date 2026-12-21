<?php

return [
    'demo' => env('LOCAL_DEMO', false),
    'origins' => array_filter(array_map('trim', explode(',', env('EMBED_ALLOWED_ORIGINS', '')))),
    'site' => env('TURNSTILE_SITE_KEY'),
    'secret' => env('TURNSTILE_SECRET'),
];
