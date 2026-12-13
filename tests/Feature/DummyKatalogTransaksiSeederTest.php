<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoProofDocument;
use Database\Seeders\DummyKatalogTransaksiSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DummyKatalogTransaksiSeederTest extends TestCase
{
    public function test_demo_counts_and_repeat_run_preserve_existing_data(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Requires the explicitly approved isolated PostgreSQL database.');
        }
        $target = DB::selectOne('select current_database() as database, current_user as username, host(inet_server_addr()) as server, inet_server_port() as port');
        if ($target->database !== 'pnj_prime_seed_test' || $target->username !== 'pnj_prime_tester' || $target->server !== '127.0.0.1' || $target->port !== 5432) {
            $this->markTestSkipped('Refusing to write to an unapproved database or role.');
        }
        if (! DB::getSchemaBuilder()->hasTable('users')) {
            $this->markTestSkipped('The isolated database has no application schema.');
        }
        Storage::fake('local');
        Storage::disk('local')->put(DemoProofDocument::PATH, DemoProofDocument::contents());
        DB::beginTransaction();
        try {
            User::factory()->customer()->create();
            User::factory()->adminRtpu()->create();
            $users = DB::table('users')->orderBy('id')->get()->toJson();
            (new DummyKatalogTransaksiSeeder)->run();
            (new DummyKatalogTransaksiSeeder)->run();
            $this->assertSame($users, DB::table('users')->orderBy('id')->get()->toJson());
            foreach (['products' => ['slug', 'demo-katalog-%', 50], 'pengajuan' => ['code', 'DEMO-KT-%', 60], 'orders' => ['order_number', 'DEMO-KT-%', 45], 'invoices' => ['invoice_number', 'DEMO-KT-%', 40], 'payments' => ['order_id', 'DEMO-KT-%', 20], 'audit_logs' => ['action', 'demo_kt_%', 50]] as $table => [$column, $prefix, $count]) {
                $this->assertSame($count, DB::table($table)->where($column, 'like', $prefix)->count(), $table);
            }
            foreach (['approved' => 40, 'pending' => 5, 'draft' => 5] as $status => $count) {
                $this->assertSame($count, DB::table('products')->where('slug', 'like', 'demo-katalog-%')->where('curation_status', $status)->count());
            }
            foreach (['publik' => 30, 'internal' => 20] as $audience => $count) {
                $this->assertSame($count, DB::table('products')->where('slug', 'like', 'demo-katalog-%')->where('target_audience', $audience)->count());
            }
            foreach (['Diajukan' => 15, 'Menunggu Pembayaran' => 5, 'Menunggu Verifikasi Pembayaran' => 5, 'Lunas' => 15, 'Dikirim' => 10, 'Selesai' => 5, 'Dibatalkan' => 5] as $status => $count) {
                $this->assertSame($count, DB::table('pengajuan')->where('code', 'like', 'DEMO-KT-%')->where('status', $status)->count());
            }
            foreach (['issued' => 5, 'paid' => 30, 'cancelled' => 5] as $status => $count) {
                $this->assertSame($count, DB::table('invoices')->where('invoice_number', 'like', 'DEMO-KT-%')->where('status', $status)->count());
            }
            $orders = DB::table('orders')->where('order_number', 'like', 'DEMO-KT-%')->pluck('id');
            $this->assertSame(20, DB::table('payment_proofs')->whereIn('order_id', $orders)->count());
            foreach (['pending' => 5, 'verified' => 10, 'rejected' => 5] as $status => $count) {
                $this->assertSame($count, DB::table('payment_proofs')->whereIn('order_id', $orders)->where('verification_status', $status)->count());
            }
            $rejected = DB::table('payment_proofs as proof')
                ->join('orders as o', 'o.id', '=', 'proof.order_id')
                ->join('pengajuan as p', 'p.id', '=', 'o.pengajuan_id')
                ->join('invoices as i', 'i.order_id', '=', 'o.id')
                ->whereIn('o.id', $orders)
                ->where('proof.verification_status', 'rejected')
                ->where('o.status', 'dibatalkan')
                ->where('p.status', 'Dibatalkan')
                ->where('i.status', 'cancelled')
                ->count();
            $this->assertSame(5, $rejected);
            foreach (DB::table('payment_proofs')->whereIn('order_id', $orders)->pluck('file_path') as $path) {
                $this->assertTrue(Storage::disk('local')->exists($path), "Missing proof file: {$path}");
            }
        } finally {
            DB::rollBack();
        }
    }
}
