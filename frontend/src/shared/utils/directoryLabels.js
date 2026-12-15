export const accountLabels = {
    active: 'نشط',
    suspended: 'موقوف',
    inactive: 'غير نشط',
}

export const lessonStatusLabels = { pending: 'قيد المراجعة', approved: 'معتمد', rejected: 'مرفوض' }

const dateFormat = new Intl.DateTimeFormat('ar-JO', {
    dateStyle: 'medium',
    timeZone: 'Asia/Amman',
    numberingSystem: 'latn',
})

const englishDate = new Intl.DateTimeFormat('en-GB', { dateStyle: 'medium', timeZone: 'Asia/Amman' })

export function personName(user, fallback) {
    return [user?.first_name, user?.last_name].filter(Boolean).join(' ') || fallback
}

export function formatDirectoryDate(value, locale = 'ar') {
    const formatter = locale === 'en' ? englishDate : dateFormat
    return value && Number.isFinite(Date.parse(value)) ? formatter.format(new Date(value)) : '—'
}
