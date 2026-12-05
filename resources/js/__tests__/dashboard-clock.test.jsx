import React from 'react';
import { act, cleanup, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { PageHeader } from '@/Components/Dashboard/SharedDashboard';

beforeEach(() => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date('2026-12-04T16:59:59Z'));
});

afterEach(() => {
    cleanup();
    vi.useRealTimers();
});

it('menampilkan tanggal dan jam Jakarta secara live melewati tengah malam dan membersihkan timer', () => {
    const { unmount } = render(<PageHeader />);
    expect(screen.getByText(/Jumat, 4 Desember 2026.*23[.:]59[.:]59 WIB/)).toBeTruthy();
    act(() => vi.advanceTimersByTime(1000));
    expect(screen.getByText(/Sabtu, 5 Desember 2026.*00[.:]00[.:]00 WIB/)).toBeTruthy();
    unmount();
    expect(vi.getTimerCount()).toBe(0);
});

it('mempertahankan subtitle kustom', () => {
    render(<PageHeader subtitle="Ringkasan" />);
    expect(screen.getByText('Ringkasan')).toBeTruthy();
});
