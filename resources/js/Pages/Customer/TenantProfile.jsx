import { useRef } from 'react';
import { Head, useForm } from '@inertiajs/react';
import { Building2, FileCheck2, ShieldCheck, Upload } from 'lucide-react';
import PublicLayout from '@/Layouts/PublicLayout';
import NumericInput from '@/Components/ui/NumericInput';
import {
    Card,
    Field,
    PageHeader,
    PrimaryButton,
    SecondaryButton,
    StatusBadge,
    inputClass,
    inputStyleProps,
} from '@/Components/ui';

const ACCOUNT_TYPES = {
    'Masyarakat umum': {
        label: 'Masyarakat umum',
        nameLabel: 'Nama lengkap sesuai identitas',
        description: 'Profil pribadi untuk masyarakat yang menggunakan layanan PNJ PRIME.',
    },
    'Industri/Perusahaan': {
        label: 'Industri/Perusahaan',
        nameLabel: 'Nama usaha atau perusahaan',
        description: 'Profil perusahaan untuk kebutuhan pengajuan layanan.',
    },
    'Mitra kerja sama': {
        label: 'Mitra kerja sama',
        nameLabel: 'Nama mitra atau instansi',
        description: 'Profil mitra untuk menghubungkan pengajuan dengan kerja sama yang berjalan.',
    },
    'Perguruan tinggi/lembaga lain': {
        label: 'Perguruan tinggi/lembaga lain',
        nameLabel: 'Nama perguruan tinggi atau lembaga',
        description: 'Profil lembaga untuk kebutuhan pengajuan layanan lintas institusi.',
    },
};

