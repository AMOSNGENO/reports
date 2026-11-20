<?php

use Webklex\PHPIMAP\IMAP;

return [
    'default' => 'company_reporting',
    'accounts' => [
        'company_reporting' => [
            'host' => env('IMAP_HOST', ''),
            'port' => (int) env('IMAP_PORT', 993),
            'protocol' => 'imap',
            'encryption' => env('IMAP_ENCRYPTION', 'ssl'),
            'validate_cert' => env('IMAP_VALIDATE_CERT', true),
            'username' => env('IMAP_USERNAME', env('REPORTING_MAILBOX', 'auto@tricom.co.ke')),
            'password' => env('IMAP_PASSWORD', ''),
            'authentication' => null,
            'timeout' => 30,
        ],
    ],
    'options' => [
        'fetch' => IMAP::FT_PEEK,
        'fetch_sequence' => IMAP::ST_UID,
        'fetch_body' => true,
        'fetch_attachment' => true,
        'soft_fail' => false,
        'message_key' => 'uid',
        'fetch_flags' => true,
        'sequence' => IMAP::ST_UID,
        'options' => [
            'delimiter' => '/',
            'fetch_order' => 'asc',
        ],
    ],
    'folder' => env('IMAP_FOLDER', 'INBOX'),
    'max_attachment_mb' => (int) env('IMAP_MAX_ATTACHMENT_MB', 25),
    'max_messages_per_run' => (int) env('IMAP_MAX_MESSAGES_PER_RUN', 100),
];
