<?php

return [
    'operator' => env('PANGAEVENTS_LEGAL_NAME'),
    'address' => env('PANGAEVENTS_LEGAL_ADDRESS'),
    'registration_number' => env('PANGAEVENTS_REGISTRATION_NUMBER'),
    'privacy_email' => env('PANGAEVENTS_PRIVACY_EMAIL'),
    'effective_date' => env('PANGAEVENTS_LEGAL_EFFECTIVE_DATE'),
    'hosting_locations' => env('PANGAEVENTS_DATA_LOCATIONS'),
    'retention' => [
        'en' => env('PANGAEVENTS_RETENTION_EN'),
        'sw' => env('PANGAEVENTS_RETENTION_SW'),
    ],
    'commercial_terms' => [
        'en' => env('PANGAEVENTS_COMMERCIAL_TERMS_EN'),
        'sw' => env('PANGAEVENTS_COMMERCIAL_TERMS_SW'),
    ],
];