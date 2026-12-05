// Event timestamps without an offset are stored in UTC; do not use for schedules.
export function eventTimeWib(value) {
    if (!value) return value;
    const input = String(value).trim();
    const normalized = /^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?$/.test(input)
        ? `${input.replace(' ', 'T')}Z` : input;
    const date = new Date(normalized);
    if (Number.isNaN(date.getTime())) return value;
    const parts = Object.fromEntries(new Intl.DateTimeFormat('en-GB', {
        timeZone: 'Asia/Jakarta', year: 'numeric', month: '2-digit', day: '2-digit',
        hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
    }).formatToParts(date).map(({ type, value: part }) => [type, part]));
    return `${parts.year}-${parts.month}-${parts.day} ${parts.hour}:${parts.minute} WIB`;
}
