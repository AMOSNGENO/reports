<?php

return [
    'company' => 'Tricom Technologies',
    'timezone' => 'Africa/Nairobi',
    'branches' => [
        'BOU' => 30000,
        'VIL' => 60000,
        'CHE' => 30000,
        'CHS' => 30000,
        'JEE' => 30000,
        'IKI' => 15000,
        'KWA' => 15000,
        'MOM' => 30000,
        'NAK' => 30000,
        'eCOM' => 30000,
    ],
    // Full names a report may use instead of the branch code. Matching ignores case,
    // spaces and punctuation, so "Kwa Maiko" and "KWAMAIKO" both match "Kwamaiko".
    'branch_aliases' => [
        'BOU' => ['Boundless'],
        'VIL' => ['Village Market', 'Village', 'Vill'],
        'CHE' => ['Chester'],
        'JEE' => ['Jeevan'],
        'IKI' => ['Ikinu'],
        'KWA' => ['Kwamaiko'],
        'MOM' => ['Mombasa'],
        'NAK' => ['Nakuru'],
    ],
];
