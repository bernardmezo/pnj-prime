<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Models\PaymentProof;
use App\Models\Pengajuan;
use App\Services\PengajuanWorkflow;
use App\Support\ManualInvoiceDeadline;
use App\Support\ManualInvoiceReminderDispatch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessManualInvoiceDeadlines extends Command
{
    protected $signature = 'invoices:process-deadlines';

    protected $description = 'Ingatkan dan batalkan invoice manual yang jatuh tempo';

    public function handle(PengajuanWorkflow $workflow): int
    {
        if (! config('manual_deadlines.enabled', false)) {
            return self::SUCCESS;
        }

        $successful = true;
        Invoice::query()->where('manual_deadline_cohort', true)->where('status', 'issued')->whereNotNull('bank_snapshot')->whereNotNull('due_at')
            ->where('due_at', '<=', ManualInvoiceDeadline::reminderCutoff(now()))->chunkById(100, function ($invoices) use ($workflow, &$successful) {
                $batchSuccessful = $this->processCandidates($invoices, function ($candidate) use ($workflow) {
                    DB::transaction(function () use ($candidate, $workflow) {
                        if (DB::getDriverName() === 'sqlite') {
                            DB::table('pengajuan')->where('id', $candidate->pengajuan_id)->update(['id' => DB::raw('id')]);
                        }
                        $request = Pengajuan::whereKey($candidate->pengajuan_id)->lockForUpdate()->first();
                        $invoice = Invoice::whereKey($candidate->id)->lockForUpdate()->first();
                        if (! $request || ! $invoice || ! $invoice->manual_deadline_cohort || $request->status !== 'Menunggu Pembayaran' || $invoice->status !== 'issued'
                            || ! $invoice->bank_snapshot || ! $invoice->due_at || ! $invoice->order_id
                            || ManualInvoiceDeadline::blockingGatewayPayments($request->payments()->getQuery())->exists()
                            || PaymentProof::where('order_id', $invoice->order_id)->exists()) {
                            return;
                        }
                        if ($invoice->due_at->lessThanOrEqualTo(now())) {
                            $workflow->transition($request, 'Dibatalkan', 'Invoice kedaluwarsa tanpa bukti pembayaran.', 'Sistem');
                            $invoice->update(['status' => 'cancelled']);
                        } elseif (ManualInvoiceDeadline::isWithinReminderWindow($invoice->due_at, now()) && ! $invoice->reminded_at) {
                            if (! $request->buyer) {
                                return;
                            }
                            ManualInvoiceReminderDispatch::enqueue(
                                app('queue')->connection(),
                                DB::connection(),
                                $request->buyer,
                                $invoice,
                            );
                            $invoice->forceFill(['reminded_at' => now()])->save();
                        }
                    }, attempts: 5);
                });
                $successful = $batchSuccessful && $successful;
            });

        return $successful ? self::SUCCESS : self::FAILURE;
    }

    public function processCandidates(iterable $candidates, callable $process): bool
    {
        $successful = true;
        foreach ($candidates as $candidate) {
            try {
                $process($candidate);
            } catch (Throwable $exception) {
                $successful = false;
                $this->reportInvoiceFailure($exception, $candidate);
            }
        }

        return $successful;
    }

    protected function reportInvoiceFailure(Throwable $exception, mixed $candidate): void
    {
        Log::error('Manual invoice deadline processing failed.', [
            'invoice_id' => $candidate->id,
            'exception' => $exception,
        ]);
    }
}
