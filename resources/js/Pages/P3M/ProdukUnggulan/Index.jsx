import { Head } from '@inertiajs/react';
import DashboardLayout from '@/Layouts/DashboardLayout';
import { EmptyState, FadeIn, PageHeader, PrimaryButton, StatusBadge, Table, Td } from '@/Components/ui';
import { href as navHref } from '@/lib/nav';

export default function ProdukIndex({ auth, daftar = [] }) {
    const role = auth?.user?.role;
    const rows = daftar;

    return (
        <DashboardLayout title="Pemantauan Produk Unggulan" breadcrumb="Admin P3M / Pemantauan" activeKey="pantau">
            <Head title="Pemantauan Produk Unggulan · PNJ Prime" />
            <FadeIn>
                <PageHeader
                    eyebrow="Admin P3M"
                    title="Pemantauan Produk Unggulan"
                    desc="Arsip pengajuan lama Anda. Pengajuan baru dilakukan melalui Kelola Produk."
                />
                {rows.length === 0 ? (
                    <EmptyState
                        title="Tidak ada pengajuan berjalan"
                        desc="Tidak ada arsip pengajuan berjalan."
                    />
                ) : (
                    <Table columns={['Kode', 'Nama Produk', 'Kategori', 'Tanggal', 'Status', '']}>
                        <tbody>
                            {rows.map((p) => (
                                <tr key={p.id} className="transition-colors hover:bg-[var(--color-surface)]">
                                    <Td className="font-mono" strong>{p.code}</Td>
                                    <Td strong>{p.name}</Td>
                                    <Td>{p.category}</Td>
                                    <Td><span style={{ color: 'var(--color-muted)' }}>{p.date}</span></Td>
                                    <Td><StatusBadge status={p.status} label={p.status} /></Td>
                                    <Td>
                                        <span className="flex gap-3">
                                            <a href={navHref('p3m.produk.show', { id: p.id }, role)} className="text-sm font-medium" style={{ color: 'var(--color-accent-hover)' }}>
                                                Detail
                                            </a>
                                        </span>
                                    </Td>
                                </tr>
                            ))}
                        </tbody>
                    </Table>
                )}
            </FadeIn>
        </DashboardLayout>
    );
}
