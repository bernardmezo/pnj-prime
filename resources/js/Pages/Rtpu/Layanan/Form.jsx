import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, ImagePlus, Plus, Save, ZoomIn } from 'lucide-react';
import { useEffect, useState } from 'react';
import DashboardLayout from '@/Layouts/DashboardLayout';
import OpsiEditor from '@/Components/OpsiEditor';
import { resolveImageUrl } from '@/Components/Public/CatalogCard';
import Switch from '@/Components/ui/Switch';
import { Card, FadeIn, Field, PrimaryButton, inputClass, inputStyleProps } from '@/Components/ui';
import { renumberOpsi, serializeOpsi, toOpsiRow } from '@/lib/opsi';
import { priceError } from '@/lib/priceValidation';

function PhotoPreview({ file, src, label, onRemove, onZoom }) {
    const [objectUrl, setObjectUrl] = useState(null);
    useEffect(() => {
        if (!file) return undefined;
        const url = URL.createObjectURL(file);
        setObjectUrl(url);
        return () => URL.revokeObjectURL(url);
    }, [file]);
    const imageUrl = file ? objectUrl : src;
    return imageUrl && (
        <div className="relative rounded-2xl border border-border bg-bg p-1 shadow-sm">
            <button type="button" aria-label={`Perbesar ${label}`} onClick={() => onZoom(imageUrl)} className="group relative block h-24 w-full overflow-hidden rounded-xl bg-surface focus-visible:ring-2 focus-visible:ring-accent">
                <img src={imageUrl} alt={label} className="h-full w-full object-cover transition group-hover:scale-105" />
                <span className="absolute inset-0 flex items-center justify-center bg-black/40 text-white opacity-0 transition group-hover:opacity-100 group-focus-visible:opacity-100"><ZoomIn className="h-5 w-5" /></span>
            </button>
            <p className="truncate p-1 text-center text-xs text-muted">{label}</p>
            {onRemove && <button type="button" aria-label={`Hapus foto ${label}`} onClick={onRemove} className="absolute right-2 top-2 rounded-full bg-red-600 px-2 py-1 text-xs text-white hover:bg-red-700">✕</button>}
        </div>
    );
}

// Form fields vary by tipe; category is derived server-side from tipe.
const FIELDS = {
    jasa: [
        { key: 'name', label: 'Nama jasa', type: 'text', ph: 'mis. Uji Kuat Tekan Beton' },
        { key: 'desc', label: 'Deskripsi', type: 'textarea', ph: 'Ruang lingkup layanan…' },
        { key: 'price', label: 'Tarif dasar (Rp)', type: 'number', ph: '350000' },
        { key: 'cost_price', label: 'Harga Modal (Rp)', type: 'number', ph: 'Harga modal/biaya produksi', readonly: 'isOwnerOnly' },
        { key: 'location', label: 'Lokasi', type: 'text', ph: 'Lab Struktur, Gedung A' },

    ],
    ruangan: [
        { key: 'name', label: 'Nama ruangan', type: 'text', ph: 'mis. Aula Gedung Serbaguna' },
        { key: 'capacity', label: 'Kapasitas (orang)', type: 'number', ph: '300' },
        { key: 'location', label: 'Gedung / lokasi', type: 'text', ph: 'Gedung Serbaguna Lt.1' },
        { key: 'price', label: 'Tarif (Rp)', type: 'number', ph: '2500000' },
        { key: 'cost_price', label: 'Harga Modal (Rp)', type: 'number', ph: 'Harga modal/biaya produksi', readonly: 'isOwnerOnly' },
        { key: 'satuan', label: 'Satuan Tarif', type: 'select', ph: 'Pilih satuan', options: [{v:'hari',l:'Per hari'},{v:'jam',l:'Per jam'}] },
        { key: 'facilities', label: 'Fasilitas', type: 'textarea', ph: 'Proyektor, sound system, AC…' },

    ],
    produk: [
        { key: 'name', label: 'Nama produk', type: 'text', ph: 'mis. Alat Uji Kualitas Air' },
        { key: 'category', label: 'Kategori', type: 'text', ph: 'Alat Uji' },
        { key: 'price', label: 'Harga (Rp)', type: 'number', ph: '2450000' },
        { key: 'cost_price', label: 'Harga Modal (Rp)', type: 'number', ph: 'Harga modal/biaya produksi', readonly: 'isOwnerOnly' },
        { key: 'stock', label: 'Stok', type: 'number', ph: '16' },
        { key: 'specs', label: 'Spesifikasi', type: 'textarea', ph: 'Spesifikasi teknis…' },

    ],
};

