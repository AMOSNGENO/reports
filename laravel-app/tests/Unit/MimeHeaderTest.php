<?php

namespace Tests\Unit;

use App\Services\Reports\AttachmentIngestionService;
use App\Support\MimeHeader;
use PHPUnit\Framework\TestCase;

class MimeHeaderTest extends TestCase
{
    public function test_decodes_base64_encoded_attachment_name(): void
    {
        $this->assertSame(
            'Inventory Valuation_20261228_221905.pdf',
            MimeHeader::decode('=?UTF-8?B?SW52ZW50b3J5IFZhbHVhdGlvbl8yMDI2MTIyOF8yMjE5MDUucGRm?=')
        );
    }

    public function test_decodes_quoted_printable_name(): void
    {
        $this->assertSame('Sales Report.pdf', MimeHeader::decode('=?utf-8?Q?Sales_Report.pdf?='));
    }

    public function test_plain_names_are_unchanged(): void
    {
        $this->assertSame('DSR MOM.xlsx', MimeHeader::decode('DSR MOM.xlsx'));
        $this->assertSame('', MimeHeader::decode(null));
    }

    public function test_file_type_is_sniffed_when_name_has_no_extension(): void
    {
        $service = (new \ReflectionClass(AttachmentIngestionService::class))->newInstanceWithoutConstructor();
        $sniff = new \ReflectionMethod($service, 'sniffExtension');
        $dir = sys_get_temp_dir();
        $cases = ['pdf' => "%PDF-1.7\n", 'xlsx' => "PK\x03\x04rest", 'xls' => "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1rest"];
        foreach ($cases as $expected => $bytes) {
            $path = tempnam($dir, 'snf');
            file_put_contents($path, $bytes);
            $this->assertSame($expected, $sniff->invoke($service, $path));
            unlink($path);
        }
    }
}
