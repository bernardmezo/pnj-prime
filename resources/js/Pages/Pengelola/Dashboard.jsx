import { Head, Link } from '@inertiajs/react';
import { Box, CheckCircle2, Clock, Plus, ShieldCheck, XCircle } from 'lucide-react';
import DashboardLayout from '@/Layouts/DashboardLayout';
import { EmptyState } from '@/Components/Dashboard/SharedDashboard';

function Card({ children, className = '' }) {
    return (
        <div className={`relative overflow-hidden rounded-2xl border bg-white shadow-card ${className}`} style={{ borderColor: 'var(--color-border)' }}>
            <div className="pointer-events-none absolute inset-x-0 top-0 h-[2px] bg-gradient-to-r from-transparent via-[var(--color-gold)] to-transparent opacity-60" aria-hidden />
            <div className="relative">{children}</div>
        </div>
    );
}

function FadeIn({ children, className = '' }) {
    return <div className={className}>{children}</div>;
}

function PageHeader({ eyebrow, title, desc, actions }) {
    return (
        <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                {eyebrow && <span className="text-xs font-semibold uppercase tracking-wider" style={{ color: 'var(--color-accent)' }}>{eyebrow}</span>}
                <h1 className="font-display text-2xl font-bold" style={{ color: 'var(--color-ink)' }}>{title}</h1>
                {desc && <p className="mt-1 text-sm" style={{ color: 'var(--color-muted)' }}>{desc}</p>}
            </div>
            {actions && <div className="flex items-center gap-3">{actions}</div>}
        </div>
    );
}

