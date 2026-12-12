<?php

namespace App\Notifications;

use App\Models\Invoice;
use App\Models\PaymentProof;
use App\Support\ManualInvoiceDeadline;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ManualInvoiceReminder extends Notification implements ShouldQueue
{
    use Queueable;

    private ?string $deadline = null;

    public function __construct(public Invoice $invoice)
    {
        $this->deadline = $invoice->due_at?->toISOString();
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        $invoice = Invoice::query()->with('pengajuan')->find($this->invoice->id);

        return $invoice !== null && $invoice->manual_deadline_cohort && $invoice->status === 'issued' && $invoice->bank_snapshot
            && $invoice->order_id && $invoice->due_at && $invoice->due_at->isFuture()
            && $invoice->due_at->toISOString() === $this->deadline
            && ManualInvoiceDeadline::isWithinReminderWindow($invoice->due_at, now())
            && $invoice->pengajuan?->buyer_id === $notifiable->id
            && $invoice->pengajuan->status === 'Menunggu Pembayaran'
            && ! ManualInvoiceDeadline::blockingGatewayPayments($invoice->pengajuan->payments()->getQuery())->exists()
            && ! PaymentProof::where('order_id', $invoice->order_id)->exists();
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Pengingat pembayaran invoice '.$this->invoice->invoice_number)
            ->line('Invoice Anda mendekati batas waktu pembayaran.')
            ->line('Jatuh tempo: '.$this->invoice->due_at->timezone('Asia/Jakarta')->format('d-m-Y H:i').' WIB')
            ->action('Lihat invoice', route('customer.pengajuan.invoice', $this->invoice->pengajuan_id));
    }

    public function toArray(object $notifiable): array
    {
        return ['title' => 'Pengingat pembayaran invoice', 'message' => 'Invoice '.$this->invoice->invoice_number.' mendekati jatuh tempo.', 'url' => route('customer.pengajuan.invoice', $this->invoice->pengajuan_id)];
    }
}
