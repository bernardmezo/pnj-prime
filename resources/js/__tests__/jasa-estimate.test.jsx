import React from 'react';
import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import Pesanan from '../Pages/Pengelola/Pesanan/Index';

vi.mock('@inertiajs/react', () => ({ Head: () => null, router: { post: vi.fn() } }));
vi.mock('@/Layouts/DashboardLayout', () => ({ default: ({ children }) => <div>{children}</div> }));
vi.mock('@/Components/ConfirmDialog', () => ({ useConfirm: () => ({ confirm: vi.fn(), ConfirmUI: null }) }));
vi.mock('@/Components/ui/Modal', () => ({ default: ({ open, children }) => open ? <div>{children}</div> : null }));

describe('perkiraan jasa otomatis', () => {
    const order = (estimate, status = 'Lunas') => ({ id: 1, code: 'J-1', status, product: 'Uji', customer: {}, jasa: { auto_start: true, jadwal_mulai_label: 'Mulai', jadwal_selesai: estimate, jadwal_selesai_label: estimate, files: [] } });
    it.each(['Lunas', 'Dikerjakan'])('hides the save form when an estimate exists in %s', (status) => {
        render(<Pesanan pesanan={[order('2026-12-20T10:00', status)]} />);
        fireEvent.click(screen.getByRole('button', { name: status === 'Dikerjakan' ? 'Unggah Hasil' : 'Lihat Detail Pesanan' }));
        expect(screen.queryByRole('button', { name: 'Simpan perkiraan selesai' })).toBeNull();
        expect(screen.getByText('2026-12-20T10:00')).toBeTruthy();
    });
    it('shows the save form before an estimate exists', () => {
        render(<Pesanan pesanan={[order(null)]} />);
        fireEvent.click(screen.getByRole('button', { name: 'Lihat Detail Pesanan' }));
        expect(screen.getByRole('button', { name: 'Simpan perkiraan selesai' })).toBeTruthy();
    });
});
