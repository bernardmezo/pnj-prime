<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Synthetic records only; never invokes payment gateways, notifications or mail. */
class DummyKatalogTransaksiSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Dummy seeder is restricted to local/testing environments.');
        }

        $this->ensureProofDocument();

        DB::transaction(function (): void {
            $buyer = DB::table('users')->where('role', 'customer')->orderBy('id')->value('id');
            $owners = DB::table('users')->whereIn('role', ['admin_pengelola', 'admin_jurusan', 'admin_p3m'])->orderBy('id')->get();
            $admin = DB::table('users')->where('role', 'admin_rtpu')->orderBy('id')->value('id');
            if (! $buyer || $owners->isEmpty() || ! $admin) {
                throw new RuntimeException('Demo requires existing customer, admin_jurusan or admin_p3m, and admin_rtpu users.');
            }

            $now = now();
            $categories = [];
            foreach (['produk-fisik' => 'Produk Fisik', 'jasa-layanan' => 'Jasa Layanan', 'sewa-fasilitas' => 'Sewa Fasilitas'] as $slug => $name) {
                $category = DB::table('product_categories')->where('slug', $slug)->first();
                if (! $category) {
                    $demoSlug = 'demo-kt-'.$slug;
                    $id = $this->insertOnce('product_categories', ['slug' => $demoSlug], ['name' => 'DEMO '.$name, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
                } else {
                    $id = $category->id;
                }
                $categories[$slug] = $id;
            }

            $products = [];
            for ($i = 1; $i <= 50; $i++) {
                $category = $i <= 20 ? 'produk-fisik' : ($i <= 35 ? 'jasa-layanan' : 'sewa-fasilitas');
                $status = $i <= 40 ? 'approved' : ($i <= 45 ? 'pending' : 'draft');
                $price = 100000 + $i * 10000;
                $name = sprintf('DEMO Katalog %03d', $i);
                $owner = $owners[($i - 1) % $owners->count()];
                $products[$i] = $this->insertOnce('products', ['slug' => sprintf('demo-katalog-%03d', $i)], [
                    'owner_id' => $owner->id, 'creator_role_snapshot' => $owner->role, 'category_id' => $categories[$category],
                    'target_audience' => $i <= 30 ? 'publik' : 'internal', 'name' => $name,
                    'short_description' => 'Data simulasi katalog, bukan penawaran nyata.', 'base_price' => $price,
                    'final_price' => $price, 'stock' => $i <= 20 ? 100 : null,
                    'meta' => json_encode($i <= 20 ? ['availability_status' => $i <= 10 ? 'tersedia' : 'preorder'] : ($i > 35 ? ['satuan' => 'hari'] : [])),
                    'curation_status' => $status, 'is_active' => $status === 'approved',
                    'approved_by' => $status === 'approved' ? $admin : null, 'approved_at' => $status === 'approved' ? $now : null,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }

            for ($i = 1; $i <= 60; $i++) {
                $number = sprintf('%03d', $i);
                $status = match (true) {
                    $i <= 15 => 'Diajukan', $i <= 20 => 'Menunggu Pembayaran',
                    $i <= 25 => 'Menunggu Verifikasi Pembayaran', $i <= 40 => 'Lunas',
                    $i <= 50 => 'Dikirim', $i <= 55 => 'Selesai', default => 'Dibatalkan',
                };
                // All shipped examples are physical; all referenced listings are approved.
                $productIndex = match (true) {
                    $i >= 26 && $i <= 45 => (($i - 26) % 10) + 1,
                    $i >= 46 && $i <= 55 => $i - 35,
                    $i >= 21 && $i <= 25 => $i,
                    $i >= 56 => $i - 35,
                    default => (($i - 1) % 20) + 1,
                };
                $product = DB::table('products')->where('id', $products[$productIndex])->first();
                $subtotal = (int) $product->final_price;
                $tax = intdiv($subtotal * 11, 100);
                $total = $subtotal + $tax;
                $shipped = $status === 'Dikirim';
                $requestId = $this->insertOnce('pengajuan', ['code' => 'DEMO-KT-'.$number], [
                    'buyer_id' => $buyer, 'product_id' => $product->id, 'tipe' => $productIndex <= 20 ? 'produk' : ($productIndex <= 35 ? 'jasa' : 'ruangan'),
                    'keperluan' => 'DEMO simulasi transaksi', 'jumlah' => '1', 'total' => $total, 'status' => $status,
                    'metode_pengambilan' => $shipped ? 'Diantar' : 'Ambil Sendiri',
                    'courier_name' => $shipped ? 'DEMO Kurir' : null, 'tracking_number' => $shipped ? 'DEMO-RESI-'.$number : null,
                    'shipped_at' => $shipped ? $now : null, 'shipped_by' => $shipped ? $admin : null,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                if ($i <= 15) {
                    continue;
                }
                $orderStatus = match ($status) {
                    'Menunggu Pembayaran' => 'menunggu_pembayaran', 'Menunggu Verifikasi Pembayaran' => 'menunggu_verifikasi',
                    'Lunas' => 'lunas', 'Dikirim' => 'diproses', 'Selesai' => 'selesai', default => 'dibatalkan',
                };
                $orderId = $this->insertOnce('orders', ['order_number' => 'DEMO-KT-'.$number], [
                    'pengajuan_id' => $requestId, 'buyer_id' => $buyer, 'subtotal' => $subtotal, 'tax_amount' => $tax,
                    'tax_rate_snapshot' => '11.00', 'tax_name_snapshot' => 'DEMO PPN', 'total' => $total, 'status' => $orderStatus,
                    'completed_at' => $status === 'Selesai' ? $now : null, 'created_at' => $now, 'updated_at' => $now,
                ]);
                $this->insertOnce('order_items', ['order_id' => $orderId, 'product_id' => $product->id], [
                    'product_name' => $product->name, 'unit_price' => $subtotal, 'quantity' => 1, 'subtotal' => $subtotal,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                if ($i > 20) {
                    $invoiceStatus = $i <= 25 ? 'issued' : ($i <= 55 ? 'paid' : 'cancelled');
                    $invoiceId = $this->insertOnce('invoices', ['invoice_number' => 'DEMO-KT-'.$number], [
                        'pengajuan_id' => $requestId, 'order_id' => $orderId, 'issued_by' => $admin, 'issued_at' => $now,
                        'due_at' => $now->copy()->addDays(7), 'subtotal' => $subtotal, 'tax_rate_snapshot' => '11.00',
                        'tax_amount' => $tax, 'total' => $total, 'status' => $invoiceStatus, 'notes' => 'DEMO simulasi',
                        'created_at' => $now, 'updated_at' => $now,
                    ]);
                    $this->insertOnce('invoice_lines', ['invoice_id' => $invoiceId, 'item_id' => $product->id], [
                        'item_type' => 'product', 'description' => $product->name, 'quantity' => 1,
                        'unit_price' => $subtotal, 'amount' => $subtotal, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
                if ($i >= 26 && $i <= 45) {
                    $this->insertOnce('payments', ['order_id' => 'DEMO-KT-'.$number], [
                        'request_id' => $requestId, 'gross_amount' => $total, 'status' => 'paid',
                        'payment_type' => 'simulated', 'transaction_id' => 'DEMO-KT-'.$number, 'paid_at' => $now,
                        'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
                if (($i >= 21 && $i <= 25) || ($i >= 46 && $i <= 55)) {
                    $proofStatus = $i <= 25 ? 'pending' : 'verified';
                    $this->insertOnce('payment_proofs', ['order_id' => $orderId, 'file_path' => DemoProofDocument::PATH], [
                        'file_name' => 'DEMO-'.$number.'.pdf', 'mime_type' => 'application/pdf', 'verification_status' => $proofStatus,
                        'verified_by' => $proofStatus === 'verified' ? $admin : null, 'verified_at' => $proofStatus === 'verified' ? $now : null,
                        'notes' => 'DEMO: dokumen simulasi, bukan bukti pembayaran', 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
                // Rejection cancels the request, order and invoice; it is not a retry.
                if ($i >= 56 && $i <= 60) {
                    $this->insertOnce('payment_proofs', ['order_id' => $orderId, 'file_path' => DemoProofDocument::PATH], [
                        'file_name' => 'DEMO-rejected-'.$number.'.pdf', 'mime_type' => 'application/pdf', 'verification_status' => 'rejected',
                        'rejection_reason' => 'DEMO bukti tidak sesuai', 'verified_by' => $admin, 'verified_at' => $now,
                        'notes' => 'DEMO: dokumen simulasi, bukan bukti pembayaran', 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }
            for ($i = 1; $i <= 50; $i++) {
                $this->insertOnce('audit_logs', ['action' => sprintf('demo_kt_%03d', $i)], [
                    'user_id' => $admin, 'entity_type' => 'product', 'entity_id' => $products[$i],
                    'new_values' => json_encode(['demo' => true]), 'created_at' => $now,
                ]);
            }
        });
    }

    private function ensureProofDocument(): void
    {
        // FileController prefers local, then falls back to public. Never shadow or overwrite a file.
        $disk = Storage::disk('public');
        if (Storage::disk('local')->exists(DemoProofDocument::PATH) || ($disk->exists(DemoProofDocument::PATH) && $disk->get(DemoProofDocument::PATH) !== DemoProofDocument::contents())) {
            throw new RuntimeException('Conflicting synthetic proof document; no data was modified.');
        }
        if (! $disk->exists(DemoProofDocument::PATH) && ! $disk->put(DemoProofDocument::PATH, DemoProofDocument::contents())) {
            throw new RuntimeException('Could not create synthetic proof document.');
        }
    }

    /** @param array<string, mixed> $key @param array<string, mixed> $values */
    private function insertOnce(string $table, array $key, array $values): int
    {
        if ($table === 'payment_proofs' && DB::table($table)->where('order_id', $key['order_id'])->where('file_path', '<>', $key['file_path'])->exists()) {
            throw new RuntimeException('Demo proof collision; existing data was not modified.');
        }
        $existing = DB::table($table)->where($key)->first();
        if ($existing !== null) {
            foreach ($values as $column => $expected) {
                if (in_array($column, ['created_at', 'updated_at', 'approved_at', 'issued_at', 'due_at', 'paid_at', 'verified_at', 'completed_at', 'shipped_at'], true)) {
                    continue;
                }
                $actual = $existing->{$column};
                if ($column === 'meta' || $column === 'new_values') {
                    $actual = json_decode((string) $actual, true);
                    $expected = json_decode((string) $expected, true);
                } elseif ($column === 'tax_rate_snapshot') {
                    $actual = number_format((float) $actual, 2, '.', '');
                    $expected = number_format((float) $expected, 2, '.', '');
                } elseif ($actual !== null && $expected !== null) {
                    $actual = (string) $actual;
                    $expected = (string) $expected;
                }
                if ($actual !== $expected) {
                    throw new RuntimeException("Demo identifier collision in {$table}.{$column}; existing data was not modified.");
                }
            }

            return (int) $existing->id;
        }

        return (int) DB::table($table)->insertGetId($key + $values);
    }
}
