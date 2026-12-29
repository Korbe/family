<?php

return [
    'timezone' => env('FAMILY_TIMEZONE', 'Europe/Vienna'),
    'reminder_time' => env('FAMILY_REMINDER_TIME', '08:00'),
    'open_registration' => (bool) env('FAMILY_OPEN_REGISTRATION', false),

    // Komma-getrennte Adressen eines Reverse Proxys, der HTTPS beendet
    'trusted_proxies' => array_filter(explode(',', (string) env('TRUSTED_PROXIES', ''))),

    'invitation_days' => 14,
    // Gruppenlinks gelten für beliebig viele Personen, deshalb nur kurz.
    'shared_invitation_hours' => 24,
    'birthday_reminder_days' => 7,
    // Ungeöffnete Fotos und Videos zum einmal Ansehen verschwinden nach so vielen Tagen.
    'view_once_days' => 14,

    'uploads' => [
        'max_kilobytes' => 20 * 1024,
        'max_megapixels' => 50,
        'max_edge' => 2560,
        'photos_per_message' => 6,
        // Höchstens ein Video je Nachricht
        'max_video_kilobytes' => 100 * 1024,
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
