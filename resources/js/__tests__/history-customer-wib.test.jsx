import React from 'react';
import { fireEvent, render, screen } from '@testing-library/react';
import { expect, it, vi } from 'vitest';
import Riwayat from '../Pages/Customer/Riwayat';

vi.mock('@inertiajs/react', () => ({ Head: () => null }));
vi.mock('../Layouts/PublicLayout', () => ({ default: ({ children }) => <main>{children}</main> }));
vi.mock('../Components/CustomerTabs', () => ({ default: () => null }));
vi.mock('framer-motion', () => ({ AnimatePresence: ({ children }) => <>{children}</>, motion: { div: ({ children, ...props }) => <div {...props}>{children}</div>, aside: ({ children, ...props }) => <aside {...props}>{children}</aside> }, useReducedMotion: () => true }));
vi.mock('../Components/ui', () => ({ EASE: [], EmptyState: () => null, PageHeader: () => null, StatusBadge: () => null, Table: ({ children }) => <table>{children}</table>, Td: ({ children }) => <td>{children}</td> }));

it('riwayat customer mengonversi timeline dan bukti serah terima ke WIB', () => {
    render(<Riwayat riwayat={[{ id: 1, code: 'P-1', type: 'produk', status: 'Diajukan', history: [{ status: 'Diajukan', at: '2030-01-01 20:30' }], pickup: { handed_over_at: '2030-01-01 21:00' } }]} />);
    fireEvent.click(screen.getByText('Detail'));
    expect(screen.getAllByText('2030-01-02 03:30 WIB', { exact: false })).toHaveLength(2);
    expect(screen.getByText('2030-01-02 04:00 WIB')).toBeTruthy();
});
