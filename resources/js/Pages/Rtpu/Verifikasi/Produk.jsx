import { Head, router } from '@inertiajs/react';
import { CheckCircle2, User, Building2, Mail, Phone } from 'lucide-react';
import { useState } from 'react';
import DashboardLayout from '@/Layouts/DashboardLayout';
import { Card, EmptyState, FadeIn, PageHeader, StatusBadge } from '@/Components/ui';
import ReviewPanel from '@/Components/ReviewPanel';

const CHECKLIST = [
    'Proposal produk unggulan dilampirkan',
    'Data peneliti / tim jelas',
    'Dokumen pendukung (foto, hasil uji) lengkap',
    'Usulan harga dan kategori terisi',
];

export default function VerifikasiProduk({ auth, products }) {
    const rows = products?.data || (Array.isArray(products) ? products : []);
    const [selId, setSelId] = useState(null);
    const sel = rows.find((r) => r.id === selId) ?? null;
    const [processing, setProcessing] = useState(false);

    const detail = sel?.product_detail;
    const meta = detail?.meta ?? {};
    const display = (value, suffix = '') => value === null || value === undefined || value === '' ? 'Belum diisi' : `${value}${suffix}`;
    const rupiah = (value) => value === null || value === undefined || value === '' ? 'Belum diisi' : `Rp ${Number(value).toLocaleString('id-ID')}`;
    const formatPrice = rupiah;

    const handleVerify = () => {
        if (processing || !sel) return;
        setProcessing(true);
        router.patch(route('rtpu.verify.produk.verify', sel.id), {}, {
            onFinish: () => setProcessing(false),
        });
    };

    const handleReject = (catatan) => {
        if (processing || !sel) return;
        setProcessing(true);
        router.patch(route('rtpu.verify.produk.reject', sel.id), { catatan }, {
            onFinish: () => setProcessing(false),
        });
    };

    return (
        <DashboardLayout title="Verifikasi Pengajuan" breadcrumb="Admin RTPU / Verifikasi Pengajuan" activeKey="verify-produk">
            <Head title="Verifikasi Pengajuan · PNJ Prime" />
            <FadeIn>
                <PageHeader
                    eyebrow="Admin RTPU"
                    title="Verifikasi Produk Unggulan"
                    desc="Telaah proposal produk unggulan P3M dan pengajuan produk katalog."
                />

                {!sel && (rows.length === 0 ? (
                    <EmptyState
                        icon={CheckCircle2}
                        title="Antrean Pengajuan Kosong"
                        desc="Tidak ada proposal atau produk katalog yang menunggu telaah saat ini."
                    />
                ) : (
                    <section aria-label="Antrean Berkas">
                            <h2 className="mb-3 text-sm font-semibold text-[var(--color-muted)]">
                                Antrean Berkas ({rows.length})
                            </h2>
                            <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                                {rows.map((p) => (
                                    <button
                                        key={p.id}
                                        type="button"
                                        onClick={() => setSelId(p.id)}
                                        className="block w-full rounded-2xl border p-5 text-left shadow-[var(--shadow-card)] transition duration-150 hover:border-[var(--color-accent)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--color-accent)]"
                                        style={{ borderColor: 'var(--color-border)', background: 'var(--color-bg)' }}
                                    >
                                        <span className="flex items-center justify-between gap-2">
                                            <span className="font-mono text-xs" style={{ color: 'var(--color-muted)' }}>{p.code}</span>
                                            <StatusBadge status={p.status} label={p.status} />
                                        </span>
                                        <span className="mt-1 block truncate text-sm font-bold" style={{ color: 'var(--color-ink)' }}>
                                            {p.name}
                                        </span>
                                        <span className="block text-xs" style={{ color: 'var(--color-muted)' }}>
                                            {p.researcher} · {p.category} · {p.created_at}
                                        </span>
                                        <span className="mt-4 inline-flex rounded-full bg-[var(--color-accent)] px-4 py-2 text-xs font-semibold text-white">Lihat Detail &amp; Verifikasi</span>
                                    </button>
                                ))}
                            </div>
                    </section>
                ))}
                {sel && (
                    <div>
                        <button type="button" onClick={() => setSelId(null)} className="mb-5 inline-flex rounded-full border border-[var(--color-border)] px-5 py-2 text-sm font-semibold text-[var(--color-accent)] hover:bg-[var(--color-accent-tint)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--color-accent)]">← Kembali ke antrean pengajuan</button>
                        <h2 className="mb-3 text-sm font-semibold text-[var(--color-muted)]">Lembar Peninjauan &amp; Keputusan</h2>
                                <Card className="p-6">
                                    <div className="mb-1 flex flex-wrap items-center gap-2">
                                        <span className="font-mono text-xs" style={{ color: 'var(--color-muted)' }}>{sel.code}</span>
                                        <StatusBadge status={sel.status} label={sel.status} />
                                    </div>
                                    <h2 className="font-display text-xl font-bold" style={{ color: 'var(--color-ink)' }}>{sel.name}</h2>
                                    {!detail && <p className="mt-2 whitespace-pre-wrap break-words text-sm leading-relaxed" style={{ color: 'var(--color-muted)' }}>{sel.description}</p>}
                                    {detail && (
                                        <section className="mt-5 space-y-4" aria-label="Detail produk katalog">
                                            <div className="grid grid-cols-2 gap-2">
                                                {detail.thumbnail && <a href={`/storage/${detail.thumbnail}`} target="_blank" rel="noreferrer"><img className="h-40 w-full rounded-xl object-contain" src={`/storage/${detail.thumbnail}`} alt="Foto utama" /></a>}
                                                {(Array.isArray(detail.images) ? detail.images : []).map((photo, i) => <a key={`${photo}-${i}`} href={`/storage/${photo}`} target="_blank" rel="noreferrer"><img className="h-40 w-full rounded-xl object-contain" src={`/storage/${photo}`} alt={`Foto galeri ${i + 1}`} /></a>)}
                                            </div>
                                            {!detail.thumbnail && !(detail.images?.length) && <p className="text-sm text-[var(--color-muted)]">Foto belum dilampirkan.</p>}
                                            {detail.video_path && <video controls className="max-h-64 w-full rounded-xl bg-black" src={`/storage/${detail.video_path}`} />}
                                            {detail.video_url && /^https?:\/\//i.test(detail.video_url) && <a className="text-sm text-[var(--color-accent)] underline" href={detail.video_url} target="_blank" rel="noopener noreferrer">Link video promosi</a>}
                                            <div><h3 className="text-sm font-semibold">Deskripsi singkat</h3><p className="whitespace-pre-wrap break-words text-sm">{display(detail.short_description)}</p></div>
                                            <div><h3 className="text-sm font-semibold">Deskripsi lengkap &amp; spesifikasi</h3><p className="whitespace-pre-wrap break-words text-sm">{display(detail.description)}</p></div>
                                            <dl className="divide-y rounded-2xl border px-4">
                                                {[
                                                    ['Sasaran akses', ({ publik: 'Publik', internal_pnj: 'Internal PNJ' })[detail.target_audience] ?? display(detail.target_audience)],
                                                    ['Harga dasar', rupiah(detail.base_price)], ['Harga modal (internal)', rupiah(detail.cost_price)], ['Harga akhir', rupiah(detail.final_price)],
                                                    ['Stok tercatat', display(detail.stock)], ['Ketersediaan', ({ tersedia: 'Tersedia', preorder: 'Pre-order' })[meta.availability_status] ?? display(meta.availability_status)],
                                                    ['Estimasi pre-order', display(meta.preorder_duration)], ['Berat', display(meta.weight, ' gram')], ['Panjang', display(meta.length, ' cm')], ['Lebar', display(meta.width, ' cm')], ['Tinggi', display(meta.height, ' cm')],
                                                    ['Satuan tarif', display(meta.satuan)], ['Kapasitas', display(meta.capacity)], ['Lokasi', display(meta.location)],
                                                    ['Hari operasional', Array.isArray(meta.operational_days) ? meta.operational_days.map((day) => ({ 1: 'Senin', 2: 'Selasa', 3: 'Rabu', 4: 'Kamis', 5: 'Jumat', 6: 'Sabtu', 7: 'Minggu' })[day] ?? day).join(', ') || 'Belum diisi' : 'Belum diisi'],
                                                    ['Jam mulai', display(meta.operational_start)], ['Jam selesai', display(meta.operational_end)],
                                                ].map(([label, value]) => <div key={label} className="flex justify-between gap-4 py-2 text-sm"><dt className="text-[var(--color-muted)]">{label}</dt><dd className="text-right font-medium">{value}</dd></div>)}
                                            </dl>
                                            <div><h3 className="text-sm font-semibold">Kelengkapan &amp; add-on</h3>
                                                {detail.opsi?.length ? <ul className="mt-2 space-y-3">{detail.opsi.map((option) => <li key={option.id} className="rounded-xl border p-3 text-sm space-y-1">
                                                    <p className="font-semibold">{option.nama}</p>{option.deskripsi && <p className="whitespace-pre-wrap">{option.deskripsi}</p>}
                                                    {option.foto && <a href={`/storage/${option.foto}`} target="_blank" rel="noreferrer"><img src={`/storage/${option.foto}`} alt={`Foto ${option.nama}`} className="h-24 rounded-lg object-contain" /></a>}
                                                    <p>Jenis: {display(option.jenis)} · Harga: {rupiah(option.harga)} · Satuan: {display(option.satuan)}</p>
                                                    <p>Jumlah min: {display(option.qty_min)} · maks: {display(option.qty_max)} · Stok: {display(option.stok)}</p>
                                                    <p>{option.aktif === true ? 'Aktif' : option.aktif === false ? 'Tidak aktif' : 'Status belum diisi'}</p>
                                                </li>)}</ul> : <p className="mt-2 text-sm text-[var(--color-muted)]">Tidak ada opsi tersimpan.</p>}
                                            </div>
                                        </section>
                                    )}
                                    
                                    <dl className="mt-4 divide-y rounded-2xl border px-4" style={{ borderColor: 'var(--color-border)' }}>
                                        {[
                                            ...(detail ? [] : [['Peneliti', sel.researcher], ['Tim', sel.team]]),
                                            ['Kategori', display(sel.category)],
                                            ['Unit / Institusi', display(sel.unit)],
                                            ...(!detail ? [['Usulan harga', formatPrice(sel.price)]] : []),
                                        ].map(([k, v]) => (
                                            <div key={k} className="flex items-start justify-between gap-4 py-2.5 text-sm">
                                                <dt style={{ color: 'var(--color-muted)' }}>{k}</dt>
                                                <dd className="text-right font-medium" style={{ color: 'var(--color-ink)' }}>{v}</dd>
                                            </div>
                                        ))}
                                    </dl>

                                    {/* Owner Detail */}
                                    {(sel.owner || sel.phone || sel.nip || sel.jurusan) && (
                                        <div className="mt-5 rounded-2xl border border-[var(--color-border)] p-4">
                                            <h3 className="text-sm font-semibold text-[var(--color-ink)] mb-3 flex items-center gap-2">
                                                <User className="h-4 w-4" />
                                                <span>Pengusul Produk</span>
                                            </h3>
                                            <dl className="space-y-3">
                                                {sel.owner && (
                                                    <div className="flex items-start gap-3">
                                                        <User className="h-4 w-4 text-[var(--color-muted)] mt-0.5" />
                                                        <div>
                                                            <dt className="text-xs text-[var(--color-muted)]">Nama</dt>
                                                            <dd className="text-sm font-medium text-[var(--color-ink)]">{sel.owner}</dd>
                                                        </div>
                                                    </div>
                                                )}
                                                {sel.email && (
                                                    <div className="flex items-start gap-3"><Mail className="h-4 w-4 text-[var(--color-muted)] mt-0.5" /><div><dt className="text-xs text-[var(--color-muted)]">Email</dt><dd className="text-sm font-medium text-[var(--color-ink)]">{sel.email}</dd></div></div>
                                                )}
                                                {sel.phone && (
                                                    <div className="flex items-start gap-3">
                                                        <Phone className="h-4 w-4 text-[var(--color-muted)] mt-0.5" />
                                                        <div>
                                                            <dt className="text-xs text-[var(--color-muted)]">Telepon</dt>
                                                            <dd className="text-sm font-medium text-[var(--color-ink)]">{sel.phone}</dd>
                                                        </div>
                                                    </div>
                                                )}
                                                {sel.nip && (
                                                    <div className="flex items-start gap-3">
                                                        <Building2 className="h-4 w-4 text-[var(--color-muted)] mt-0.5" />
                                                        <div>
                                                            <dt className="text-xs text-[var(--color-muted)]">NIP</dt>
                                                            <dd className="text-sm font-medium text-[var(--color-ink)]">{sel.nip}</dd>
                                                        </div>
                                                    </div>
                                                )}
                                                {sel.jurusan && (
                                                    <div className="flex items-start gap-3">
                                                        <Building2 className="h-4 w-4 text-[var(--color-muted)] mt-0.5" />
                                                        <div>
                                                            <dt className="text-xs text-[var(--color-muted)]">Jurusan</dt>
                                                            <dd className="text-sm font-medium text-[var(--color-ink)]">{sel.jurusan}</dd>
                                                        </div>
                                                    </div>
                                                )}
                                            </dl>
                                        </div>
                                    )}

                                    {/* Documents */}
                                    {(sel.documents ?? []).length > 0 && (
                                        <div className="mt-5">
                                            <p className="mb-2 text-sm font-semibold" style={{ color: 'var(--color-ink)' }}>Dokumen pendukung</p>
                                            <ul className="space-y-1.5">
                                                {sel.documents.map((d, i) => (
                                                    <li key={i} className="flex items-center justify-between gap-3 rounded-xl px-4 py-2.5 text-sm" style={{ background: 'var(--color-surface)' }}>
                                                        <a href={d.url || '#'} target="_blank" rel="noreferrer" className="font-medium underline underline-offset-2" style={{ color: 'var(--color-accent-hover)' }}>
                                                            {d.name || `Dokumen ${i + 1}`}
                                                        </a>
                                                        {d.size && (
                                                            <span className="text-xs" style={{ color: 'var(--color-muted)' }}>{d.size}</span>
                                                        )}
                                                    </li>
                                                ))}
                                            </ul>
                                        </div>
                                    )}

                                    <div className="mt-5 border-t pt-5" style={{ borderColor: 'var(--color-border)' }}>
                                        {detail ? <ReviewPanel
                                            title="Panel peninjau"
                                            checklist={String(sel.id).startsWith('prod-') ? [] : CHECKLIST}
                                            approveLabel="Setujui"
                                            onApprove={handleVerify}
                                            onReject={handleReject}
                                            processing={processing}
                                        /> : <p>Arsip pengajuan lama hanya dapat dilihat.</p>}
                                    </div>
                                </Card>
                    </div>
                )}
            </FadeIn>
        </DashboardLayout>
    );
}
