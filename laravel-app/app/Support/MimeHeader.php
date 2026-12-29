<?php

namespace App\Support;

/**
 * Some mail clients send attachment names and subjects as RFC 2047 "encoded words", e.g.
 * "=?UTF-8?B?SW52ZW50b3J5IFZhbHVhdGlvbl8yMDI2MTIyOF8yMjE5MDUucGRm?=" for
 * "Inventory Valuation_20261228_221905.pdf". Decode them so the extension and the
 * date in the name can be read.
 */
class MimeHeader
{
    public static function decode(?string $value): string
    {
        $value = trim((string) $value);
        if (!str_contains($value, '=?')) return $value;

        $decoded = function_exists('iconv_mime_decode')
            ? @iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8')
            : false;
        if ($decoded === false || $decoded === '') $decoded = mb_decode_mimeheader($value);

        return trim($decoded) !== '' ? trim($decoded) : $value;
    }
}
