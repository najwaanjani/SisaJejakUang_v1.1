const MONTHS_ID = [
    'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
];

const MONTHS_SHORT_ID = [
    'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
    'Jul', 'Agt', 'Sep', 'Okt', 'Nov', 'Des',
];

export function formatIDR(value) {
    const num = Number(value || 0);
    const abs = Math.abs(Math.round(num));
    const formatted = abs.toLocaleString('id-ID');
    return num < 0 ? `-Rp ${formatted}` : `Rp ${formatted}`;
}

export function parseIDRInput(raw) {
    const digits = String(raw ?? '').replace(/[^0-9]/g, '');
    return digits === '' ? 0 : parseInt(digits, 10);
}

export function formatIDRInputDigits(value) {
    const digits = String(value ?? '').replace(/[^0-9]/g, '');
    if (!digits) return '';
    return parseInt(digits, 10).toLocaleString('id-ID');
}

export function formatDateID(dateStr) {
    if (!dateStr) return '—';
    const raw = String(dateStr).slice(0, 10);
    const [y, m, d] = raw.split('-');
    if (!y || !m || !d) return raw;
    const mIdx = parseInt(m, 10) - 1;
    const mName = MONTHS_SHORT_ID[mIdx] || m;
    return `${parseInt(d, 10)} ${mName} ${y}`;
}

export function formatDateTimeID(dateTimeStr) {
    if (!dateTimeStr) return '—';
    const str = String(dateTimeStr).replace('T', ' ');
    const [datePart, timePart] = str.split(' ');
    const dFormatted = formatDateID(datePart);
    if (!timePart) return dFormatted;
    return `${dFormatted}, ${timePart.slice(0, 5)}`;
}

export function getMonthNameID(ym) {
    if (!ym || !String(ym).includes('-')) return String(ym || '');
    const [y, m] = String(ym).split('-');
    const idx = parseInt(m, 10) - 1;
    return `${MONTHS_ID[idx] || m} ${y}`;
}

export function todayJakartaYmd() {
    return new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Jakarta',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).format(new Date());
}
