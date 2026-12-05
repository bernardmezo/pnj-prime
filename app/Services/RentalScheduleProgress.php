<?php

namespace App\Services;

use App\Models\Pengajuan;
use Illuminate\Support\Facades\DB;

class RentalScheduleProgress
{
    public function advance(): void
    {
        // Schedule columns are legacy WIB wall times, not UTC instants.
        $now = now();
        $scheduleNow = \Illuminate\Support\Carbon::parse($now->copy()->timezone('Asia/Jakarta')->format('Y-m-d H:i:s'));
        $bookings = Pengajuan::query()
            ->whereIn('status', ['Lunas', 'Berjalan'])
            ->where('reschedule_required', false)
            ->whereNotNull('rental_start')
            ->whereNotNull('rental_end')
            ->where('rental_start', '<=', $scheduleNow)
            ->get(['id']);

        foreach ($bookings as $booking) {
            DB::transaction(function () use ($booking, $now, $scheduleNow) {
                $pengajuan = Pengajuan::whereKey($booking->id)->lockForUpdate()->first();
                if (! $pengajuan || $pengajuan->reschedule_required || ! $pengajuan->isRental() || ! $pengajuan->rental_end) {
                    return;
                }

                if ($pengajuan->status === 'Lunas' && $pengajuan->rental_start->lessThanOrEqualTo($scheduleNow) && $pengajuan->rental_end->greaterThan($scheduleNow)) {
                    $pengajuan->update(['rental_started_at' => $now]);
                    app(PengajuanWorkflow::class)->transition($pengajuan, 'Berjalan', 'Masa sewa dimulai otomatis sesuai jadwal.', 'Sistem');
                    $pengajuan->refresh();
                }

                $this->complete($pengajuan, $now, $scheduleNow);
            });
        }
    }

    private function complete(Pengajuan $pengajuan, $now, $scheduleNow): void
    {
        if ($pengajuan->status !== 'Berjalan' || $pengajuan->rental_end->greaterThan($scheduleNow)) {
            return;
        }

        $pengajuan->update(['rental_returned_at' => $now]);
        app(PengajuanWorkflow::class)->transition($pengajuan, 'Selesai', 'Sewa selesai otomatis setelah jadwal berakhir.', 'Sistem');
        app(RoomBookingService::class)->releaseForPengajuan($pengajuan->id);
    }
}
