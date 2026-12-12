import React from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it, vi } from 'vitest';
import Pembayaran from '../Pages/Customer/Pembayaran';

vi.mock('@inertiajs/react', () => ({ Head: () => null, Link: ({ children }) => <span>{children}</span>, router: {}, useForm: (data) => ({ data, errors: {}, setData: () => {}, post: () => {} }) }));
vi.mock('../Layouts/PublicLayout', () => ({ default: ({ children }) => <main>{children}</main> }));
globalThis.route = () => '/test';

const render = (props) => renderToStaticMarkup(<Pembayaran item={{ id: 1, code: 'P1', status: 'Menunggu Pembayaran', ...props.item }} {...props} />);

describe('kanal pembayaran customer', () => {
    it('tidak menawarkan Midtrans untuk jasa meskipun prop manual backend belum tersedia', () => {
        const html = render({ item: { id: 1, code: 'P1', type: 'jasa', status: 'Menunggu Pembayaran' } });
        expect(html).not.toContain('Bayar sekarang');
        expect(html).toContain('Invoice resmi belum diterbitkan');
    });
    it('menampilkan bukti manual sewa sesuai tipe aktual', () => {
        const html = render({ item: { id: 1, code: 'P1', type: 'ruangan', status: 'Menunggu Pembayaran' }, manualPreorder: true, manualInvoice: { status: 'issued', due_at: '2026-12-01', total: 1000, bank_snapshot: { id: 1, name: 'BLU', account: '123', holder: 'PNJ' } } });
        expect(html).toContain('Pembayaran sewa');
        expect(html).toContain('Kirim bukti transfer sewa');
        expect(html).not.toContain('Bayar sekarang');
    });
    it('menampilkan jatuh tempo timestamp dalam WIB, bukan zona waktu browser', () => {
        const html = render({ item: { id: 1, code: 'P1', type: 'ruangan', status: 'Menunggu Pembayaran' }, manualPreorder: true, manualInvoice: { status: 'issued', due_at: '2026-12-04T17:30:00.000000Z', total: 1000, bank_snapshot: { id: 1, name: 'BLU', account: '123', holder: 'PNJ' } } });
        expect(html).toContain('5/12/2026, 00.30.00 WIB');
    });
    it('menjelaskan rincian jasa tanpa menyebut barang dan menangani jatuh tempo kosong', () => {
        const html = render({ item: { id: 1, code: 'P1', type: 'jasa', status: 'Menunggu Pembayaran' }, manualInvoice: { status: 'issued', due_at: null, subtotal: 1000, tax_rate_snapshot: 0, tax_amount: 0, shipping_amount: 0, unique_amount: 0, total: 1000, bank_snapshot: { id: 1, name: 'BLU', account: '123', holder: 'PNJ' } } });
        expect(html).toContain('Subtotal jasa');
        expect(html).toContain('Jatuh tempo tidak tersedia');
        expect(html).not.toContain('1970');
        expect(html).not.toContain('Subtotal barang');
    });
    it('tidak menawarkan pembayaran ulang pada status Lunas', () => {
        const html = render({ item: { id: 1, code: 'P1', type: 'produk', status: 'Lunas' } });
        expect(html).toContain('Lunas');
        expect(html).not.toContain('Bayar sekarang');
    });
});
