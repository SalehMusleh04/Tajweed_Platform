import { BookOpen, CalendarDays, Coins, CreditCard, Layers, Library, ListChecks, Star } from 'lucide-react'

import { formatDirectoryDate as date, personName } from '../../shared/utils/directoryLabels'

const person = (user) => personName(user, '—')
const status = {
    not_submitted: 'لم يُرسل الطلب',
    pending: 'قيد المراجعة', approved: 'معتمد', rejected: 'مرفوض',
    reserved: 'محجوز', confirmed: 'مؤكد', awaiting_approval: 'بانتظار اعتماد الإتمام',
    completed: 'مكتمل', cancelled: 'ملغى', disputed: 'متنازع عليه', no_show: 'عدم حضور',
    active: 'نشط', expired: 'منتهي', succeeded: 'ناجحة', failed: 'فاشلة', refunded: 'مستردّة',
}
const label = (row) => status[row.status] ?? row.status
const isActive = (row) => row.is_active ? 'نشط' : 'غير نشط'
const parties = { student: 'الطالب', teacher: 'المعلّم', admin: 'الإدارة' }
const reason = (name = 'reason') => ({ name, label: 'السبب', type: 'textarea', required: true, maxLength: 1000 })
const options = (values) => values.map((value) => [value, status[value] ?? value])
const filter = (name, title, values) => ({ name, label: title, options: values })
const state = (...values) => filter('status', 'الحالة', options(values))
const select = (name, title, values) => ({ ...filter(name, title, values), required: true })
const field = (name, title, attributes = {}) => ({ name, label: title, ...attributes })
const textFields = [field('name', 'الاسم', { required: true, maxLength: 100 }), field('description', 'الوصف', { type: 'textarea' })]
const activeField = field('is_active', 'نشط', { type: 'checkbox', defaultValue: true })
const levels = options(['تأسيسي', 'تكميلي', 'متقدم'])
const durations = [1, 3, 6, 12].map((value) => [value, value + ' شهر'])
const planDurations = [1, 3, 6].map((value) => [value, value + ' شهر'])
const activeOptions = [['1', 'نشط'], ['0', 'غير نشط']]
const bookingStates = ['reserved', 'confirmed', 'awaiting_approval', 'completed', 'cancelled', 'disputed', 'no_show']
const partyOptions = Object.entries(parties)
const ammanTime = new Intl.DateTimeFormat('ar-JO', {
    dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Amman', numberingSystem: 'latn',
})
const time = (value) => value && Number.isFinite(Date.parse(value)) ? ammanTime.format(new Date(value)) : '—'
const amount = (value, currency = 'JOD') => value == null ? '—'
    : Number(value).toLocaleString('en-US', { minimumFractionDigits: 3, maximumFractionDigits: 3 }) + ' ' + currency
const lessonName = (row) => row.lesson?.title
const reviewActions = (row) => row.status === 'pending' ? [
    { label: 'اعتماد الدرس', endpoint: 'approve' },
    { label: 'رفض الدرس', endpoint: 'reject', danger: true, fields: [reason('rejection_reason')] },
] : []

function bookingActions(row) {
    const now = Date.now()
    const start = Date.parse(row.starts_at)
    const end = Date.parse(row.ends_at)
    const confirmed = Date.parse(row.teacher_confirmed_at)
    const actions = []

    if (['reserved', 'confirmed'].includes(row.status) && start > now) {
        actions.push({ label: 'إلغاء الحجز', endpoint: 'cancel', danger: true,
            fields: [select('responsible_party', 'الطرف المسؤول', partyOptions), reason()] })
    }
    if (row.status === 'confirmed' && start + 15 * 60_000 <= now) {
        actions.push({ label: 'تسجيل عدم الحضور', endpoint: 'no-show',
            fields: [select('party', 'الطرف الغائب', partyOptions.slice(0, 2))] })
    }
    if (row.status === 'awaiting_approval' && end <= now && confirmed + 24 * 3_600_000 <= now) {
        actions.push({ label: 'إتمام الحجز', endpoint: 'complete' })
    }
    if (row.status === 'disputed' && end <= now) {
        actions.push({ label: 'حل النزاع', endpoint: 'resolve-dispute',
            fields: [select('decision', 'القرار', [['complete', 'إتمام الحجز'], ['cancel', 'إلغاء الحجز']]), reason()] })
    }
    return actions
}

