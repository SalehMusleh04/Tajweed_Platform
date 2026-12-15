const discover = ['ابحث عن معلم', '/student/discover']
const curriculum = ['استكشف المنهج التعليمي', '/student/curriculum']
const learning = ['رحلتي التعليمية', '/student']

export function heroActions(state) {
    switch (state) {
        case 'upcoming': return [['عرض الدرس القادم', '/student/bookings'], learning]
        case 'bookable': return [['احجز درسًا', '/student/discover'], learning]
        case 'new': return [discover, curriculum]
        case 'no-subscription': return [['استكشف خطط الاشتراك', '/student/subscriptions'], discover]
        case 'educational': return [curriculum, learning]
        case 'guest': return [['انضم كطالب', '/register?role=student'], ['انضم كمعلم', '/register?role=teacher']]
        default: return [learning, curriculum]
    }
}

export async function resolveStudentHero(load, id, canBook, now = Date.now()) {
    const summary = await load('/api/account/dashboard')
    const student = summary?.data?.students?.find((entry) => entry.student?.id === id)
    if (!Array.isArray(student?.upcoming)) return 'fallback'
    if (student.upcoming.some((lesson) => lesson.status === 'confirmed' && Date.parse(lesson.starts_at) > now)) return 'upcoming'
    if (!canBook) return 'educational'

    const base = '/api/account/students/' + id
    if (Number.isInteger(student.active_subscriptions) && student.active_subscriptions > 0) {
        const subscriptions = await load(base + '/subscriptions')
        const credits = Math.max(0, ...(subscriptions?.data?.subscriptions?.data ?? [])
            .filter((sub) => sub.status === 'active' && Date.parse(sub.starts_at) <= now && Date.parse(sub.expires_at) > now)
            .map((sub) => Number(sub.credits_available))
            .filter(Number.isFinite))
        if (credits <= 0) return 'fallback'
        const offerings = await load(base + '/offerings')
        return Array.isArray(offerings?.data) && offerings.data.some((offering) =>
            offering.price_credits != null && Number(offering.price_credits) > 0 && Number(offering.price_credits) <= credits)
            ? 'bookable' : 'fallback'
    }

    if (student.active_subscriptions !== 0) return 'fallback'
    if (student.completed === 0) {
        const [bookings, plans] = await Promise.all([load(base + '/bookings'), load(base + '/subscriptions')])
        if (!Number.isInteger(bookings?.total) || !Number.isInteger(plans?.data?.subscriptions?.total)) return 'fallback'
        if (bookings.total === 0 && plans.data.subscriptions.total === 0) return 'new'
    }
    return 'no-subscription'
}
