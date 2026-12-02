<?php

namespace App\Notifications;

use App\Models\Pengajuan;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewPengajuanSubmitted extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Pengajuan $pengajuan)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Pengajuan baru — '.$this->pengajuan->code)
            ->greeting('Halo, '.$notifiable->name)
            ->line('Pengajuan '.$this->pengajuan->code.' menunggu verifikasi Admin RTPU.')
            ->action('Lihat pengajuan', route('rtpu.verify.layanan.show', $this->pengajuan->id));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Pengajuan baru',
            'message' => 'Pengajuan '.$this->pengajuan->code.' menunggu verifikasi Admin RTPU.',
            'url' => route('rtpu.verify.layanan.show', $this->pengajuan->id),
            'code' => $this->pengajuan->code,
        ];
    }
}
