<?php

declare(strict_types=1);

return [
    // check-in opens N hours before departure, closes M minutes before
    'open_hours' => env('CHECKIN_OPEN_HOURS', 24),
    'close_minutes' => env('CHECKIN_CLOSE_MINUTES', 60),

    // infant link: INF pax check in attached to this adult pax type on the booking
    'infant_adult_type' => 'ADT',
];