function StatusBadge({ status }) {
    const map = {
        draft: { label: 'Draft', bg: 'bg-[var(--color-surface)]', text: 'text-[var(--color-ink)] border-[var(--color-border)]' },
        pending: { label: 'Pending Kurasi', bg: 'bg-amber-500/10', text: 'text-amber-800 border-amber-300/60' },
        verified: { label: 'Verifikasi RTPU', bg: 'bg-[var(--color-accent-tint)]', text: 'text-[var(--color-accent)] border-teal-200/60' },
        approved: { label: 'Disetujui', bg: 'bg-emerald-50', text: 'text-emerald-700 border-emerald-200/60' },
        rejected: { label: 'Ditolak', bg: 'bg-red-50', text: 'text-red-700 border-red-200/60' },
    };
    const s = map[status] || { ...map.draft, label: status || 'Tidak tersedia' };
    return (
        <span className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold border ${s.bg} ${s.text}`}>
            {s.label}
        </span>
    );
}

export default function PengelolaDashboard({ auth, stats = {}, recentProducts = [] }) {
    return (
        <DashboardLayout title="Dashboard Pengelola" breadcrumb="Pengelola / Dashboard" activeKey="dashboard">
            <Head title="Dashboard Pengelola · PNJ Prime" />
            <FadeIn>
                <div className="space-y-6">
                    <div className="relative overflow-hidden rounded-2xl border border-[var(--color-border)] bg-white p-6 shadow-card sm:p-7 flex flex-col md:flex-row md:items-center md:justify-between gap-6">
                        <div className="pointer-events-none absolute inset-x-0 top-0 h-[2px] bg-gradient-to-r from-[var(--color-gold)] via-[var(--color-accent)] to-[var(--color-gold)]" aria-hidden />
                        <div>
                            <span className="inline-block px-3 py-1 rounded-full text-xs font-semibold bg-[var(--color-accent-tint)] text-[var(--color-accent)] mb-2">Admin Pengelola Unit</span>
                            <h1 className="font-display text-[28px] font-bold tracking-tight text-[var(--color-ink)] sm:text-3xl">Selamat Datang, {auth?.user?.name || 'Pengelola Unit'}</h1>
                            <p className="mt-1.5 max-w-2xl text-sm leading-relaxed text-[var(--color-muted)]">Kelola katalog produk inovasi riset, pantau status kurasi kurator RTPU hingga terbit di katalog umum PNJ Prime.</p>
                        </div>
                        <Link
                            href={route('pengelola.produk.create')}
                            className="inline-flex items-center justify-center gap-2 rounded-full px-6 py-3 text-sm font-semibold text-[var(--color-bg)] shadow-sm transition hover:bg-[var(--color-accent-hover)] self-start md:self-auto"
                            style={{ background: 'var(--color-accent)' }}
                        >
                            <Plus className="w-4 h-4" />
                            Tambah Produk Riset
                        </Link>
                    </div>

                    <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
                        <Card className="p-6 rounded-2xl border-[var(--color-border)]">
                            <span className="text-xs font-bold uppercase tracking-wider text-[var(--color-muted)]">Total Produk</span>
                            <p className="text-3xl font-extrabold text-[var(--color-ink)] mt-2">{stats?.total ?? 0}</p>
                            <span className="text-[11px] text-[var(--color-muted)] mt-1 block">Seluruh inovasi terdaftar</span>
                        </Card>
                        <Card className="p-6 rounded-2xl border-[var(--color-border)]">
                            <span className="text-xs font-bold uppercase tracking-wider text-[var(--color-muted)]">Pending Kurasi</span>
                            <p className="text-3xl font-extrabold text-[var(--color-ink)] mt-2">{stats?.pending ?? 0}</p>
                            <span className="text-[11px] text-[var(--color-muted)] mt-1 block">Menunggu review kurator</span>
                        </Card>
                        <Card className="p-6 rounded-2xl border-[var(--color-border)]">
                            <span className="text-xs font-bold uppercase tracking-wider text-[var(--color-muted)]">Verifikasi RTPU</span>
                            <p className="text-3xl font-extrabold text-[var(--color-ink)] mt-2">{stats?.verified ?? 0}</p>
                            <span className="text-[11px] text-[var(--color-muted)] mt-1 block">Proses akhir pimpinan</span>
                        </Card>
                        <Card className="p-6 rounded-2xl border-[var(--color-border)]">
                            <span className="text-xs font-bold uppercase tracking-wider text-[var(--color-muted)]">Disetujui Publikasi</span>
                            <p className="text-3xl font-extrabold text-[var(--color-ink)] mt-2">{stats?.approved ?? 0}</p>
                            <span className="text-[11px] text-[var(--color-muted)] mt-1 block">Status kurasi disetujui</span>
                        </Card>
                        <Card className="p-6">
                            <span className="text-xs font-bold uppercase tracking-wider text-[var(--color-muted)]">Draft</span>
                            <p className="text-3xl font-extrabold text-[var(--color-ink)] mt-2">{stats?.draft ?? 0}</p>
                        </Card>
                        <Card className="p-6">
                            <span className="text-xs font-bold uppercase tracking-wider text-[var(--color-muted)]">Ditolak</span>
                            <p className="text-3xl font-extrabold text-[var(--color-ink)] mt-2">{stats?.rejected ?? 0}</p>
                        </Card>
                    </div>

                    <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                        <Card className="p-6 lg:col-span-2 rounded-3xl">
                            <div className="flex items-center justify-between mb-4">
                                <div>
                                    <h2 className="text-base font-bold text-[var(--color-ink)]">Produk Inovasi Terbaru</h2>
                                    <p className="text-xs text-[var(--color-muted)]">Daftar produk atau layanan riset yang baru saja diajukan</p>
                                </div>
                                <Link href={route('pengelola.produk.index')} className="text-xs font-bold text-teal-700 hover:underline">
                                    Lihat Semua →
                                </Link>
                            </div>

                            {recentProducts.length === 0 ? (
                                <div className="py-12 text-center text-[var(--color-muted)] text-sm">
                                    Belum ada produk inovasi yang didaftarkan.
                                </div>
                            ) : (
                                <div className="divide-y divide-[var(--color-border)]">
                                    {recentProducts.map((p) => (
                                        <div key={p.id} className="py-3.5 flex items-center justify-between">
                                            <div>
                                                <p className="text-sm font-semibold text-[var(--color-ink)]">{p.name || p.nama}</p>
                                                <p className="text-xs text-[var(--color-muted)]">{p.category?.name || 'Kategori tidak tersedia'} · {p.base_price == null ? 'Harga tidak tersedia' : `Rp ${Number(p.base_price).toLocaleString('id-ID')}`}</p>
                                            </div>
                                            <StatusBadge status={p.curation_status} />
                                        </div>
                                    ))}
                                </div>
                            )}
                        </Card>

                        <Card className="p-6 rounded-3xl bg-white border border-[var(--color-border)] shadow-sm">
                            <h3 className="text-sm font-bold text-[var(--color-ink)] mb-2">Informasi & Panduan Unit</h3>
                            <p className="text-xs text-[var(--color-muted)] leading-relaxed mb-4">
                                Pastikan setiap produk riset atau layanan yang didaftarkan melampirkan foto utama, galeri variasi, serta deskripsi spesifikasi yang lengkap.
                            </p>
                            <div className="border-t border-[var(--color-border)] pt-4 space-y-2 text-xs text-[var(--color-muted)]">
                                <div className="flex items-center justify-between">
                                    <span>Status Akun:</span>
                                    <span className="font-bold text-[var(--color-ink)]">{auth?.user?.account_status || 'Tidak tersedia'}</span>
                                </div>
                                <div className="flex items-center justify-between">
                                    <span>Unit / Jurusan:</span>
                                    <span className="font-bold text-[var(--color-ink)]">{auth?.user?.jurusan || 'Tidak tersedia'}</span>
                                </div>
                            </div>
                        </Card>
                    </div>
                </div>
            </FadeIn>
        </DashboardLayout>
    );
}
