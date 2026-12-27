<?php

return [
    'timezone' => env('FAMILY_TIMEZONE', 'Europe/Vienna'),
    'reminder_time' => env('FAMILY_REMINDER_TIME', '08:00'),
    'open_registration' => (bool) env('FAMILY_OPEN_REGISTRATION', false),

    // Komma-getrennte Adressen eines Reverse Proxys, der HTTPS beendet
    'trusted_proxies' => array_filter(explode(',', (string) env('TRUSTED_PROXIES', ''))),

    'invitation_days' => 14,
    'birthday_reminder_days' => 7,

    'uploads' => [
        'max_kilobytes' => 20 * 1024,
        'max_megapixels' => 50,
        'max_edge' => 2560,
        'photos_per_message' => 6,
    ],

    // Nur echte Push-Dienste der Browserhersteller. Verhindert, dass über eine
    // gefälschte Subscription beliebige Adressen vom Server aufgerufen werden.
    'push_hosts' => [
        'fcm.googleapis.com',
        'push.services.mozilla.com',
        'notify.windows.com',
        'push.apple.com',
    ],
];
