<?php

declare(strict_types=1);

namespace Tests\Unit;

use Database\Seeders\DemoProofDocument;
use Database\Seeders\DummyKatalogTransaksiSeeder;
use PHPUnit\Framework\TestCase;

class DemoProofDocumentTest extends TestCase
{
    public function test_seeder_remains_disabled_before_any_database_or_storage_access(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Seeder disabled');

        (new DummyKatalogTransaksiSeeder)->run();
    }

    public function test_document_is_a_parseable_pdf_with_a_visible_simulation_label(): void
    {
        $pdf = DemoProofDocument::contents();

        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringContainsString('DEMO - BUKAN BUKTI PEMBAYARAN', $pdf);
        $this->assertSame(1, preg_match('/startxref\s+(\d+)\s+%%EOF/', $pdf, $match));
        $this->assertSame('xref', substr($pdf, (int) $match[1], 4));
    }
}
