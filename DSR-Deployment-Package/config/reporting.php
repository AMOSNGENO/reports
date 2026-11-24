<?php

return [
    'daily_workbook_recipients' => array_values(array_filter(array_map('trim', explode(',', (string) env('DSR_REPORT_EMAILS', ''))))),
];
