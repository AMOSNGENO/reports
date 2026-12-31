<?php

return [
    'daily_workbook_recipients' => array_values(array_filter(array_map('trim', explode(',', (string) env('DSR_REPORT_EMAILS', ''))))),
    // Copied (CC) on the daily workbook email.
    'daily_workbook_cc' => array_values(array_filter(array_map('trim', explode(',', (string) env('DSR_REPORT_CC', ''))))),
];