const TYPE_LABEL = { jasa: 'Jasa', ruangan: 'Ruangan', produk: 'Produk' };

export default function LayananForm({ auth, tipe = 'jasa', initial = null, suggestions = [], categories = [] }) {
    const existing = initial;
    const isEdit = Boolean(existing?.id);
    const initialOpsi = (existing?.opsi ?? []).map((row, i) => toOpsiRow({ ...row, tipe }, i));
    const [opsi, setOpsi] = useState(initialOpsi);
    const [zoomUrl, setZoomUrl] = useState(null);
    useEffect(() => {
        if (!zoomUrl) return undefined;
        const closeOnEscape = (event) => { if (event.key === 'Escape') setZoomUrl(null); };
        window.addEventListener('keydown', closeOnEscape);
        return () => window.removeEventListener('keydown', closeOnEscape);
    }, [zoomUrl]);
    const { data, setData, post, transform, processing, errors } = useForm({
        tipe,
        name: existing?.name ?? '',
        category_id: existing?.category_id ?? '', target_audience: existing?.target_audience ?? 'publik', description: existing?.description ?? '',
        availability_status: existing?.availability_status ?? 'tersedia', preorder_duration: existing?.preorder_duration ?? '',
        weight: existing?.weight ?? '', length: existing?.length ?? '', width: existing?.width ?? '', height: existing?.height ?? '',
        operational_days: (existing?.operational_days ?? [1, 2, 3, 4, 5]).map(Number), operational_start: existing?.operational_start ?? '08:00', operational_end: existing?.operational_end ?? '16:00',
        desc: existing?.desc ?? '',
        price: existing?.price ?? '',
        cost_price: existing?.cost_price ?? '',
        location: existing?.location ?? '',
        capacity: existing?.capacity ?? '',
        facilities: existing?.facilities ?? '',
        category: existing?.category ?? '',
        stock: existing?.stock ?? '',
        specs: existing?.specs ?? '',
        photo: null,
        images: [], existing_images: existing?.images ?? [],
        video_url: existing?.video_url ?? '', video_file: null, remove_video: false,
        satuan: existing?.satuan ?? 'hari',
        active: existing ? existing.status !== 'Nonaktif' : true,
        opsi: serializeOpsi(initialOpsi),
    });

    const isPengelola = auth?.user?.role === 'admin_pengelola';
    const isOwner = !isEdit || Boolean(existing?.owner_id && auth?.user?.id && existing.owner_id === auth.user.id);
    const [priceSubmitted, setPriceSubmitted] = useState(false);
    const priceErrors = {
        price: priceError(data.price, { required: true, max: 10000000000 }),
        cost_price: priceError(data.cost_price, { max: 10000000000 }),
    };

    const comparisonCost = isOwner ? data.cost_price : existing?.cost_price;
    const priceComparisonError = !isPengelola && !priceErrors.price && comparisonCost !== '' && comparisonCost != null && !priceError(comparisonCost, { max: 10000000000 }) && Number(comparisonCost) > Number(data.price)
        ? 'Harga modal tidak boleh melebihi harga jual.' : '';

    const onOpsiChange = (rows) => {
        setOpsi(rows);
        setData('opsi', serializeOpsi(rows));
    };

    const submit = (e) => {
        e.preventDefault();
        setPriceSubmitted(true);
        if ((!isPengelola && priceErrors.price) || (isOwner && priceErrors.cost_price) || priceComparisonError) return;
        transform((values) => {
            const payload = { ...values, ...(isEdit ? { _method: 'PATCH' } : {}) };
            if (!payload.category_id) delete payload.category_id;
            if (tipe !== 'produk') { delete payload.stock; ['availability_status', 'preorder_duration', 'weight', 'length', 'width', 'height'].forEach((key) => delete payload[key]); }
            else ['operational_days', 'operational_start', 'operational_end'].forEach((key) => delete payload[key]);
            const ordered = renumberOpsi(opsi);
            payload.opsi = serializeOpsi(ordered).map((row, index) => ordered[index].foto_file ? { ...row, foto: ordered[index].foto_file } : row);
            payload.existing_images_present = 1;
            if (values.opsi.length === 0) payload.opsi_present = 1;
            return payload;
        });
        post(isEdit ? route('rtpu.layanan.update', existing.id) : route('rtpu.layanan.store'), { forceFormData: true });
    };

    return (
        <DashboardLayout title={isEdit ? 'Ubah Layanan' : 'Tambah Layanan'} breadcrumb={`Admin RTPU / Kelola Layanan / ${isEdit ? 'Ubah' : 'Tambah'}`} activeKey="layanan">
            <Head title={`${isEdit ? 'Ubah' : 'Tambah'} ${TYPE_LABEL[tipe]} · PNJ Prime`} />
            <FadeIn>
                <div className="mx-auto max-w-7xl space-y-6 pb-12">
                    <div className="relative flex flex-col gap-4 overflow-hidden rounded-2xl border border-border bg-bg p-6 shadow-card sm:flex-row sm:items-center sm:justify-between sm:p-7">
                        <div className="pointer-events-none absolute inset-x-0 top-0 h-0.5 bg-gradient-to-r from-gold via-accent to-gold" aria-hidden="true" />
                        <div>
                            <span className="mb-2 inline-block rounded-full bg-accent/10 px-3 py-1 text-xs font-semibold text-accent">Tipe: {TYPE_LABEL[tipe]}</span>
                            <h1 className="font-display text-2xl font-bold tracking-tight text-ink sm:text-3xl">{isEdit ? 'Ubah' : 'Tambah'} Layanan {TYPE_LABEL[tipe]}</h1>
                            <p className="mt-1.5 text-sm leading-relaxed text-muted">Lengkapi data layanan. Status aktif menentukan tampil tidaknya layanan di katalog.</p>
                        </div>
                        <Link href={route('rtpu.layanan')} className="inline-flex w-fit items-center gap-2 rounded-xl border border-border px-4 py-2 text-xs font-semibold text-ink transition hover:bg-surface">
                            <ArrowLeft className="h-4 w-4" /> Kembali
                        </Link>
                    </div>
                    {existing?.curation_status === 'rejected' && <div role="alert" className="rounded-xl border border-danger bg-surface p-4 text-sm">Ditolak: {existing.rejection_reason}. Perbaiki data dan simpan untuk mengajukan ulang.</div>}
                    <div className="grid grid-cols-1 items-start gap-6 lg:grid-cols-12">
                        <div className="min-w-0 lg:col-span-8">
                            <Card className="rounded-2xl border-border p-5 shadow-sm sm:p-8">
                                <form onSubmit={submit} className="space-y-6">
                    <section className="space-y-6 [&_label]:text-xs [&_label]:font-bold [&_label]:uppercase [&_label]:tracking-wider [&_label]:!text-muted">
                        <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                    {FIELDS[tipe].map((f) => {
                        const isCostPrice = f.key === 'cost_price';
                        const isReadonly = f.readonly === 'isOwnerOnly' ? !isOwner : false;
                        const isDisabled = (isPengelola && f.key === 'price') || isReadonly;
                        const clientError = (!isDisabled && priceErrors[f.key] && (data[f.key] !== '' || priceSubmitted) ? priceErrors[f.key] : '') || (f.key === (isOwner ? 'cost_price' : 'price') ? priceComparisonError : '');
                        return (
                            <Field key={f.key} className={f.type === 'textarea' || f.type === 'file' || f.key === 'name' ? 'md:col-span-2' : undefined} label={f.label} htmlFor={`layanan-${f.key}`} error={clientError || errors[f.key]}>
                                {f.type === 'textarea' ? (
                                    <textarea id={`layanan-${f.key}`} value={data[f.key]} onChange={(e) => setData(f.key, e.target.value)} rows={3} placeholder={f.ph} disabled={isDisabled} className={inputClass} {...inputStyleProps()} />
                                ) : f.type === 'select' ? (
                                    <select id={`layanan-${f.key}`} value={data[f.key]} onChange={(e) => setData(f.key, e.target.value)} disabled={isDisabled} className={inputClass} {...inputStyleProps()}>
                                        <option value="" disabled>{f.ph}</option>
                                        {f.options?.map((opt) => (
                                            <option key={opt.v} value={opt.v}>{opt.l}</option>
                                        ))}
                                    </select>
                                ) : f.type === 'file' ? (
                                    <input id={`layanan-${f.key}`} type="file" accept="image/*" onChange={(e) => setData(f.key, e.target.files?.[0] ?? null)} className={inputClass} {...inputStyleProps()} />
                                ) : f.key === 'price' || isCostPrice ? (
                                    <div className="relative">
                                        <span aria-hidden="true" className="pointer-events-none absolute inset-y-0 left-4 flex items-center text-sm text-muted">Rp</span>
                                        <input id={`layanan-${f.key}`} type="text" inputMode="numeric" aria-invalid={Boolean(clientError || errors[f.key])} value={String(data[f.key] ?? '').replace(/\B(?=(\d{3})+(?!\d))/g, '.')} onChange={(e) => setData(f.key, e.target.value.replace(/\D/g, ''))} placeholder={f.ph} disabled={isDisabled} className={`${inputClass} !pl-12`} {...inputStyleProps()} />
                                    </div>
                                ) : (
                                    <input id={`layanan-${f.key}`} type={f.type} aria-invalid={Boolean(clientError || errors[f.key])} value={data[f.key]} onChange={(e) => setData(f.key, e.target.value)} placeholder={f.ph} disabled={isDisabled} className={inputClass} {...inputStyleProps()} />
                                )}
                                {isPengelola && f.key === 'price' && (
                                    <p className="mt-1 text-xs" style={{ color: 'var(--color-muted)' }}>
                                        Harga ditetapkan oleh Admin RTPU. Hubungi admin untuk perubahan harga.
                                    </p>
                                )}
                                {isCostPrice && !isOwner && isEdit && (
                                    <p className="mt-1 text-xs" style={{ color: 'var(--color-muted)' }}>
                                        Harga modal hanya dapat diubah oleh pemilik produk yang mengajukan.
                                    </p>
                                )}
                            </Field>
                        );
                    })}
                        </div>
                        <div className="grid grid-cols-1 gap-5 md:grid-cols-2">
                    <Field label="Kategori" htmlFor="category-id" error={errors.category_id}>
                        <select id="category-id" value={data.category_id} onChange={(e) => setData('category_id', e.target.value)} className={inputClass} {...inputStyleProps()}><option value="">Kategori utama (bawaan)</option>{categories.map((c) => <option key={c.id} value={c.id}>{[c.parent_name, c.name].filter(Boolean).join(' / ')}</option>)}</select>
                    </Field>
                    <Field label="Target pengguna" htmlFor="target-audience" error={errors.target_audience}><select id="target-audience" value={data.target_audience} onChange={(e) => setData('target_audience', e.target.value)} className={inputClass} {...inputStyleProps()}><option value="publik">Publik</option><option value="internal_pnj">Internal PNJ</option></select></Field>
                        </div>
                    </section>
                    {tipe === 'produk' ? <section className="space-y-4 rounded-2xl border border-border bg-surface p-4 sm:p-5"><h2 className="font-display text-lg font-bold text-ink">Ketersediaan & pengiriman</h2><div className="grid grid-cols-1 gap-5 md:grid-cols-2">
                        <Field label="Ketersediaan" htmlFor="availability-status" error={errors.availability_status}><select id="availability-status" value={data.availability_status} onChange={(e) => setData('availability_status', e.target.value)} className={inputClass} {...inputStyleProps()}><option value="tersedia">Tersedia</option><option value="preorder">Pre-order</option></select></Field>
                        {data.availability_status === 'preorder' && <Field label="Estimasi pre-order" htmlFor="preorder-duration" error={errors.preorder_duration}><input id="preorder-duration" value={data.preorder_duration} onChange={(e) => setData('preorder_duration', e.target.value)} className={inputClass} {...inputStyleProps()} /></Field>}
                        {[['weight', 'Berat (gram)'], ['length', 'Panjang (cm)'], ['width', 'Lebar (cm)'], ['height', 'Tinggi (cm)']].map(([key, label]) => <Field key={key} label={label} htmlFor={key} error={errors[key]}><input id={key} type="number" min="1" value={data[key]} onChange={(e) => setData(key, e.target.value)} className={inputClass} {...inputStyleProps()} /></Field>)}
                    </div></section> : <section className="space-y-4 rounded-2xl border border-border bg-surface p-4 sm:p-5"><h2 className="font-display text-lg font-bold">Hari & jam operasional layanan</h2>
                        <div className="flex flex-wrap gap-3">{[[1, 'Senin'], [2, 'Selasa'], [3, 'Rabu'], [4, 'Kamis'], [5, 'Jumat'], [6, 'Sabtu'], [7, 'Minggu']].map(([day, label]) => <label key={day} className="flex items-center gap-2 text-sm"><input type="checkbox" checked={data.operational_days.includes(day)} onChange={(e) => setData('operational_days', e.target.checked ? [...data.operational_days, day].sort((a, b) => a - b) : data.operational_days.filter((d) => d !== day))} />{label}</label>)}</div>
                        {errors.operational_days && <p className="text-sm text-red-600">{errors.operational_days}</p>}
                        <div className="grid grid-cols-1 gap-5 md:grid-cols-2">
                        {[['operational_start', 'Jam mulai'], ['operational_end', 'Jam selesai']].map(([key, label]) => <Field key={key} label={label} htmlFor={key} error={errors[key]}><input id={key} type="time" value={data[key]} onChange={(e) => setData(key, e.target.value)} className={inputClass} {...inputStyleProps()} /></Field>)}
                        </div>
                    </section>}
                    <section className="space-y-6 [&_label]:text-xs [&_label]:font-bold [&_label]:uppercase [&_label]:tracking-wider [&_label]:!text-muted">
                    <div className="space-y-6">
                        <Field label="Foto Utama / Thumbnail" htmlFor="layanan-photo" error={errors.photo}>
                            <p className="mb-2 text-[11px] text-muted">Digunakan sebagai gambar utama pada katalog e-commerce dan kartu produk. Maksimal 2 MB per gambar.</p>
                            <label htmlFor="layanan-photo" className="group flex cursor-pointer items-center justify-center gap-2 rounded-2xl border-2 border-dashed border-border bg-surface/50 p-4 text-xs font-semibold text-muted transition hover:border-accent hover:bg-accent/5"><ImagePlus className="h-5 w-5" /> Klik untuk pilih foto utama</label><input id="layanan-photo" type="file" accept="image/*" onChange={(e) => { const file = e.target.files?.[0]; if (file) setData('photo', file); e.target.value = ''; }} className="sr-only" />
                            {(data.photo || existing?.photo) && <div className="mt-3 w-36"><PhotoPreview file={data.photo} src={existing?.photo ? resolveImageUrl(existing.photo) : null} label="Foto utama" onZoom={setZoomUrl} onRemove={data.photo ? () => setData('photo', null) : null} /></div>}
                        </Field>
                        <Field label="Foto Galeri Tambahan" htmlFor="gallery" error={errors.images || errors['images.0'] || errors.existing_images}>
                            <p className="mb-2 text-[11px] text-muted">Pilih foto satu per satu atau sekaligus banyak. Maksimal 2 MB per gambar. Klik pada foto untuk memperbesar.</p>
                            <label htmlFor="gallery" className="group flex cursor-pointer items-center justify-center gap-2 rounded-2xl border-2 border-dashed border-border bg-surface/50 p-5 text-xs font-semibold text-muted transition hover:border-accent hover:bg-accent/5"><Plus className="h-5 w-5" /> Tambah Foto ke Galeri</label><input id="gallery" type="file" multiple accept="image/jpeg,image/png,image/webp" onChange={(e) => { const files = Array.from(e.target.files ?? []); if (files.length) setData('images', [...data.images, ...files]); e.target.value = ''; }} className="sr-only" />
                            <div className="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4">
                                {data.images.map((file, index) => <PhotoPreview key={`new-${index}`} file={file} label={file.name} onZoom={setZoomUrl} onRemove={() => setData('images', data.images.filter((_, i) => i !== index))} />)}
                                {data.existing_images.map((image, index) => <PhotoPreview key={`saved-${index}`} src={resolveImageUrl(image)} label={`galeri tersimpan ${index + 1}`} onZoom={setZoomUrl} onRemove={() => setData('existing_images', data.existing_images.filter((_, i) => i !== index))} />)}
                            </div>
                        </Field>
                    </div>
                    <Field label="Tautan video" htmlFor="video-url" error={errors.video_url}><input id="video-url" type="url" value={data.video_url} onChange={(e) => setData('video_url', e.target.value)} className={inputClass} {...inputStyleProps()} /></Field>
                    <Field label="File video" htmlFor="video-file" error={errors.video_file}><input id="video-file" type="file" accept="video/mp4,video/quicktime,video/x-msvideo,video/x-ms-wmv" onChange={(e) => setData('video_file', e.target.files?.[0] ?? null)} className={inputClass} {...inputStyleProps()} /><p className="text-xs">MP4, MOV, AVI, WMV; maksimal 50 MB.</p></Field>
                    {isEdit && (
                        <section className="space-y-3">
                            <h2 className="font-display text-lg font-bold" style={{ color: 'var(--color-ink)' }}>Media tersimpan</h2>


                            {existing.video_path && !data.remove_video && <><video controls className="max-h-64 w-full" src={resolveImageUrl(existing.video_path)} /><button type="button" onClick={() => setData('remove_video', true)}>Hapus video tersimpan</button></>}
                            {existing.video_url && <a href={existing.video_url} target="_blank" rel="noopener noreferrer" className="text-sm underline" style={{ color: 'var(--color-accent)' }}>Buka video</a>}
                        </section>
                    )}
                    </section>
                    <Field label="Deskripsi lengkap" htmlFor="description" error={errors.description}><textarea id="description" value={data.description} onChange={(e) => setData('description', e.target.value)} rows={4} className={inputClass} {...inputStyleProps()} /></Field>
                    <div className="rounded-xl border border-border bg-surface p-4">
                    <Switch
                        checked={Boolean(data.active)}
                        onChange={(v) => setData('active', v)}
                        label="Status aktif (tampil di katalog)"
                    />

                    </div>
                    <section className="space-y-4 rounded-2xl border border-border bg-surface p-4 sm:p-5">
                    <div>
                        <h2 className="font-display text-lg font-bold" style={{ color: 'var(--color-ink)' }}>Kelengkapan & Add-on</h2>
                        <p className="mt-0.5 text-[13px]" style={{ color: 'var(--color-muted)' }}>
                            Item “Termasuk” gratis, add-on opsional dipilih pelanggan saat mengajukan.
                        </p>
                    </div>
                    <OpsiEditor value={opsi} onChange={onOpsiChange} tipe={tipe} suggestions={suggestions} />
                    {Object.entries(errors).filter(([key]) => key.startsWith('opsi.')).map(([key, message]) => <p key={key} role="alert" className="text-sm text-red-600">{key}: {message}</p>)}

                    </section>
                    <PrimaryButton disabled={processing} className="justify-center"><Save className="mr-1.5 h-4 w-4" />
                        {processing ? 'Menyimpan…' : isEdit ? 'Simpan Perubahan' : 'Tambah Layanan'}
                    </PrimaryButton>
                                </form>
                            </Card>
                        </div>
                        <aside className="space-y-6 lg:col-span-4">
                            <Card className="rounded-2xl border-border bg-gradient-to-br from-accent/5 via-bg to-bg p-6 shadow-sm">
                                <h2 className="mb-2 text-sm font-bold text-ink">Panduan layanan {TYPE_LABEL[tipe]}</h2>
                                <ul className="list-inside list-disc space-y-2 text-xs leading-relaxed text-muted">
                                    <li>Pastikan nama, kategori, dan target pengguna sesuai dengan layanan.</li>
                                    <li>Lengkapi harga dan rincian agar pelanggan memahami layanan yang ditawarkan.</li>
                                    <li>Tambahkan foto dan media untuk memperjelas informasi di katalog.</li>
                                    <li>Gunakan opsi dan add-on untuk menjelaskan item yang termasuk atau tersedia secara tambahan.</li>
                                </ul>
                            </Card>
                            <Card className="rounded-2xl border-border p-6 shadow-sm">
                                <h2 className="mb-2 text-sm font-bold text-ink">Status katalog</h2>
                                <p className="text-xs leading-relaxed text-muted">Status aktif menentukan tampil tidaknya layanan di katalog.</p>
                            </Card>
                        </aside>
                    </div>
                </div>
            </FadeIn>
            {zoomUrl && <div role="dialog" aria-modal="true" aria-label="Pratinjau foto" onClick={() => setZoomUrl(null)} className="fixed inset-0 z-50 flex items-center justify-center bg-black/85 p-4">
                <div className="relative" onClick={(event) => event.stopPropagation()}>
                    <button type="button" autoFocus aria-label="Tutup pratinjau foto" onClick={() => setZoomUrl(null)} className="absolute right-2 top-2 rounded-full bg-bg px-3 py-2 text-ink">✕</button>
                    <img src={zoomUrl} alt="Pratinjau diperbesar" className="max-h-[85vh] max-w-full rounded-xl object-contain" />
                </div>
            </div>}
        </DashboardLayout>
    );
}
