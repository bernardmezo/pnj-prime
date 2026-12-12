<?php

namespace Tests\Feature\Console;

use App\Models\PaymentProof;
use App\Models\Pengajuan;
use App\Models\User;
use App\Notifications\ManualInvoiceReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ManualInvoiceDeadlineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['manual_deadlines.enabled' => true]);
    }

    public function test_cohort_is_marked_and_unmarked_invoices_are_never_processed(): void
    {
        Notification::fake();
        $buyer = User::factory()->create();
        $request = Pengajuan::create(['code' => 'COHORT-DEFAULT', 'buyer_id' => $buyer->id, 'tipe' => 'jasa', 'status' => 'Menunggu Pembayaran', 'total' => 1000]);
        $order = $request->order()->create(['order_number' => 'COHORT-DEFAULT', 'buyer_id' => $buyer->id, 'subtotal' => 1000, 'tax_amount' => 0, 'total' => 1000, 'status' => 'menunggu_pembayaran']);
        $invoice = $request->invoices()->create(['invoice_number' => 'COHORT-DEFAULT', 'order_id' => $order->id, 'issued_at' => now()->subDays(2), 'due_at' => now()->subDay(), 'subtotal' => 1000, 'tax_rate_snapshot' => 0, 'tax_amount' => 0, 'total' => 1000, 'status' => 'issued', 'bank_snapshot' => ['id' => 1]]);
        $this->assertFalse($invoice->fresh()->manual_deadline_cohort);
        $this->artisan('invoices:process-deadlines')->assertSuccessful();
        $this->assertSame('Menunggu Pembayaran', $request->fresh()->status);
        $this->assertSame('issued', $invoice->fresh()->status);
        Notification::assertNothingSent();
    }

    public function test_historical_invoice_is_never_processed(): void
    {
        Notification::fake();
        $buyer = User::factory()->create();
        $request = Pengajuan::create(['code' => 'HISTORICAL-DEADLINE', 'buyer_id' => $buyer->id, 'tipe' => 'jasa', 'status' => 'Menunggu Pembayaran', 'total' => 1000]);
        $order = $request->order()->create(['order_number' => 'HISTORICAL-DEADLINE', 'buyer_id' => $buyer->id, 'subtotal' => 1000, 'tax_amount' => 0, 'total' => 1000, 'status' => 'menunggu_pembayaran']);
        $invoice = $request->invoices()->create(['invoice_number' => 'HISTORICAL-DEADLINE', 'order_id' => $order->id, 'issued_at' => now()->subDays(2), 'due_at' => now()->subDay(), 'subtotal' => 1000, 'tax_rate_snapshot' => 0, 'tax_amount' => 0, 'total' => 1000, 'status' => 'issued', 'bank_snapshot' => ['id' => 1]]);
        $this->artisan('invoices:process-deadlines')->assertSuccessful();
        $this->assertSame('Menunggu Pembayaran', $request->fresh()->status);
        $this->assertSame('issued', $invoice->fresh()->status);
        Notification::assertNothingSent();
    }

    public function test_pending_proof_prevents_reminder_and_cancellation(): void
    {
        Notification::fake();
        $buyer = User::factory()->create();
        $request = Pengajuan::create(['code' => 'DEADLINE-PROOF', 'buyer_id' => $buyer->id, 'tipe' => 'jasa', 'status' => 'Menunggu Verifikasi Pembayaran', 'total' => 1000]);
        $order = $request->order()->create(['order_number' => 'DEADLINE-PROOF', 'buyer_id' => $buyer->id, 'subtotal' => 1000, 'tax_amount' => 0, 'total' => 1000, 'status' => 'menunggu_verifikasi']);
        $invoice = $request->invoices()->create(['invoice_number' => 'DEADLINE-PROOF', 'order_id' => $order->id, 'issued_at' => now(), 'due_at' => now()->addHour(), 'subtotal' => 1000, 'tax_rate_snapshot' => 0, 'tax_amount' => 0, 'total' => 1000, 'status' => 'issued', 'bank_snapshot' => ['id' => 1]]);
        $invoice->forceFill(['manual_deadline_cohort' => true])->save();
        PaymentProof::create(['order_id' => $order->id, 'file_path' => 'test', 'file_name' => 'test.pdf', 'mime_type' => 'application/pdf', 'verification_status' => 'pending']);
        $this->artisan('invoices:process-deadlines')->assertSuccessful();
        $this->travel(2)->hours();
        $this->artisan('invoices:process-deadlines')->assertSuccessful();
        $this->assertSame('Menunggu Verifikasi Pembayaran', $request->fresh()->status);
        $this->assertSame('issued', $invoice->fresh()->status);
        Notification::assertNotSentTo($buyer, ManualInvoiceReminder::class);
    }

    public function test_queued_reminder_is_suppressed_after_proof_is_uploaded(): void
    {
        $buyer = User::factory()->create();
        $request = Pengajuan::create(['code' => 'DEADLINE-STALE', 'buyer_id' => $buyer->id, 'tipe' => 'jasa', 'status' => 'Menunggu Pembayaran', 'total' => 1000]);
        $order = $request->order()->create(['order_number' => 'DEADLINE-STALE', 'buyer_id' => $buyer->id, 'subtotal' => 1000, 'tax_amount' => 0, 'total' => 1000, 'status' => 'menunggu_pembayaran']);
        $invoice = $request->invoices()->create(['invoice_number' => 'DEADLINE-STALE', 'order_id' => $order->id, 'issued_at' => now(), 'due_at' => now()->addHour(), 'subtotal' => 1000, 'tax_rate_snapshot' => 0, 'tax_amount' => 0, 'total' => 1000, 'status' => 'issued', 'bank_snapshot' => ['id' => 1]]);
        $reminder = new ManualInvoiceReminder($invoice);
        $invoice->forceFill(['manual_deadline_cohort' => true])->save();
        PaymentProof::create(['order_id' => $order->id, 'file_path' => 'test', 'file_name' => 'test.pdf', 'mime_type' => 'application/pdf', 'verification_status' => 'pending']);
        $this->assertFalse($reminder->shouldSend($buyer, 'mail'));
    }

    public function test_queued_reminder_is_suppressed_when_deadline_is_extended(): void
    {
        $buyer = User::factory()->create();
        $request = Pengajuan::create(['code' => 'DEADLINE-EXTENDED', 'buyer_id' => $buyer->id, 'tipe' => 'jasa', 'status' => 'Menunggu Pembayaran', 'total' => 1000]);
        $order = $request->order()->create(['order_number' => 'DEADLINE-EXTENDED', 'buyer_id' => $buyer->id, 'subtotal' => 1000, 'tax_amount' => 0, 'total' => 1000, 'status' => 'menunggu_pembayaran']);
        $invoice = $request->invoices()->create(['invoice_number' => 'DEADLINE-EXTENDED', 'order_id' => $order->id, 'issued_at' => now(), 'due_at' => now()->addHour(), 'subtotal' => 1000, 'tax_rate_snapshot' => 0, 'tax_amount' => 0, 'total' => 1000, 'status' => 'issued', 'bank_snapshot' => ['id' => 1]]);
        $invoice->forceFill(['manual_deadline_cohort' => true])->save();
        $reminder = new ManualInvoiceReminder($invoice);
        $invoice->update(['due_at' => now()->addDay()]);

        $this->assertFalse($reminder->shouldSend($buyer, 'mail'));
    }

    public function test_queued_reminder_is_suppressed_after_deadline_changes_within_window(): void
    {
        $buyer = User::factory()->create();
        $request = Pengajuan::create(['code' => 'DEADLINE-CHANGED', 'buyer_id' => $buyer->id, 'tipe' => 'jasa', 'status' => 'Menunggu Pembayaran', 'total' => 1000]);
        $order = $request->order()->create(['order_number' => 'DEADLINE-CHANGED', 'buyer_id' => $buyer->id, 'subtotal' => 1000, 'tax_amount' => 0, 'total' => 1000, 'status' => 'menunggu_pembayaran']);
        $invoice = $request->invoices()->create(['invoice_number' => 'DEADLINE-CHANGED', 'order_id' => $order->id, 'issued_at' => now(), 'due_at' => now()->addHour(), 'subtotal' => 1000, 'tax_rate_snapshot' => 0, 'tax_amount' => 0, 'total' => 1000, 'status' => 'issued', 'bank_snapshot' => ['id' => 1]]);
        $invoice->forceFill(['manual_deadline_cohort' => true])->save();
        $reminder = new ManualInvoiceReminder($invoice);
        $this->assertTrue($reminder->shouldSend($buyer, 'mail'));
        $invoice->update(['due_at' => now()->addMinutes(90)]);

        $this->assertFalse($reminder->shouldSend($buyer, 'mail'));
    }

    public function test_extended_deadline_gets_a_new_reminder_when_it_enters_the_window(): void
    {
        Notification::fake();
        $buyer = User::factory()->create();
        $request = Pengajuan::create(['code' => 'DEADLINE-NEW-CYCLE', 'buyer_id' => $buyer->id, 'tipe' => 'jasa', 'status' => 'Menunggu Pembayaran', 'total' => 1000]);
        $order = $request->order()->create(['order_number' => 'DEADLINE-NEW-CYCLE', 'buyer_id' => $buyer->id, 'subtotal' => 1000, 'tax_amount' => 0, 'total' => 1000, 'status' => 'menunggu_pembayaran']);
        $invoice = $request->invoices()->create(['invoice_number' => 'DEADLINE-NEW-CYCLE', 'order_id' => $order->id, 'issued_at' => now(), 'due_at' => now()->addHour(), 'subtotal' => 1000, 'tax_rate_snapshot' => 0, 'tax_amount' => 0, 'total' => 1000, 'status' => 'issued', 'bank_snapshot' => ['id' => 1]]);
        $invoice->forceFill(['manual_deadline_cohort' => true])->save();
        $this->artisan('invoices:process-deadlines')->assertSuccessful();
        $invoice->update(['due_at' => $invoice->fresh()->due_at]);
        $this->artisan('invoices:process-deadlines')->assertSuccessful();
        Notification::assertSentToTimes($buyer, ManualInvoiceReminder::class, 1);
        $invoice->update(['due_at' => now()->addHours(4)]);
        $this->travel(2)->hours();
        $this->artisan('invoices:process-deadlines')->assertSuccessful();
        $this->artisan('invoices:process-deadlines')->assertSuccessful();
        Notification::assertSentToTimes($buyer, ManualInvoiceReminder::class, 2);
    }

    public function test_legacy_expiry_does_not_cancel_a_manual_invoice_before_its_deadline(): void
    {
        $buyer = User::factory()->create();
        $request = Pengajuan::create(['code' => 'DEADLINE-LEGACY', 'buyer_id' => $buyer->id, 'tipe' => 'jasa', 'status' => 'Menunggu Pembayaran', 'total' => 1000]);
        $order = $request->order()->create(['order_number' => 'DEADLINE-LEGACY', 'buyer_id' => $buyer->id, 'subtotal' => 1000, 'tax_amount' => 0, 'total' => 1000, 'status' => 'menunggu_pembayaran']);
        $request->invoices()->create(['invoice_number' => 'DEADLINE-LEGACY', 'order_id' => $order->id, 'issued_at' => now(), 'due_at' => now()->addDay(), 'subtotal' => 1000, 'tax_rate_snapshot' => 0, 'tax_amount' => 0, 'total' => 1000, 'status' => 'issued', 'bank_snapshot' => ['id' => 1]]);
        $request->timestamps = false;
        $request->updated_at = now()->subDays(4);
        $request->save();
        $this->artisan('pengajuan:expire-unpaid')->assertSuccessful();
        $this->assertSame('Menunggu Pembayaran', $request->fresh()->status);
    }

    public function test_legacy_expiry_preserves_requests_with_pending_gateway_payments(): void
    {
        $buyer = User::factory()->create();
        $request = Pengajuan::create(['code' => 'DEADLINE-GATEWAY', 'buyer_id' => $buyer->id, 'tipe' => 'produk', 'status' => 'Menunggu Pembayaran', 'total' => 1000]);
        $request->payments()->create(['order_id' => 'GATEWAY-ATTEMPT', 'gross_amount' => 1000, 'status' => 'pending']);
        $request->timestamps = false;
        $request->updated_at = now()->subDays(4);
        $request->save();

        $this->artisan('pengajuan:expire-unpaid')->assertSuccessful();

        $this->assertSame('Menunggu Pembayaran', $request->fresh()->status);
    }

    public function test_manual_invoice_is_reminded_once_then_cancelled_at_due_time(): void
    {
        Notification::fake();
        $buyer = User::factory()->create();
        $request = Pengajuan::create(['code' => 'DEADLINE-1', 'buyer_id' => $buyer->id, 'tipe' => 'jasa', 'status' => 'Menunggu Pembayaran', 'total' => 1000]);
        $order = $request->order()->create(['order_number' => 'DEADLINE-1', 'buyer_id' => $buyer->id, 'subtotal' => 1000, 'tax_amount' => 0, 'total' => 1000, 'status' => 'menunggu_pembayaran']);
        $invoice = $request->invoices()->create(['invoice_number' => 'DEADLINE-1', 'order_id' => $order->id, 'issued_at' => now(), 'due_at' => now()->addHours(2), 'subtotal' => 1000, 'tax_rate_snapshot' => 0, 'tax_amount' => 0, 'total' => 1000, 'status' => 'issued', 'bank_snapshot' => ['id' => 1]]);
        $invoice->forceFill(['manual_deadline_cohort' => true])->save();
        $this->artisan('invoices:process-deadlines')->assertSuccessful();
        $this->artisan('invoices:process-deadlines')->assertSuccessful();
        Notification::assertSentToTimes($buyer, ManualInvoiceReminder::class, 1);
        $this->travel(2)->hours();
        $this->artisan('invoices:process-deadlines')->assertSuccessful();
        $this->assertSame('Dibatalkan', $request->fresh()->status);
        $this->assertSame('cancelled', $invoice->fresh()->status);
        $this->assertSame('dibatalkan', $order->fresh()->status);
    }
}
