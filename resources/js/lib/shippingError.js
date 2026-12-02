export function shippingError(response) {
    return response?.error || Object.values(response?.errors ?? {}).flat().join(' ') || response?.message || 'Tarif live tidak tersedia.';
}
