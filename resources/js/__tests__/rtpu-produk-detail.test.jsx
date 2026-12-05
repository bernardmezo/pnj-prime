import React from 'react';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vitest';
import VerifikasiProduk from '../Pages/Rtpu/Verifikasi/Produk';

vi.mock('@inertiajs/react', () => ({ Head: () => null, router: { patch: vi.fn() } }));
vi.mock('@/Layouts/DashboardLayout', () => ({ default: ({ children }) => <>{children}</> }));
afterEach(cleanup);

it('menampilkan data katalog yang tersimpan termasuk media dan opsi', () => {
    render(<VerifikasiProduk products={[{ id: 'prod-1', name: 'Produk rinci', status: 'pending', owner: 'Pemilik uji', phone: '081234', category: 'Kategori uji', documents: [], product_detail: {
        thumbnail: 'products/main.jpg', images: ['products/other.jpg'], video_path: 'products/video.mp4', video_url: 'https://example.com/video',
        short_description: 'Ringkasan uji', description: 'Spesifikasi uji', target_audience: 'internal_pnj', base_price: 50000, cost_price: 25000, final_price: 50000, stock: 0,
        meta: { weight: 700, length: 12, width: 8, height: 4, availability_status: 'preorder', preorder_duration: '5 hari' },
        opsi: [{ id: 1, nama: 'Tas uji', deskripsi: 'Tas tambahan', jenis: 'addon', harga: 3000, satuan: 'per_unit', qty_min: 1, qty_max: 3, stok: 0, aktif: false, foto: 'opsi/tas.jpg' }],
    } }]} />);
    expect(screen.queryByText('Ringkasan uji')).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: /Produk rinci/ }));
    expect(screen.getByAltText(/foto utama/i).getAttribute('src')).toBe('/storage/products/main.jpg');
    expect(screen.getByAltText(/foto galeri 1/i).getAttribute('src')).toBe('/storage/products/other.jpg');
    expect(screen.getByText('Ringkasan uji')).toBeTruthy();
    expect(screen.getByText('Spesifikasi uji')).toBeTruthy();
    expect(screen.getByText('700 gram')).toBeTruthy();
    expect(screen.getByText('12 cm')).toBeTruthy();
    expect(screen.getByText('5 hari')).toBeTruthy();
    expect(screen.getByText('Rp 25.000')).toBeTruthy();
    expect(screen.getByText('Tas uji')).toBeTruthy();
    expect(screen.getByText('Tas tambahan')).toBeTruthy();
    expect(screen.getByText('Tidak aktif')).toBeTruthy();
    expect(screen.getByText('Pemilik uji')).toBeTruthy();
    expect(screen.getByRole('link', { name: 'Link video promosi' }).getAttribute('href')).toBe('https://example.com/video');
    expect(document.querySelector('video').getAttribute('src')).toBe('/storage/products/video.mp4');
    expect(screen.queryByRole('button', { name: /Produk rinci/ })).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: /Kembali ke antrean pengajuan/ }));
    expect(screen.queryByText('Ringkasan uji')).toBeNull();
    expect(screen.getByRole('button', { name: /Produk rinci/ })).toBeTruthy();
});
