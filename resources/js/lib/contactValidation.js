// Mirror the current server rules for immediate feedback; the server remains authoritative.
export function phoneError(value, required = false) {
    if (!value.trim()) return required ? 'Nomor telepon wajib diisi.' : '';
    return /^[0-9]{13,15}$/.test(value) ? '' : 'Nomor telepon harus terdiri dari 13 sampai 15 digit tanpa tanda atau spasi.';
}

export function nikNpwpError(value) {
    if (!value.trim()) return '';
    return /^[0-9]{15,16}$/.test(value) ? '' : 'Harus berupa 15–16 digit angka.';
}
