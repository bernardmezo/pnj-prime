// @vitest-environment jsdom
import React from 'react';
import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import Form from '../Pages/Rtpu/Layanan/Form';

const submitted = vi.hoisted(() => ({ payload: null }));
vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return { Head: () => null, Link: ({ href, children, ...props }) => <a href={href} {...props}>{children}</a>, useForm: (initial) => {
        const [data, set] = React.useState(initial);
        let transform = (v) => v;
        return { data, setData: (key, value) => set((old) => ({ ...old, [key]: value })), transform: (fn) => { transform = fn; }, post: () => { submitted.payload = transform(data); }, processing: false, errors: {} };
    } };
});
vi.mock('../Layouts/DashboardLayout', () => ({ default: ({ children }) => <main>{children}</main> }));
vi.mock('../Components/OpsiEditor', () => ({ default: ({ onChange }) => <button type="button" onClick={() => onChange([{ _key: 'a', jenis: 'addon', nama: 'Addon', satuan: 'flat', foto_file: new File(['a'], 'addon.jpg', { type: 'image/jpeg' }) }, { _key: 'b', jenis: 'termasuk', nama: 'Termasuk', satuan: 'flat' }])}>Isi opsi</button> }));
globalThis.route = (name) => name;

describe('media form RTPU', () => {
    it('presents the reference upload prompts and places the complete description after video', () => {
        render(<Form tipe="produk" auth={{ user: { role: 'admin_rtpu' } }} />);
        expect(screen.getByText('Klik untuk pilih foto utama')).toBeTruthy();
        expect(screen.getByText('Tambah Foto ke Galeri')).toBeTruthy();
        expect(screen.getByLabelText('File video').compareDocumentPosition(screen.getByLabelText('Deskripsi lengkap')) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    });

    it.each(['produk', 'jasa', 'ruangan'])('preserves %s conditional payload on create', (tipe) => {
        render(<Form tipe={tipe} auth={{ user: { role: 'admin_rtpu' } }} />);
        fireEvent.change(screen.getByLabelText(`Nama ${tipe}`), { target: { value: 'Contoh' } });
        fireEvent.click(screen.getByText('Tambah Layanan'));
        expect(submitted.payload.name).toBe('Contoh');
        expect(submitted.payload.tipe).toBe(tipe);
        expect('stock' in submitted.payload).toBe(tipe === 'produk');
        expect('operational_days' in submitted.payload).toBe(tipe !== 'produk');
        expect(submitted.payload.opsi_present).toBe(1);
    });
    it.each(['produk', 'jasa', 'ruangan'])('binds photos in the media section for %s', (tipe) => {
        render(<Form tipe={tipe} auth={{ user: { role: 'admin_rtpu' } }} initial={{ id: 7, photo: 'old.jpg', images: ['gallery.jpg'] }} />);
        const main = screen.getByLabelText('Foto Utama / Thumbnail');
        const gallery = screen.getByLabelText('Foto Galeri Tambahan');
        expect(main.closest('section')).toBe(gallery.closest('section'));
        const photo = new File(['main'], 'main.jpg', { type: 'image/jpeg' });
        const extra = new File(['extra'], 'extra.jpg', { type: 'image/jpeg' });
        fireEvent.change(main, { target: { files: [photo] } });
        fireEvent.change(gallery, { target: { files: [extra] } });
        fireEvent.click(screen.getByText('Simpan Perubahan'));
        expect(submitted.payload.photo).toBe(photo);
        expect(submitted.payload.images).toEqual([extra]);
        expect(submitted.payload.existing_images).toEqual(['gallery.jpg']);
        expect(submitted.payload._method).toBe('PATCH');
    });

    it('previews selected photos, appends and removes gallery files', () => {
        URL.createObjectURL = vi.fn((file) => `blob:${file.name}`);
        URL.revokeObjectURL = vi.fn();
        const { unmount } = render(<Form tipe="jasa" auth={{ user: { role: 'admin_rtpu' } }} />);
        const main = new File(['a'], 'main.jpg', { type: 'image/jpeg' });
        const first = new File(['b'], 'first.jpg', { type: 'image/jpeg' });
        const second = new File(['c'], 'second.jpg', { type: 'image/jpeg' });
        fireEvent.change(screen.getByLabelText('Foto Utama / Thumbnail'), { target: { files: [main] } });
        fireEvent.change(screen.getByLabelText('Foto Galeri Tambahan'), { target: { files: [first] } });
        fireEvent.change(screen.getByLabelText('Foto Galeri Tambahan'), { target: { files: [second] } });
        expect(screen.getByAltText('Foto utama').getAttribute('src')).toBe('blob:main.jpg');
        expect(screen.getByAltText('first.jpg').getAttribute('src')).toBe('blob:first.jpg');
        fireEvent.click(screen.getByRole('button', { name: 'Hapus foto first.jpg' }));
        fireEvent.click(screen.getByText('Tambah Layanan'));
        expect(submitted.payload.images).toEqual([second]);
        unmount();
        expect(URL.revokeObjectURL).toHaveBeenCalledWith('blob:second.jpg');
    });

    it('restores the saved thumbnail and submits only retained gallery images on edit', () => {
        render(<Form tipe="produk" auth={{ user: { role: 'admin_rtpu' } }} initial={{ id: 7, photo: 'old.jpg', images: ['one.jpg', 'two.jpg'] }} />);
        const photo = new File(['a'], 'replacement.jpg', { type: 'image/jpeg' });
        fireEvent.change(screen.getByLabelText('Foto Utama / Thumbnail'), { target: { files: [photo] } });
        fireEvent.click(screen.getByRole('button', { name: 'Hapus foto Foto utama' }));
        expect(screen.getByAltText('Foto utama').getAttribute('src')).toContain('old.jpg');
        fireEvent.click(screen.getByRole('button', { name: 'Hapus foto galeri tersimpan 1' }));
        fireEvent.click(screen.getByRole('button', { name: 'Perbesar galeri tersimpan 1' }));
        expect(screen.getByRole('dialog', { name: 'Pratinjau foto' })).toBeTruthy();
        fireEvent.keyDown(window, { key: 'Escape' });
        expect(screen.queryByRole('dialog')).toBeNull();
        fireEvent.click(screen.getByText('Simpan Perubahan'));
        expect(submitted.payload.photo).toBeNull();
        expect(submitted.payload.existing_images).toEqual(['two.jpg']);
        expect(submitted.payload.existing_images_present).toBe(1);
    });

    it('maps option files after serialization ordering', () => {
        render(<Form tipe="jasa" auth={{ user: { role: 'admin_rtpu' } }} />);
        fireEvent.click(screen.getByText('Isi opsi'));
        fireEvent.click(screen.getByText('Tambah Layanan'));
        expect(submitted.payload.opsi.map((row) => row.nama)).toEqual(['Termasuk', 'Addon']);
        expect(submitted.payload.opsi[0].foto).toBeUndefined();
        expect(submitted.payload.opsi[1].foto.name).toBe('addon.jpg');
        expect(screen.getByLabelText('Foto Galeri Tambahan')).toBeTruthy();
        expect(screen.getByLabelText('File video')).toBeTruthy();
    });
});
