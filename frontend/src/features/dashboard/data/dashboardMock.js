export const dashboardMock = {
    users: {
        total_teachers: 3,
        total_students: 5,
        active_students: 5,
    },

    bookings: {
        total_bookings: 12,
        reserved_bookings: 1,
        confirmed_bookings: 4,
        awaiting_approval_bookings: 2,
        completed_bookings: 2,
        cancelled_bookings: 0,
        disputed_bookings: 3,
        no_show_bookings: 0,
    },

    subscriptions: {
        active_subscriptions: 3,
    },

    financial: {
        currency: 'JOD',
        total_payments: 40,
        total_refunds: 0,
        total_lesson_revenue: 10,
        total_teacher_earnings: 9,
        total_platform_earnings: 1,
    },

    requires_attention: {
        pending_teachers: 1,
        pending_lessons: 0,
        disputed_bookings: 3,
    },
}

const months = [
    'ك2', 'شباط', 'آذار', 'نيسان',
    'أيار', 'حزيران', 'تموز', 'آب',
    'أيلول', 'ت1', 'ت2', 'ك1',
]

const revenues = [
    0.5, 0.75, 0.5, 1,
    0.75, 1.25, 0.5, 1,
    0.75, 1, 1, 1,
]

export const monthlyFinancialMock = months.map((month, index) => ({
    month,
    revenue: revenues[index],
    teacherEarnings: Number(
        (revenues[index] * 0.9).toFixed(3)
    ),
}))

export const demoDate = '2026-12-08'

export const dailyBookingsMock = [
    {
        id: 1,
        date: '2026-12-08',
        time: '10:00',
        lesson: 'أحكام النون الساكنة والتنوين',
        teacher: 'المعلم الأول',
        student: 'الطالب الأول',
        status: 'confirmed',
    },
    {
        id: 2,
        date: '2026-12-08',
        time: '12:30',
        lesson: 'مخارج الحروف',
        teacher: 'المعلم الثاني',
        student: 'الطالب الثاني',
        status: 'reserved',
    },
    {
        id: 3,
        date: '2026-12-08',
        time: '17:00',
        lesson: 'أحكام المد',
        teacher: 'المعلم الثالث',
        student: 'الطالب الثالث',
        status: 'disputed',
    },
]