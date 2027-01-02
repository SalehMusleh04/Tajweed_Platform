const discover = ['ابحث عن معلم', '/student/discover']
const curriculum = ['استكشف المنهج التعليمي', '/curriculum']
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

    const finance = '/api/student/subscriptions'
    if (Number.isInteger(student.active_subscriptions) && student.active_subscriptions > 0) {
        const { data } = await load(finance)
        const credits = Math.max(0, ...[data?.current, ...(data?.history?.data ?? [])]
            .filter((sub) => sub?.is_active)
            .map((sub) => Number(sub.credits_available))
            .filter(Number.isFinite))
        if (credits <= 0) return 'fallback'
        const teachers = await load('/api/teacher-discovery?min_price=0.01&max_price=' + credits)
        return teachers?.data?.length > 0 ? 'bookable' : 'fallback'
    }

    if (student.active_subscriptions !== 0) return 'fallback'
    if (student.completed === 0) {
        const [bookings, plans] = await Promise.all([load('/api/student/bookings?category=all'), load(finance)])
        if (!Array.isArray(bookings?.data) || !Number.isInteger(plans?.data?.history?.total)) return 'fallback'
        if (!bookings.data.length && !plans.data.current && plans.data.history.total === 0) return 'new'
    }
    return 'no-subscription'
}