export const resourcePages = {
    topics: {
        title: 'مواضيع التجويد', icon: Library, description: 'إدارة المواضيع والمستويات المستخدمة في الدروس.',
        filters: [filter('level', 'المستوى', levels)], search: 'ابحث عن موضوع',
        columns: [['الموضوع', 'name'], ['المستوى', 'level'], ['الحالة', isActive], ['تاريخ الإضافة', (r) => date(r.created_at)]],
        details: [['الوصف', 'description']],
        editor: { item: 'موضوع', fields: [...textFields, select('level', 'المستوى', levels), activeField] },
    },
    lessons: {
        title: 'الدروس', icon: BookOpen, description: 'مراجعة الدروس ومتابعة حالة اعتمادها.',
        filters: [state('pending', 'approved', 'rejected')], search: 'ابحث بعنوان الدرس أو اسم المعلّم',
        columns: [['عرض المعلّم', 'title'], ['المعلّم', (r) => person(r.teacher)], ['الموضوع', (r) => r.topic?.name],
            ['المستوى', (r) => r.topic?.level], ['عنوان المنهج', (r) => r.curriculum_lesson?.title ?? 'درس قديم غير مربوط'],
            ['الحالة', label], ['المدة بالدقائق', 'duration_minutes']],
        details: [['السعر بالأرصدة', 'price_credits'], ['حالة النشر', isActive], ['الوصف', 'description'], ['سبب الرفض', 'rejection_reason']],
        actions: reviewActions,
    },
    bookings: {
        title: 'الحجوزات', icon: CalendarDays, description: 'متابعة الحجوزات وحل النزاعات. المواعيد بتوقيت عمّان.',
        filters: [state(...bookingStates), { name: 'date', label: 'تاريخ الحجز', type: 'date' }],
        search: 'ابحث بالدرس أو اسم الطالب أو المعلّم',
        columns: [['الدرس', lessonName], ['الطالب', (r) => person(r.student)], ['المعلّم', (r) => person(r.lesson?.teacher)],
            ['موعد الحجز', (r) => time(r.starts_at)], ['الحالة', label]],
        details: [['رقم الحجز', 'id'], ['أنشأ الحجز', (r) => person(r.booked_by)], ['نهاية الموعد', (r) => time(r.ends_at)],
            ['تكلفة الحجز بالأرصدة', 'price_credits'], ['الدرس التجريبي', (r) => r.is_trial ? 'نعم' : 'لا'],
            ['الطرف الغائب', (r) => parties[r.no_show_party]], ['سبب الإلغاء', 'cancellation_reason'],
            ['أرصدة جزاء الإلغاء', 'cancellation_penalty_credits']],
        actions: bookingActions,
    },
    reviews: {
        title: 'التقييمات', icon: Star, description: 'مراجعة تقييمات الدروس وتعليقات الطلاب.',
        filters: [filter('rating', 'عدد النجوم', [5, 4, 3, 2, 1].map((n) => [n, n + ' / 5']))],
        search: 'ابحث باسم المقيّم أو المعلّم أو بنص التعليق',
        columns: [['الدرس', (r) => r.booking?.lesson?.title], ['المقيّم', (r) => person(r.reviewer)],
            ['المعلّم', (r) => person(r.teacher)], ['التقييم', (r) => r.rating + ' / 5'], ['التاريخ', (r) => date(r.created_at)]],
        details: [['التعليق', 'comment'], ['رقم الحجز', 'booking_id']],
        searchFields: ['comment'],
        actions: () => [{ label: 'حذف التقييم', method: 'delete', danger: true }],
    },
    subscriptions: {
        title: 'الاشتراكات', icon: Layers, description: 'سجل الاشتراكات وصلاحيتها والأرصدة المرتبطة بها.',
        link: ['/admin/subscription-plans', 'خطط الاشتراك'],
        filters: [state('active', 'expired', 'cancelled')], search: 'ابحث بصاحب الاشتراك أو الخطة',
        columns: [['صاحب الاشتراك', (r) => person(r.owner)], ['الخطة', (r) => r.plan?.name], ['الحالة المسجّلة', label],
            ['بدء الاشتراك', (r) => date(r.starts_at)], ['انتهاء الاشتراك', (r) => date(r.expires_at)]],
        searchFields: [(r) => r.owner?.email],
        details: [['معرّف الاشتراك', 'id'], ['إجمالي الأرصدة', 'credits_total'], ['محجوز', 'credits_reserved'],
            ['مستخدم', 'credits_used'], ['متاح', 'credits_available'], ['عدد الحجوزات', 'bookings_count'],
            ['الدفعات', (r) => r.payments?.map((p) => amount(p.amount, p.currency) + ' · ' + label(p)).join('\n')]],
    },
    'subscription-plans': {
        title: 'خطط الاشتراك', icon: ListChecks, description: 'إدارة أسعار الخطط ومددها والأرصدة المتاحة فيها.',
        link: ['/admin/subscriptions', 'سجل الاشتراكات'],
        filters: [filter('is_active', 'الحالة', activeOptions), filter('duration_months', 'المدة', durations)],
        search: 'ابحث عن خطة',
        columns: [['الخطة', 'name'], ['السعر', (r) => amount(r.price_jod)], ['الأرصدة', 'credits'],
            ['المدة بالأشهر', 'duration_months'], ['الحالة', isActive], ['عدد الاشتراكات', 'subscriptions_count']],
        details: [['الوصف', 'description'], ['عدد الدفعات', 'payments_count']],
        editor: { item: 'خطة اشتراك', fields: [field('description', 'الوصف', { type: 'textarea' }),
            field('price_jod', 'السعر بالدينار', { type: 'number', required: true, step: '0.001', min: '0.001', createMin: 1, createMax: 1000, max: '9999999.999' }),
            field('credits', 'الأرصدة', { type: 'number', required: true, step: '0.01', min: '0.01', createMin: 1, createMax: 10000, max: '99999999.99' }),
            select('duration_months', 'المدة', planDurations), activeField] },
    },
    payments: {
        title: 'المدفوعات', icon: CreditCard, description: 'متابعة عمليات الدفع وفحص أهلية استرداد الدفعات.',
        filters: [filter('status', 'الحالة', [['pending', 'قيد المعالجة'], ...options(['succeeded', 'failed', 'refunded', 'cancelled'])]),
            { name: 'date_from', label: 'من تاريخ', type: 'date' }, { name: 'date_to', label: 'إلى تاريخ', type: 'date' }],
        search: 'ابحث بالدافع أو الخطة أو مرجع العملية',
        columns: [['الدافع', (r) => person(r.payer)], ['الخطة', (r) => r.plan?.name], ['المبلغ', (r) => amount(r.amount, r.currency)],
            ['الحالة', (r) => r.status === 'pending' ? 'قيد المعالجة' : label(r)], ['تاريخ الدفع', (r) => time(r.paid_at)]],
        searchFields: ['transaction_reference', (r) => r.payer?.email],
        details: [['مرجع العملية', 'transaction_reference'], ['مزود الدفع', 'payment_provider'], ['تاريخ الإنشاء', (r) => time(r.created_at)],
            ['رقم الاشتراك', 'subscription_id']],
        check: true,
    },
    earnings: {
        title: 'المستحقات', icon: Coins, description: 'الإيراد المؤهل للتوزيع وحصص المعلّمين والمنصة حسب حسابات Laravel.',
        search: 'ابحث باسم المعلّم',
        columns: [['المعلّم', person], ['الحجوزات المسعّرة', 'bookings_count'], ['الإيراد', (r) => amount(r.total_revenue)],
            ['حصة المعلّم', (r) => amount(r.teacher_earnings)], ['حصة المنصة', (r) => amount(r.platform_earnings)]],
        identity: 'teacher_id',
        details: [],
        adaptList: (data) => ({
            rows: [...data.teachers].sort((a, b) => b.teacher_id - a.teacher_id),
            totals: [['الإيراد المؤهل', amount(data.total_revenue)], ['مستحقات المعلّمين', amount(data.total_teacher_earnings)],
                ['عمولة المنصة', amount(data.total_platform_earnings)]],
            warning: data.is_complete === false ? 'المبالغ جزئية. حجوزات تعذّر تسعيرها: ' + data.unpriced_booking_ids.length : '',
        }),
        adaptDetail: (body) => {
            const earnings = body.data
            return { ...body.teacher, bookings_count: earnings.teachers[0]?.bookings_count ?? 0, total_revenue: earnings.total_revenue,
                teacher_earnings: earnings.total_teacher_earnings, platform_earnings: earnings.total_platform_earnings,
                warning: earnings.is_complete === false ? 'تعذّر تسعير بعض الحجوزات لهذا المعلّم.' : '' }
        },
    },
    payouts: {
        title: 'سجلات الصرف', icon: Coins, description: 'إدارة صرف مستحقات المعلّمين داخليًا.',
        filters: [state('pending', 'approved', 'paid', 'rejected')],
        columns: [['المعلّم', 'teacher_id'], ['المبلغ', (r) => amount(r.amount, r.currency)], ['الحالة', label], ['المرجع', 'reference']],
        actions: (row) => row.status === 'pending' ? [{ label: 'اعتماد الصرف', endpoint: '', fields: [{ name: 'status', label: 'الحالة', type: 'hidden', defaultValue: 'approved' }] }] : [],
    },
    'refund-requests': {
        title: 'طلبات الاسترداد', icon: CreditCard, description: 'مراجعة طلبات استرداد الاشتراكات.',
        filters: [state('pending', 'approved', 'rejected', 'completed')],
        columns: [['الدفعة', 'payment_id'], ['الطالب', 'student_id'], ['الحالة', label], ['المرجع', 'reference']],
        actions: (row) => row.status === 'pending' ? [{ label: 'اعتماد الطلب', endpoint: '', fields: [{ name: 'status', label: 'الحالة', type: 'hidden', defaultValue: 'approved' }] }] : [],
    },
}

export function readValue(record, key) {
    return typeof key === 'function' ? key(record) : record[key]
}
