import React, { useRef } from 'react';
import { Head, useForm } from '@inertiajs/react';
import PublicLayout from '@/Layouts/PublicLayout';
import { PageHeader, Card, PrimaryButton, Field, inputClass, inputStyleProps } from '@/Components/ui';

export default function TenantProfilePage({ auth, tenant, pdp_consented, pdp_consent_at, flash }) {
    const isEditing = !tenant || tenant.verification_status === 'invalid';
    const initialData = tenant ? {
        company_name: tenant.company_name || '',
        nik: '',
        npwp: '',
    } : {
        company_name: '',
        nik: '',
        npwp: '',
    };

    const { data, setData, post, processing, errors, reset } = useForm(initialData);
    const fileInputRef = useRef(null);

    const handleSubmit = (e) => {
        e.preventDefault();

        const formData = new FormData();
        formData.append('company_name', data.company_name);
        formData.append('nik', data.nik);
        formData.append('npwp', data.npwp);

        if (fileInputRef.current?.files?.[0]) {
            formData.append('ktp', fileInputRef.current.files[0]);
        }

        post(route('customer.tenant.store'), {
            body: formData,
            onSuccess: () => {
                reset();
                if (fileInputRef.current) {
                    fileInputRef.current.value = '';
                }
            },
        });
    };

    const text = (id, label, extra = {}) => (
        <Field label={label} htmlFor={id} error={errors[id]}>
            <input
                id={id}
                className={inputClass}
                value={data[id] ?? ''}
                onChange={(e) => setData(id, e.target.value)}
                aria-invalid={errors[id] ? 'true' : undefined}
                {...inputStyleProps()}
                {...extra}
            />
        </Field>
    );

    return (
        <PublicLayout auth={auth}>
            <Head title="Profil Usaha & Tenant" />
            <div className="mx-auto w-full max-w-[1240px] px-4 py-10 sm:px-6">
                <PageHeader
                    eyebrow="Customer"
                    title="Profil Usaha & Tenant"
                    desc="Informasi profil usaha dan status validasi tenant Anda."
                />

                <Card className="space-y-6 p-6 sm:p-8">
                    <div className="flex items-center justify-between gap-4">
                        <span className="text-sm text-[var(--color-muted)]">Status Validasi</span>
                        <span className="text-sm font-semibold text-[var(--color-ink)]">
                            {tenant?.verification_status || 'Belum Mengisi'}
                        </span>
                    </div>

                    {pdp_consented && (
                        <div className="rounded-xl border border-teal-200 bg-teal-50 p-3.5 text-sm text-teal-800">
                            Persetujuan PDP tercatat pada {pdp_consent_at}
                        </div>
                    )}

                    {flash?.success && (
                        <div className="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">
                            {flash.success}
                        </div>
                    )}

                    {flash?.info && (
                        <div className="rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-800">
                            {flash.info}
                        </div>
                    )}

                    {flash?.error && (
                        <div className="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
                            {flash.error}
                        </div>
                    )}

                    {isEditing && (
                        <form onSubmit={handleSubmit} className="space-y-6" encType="multipart/form-data">
                            {text('company_name', 'Nama Usaha/Perusahaan <span className="text-red-500">*</span>', { required: true, placeholder: 'Contoh: PT Inovasi Teknologi Nusantara', disabled: processing })}

                            {text('nik', 'NIK <span className="text-red-500">*</span>', { required: true, placeholder: 'Nomor Induk Kependudukan (16 digit)', maxLength: 16, disabled: processing })}

                            {text('npwp', 'NPWP', { placeholder: 'Nomor Pokok Wajib Pajak', maxLength: 30, disabled: processing })}

                            <div className="space-y-2">
                                <label htmlFor="ktp" className="block text-sm font-medium" style={{ color: 'var(--color-ink)' }}>
                                    Upload KTP (PDF/JPG/PNG, max 5MB)
                                </label>
                                <input
                                    type="file"
                                    id="ktp"
                                    name="ktp"
                                    ref={fileInputRef}
                                    accept=".pdf,.jpg,.jpeg,.png"
                                    disabled={processing}
                                    className="block w-full text-sm text-[var(--color-muted)] file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-[var(--color-accent-tint)] file:text-[var(--color-accent)] hover:file:bg-[var(--color-accent-hover)]"
                                />
                                {errors.ktp && <p className="mt-1.5 text-[13px]" style={{ color: 'var(--color-danger)' }}>{errors.ktp}</p>}
                                <p className="text-xs text-[var(--color-muted)]">Format: PDF, JPG, JPEG, PNG. Maksimal 5MB.</p>
                            </div>

                            <div className="flex gap-3 pt-4">
                                <PrimaryButton type="submit" disabled={processing} className="w-full sm:w-auto">
                                    {processing ? 'Menyimpan...' : (tenant ? 'Perbarui Profil' : 'Simpan Profil')}
                                </PrimaryButton>
                            </div>
                        </form>
                    )}

                    {!isEditing && tenant && (
                        <div className="space-y-4 pt-4 border-t" style={{ borderColor: 'var(--color-border)' }}>
                            <h3 className="text-lg font-semibold text-[var(--color-ink)]">Detail Profil</h3>
                            <dl className="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                                <div>
                                    <dt className="text-[var(--color-muted)]">Nama Usaha</dt>
                                    <dd className="font-medium text-[var(--color-ink)]">{tenant.company_name}</dd>
                                </div>
                                <div>
                                    <dt className="text-[var(--color-muted)]">Status Verifikasi</dt>
                                    <dd className="font-medium text-[var(--color-ink)]">{tenant.verification_status}</dd>
                                </div>
                                {tenant.rejection_note && (
                                    <div className="sm:col-span-2">
                                        <dt className="text-[var(--color-muted)]">Catatan Penolakan</dt>
                                        <dd className="font-medium text-red-600">{tenant.rejection_note}</dd>
                                    </div>
                                )}
                                {tenant.has_ktp && (
                                    <div>
                                        <dt className="text-[var(--color-muted)]">KTP</dt>
                                        <dd className="font-medium text-[var(--color-ink)]">Telah diupload</dd>
                                    </div>
                                )}
                                {tenant.verified_at && (
                                    <div>
                                        <dt className="text-[var(--color-muted)]">Diverifikasi pada</dt>
                                        <dd className="font-medium text-[var(--color-ink)]">{tenant.verified_at}</dd>
                                    </div>
                                )}
                            </dl>
                        </div>
                    )}
                </Card>
            </div>
        </PublicLayout>
    );
}