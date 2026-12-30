<?php

/*
| Watching and running it large (docs/operations/large-setup.md). All of it is
| about the server, so it is set in .env and never by a shop.
*/

return [
    // Opens /up/deep?key=... for a watching program. Empty: that address does not exist.
    'monitor_key' => env('MONITOR_KEY'),
    // Faults are also sent here as {"text": "..."}: a channel of Slack, Teams or similar.
    'alert_url' => env('ALERT_URL'),
    // More than one app server: work of the clock runs on one of them, and the System check looks whether they share what they must.
    'several_servers' => (bool) env('SEVERAL_SERVERS', false),

    // A copy of the database that is only read (a replica). Hosted: per database server, in config/database.php.
    'read_host' => env('DB_READ_HOST'),
    'read_port' => env('DB_READ_PORT'),
    // Older than this many seconds: the reports read from the main database.
    'read_max_behind' => (int) env('DB_READ_MAX_BEHIND', 120),
    // Heavy screens that may read from the copy. Never a screen where somebody has to see what was saved a second ago.
    'read_copy' => ['reports.*', 'finance.reports.*', 'finance.gl.*'],
];