export default function TenantProfilePage({ auth, tenant, pdp_consented, pdp_consent_at, flash }) {
    const user = auth?.user;
    const isSso = user?.account_origin === 'sso_pnj';
    const accountType = ACCOUNT_TYPES[user?.user_type] ?? {
        label: user?.user_type === 'civitas' ? 'Civitas PNJ' : 'Customer eksternal',
        nameLabel: 'Nama lengkap atau nama instansi',
        description: 'Profil customer untuk kebutuhan pengajuan dan verifikasi layanan.',
    };
    const { data, setData, post, processing, errors, reset } = useForm({
        company_name: tenant?.company_name ?? user?.institution ?? '',
        nik: '',
        npwp: '',
        ktp: null,
    });
    const fileInputRef = useRef(null);

    const handleSubmit = (event) => {
        event.preventDefault();
        post(route('customer.tenant.store'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                reset('nik', 'npwp', 'ktp');
                if (fileInputRef.current) {
                    fileInputRef.current.value = '';
                }
            },
        });
    };

    const textField = (id, label, extra = {}) => (
        <Field label={label} htmlFor={id} error={errors[id]}>
            {id === 'nik' || id === 'npwp' ? <NumericInput
                id={id}
                className={inputClass}
                value={data[id] ?? ''}
                onChange={(value) => setData(id, value)}
                aria-invalid={errors[id] ? 'true' : undefined}
                disabled={processing}
                {...inputStyleProps()}
                {...extra}
            /> : <input
                id={id}
                className={inputClass}
                value={data[id] ?? ''}
                onChange={(event) => setData(id, event.target.value)}
                aria-invalid={errors[id] ? 'true' : undefined}
                disabled={processing}
                {...inputStyleProps()}
                {...extra}
            />}
        </Field>
    );

    return (
        <PublicLayout auth={auth}>
            <Head title="Profil eksternal" />
            <div className="mx-auto w-full max-w-6xl px-4 py-8 sm:px-6 sm:py-12">
                <PageHeader
                    title="Profil customer eksternal"
                    desc="Akun customer eksternal langsung aktif. Lengkapi profil untuk mulai menggunakan layanan tanpa menunggu persetujuan Admin RTPU."
                />

                {isSso ? (
                    <Card className="p-6 sm:p-8">
                        <div className="flex items-start gap-4">
                            <span
                                className="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl"
                                style={{ background: 'var(--color-accent-tint)', color: 'var(--color-accent)' }}
                            >
                                <ShieldCheck className="h-6 w-6" aria-hidden="true" />
                            </span>
                            <div>
                                <h2 className="font-display text-lg font-bold" style={{ color: 'var(--color-ink)' }}>
                                    Akun Civitas PNJ
                                </h2>
                                <p className="mt-1 text-sm leading-relaxed" style={{ color: 'var(--color-muted)' }}>
                                    Akun yang masuk melalui SSO PNJ tidak perlu mengisi profil tenant eksternal.
                                </p>
                                <SecondaryButton href={route('dashboard')} className="mt-5">
                                    Kembali ke dashboard
                                </SecondaryButton>
                            </div>
                        </div>
                    </Card>
                ) : (
                    <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1.45fr)_minmax(260px,0.75fr)]">
                        <section className="space-y-6" aria-label="Profil customer eksternal">
                            <Card className="p-5 sm:p-6">
                                <div className="flex flex-wrap items-start justify-between gap-4">
                                    <div>
                                        <p className="text-xs font-semibold uppercase tracking-wide" style={{ color: 'var(--color-muted)' }}>
                                            Status akun
                                        </p>
                                        <h2 className="mt-1 font-display text-lg font-bold" style={{ color: 'var(--color-ink)' }}>
                                            Tidak perlu verifikasi Admin RTPU
                                        </h2>
                                        <p className="mt-1 text-sm" style={{ color: 'var(--color-muted)' }}>
                                            Akun langsung aktif setelah mendaftar. Profil dapat diperbarui kapan saja.
                                        </p>
                                    </div>
                                    <StatusBadge label="Langsung aktif" tone="teal" />
                                </div>
                            </Card>

                            {flash?.success && (
                                <div
                                    role="status"
                                    className="rounded-2xl border p-4 text-sm"
                                    style={{ borderColor: 'var(--color-success)', background: 'var(--color-success-tint)', color: 'var(--color-success)' }}
                                >
                                    {flash.success}
                                </div>
                            )}
                            {flash?.error && (
                                <div
                                    role="alert"
                                    className="rounded-2xl border p-4 text-sm"
                                    style={{ borderColor: 'var(--color-danger)', background: 'var(--color-danger-tint)', color: 'var(--color-danger)' }}
                                >
                                    {flash.error}
                                </div>
                            )}

                            <Card className="p-5 sm:p-7">
                                <div className="mb-6 flex items-center gap-3">
                                    <span
                                        className="flex h-10 w-10 items-center justify-center rounded-xl"
                                        style={{ background: 'var(--color-accent-tint)', color: 'var(--color-accent)' }}
                                    >
                                        <Building2 className="h-5 w-5" aria-hidden="true" />
                                    </span>
                                    <div>
                                        <h2 className="font-display text-lg font-bold" style={{ color: 'var(--color-ink)' }}>
                                            Data profil
                                        </h2>
                                        <p className="text-sm" style={{ color: 'var(--color-muted)' }}>
                                            Jenis customer: {accountType.label}
                                        </p>
                                    </div>
                                </div>

                                <form onSubmit={handleSubmit} className="space-y-6">
                                    <div className="grid gap-5 sm:grid-cols-2">
                                        <div className="sm:col-span-2">
                                            {textField(
                                                'company_name',
                                                <>
                                                    {accountType.nameLabel}
                                                    <span className="ml-1" style={{ color: 'var(--color-danger)' }} aria-hidden="true">*</span>
                                                </>,
                                                {
                                                    required: true,
                                                    autoComplete: 'organization',
                                                    placeholder: 'Masukkan nama sesuai data resmi',
                                                },
                                            )}
                                        </div>
                                        {textField('nik', 'NIK (opsional)', {
                                            inputMode: 'numeric',
                                            maxLength: 16,
                                            placeholder: 'Nomor Induk Kependudukan',
                                        })}
                                        {textField('npwp', 'NPWP (opsional)', {
                                            maxLength: 16,
                                            placeholder: 'Nomor Pokok Wajib Pajak',
                                        })}
                                    </div>

                                    <Field label="Dokumen identitas (opsional)" htmlFor="ktp" error={errors.ktp}>
                                        <div
                                            className="rounded-2xl border border-dashed p-4 sm:p-5"
                                            style={{ borderColor: 'var(--color-border)', background: 'var(--color-surface)' }}
                                        >
                                            <div className="flex flex-wrap items-center gap-3">
                                                <span
                                                    className="flex h-10 w-10 items-center justify-center rounded-xl"
                                                    style={{ background: 'var(--color-bg)', color: 'var(--color-accent)' }}
                                                >
                                                    <Upload className="h-5 w-5" aria-hidden="true" />
                                                </span>
                                                <div className="min-w-0 flex-1">
                                                    <p className="text-sm font-semibold" style={{ color: 'var(--color-ink)' }}>
                                                        Unggah KTP
                                                    </p>
                                                    <p id="ktp-help" className="mt-0.5 text-xs" style={{ color: 'var(--color-muted)' }}>
                                                        PDF, JPG, atau PNG. Maksimal 5 MB.
                                                    </p>
                                                </div>
                                                <input
                                                    ref={fileInputRef}
                                                    id="ktp"
                                                    type="file"
                                                    accept="application/pdf,image/jpeg,image/png"
                                                    disabled={processing}
                                                    aria-describedby="ktp-help"
                                                    className="block w-full text-sm text-[var(--color-muted)] file:mr-3 file:rounded-full file:border-0 file:bg-[var(--color-accent-tint)] file:px-4 file:py-2 file:text-sm file:font-semibold file:text-[var(--color-accent)] hover:file:bg-[var(--color-accent)] hover:file:text-white sm:w-auto"
                                                    onChange={(event) => setData('ktp', event.target.files?.[0] ?? null)}
                                                />
                                            </div>
                                            {tenant?.has_ktp && (
                                                <p className="mt-3 flex items-center gap-2 text-xs font-medium" style={{ color: 'var(--color-success)' }}>
                                                    <FileCheck2 className="h-4 w-4" aria-hidden="true" />
                                                    Dokumen sebelumnya sudah tersimpan.
                                                </p>
                                            )}
                                        </div>
                                    </Field>

                                    <div className="flex flex-col-reverse gap-3 border-t pt-5 sm:flex-row sm:justify-end" style={{ borderColor: 'var(--color-border)' }}>
                                        <SecondaryButton href={route('dashboard')}>
                                            Nanti saja
                                        </SecondaryButton>
                                        <PrimaryButton type="submit" disabled={processing}>
                                            {processing ? 'Menyimpan...' : tenant ? 'Perbarui profil' : 'Simpan profil'}
                                        </PrimaryButton>
                                    </div>
                                </form>
                            </Card>
                        </section>

                        <aside className="space-y-6">
                            <Card className="p-5 sm:p-6">
                                <div className="flex items-center gap-3">
                                    <span
                                        className="flex h-10 w-10 items-center justify-center rounded-xl"
                                        style={{ background: 'var(--color-accent-tint)', color: 'var(--color-accent)' }}
                                    >
                                        <Building2 className="h-5 w-5" aria-hidden="true" />
                                    </span>
                                    <h2 className="font-display text-base font-bold" style={{ color: 'var(--color-ink)' }}>
                                        {accountType.label}
                                    </h2>
                                </div>
                                <p className="mt-4 text-sm leading-relaxed" style={{ color: 'var(--color-muted)' }}>
                                    {accountType.description}
                                </p>
                            </Card>

                            <Card className="p-5 sm:p-6">
                                <div className="flex items-center gap-3">
                                    <span
                                        className="flex h-10 w-10 items-center justify-center rounded-xl"
                                        style={{ background: 'var(--color-success-tint)', color: 'var(--color-success)' }}
                                    >
                                        <ShieldCheck className="h-5 w-5" aria-hidden="true" />
                                    </span>
                                    <h2 className="font-display text-base font-bold" style={{ color: 'var(--color-ink)' }}>
                                        Perlindungan data
                                    </h2>
                                </div>
                                <p className="mt-4 text-sm leading-relaxed" style={{ color: 'var(--color-muted)' }}>
                                    Data identitas digunakan untuk verifikasi pengajuan dan hanya dapat diakses oleh petugas berwenang.
                                </p>
                                <div className="mt-4 border-t pt-4" style={{ borderColor: 'var(--color-border)' }}>
                                    <p className="text-xs font-semibold" style={{ color: 'var(--color-ink)' }}>
                                        {pdp_consented ? 'Persetujuan PDP tercatat' : 'Persetujuan PDP belum tercatat'}
                                    </p>
                                    {pdp_consented && pdp_consent_at && (
                                        <p className="mt-1 text-xs" style={{ color: 'var(--color-muted)' }}>{pdp_consent_at}</p>
                                    )}
                                </div>
                            </Card>
                        </aside>
                    </div>
                )}
            </div>
        </PublicLayout>
    );
}
