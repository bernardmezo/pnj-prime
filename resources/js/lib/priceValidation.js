// Client-side guidance mirrors the basic server rules; the server remains authoritative.
export function priceError(value, { required = false, max } = {}) {
    if (value === '' || value == null) return required ? 'Harga wajib diisi.' : '';
    if (!/^\d+$/.test(String(value))) return 'Masukkan harga berupa bilangan bulat Rupiah yang tidak negatif.';
    if (max !== undefined && Number(value) > max) return `Harga maksimal Rp ${max.toLocaleString('id-ID')}.`;
    return '';
}
