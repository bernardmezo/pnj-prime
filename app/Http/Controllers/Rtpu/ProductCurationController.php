<?php

namespace App\Http\Controllers\Rtpu;

use App\Http\Controllers\Controller;
use App\Models\ProdukUnggulan;
use App\Models\Product;
use App\Services\ApproveCatalogProduct;
use App\Services\PengajuanWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class ProductCurationController extends Controller
{
    /**
     * Display a listing of Produk Unggulan proposals from P3M awaiting RTPU verification.
     */
    public function index(): Response
    {
        $products = ProdukUnggulan::with(['owner:id,name,email,phone,nip,jurusan,institution,unit_name'])
            ->where('status', 'Diajukan')
            ->latest()
            ->get()
            ->map(fn (ProdukUnggulan $p) => [
                'id' => $p->id,
                'code' => $p->code,
                'name' => $p->name,
                'description' => $p->description,
                'researcher' => $p->researcher,
                'team' => $p->team,
                'category' => $p->category,
                'price' => $p->price,
                'owner' => $p->owner?->name,
                'unit' => $p->owner?->unit_name ?? $p->owner?->institution,
                'phone' => $p->owner?->phone,
                'nip' => $p->owner?->nip,
                'jurusan' => $p->owner?->jurusan,
                'status' => $p->status,
                'documents' => $p->documents ?? [],
                'created_at' => \App\Support\EventTimestamp::format($p->created_at, 'Y-m-d H:i'),
            ]);

        $catalog = Product::with(['category', 'owner:id,name,email,phone,nip,jurusan,institution,unit_name', 'opsi' => fn ($query) => $query->urut()])
            ->whereIn('curation_status', ['pending', 'verified'])->latest()->get()
            ->map(fn (Product $p) => [
                'id' => 'prod-'.$p->id, 'code' => 'PROD-'.$p->id,
                'name' => $p->name, 'description' => $p->description,
                'researcher' => null, 'team' => null, 'category' => $p->category?->name,
                'price' => $p->base_price, 'owner' => $p->owner?->name,
                'unit' => $p->owner?->unit_name ?? $p->owner?->institution,
                'phone' => $p->owner?->phone, 'email' => $p->owner?->email, 'nip' => $p->owner?->nip,
                'jurusan' => $p->owner?->jurusan, 'status' => $p->curation_status,
                'documents' => [], 'created_at' => \App\Support\EventTimestamp::format($p->created_at, 'Y-m-d H:i'),
                'product_detail' => [
                    ...$p->only(['thumbnail', 'images', 'video_url', 'video_path', 'short_description', 'description', 'target_audience', 'base_price', 'final_price', 'stock', 'meta']),
                    'cost_price' => $p->cost_price,
                    'opsi' => $p->opsi->map->only(['id', 'jenis', 'nama', 'deskripsi', 'foto', 'harga', 'satuan', 'qty_min', 'qty_max', 'stok', 'aktif', 'urutan']),
                ],
            ]);
        $products = $products->concat($catalog)->sortByDesc('created_at')->values();

        return Inertia::render('Rtpu/Verifikasi/Produk', [
            'products' => $products,
        ]);
    }

    /**
     * Admin RTPU approves Produk Unggulan proposal from P3M.
     */
    public function verify(Request $request, string $produk): RedirectResponse
    {
        if (str_starts_with($produk, 'prod-')) {
            app(ApproveCatalogProduct::class)->handle(Product::findOrFail(substr($produk, 5)), $request->user());
            return redirect()->route('rtpu.verify.produk')->with('success', 'Produk disetujui dan aktif di katalog.');
        }
        $produk = ProdukUnggulan::findOrFail($produk);
        $produk->setStatus(
            'Disetujui',
            'Disetujui oleh Admin RTPU untuk diteruskan ke Pimpinan RTPU.',
            Auth::user()->name
        );
        $produk->save();

        return back()->with('success', 'Produk unggulan disetujui dan diteruskan ke Pimpinan RTPU.');
    }

    /**
     * Admin RTPU rejects Produk Unggulan proposal from P3M.
     */
    public function reject(Request $request, string $produk): RedirectResponse
    {
        $data = $request->validate([
            'catatan' => 'nullable|string|max:1000',
            'reason' => 'nullable|string|max:1000',
        ]);

        $catatan = $data['catatan'] ?? $data['reason'] ?? null;
        if (empty($catatan)) {
            return back()->withErrors(['catatan' => 'Alasan atau catatan penolakan wajib diisi.']);
        }

        if (str_starts_with($produk, 'prod-')) {
            \Illuminate\Support\Facades\DB::transaction(function () use ($produk, $catatan, $request) {
                $product = Product::whereKey(substr($produk, 5))->lockForUpdate()->firstOrFail();
                abort_unless(in_array($product->curation_status, ['pending', 'verified'], true), 422);
                $product->rejection_reason = $catatan;
                $product->transitionTo('rejected', $request->user(), $catatan);
            });
            return redirect()->route('rtpu.verify.produk')->with('success', 'Produk ditolak dengan catatan.');
        }
        $produk = ProdukUnggulan::findOrFail($produk);
        if ($produk->status !== 'Diajukan') {
            abort(422, 'Produk unggulan ini tidak dalam status yang dapat ditolak oleh RTPU.');
        }

        $produk->catatan = $catatan;
        $produk->setStatus('Ditolak', $catatan, Auth::user()->name);
        $produk->save();

        return back()->with('success', 'Produk unggulan ditolak dengan catatan.');
    }
}
