<?php

namespace App\Console\Commands;

use App\Models\Pengajuan;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ExpireUnpaidPengajuan extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'pengajuan:expire-unpaid {--hours=72 : Batas waktu pembayaran dalam jam}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Batalkan pengajuan yang belum dibayar setelah melewati batas waktu (default 72 jam)';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $hours = (int) $this->option('hours');
        $cutoff = Carbon::now()->subHours($hours);

        $count = 0;
        Pengajuan::query()
            ->where('status', 'Menunggu Pembayaran')
            ->where('updated_at', '<=', $cutoff)
            ->chunkById(100, function ($batch) use (&$count, $hours) {
                DB::transaction(function () use ($batch, &$count, $hours) {
                    foreach ($batch as $item) {
                        if (DB::getDriverName() === 'sqlite') {
                            DB::table('pengajuan')->where('id', $item->id)->update(['id' => DB::raw('id')]);
                        }
                        $item = Pengajuan::whereKey($item->id)->lockForUpdate()->first();
                        if (! $item || $item->status !== 'Menunggu Pembayaran' || $item->updated_at->greaterThan(Carbon::now()->subHours($hours))
                            || $item->invoices()->where('status', 'issued')->whereNotNull('bank_snapshot')->exists()
                            || $item->payments()->exists()) {
                            continue;
                        }
                        $item->pushHistory(
                            'Dibatalkan',
                            "Kedaluwarsa otomatis: batas waktu pembayaran ({$hours} jam) terlampaui.",
                            'Sistem'
                        );
                        $item->status = 'Dibatalkan';
                        $item->save();
                        $count++;
                    }
                });
            });

        $this->info("Berhasil membatalkan {$count} pengajuan kedaluwarsa.");

        return self::SUCCESS;
    }
}
