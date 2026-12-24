<?php

return [

    /*
    | The 25 administrative districts of Sri Lanka (NFR-12),
    | each with an approximate centre point [latitude, longitude]
    | used for sample data and for centring the map (C09).
    | District names: array_keys(config('dmeas.districts'))
    */
    'districts' => [
        'Ampara' => [7.2975, 81.6820],
        'Anuradhapura' => [8.3114, 80.4037],
        'Badulla' => [6.9934, 81.0550],
        'Batticaloa' => [7.7310, 81.6747],
        'Colombo' => [6.9271, 79.8612],
        'Galle' => [6.0535, 80.2210],
        'Gampaha' => [7.0873, 80.0144],
        'Hambantota' => [6.1241, 81.1185],
        'Jaffna' => [9.6615, 80.0255],
        'Kalutara' => [6.5854, 79.9607],
        'Kandy' => [7.2906, 80.6337],
        'Kegalle' => [7.2513, 80.3464],
        'Kilinochchi' => [9.3803, 80.3770],
        'Kurunegala' => [7.4863, 80.3647],
        'Mannar' => [8.9810, 79.9044],
        'Matale' => [7.4675, 80.6234],
        'Matara' => [5.9549, 80.5550],
        'Monaragala' => [6.8728, 81.3507],
        'Mullaitivu' => [9.2671, 80.8142],
        'Nuwara Eliya' => [6.9497, 80.7891],
        'Polonnaruwa' => [7.9403, 81.0188],
        'Puttalam' => [8.0362, 79.8283],
        'Ratnapura' => [6.6828, 80.3992],
        'Trincomalee' => [8.5874, 81.2152],
        'Vavuniya' => [8.7514, 80.4971],
    ],

    /*
    | Evidence uploads (FR-14, FR-15, NFR-06).
    */
    'uploads' => [
        'max_files' => 5,
        'max_size_kb' => 20480,
        'mimes' => ['jpg', 'jpeg', 'png', 'mp4'],
    ],

    /*
    | Fallback alert radius when a disaster type has none (FR-21).
    */
    'default_alert_radius_km' => 5,

    /*
    | Civilian dashboard: how far from home to look for verified incidents,
    | and how far to look for the nearest shelter and hospital.
    */
    'civilian_radius_km' => 10,
    'nearest_help_max_km' => 50,

    // A device position less accurate than this (in metres) is "rough": the report must also name a road or landmark.
    'rough_location_m' => 500,

    // Possible duplicates (FR-19): same disaster type, this close, reported within this many hours.
    'duplicate_radius_km' => 3,
    'duplicate_window_hours' => 72,

    // Where a verified incident goes when its disaster type has no routing rules (FR-31), so it is never lost.
    'fallback_department' => 'DMC',

    /*
    | Alerts (C05, C06). Email is never sent to addresses ending like this: ".test" is reserved and
    | can never receive mail, so the 70 seeded demo civilians would only fill the group Gmail with
    | bounce messages. They still get the alert in the app and by (simulated) SMS.
    */
    // Browser push (FR-30): a device may only be registered at one of these push services.
    'push' => [
        'services' => [
            'fcm.googleapis.com',        // Chrome, Opera, Samsung Internet
            'push.services.mozilla.com', // Firefox
            'notify.windows.com',        // Edge
            'push.apple.com',            // Safari
        ],
    ],

    'alerts' => [
        'no_email_endings' => ['.test'],
    ],

    /*
    | Emergency numbers on the civilian dashboard (tap to call on a phone).
    | Checked in December 2026.
    */
    'hotlines' => [
        ['number' => '119', 'name' => 'Police emergency'],
        ['number' => '110', 'name' => 'Fire and rescue'],
        ['number' => '1990', 'name' => 'Suwa Seriya ambulance'],
        ['number' => '117', 'name' => 'Disaster Management Centre'],
    ],

    /*
    | Incident history and reports (C12). A PDF holds at most this many incidents (about 50 pages):
    | DomPDF builds the whole file in memory, and 500 rows take about 3 seconds and 110 MB. The CSV
    | has no limit, because it is written a few hundred rows at a time.
    */
    'history' => [
        'per_page' => 25,
        'pdf_max_rows' => 500,
    ],

];
