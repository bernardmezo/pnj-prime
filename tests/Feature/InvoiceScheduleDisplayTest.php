<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Pengajuan;
use Illuminate\Support\Collection;
use Tests\TestCase;

class InvoiceScheduleDisplayTest extends TestCase
{
    public function test_invoice_views_display_utc_timestamps_as_jakarta_time(): void
    {
        $request = new Pengajuan(['tipe' => 'ruangan']);
        $request->setRelation('buyer', null);
        $invoice = new Invoice(['status' => 'issued', 'invoice_number' => 'INV-TEST', 'issued_at' => '2026-12-04 17:30:00', 'due_at' => '2026-12-04 18:00:00']);
        $invoice->setRelation('pengajuan', $request);
        $invoice->setRelation('lines', new Collection);
        $invoice->setRelation('issuer', null);
        $invoice->setRelation('order', null);
        foreach (['invoices.show', 'invoices.print'] as $view) {
            $html = view($view, ['invoice' => $invoice])->render();
            $this->assertStringContainsString('05 December 2026 00:30 WIB', $html);
            $this->assertStringContainsString('05 December 2026 01:00 WIB', $html);
        }
    }

    public function test_invoice_views_show_invoice_snapshot_not_current_rescheduled_rental(): void
    {
        $request = new Pengajuan(['tipe' => 'ruangan', 'rental_start' => '2030-02-01 09:00', 'rental_end' => '2030-02-01 12:00']);
        $request->setRelation('buyer', null);
        $invoice = new Invoice(['status' => 'issued', 'invoice_number' => 'INV-TEST', 'request_snapshot' => ['rental_start' => '2030-01-01 09:00', 'rental_end' => '2030-01-01 12:00']]);
        $invoice->setRelation('pengajuan', $request);
        $invoice->setRelation('lines', new Collection);
        $invoice->setRelation('issuer', null);
        $invoice->setRelation('order', null);
        foreach (['invoices.show', 'invoices.print'] as $view) {
            $html = view($view, ['invoice' => $invoice])->render();
            $this->assertStringContainsString('2030-01-01 09:00', $html);
            $this->assertStringNotContainsString('2030-02-01 09:00', $html);
        }
    }
}
