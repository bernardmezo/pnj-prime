import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, Clock3, FileText, Landmark, UploadCloud } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import PublicLayout from '@/Layouts/PublicLayout';
import { href as navHref } from '@/lib/nav';

export default function Pembayaran({
    auth,
    item,
    tagihan = {},
    clientKey = '',
    isProduction = false,
    snapScriptUrl = 'https://app.sandbox.midtrans.com/snap/snap.js',
    latestPayment = null,
    manualPreorder = false,
    manualInvoice = null,
}) {
    const proof = useForm({ metode_id: manualInvoice?.bank_snapshot?.id ?? '', bukti: null });
    const role = auth?.user?.role;
    const p = item;
    const isRental = ['ruangan', 'alat'].includes(p?.type);
    const isManual = manualPreorder || isRental || p?.type === 'jasa';

    const subtotal = Number(tagihan.subtotal ?? p?.total ?? 0);
    const ppn = Number(tagihan.ppn ?? 0);
    const ongkir = Number(tagihan.ongkir ?? 0);
    const ongkirDetail = tagihan.ongkir_detail ?? null;
    const total = Number(tagihan.total ?? subtotal + ppn + ongkir);
    const items = tagihan.items ?? [];
    const fmt = (n) => `Rp ${Number(n).toLocaleString('id-ID')}`;

    const [loading, setLoading] = useState(false);
    const [polling, setPolling] = useState(false);
    const [errorMessage, setErrorMessage] = useState('');
    const [currentStatus, setCurrentStatus] = useState(p?.status ?? '');
    const [paymentRecord, setPaymentRecord] = useState(latestPayment);
    const pollIntervalRef = useRef(null);
    const pollTimeoutRef = useRef(null);

    const isPaid = ['Lunas', 'Diproses', 'Selesai'].includes(currentStatus) || paymentRecord?.status === 'paid';
    const isExpired = paymentRecord?.status === 'expired';

    // Load Snap.js dynamically
    const loadSnapScript = () => {
        return new Promise((resolve, reject) => {
            if (window.snap) {
                return resolve(window.snap);
            }
            const existingScript = document.getElementById('midtrans-snap-script');
            if (existingScript) {
                if (window.snap) return resolve(window.snap);
                existingScript.addEventListener('load', () => resolve(window.snap));
                existingScript.addEventListener('error', () => {
                    existingScript.remove();
                    reject(new Error('Gagal memuat Midtrans Sandbox. Periksa koneksi internet atau pemblokir iklan, lalu coba kembali.'));
                }, { once: true });
                return;
            }
            const script = document.createElement('script');
            script.id = 'midtrans-snap-script';
            script.src = snapScriptUrl;
            script.setAttribute('data-client-key', clientKey);
            script.async = true;
            script.onload = () => resolve(window.snap);
            script.onerror = () => {
                script.remove();
                reject(new Error('Gagal memuat Midtrans Sandbox. Periksa koneksi internet atau pemblokir iklan, lalu coba kembali.'));
            };
            document.body.appendChild(script);
        });
    };

    // Preload snap.js on mount
    useEffect(() => {
        if (!isManual && p?.type === 'produk' && !isPaid && clientKey) {
            loadSnapScript().catch((err) => console.warn('Preload snap.js:', err));
        }
    }, [clientKey, isPaid]);

    const stopPolling = () => {
        if (pollIntervalRef.current) {
            clearInterval(pollIntervalRef.current);
            pollIntervalRef.current = null;
        }
        if (pollTimeoutRef.current) {
            clearTimeout(pollTimeoutRef.current);
            pollTimeoutRef.current = null;
        }
        setPolling(false);
    };

    const startPolling = () => {
        setPolling(true);
        setErrorMessage('');

        const checkStatus = async () => {
            try {
                const res = await fetch(route('customer.pengajuan.pembayaran.status', p.id), {
                    headers: { Accept: 'application/json' },
                });
                if (res.ok) {
                    const data = await res.json();
                    if (data.status === 'Diproses' || data.payment_status === 'paid') {
                        setCurrentStatus('Diproses');
                        setPaymentRecord((prev) => ({
                            ...prev,
                            status: 'paid',
                            payment_type: data.payment_type,
                            paid_at: data.paid_at,
                        }));
                        stopPolling();
                        // Redirect to pengajuan show page
                        window.location.href = navHref('customer.pengajuan.show', { id: p.id }, role);
                        return;
                    }
                    if (data.payment_status === 'expired') {
                        setPaymentRecord((prev) => ({ ...prev, status: 'expired' }));
                        stopPolling();
                        return;
                    }
                }
            } catch (err) {
                console.error('Polling error', err);
            }
        };

        // Poll immediately and then every 3 seconds
        checkStatus();
        pollIntervalRef.current = setInterval(checkStatus, 3000);

        // Max poll 60 seconds (1 minute)
        pollTimeoutRef.current = setTimeout(() => {
            stopPolling();
        }, 60000);
    };

    useEffect(() => {
        return () => stopPolling();
    }, []);

    const handlePayClick = async () => {
        if (loading || polling || isPaid) return;
        setLoading(true);
        setErrorMessage('');

        try {
            await loadSnapScript();

            // Call server create payment endpoint
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
            const res = await fetch(route('customer.pengajuan.pembayaran.create', p.id), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken || '',
                },
            });

            if (!res.ok) {
                const errorData = await res.json().catch(() => ({}));
                throw new Error(errorData.message || 'Gagal memulai transaksi pembayaran.');
            }

            const data = await res.json();
            const token = data.token;

            if (!token) {
                throw new Error('Token pembayaran tidak valid.');
            }

            if (!window.snap || !window.snap.pay) {
                throw new Error('Midtrans Snap belum siap. Silakan muat ulang halaman.');
            }

            window.snap.pay(token, {
                onSuccess: function (result) {
                    startPolling();
                },
                onPending: function (result) {
                    startPolling();
                },
                onError: function (result) {
                    setLoading(false);
                    setErrorMessage('Pembayaran gagal diproses. Silakan coba kembali.');
                },
                onClose: function () {
                    setLoading(false);
                    // Just re-enable the button, no error
                },
            });
        } catch (err) {
            setLoading(false);
            setErrorMessage(err.message || 'Terjadi kesalahan saat memulai pembayaran.');
        }
    };

    if (isManual && p) {
        const invoice = manualInvoice;
        const bank = invoice?.bank_snapshot;
        const dueDate = invoice?.due_at ? new Date(invoice.due_at) : null;
        const dueLabel = dueDate && !Number.isNaN(dueDate.getTime())
            ? `Jatuh tempo: ${dueDate.toLocaleString('id-ID', { timeZone: 'Asia/Jakarta' })} WIB.`
            : 'Jatuh tempo tidak tersedia. Hubungi Admin RTPU.';
        const chargeType = isRental ? 'sewa' : p.type === 'jasa' ? 'jasa' : 'barang';
        return <PublicLayout auth={auth}><Head title={`Invoice BLU ${p.code}`} />
            <main className="mx-auto w-full max-w-5xl px-4 py-8 sm:px-6 sm:py-12">
                <Link href={route('customer.pengajuan.show', p.id)} className="inline-flex items-center gap-2 text-sm font-semibold text-muted hover:text-accent"><ArrowLeft className="h-4 w-4" />Kembali ke pengajuan</Link>
                <div className="mt-5"><h1 className="font-display text-3xl font-bold tracking-tight text-ink sm:text-4xl">{isRental ? 'Pembayaran sewa · BLU' : p.type === 'jasa' ? 'Pembayaran jasa · BLU' : 'Pembayaran pre-order · BLU'}</h1><p className="mt-2 text-sm text-muted">Periksa tagihan dan rekening tujuan sebelum mengirim bukti transfer.</p></div>
                {!invoice || !bank ? <div className="mt-6 rounded-2xl border border-border bg-surface p-6 text-sm text-muted">Invoice resmi belum diterbitkan. Hubungi Admin RTPU.</div> : <div className="mt-7 grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,0.85fr)]">
                    <section className="overflow-hidden rounded-2xl border border-border bg-white shadow-card" aria-labelledby="rincian-tagihan">
                        <div className="border-b border-border p-5 sm:p-6"><div className="flex flex-wrap items-start justify-between gap-3"><div><h2 id="rincian-tagihan" className="font-display text-lg font-bold text-ink">Rincian tagihan</h2><p className="mt-1 text-sm text-muted">{invoice.invoice_number}</p></div><span className="rounded-md bg-accent-tint px-3 py-1.5 text-xs font-semibold text-accent">{p.status}</span></div></div>
                        <dl className="space-y-4 p-5 text-sm sm:p-6">{[[`Subtotal ${chargeType}`, invoice.subtotal], [`Pajak ${chargeType} (${invoice.tax_rate_snapshot}%)`, invoice.tax_amount], ['Ongkos kirim (bebas pajak)', invoice.shipping_amount], ['Nominal unik tambahan (bebas pajak)', invoice.unique_amount]].map(([label, amount]) => <div key={label} className="flex justify-between gap-4"><dt className="text-muted">{label}</dt><dd className="text-right font-semibold tabular-nums text-ink">{fmt(amount)}</dd></div>)}</dl>
                        <div className="border-t border-border bg-accent-tint p-5 sm:p-6"><p className="text-sm font-medium text-accent">Total transfer tepat</p><p className="mt-1 font-display text-3xl font-bold tabular-nums text-deep sm:text-4xl">{fmt(invoice.total)}</p><p className="mt-2 text-xs leading-relaxed text-muted">Transfer sesuai nominal di atas, termasuk nominal unik.</p></div>
                    </section>
                    <div className="space-y-5"><section className="rounded-2xl border border-border bg-white p-5 shadow-card sm:p-6" aria-labelledby="rekening-tujuan"><div className="flex items-center gap-3"><span className="rounded-xl bg-accent-tint p-2.5 text-accent"><Landmark className="h-5 w-5" aria-hidden="true" /></span><div><h2 id="rekening-tujuan" className="font-display text-base font-bold text-ink">Rekening tujuan</h2><p className="text-xs text-muted">Transfer ke rekening resmi berikut</p></div></div><dl className="mt-5 space-y-3 text-sm"><div className="flex justify-between gap-4"><dt className="text-muted">Bank</dt><dd className="text-right font-semibold text-ink">{bank.name}</dd></div><div className="flex justify-between gap-4"><dt className="text-muted">Nomor rekening</dt><dd className="break-all text-right font-semibold tabular-nums text-ink">{bank.account}</dd></div><div className="flex justify-between gap-4"><dt className="text-muted">Atas nama</dt><dd className="text-right font-semibold text-ink">{bank.holder}</dd></div></dl>{bank.instructions && <p className="mt-4 whitespace-pre-wrap border-t border-border pt-4 text-sm leading-relaxed text-muted">{bank.instructions}</p>}<div className="mt-5 flex items-start gap-2 rounded-xl bg-surface p-3 text-sm text-ink"><Clock3 className="mt-0.5 h-4 w-4 shrink-0 text-accent" aria-hidden="true" /><span>{dueLabel}</span></div><a className="mt-4 inline-flex items-center gap-2 text-sm font-semibold text-accent underline underline-offset-4" href={route('customer.pengajuan.invoice', p.id)} target="_blank" rel="noreferrer"><FileText className="h-4 w-4" />Lihat / cetak invoice resmi</a></section>
                    <section className="rounded-2xl border border-border bg-white p-5 shadow-card sm:p-6" aria-labelledby="bukti-transfer"><h2 id="bukti-transfer" className="font-display text-base font-bold text-ink">Bukti transfer</h2><p className="mt-1 text-sm leading-relaxed text-muted">Pembayaran dinyatakan lunas setelah bukti diverifikasi Admin RTPU.</p>
                    {p.status === 'Menunggu Pembayaran' && invoice.status === 'issued' ? <form className="mt-4 space-y-3" onSubmit={(event) => { event.preventDefault(); proof.post(route('customer.pengajuan.proof', p.id), { forceFormData: true }); }}>
                        <label htmlFor="bukti-transfer-file" className="flex cursor-pointer items-center gap-3 rounded-xl border border-dashed border-border bg-surface p-4 text-sm text-ink hover:border-accent"><UploadCloud className="h-5 w-5 shrink-0 text-accent" aria-hidden="true" /><span className="min-w-0"><span className="block font-semibold">Pilih bukti transfer</span><span className="block break-all text-xs text-muted">{proof.data.bukti?.name || 'JPG, PNG, atau PDF · maksimal 5 MB'}</span></span></label><input id="bukti-transfer-file" required type="file" accept="image/jpeg,image/png,application/pdf" className="sr-only" onChange={(event) => proof.setData('bukti', event.target.files[0])} />
                        {Object.values(proof.errors).map((error) => <p role="alert" key={error} className="text-sm text-danger">{error}</p>)}
                        <button disabled={proof.processing} className="w-full rounded-full bg-accent px-5 py-3 text-sm font-semibold text-white hover:bg-accent-hover focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent disabled:opacity-40">{proof.processing ? 'Mengirim...' : isRental ? 'Kirim bukti transfer sewa' : 'Kirim bukti transfer BLU'}</button>
                    </form> : <p className="mt-4 rounded-xl bg-accent-tint p-3 text-sm font-semibold text-accent">{p.status === 'Menunggu Verifikasi Pembayaran' ? 'Bukti diterima, menunggu verifikasi RTPU.' : p.status}</p>}</section></div>
                </div>}
            </main>
        </PublicLayout>;
    }

    if (!p) {
        return (
            <PublicLayout auth={auth}>
                <Head title="Pembayaran · PNJ Prime" />
                <div className="mx-auto w-full max-w-[640px] px-4 py-16 text-center sm:px-6">
                    <div className="rounded-2xl border border-dashed border-[var(--color-border)] bg-[var(--color-surface)] py-16 text-center">
                        <div className="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-full border border-[var(--color-border)] bg-white shadow-sm">
                            <FileText className="h-5 w-5 text-[var(--color-muted)]" />
                        </div>
                        <p className="text-sm font-medium text-[var(--color-muted)]">Data tagihan tidak ditemukan.</p>
                    </div>
                </div>
            </PublicLayout>
        );
    }

    return (
        <PublicLayout auth={auth}>
            <Head title={`Pembayaran ${p.code} · PNJ Prime`} />

            <div className="mx-auto w-full max-w-[640px] px-4 py-8 sm:px-6">
                {/* 1. Header */}
                <div>
                    <a
                        href={navHref('customer.pengajuan.show', { id: p.id }, role)}
                        className="inline-flex items-center gap-1.5 rounded-full border border-transparent px-3 py-1.5 text-xs font-semibold text-[var(--color-muted)] transition hover:border-[var(--color-border)] hover:bg-[var(--color-surface)] hover:text-[var(--color-ink)]"
                    >
                        <ArrowLeft className="h-3.5 w-3.5" />
                        <span>Kembali ke Detail</span>
                    </a>
                </div>

                <div className="mt-4">
                    <h1 className="font-display text-3xl font-bold tracking-tight text-[var(--color-ink)] sm:text-4xl">
                        Pembayaran Layanan
                    </h1>
                    <p className="mt-1 text-xs text-[var(--color-muted)]">
                        {p.code} · {p.layanan}
                    </p>
                </div>

                {/* 2. Amount (the hero of the page) */}
                <div className="relative mt-6 overflow-hidden rounded-2xl border border-[var(--color-border)] bg-white p-6 shadow-card sm:p-7">
                    <div className="pointer-events-none absolute inset-x-0 top-0 h-[2px] bg-gradient-to-r from-[var(--color-gold)] via-[var(--color-accent)] to-[var(--color-gold)]" aria-hidden />
                    <span className="block text-xs text-[var(--color-muted)]">
                        Total tagihan
                    </span>
                    <div className="mt-1 font-display text-4xl font-bold tracking-tight text-[var(--color-ink)] tabular-nums sm:text-5xl">
                        {fmt(total)}
                    </div>
                    <div className="mt-2 flex items-center gap-2 text-xs text-[var(--color-muted)]">
                        <span
                            className="inline-block h-2 w-2 rounded-full"
                            style={{
                                background: isPaid ? 'var(--color-accent)' : isExpired ? 'var(--color-danger)' : 'var(--color-gold)'
                            }}
                            aria-hidden
                        />
                        <span>{isPaid ? 'Lunas' : isExpired ? 'Kedaluwarsa' : 'Menunggu pembayaran'}</span>
                    </div>

                    {/* Multiple line items definition list (tarif, add-ons, PPN, total) */}
                    {(items.length > 0 || ppn > 0) && (
                        <dl className="mt-4 space-y-1.5 border-t border-[var(--color-border)] pt-3 text-xs text-[var(--color-muted)]">
                            {subtotal > 0 && items.length === 0 && (
                                <div className="flex justify-between">
                                    <span>Tarif layanan</span>
                                    <span className="tabular-nums text-[var(--color-ink)]">{fmt(subtotal)}</span>
                                </div>
                            )}
                            {items.map((it, idx) => (
                                <div key={idx} className="flex justify-between">
                                    <span>
                                        {it.nama} {it.qty && it.qty > 1 ? `(${it.qty}x)` : ''}
                                    </span>
                                    <span className="tabular-nums text-[var(--color-ink)]">{fmt(it.total)}</span>
                                </div>
                            ))}
                            {ppn > 0 && (
                                <div className="flex justify-between text-[var(--color-muted)]">
                                    <span>PPN{tagihan.ppn_rate ? ` (${tagihan.ppn_rate}%)` : ''}</span>
                                    <span className="tabular-nums">{fmt(ppn)}</span>
                                </div>
                            )}
                            {ongkir > 0 && (
                                <div className="flex justify-between text-[var(--color-muted)]">
                                    <span>Ongkir{ongkirDetail?.courier ? ` (${String(ongkirDetail.courier).toUpperCase()}${ongkirDetail.service ? ` · ${ongkirDetail.service}` : ''})` : ''}</span>
                                    <span className="tabular-nums">{fmt(ongkir)}</span>
                                </div>
                            )}
                            <div className="flex justify-between font-semibold text-[var(--color-ink)] pt-1 border-t border-[var(--color-border)]">
                                <span>Total</span>
                                <span className="tabular-nums">{fmt(total)}</span>
                            </div>
                        </dl>
                    )}
                </div>

                {/* 3. Action Section */}
                <div className="mt-6 space-y-4">
                    {/* Error message */}
                    {errorMessage && (
                        <div className="rounded-xl border border-red-200 bg-red-50 p-3.5 text-xs font-medium text-red-700">
                            {errorMessage}
                        </div>
                    )}

                    {/* Status Polling Line */}
                    {polling && (
                        <p className="text-xs text-[var(--color-muted)] animate-pulse">
                            Memeriksa status pembayaran...
                        </p>
                    )}

                    {/* Buttons depending on state */}
                    {isPaid ? (
                        <div className="space-y-3 pt-2">
                            <div className="flex items-center gap-2 rounded-xl border border-[var(--color-accent-tint)] bg-[var(--color-accent-tint)] px-4 py-3.5 text-xs font-medium text-[var(--color-accent-hover)]">
                                <CheckCircle2 className="h-4 w-4 text-[var(--color-accent)] shrink-0" />
                                <span>Pembayaran diterima. Pengajuan Anda sedang diproses.</span>
                            </div>
                            <Link
                                href={navHref('customer.pengajuan.show', { id: p.id }, role)}
                                className="inline-flex w-full items-center justify-center rounded-full border border-[var(--color-border)] bg-white py-3 text-sm font-semibold text-[var(--color-ink)] transition hover:border-[var(--color-accent)] hover:bg-[var(--color-accent-tint)]"
                            >
                                Kembali ke Detail Pengajuan
                            </Link>
                        </div>
                    ) : isExpired ? (
                        <div className="space-y-3 pt-2">
                            <div className="rounded-xl border border-red-200 bg-red-50 px-4 py-3.5 text-xs font-medium text-red-700">
                                Pembayaran kedaluwarsa. Silakan buat pembayaran baru.
                            </div>
                            <button
                                type="button"
                                disabled={loading || polling}
                                onClick={handlePayClick}
                                className="w-full rounded-full bg-[var(--color-accent)] py-3.5 text-sm font-semibold text-[var(--color-bg)] shadow-sm transition hover:bg-[var(--color-accent-hover)] active:scale-[0.99] disabled:cursor-not-allowed disabled:opacity-40"
                            >
                                {loading ? 'Menyiapkan...' : 'Buat pembayaran baru'}
                            </button>
                        </div>
                    ) : (
                        <div className="pt-2 sticky bottom-4 sm:static bg-white/90 sm:bg-transparent backdrop-blur-sm sm:backdrop-blur-none py-2 sm:py-0">
                            <button
                                type="button"
                                disabled={loading || polling}
                                onClick={handlePayClick}
                                className="w-full rounded-full bg-[var(--color-accent)] py-3.5 text-sm font-semibold text-[var(--color-bg)] shadow-sm transition hover:bg-[var(--color-accent-hover)] active:scale-[0.99] disabled:cursor-not-allowed disabled:opacity-40"
                            >
                                {loading ? 'Memproses...' : 'Bayar sekarang'}
                            </button>
                            <p className="mt-2 text-center text-xs text-[var(--color-muted)]">
                                Pembayaran diproses secara instan dan aman via Midtrans.
                            </p>
                        </div>
                    )}
                </div>
            </div>
        </PublicLayout>
    );
}
