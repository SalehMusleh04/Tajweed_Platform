import axiosClient from '../../../shared/api/axiosClient'
import { bookingStatuses, reportingTimezone } from '../utils/dashboardHelpers'

async function get(path, signal, params) {
    const response = await axiosClient.get(`/api/admin/${path}`, { signal, params })
    return response.data?.data
}

const count = (value) => Number.isSafeInteger(value) && value >= 0
const money = (value) => typeof value === 'string' && /^\d+\.\d{3}$/.test(value)

export async function getDashboard(signal) {
    const data = await get('dashboard', signal)
    const { users, requires_attention: attention, bookings, subscriptions, financial } = data ?? {}
    if (![users?.total_teachers, users?.total_students, users?.active_students,
        attention?.pending_teachers, bookings?.total_bookings, bookings?.completed_bookings,
        subscriptions?.active_subscriptions].every(count)) {
        throw new Error('Invalid dashboard statistics')
    }
    const statuses = bookingStatuses.map(({ key }) => bookings[`${key}_bookings`])
    const bookingStatusComplete = statuses.every(count)
        && statuses.reduce((total, value) => total + value, 0) === bookings.total_bookings
    const financialComplete = [
        financial?.total_payments, financial?.total_refunds, financial?.total_lesson_revenue,
        financial?.total_teacher_earnings, financial?.total_platform_earnings,
    ].every(money) && typeof financial.earnings_is_complete === 'boolean'
        && [financial.teacher_rate, financial.platform_rate].every((value) =>
            typeof value === 'string' && /^0\.\d{2}$/.test(value))

    return { ...data, bookingStatusComplete, financial: financialComplete ? financial : null }
}

export async function getFinancialPeriod(signal, months) {
    const data = await get('dashboard/financial', signal, { months })
    if (!Array.isArray(data?.months) || data.months.length !== months || !money(data.total_revenue)
        || typeof data.is_complete !== 'boolean' || !data.months.every((row) => row
            && /^\d{4}-(0[1-9]|1[0-2])$/.test(row.month) && money(row.revenue) && money(row.teacher_earnings))) {
        throw new Error('Invalid financial response')
    }
    return data
}

export async function getCalendar(signal, month) {
    const data = await get('bookings/calendar', signal, { month })
    if (data?.month !== month || !data.counts || Array.isArray(data.counts)
        || typeof data.counts !== 'object' || !Object.values(data.counts).every(count)) {
        throw new Error('Invalid calendar response')
    }
    return data.counts
}

const timeFormat = new Intl.DateTimeFormat('ar-JO', {
    timeZone: reportingTimezone, hour: '2-digit', minute: '2-digit', numberingSystem: 'latn',
})

function name(person) {
    return [person?.first_name, person?.last_name].filter((part) => typeof part === 'string' && part.trim()).join(' ') || 'غير متاح'
}

export async function getDailyBookings(signal, date) {
    const data = await get('bookings', signal, { date })
    if (!Array.isArray(data) || !data.every((row) => row?.id && typeof row.starts_at === 'string'
        && Number.isFinite(Date.parse(row.starts_at)))) throw new Error('Invalid bookings response')

    return data.sort((a, b) => Date.parse(a.starts_at) - Date.parse(b.starts_at) || a.id - b.id)
        .map((row) => ({
            id: row.id,
            status: row.status,
            time: timeFormat.format(new Date(row.starts_at)),
            lesson: typeof row.lesson?.title === 'string' ? row.lesson.title : 'غير متاح',
            teacher: name(row.lesson?.teacher),
            student: name(row.student),
        }))
}
