export const reportingTimezone = 'Asia/Amman'

export function todayInAmman() {
    return new Intl.DateTimeFormat('en-CA', { timeZone: reportingTimezone }).format(new Date())
}

export function formatMonth(month, locale = 'ar') {
    return new Intl.DateTimeFormat(locale === 'en' ? 'en-GB' : 'ar-JO', {
        month: 'short', year: 'numeric', calendar: 'gregory', numberingSystem: 'latn', timeZone: 'UTC',
    }).format(new Date(`${month}-01T00:00:00Z`))
}

export function formatCurrency(value) {
    return Number(value).toLocaleString('en-US', {
        minimumFractionDigits: 3,
        maximumFractionDigits: 3,
    })
}

export function formatDate(date, locale = 'ar') {
    return new Intl.DateTimeFormat(locale === 'en' ? 'en-GB' : 'ar-JO', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        calendar: 'gregory',
        numberingSystem: 'latn',
    }).format(date)
}

export function dateKey(year, month, day) {
    return [
        year,
        String(month + 1).padStart(2, '0'),
        String(day).padStart(2, '0'),
    ].join('-')
}

export const bookingStatuses = [
    {
        key: 'reserved',
        label: 'محجوزة',
        color: '#A9B9A6',
    },
    {
        key: 'confirmed',
        label: 'مؤكدة',
        color: '#244D3B',
    },
    {
        key: 'awaiting_approval',
        label: 'بانتظار اعتماد الإتمام',
        color: '#B89D66',
    },
    {
        key: 'completed',
        label: 'مكتملة',
        color: '#15803D',
    },
    {
        key: 'cancelled',
        label: 'ملغاة',
        color: '#65736A',
    },
    {
        key: 'disputed',
        label: 'متنازع عليها',
        color: '#B91C1C',
    },
    {
        key: 'no_show',
        label: 'عدم الحضور',
        color: '#B45309',
    },
]