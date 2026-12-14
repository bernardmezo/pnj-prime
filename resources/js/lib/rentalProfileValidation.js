export function phoneError(value, required = false) {
    if (!value.trim()) return required ? 'Nomor telepon wajib diisi.' : '';
    return /^[0-9]{13,15}$/.test(value)
        ? '' : 'Nomor telepon harus terdiri dari 13 sampai 15 digit tanpa tanda atau spasi.';
}

export function nikError(value) {
    return !value || /^\d{16}$/.test(value) ? '' : 'NIK harus terdiri dari 16 digit angka.';
}

export function npwpError(value) {
    return !value || /^\d{15,16}$/.test(value) ? '' : 'NPWP harus terdiri dari 15–16 digit angka.';
}
