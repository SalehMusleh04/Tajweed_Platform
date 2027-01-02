import { Bell, CalendarDays, Clock3, GraduationCap, CreditCard, Shield, Wallet, MessageSquareWarning } from 'lucide-react'
import api from '../../shared/api/axiosClient'

export const notificationEndpoint = '/api/notifications'
export const notificationChannel = 'tajweed-student-notifications'
const options = { skipSessionCheck: true }

export async function getNotifications(signal, params) {
    return (await api.get(notificationEndpoint, { ...options, signal, params })).data
}

export async function readNotification(id) {
    await api.get('/sanctum/csrf-cookie', options)
    await api.patch(notificationEndpoint + (id ? '/' + id + '/read' : '/read-all'), {}, options)
    if (typeof BroadcastChannel === 'function') {
        const updates = new BroadcastChannel(notificationChannel)
        updates.postMessage('read')
        updates.close()
    }
}

const categories = {
    booking: [CalendarDays, 'الحجوزات', 'Bookings'],
    reminder: [Clock3, 'تذكير بالدرس', 'Lesson reminder'],
    dispute: [MessageSquareWarning, 'تحديث النزاع', 'Dispute update'],
    progress: [GraduationCap, 'تقدّم التعلّم', 'Learning progress'],
    subscription: [Wallet, 'الاشتراك', 'Subscription'],
    payment: [CreditCard, 'المدفوعات', 'Payments'],
    security: [Shield, 'أمان الحساب', 'Account security'],
    general: [Bell, 'إشعار', 'Notification'],
}

const events = {
    'booking.created': ['حجز جديد', 'New booking'],
    'booking.reserved': ['حجز جديد', 'New booking'],
    'booking.confirmed': ['تم تأكيد الحجز', 'Booking confirmed'],
    'booking.cancelled': ['تم إلغاء الحجز', 'Booking cancelled'],
    'booking.rescheduled': ['تغيّر موعد الدرس', 'Lesson rescheduled'],
    'booking.meeting': ['رابط الدرس متاح', 'Lesson link available'],
    'booking.reminder': ['تذكير بالدرس', 'Lesson reminder'],
    'booking.awaiting_approval': ['بانتظار اعتماد الإكمال', 'Awaiting completion approval'],
    'booking.completed': ['اكتمل الدرس', 'Lesson completed'],
    'booking.no_show': ['لم يتم حضور الدرس', 'Lesson no-show'],
    'booking.disputed': ['تم فتح نزاع', 'Dispute opened'],
    'booking.dispute_resolved': ['تم حل النزاع', 'Dispute resolved'],
    'progress.created': ['تقرير تعلّم جديد', 'New learning report'],
    'progress.updated': ['تحديث تقرير التعلّم', 'Learning report updated'],
    'progress.mastered': ['تحقّق إتقان درس', 'Lesson mastered'],
    'progress.recommendation': ['توصية تعليمية جديدة', 'New learning recommendation'],
    'payment.succeeded': ['نجح الدفع', 'Payment succeeded'],
    'payment.failed': ['تعذّر الدفع', 'Payment failed'],
    'payment.cancelled': ['أُلغي الدفع', 'Payment cancelled'],
    'payment.refunded': ['استُردّ الدفع', 'Payment refunded'],
    'subscription.active': ['تم تفعيل الاشتراك', 'Subscription activated'],
    'subscription.expiring': ['اشتراك يوشك على الانتهاء', 'Subscription expiring soon'],
    'subscription.expired': ['انتهى الاشتراك', 'Subscription expired'],
}

export function presentNotification(notice, locale) {
    const type = notice.type.replace(/^demo\./, '')
    const [group, status] = type.split('.')
    const category = type === 'booking.reminder' ? 'reminder' : status?.startsWith('disput') ? 'dispute' : group
    const [Icon, arabic, english] = Object.hasOwn(categories, category) ? categories[category] : categories.general
    const title = Object.hasOwn(events, type) ? events[type][locale === 'en' ? 1 : 0] : locale === 'en' ? english : arabic
    const { entity, entity_id: id } = notice.data
    const validId = Number.isSafeInteger(id) && id > 0
    let to = null
    if (type === 'message.received') return {
        Icon, title: locale === 'en' ? 'New message' : 'رسالة جديدة',
        to: '/student/messages' + (entity === 'conversation' && validId ? '?participant=' + id : ''),
        category: locale === 'en' ? 'Messages' : 'الرسائل',
    }
    if (Object.hasOwn(events, type)) {
        if (group === 'booking') to = entity === 'booking' && validId ? '/student/bookings/' + id : '/student/bookings'
        if (group === 'progress') to = '/student/my-progress'
        if (group === 'subscription') to = '/student/my-subscription'
        if (group === 'payment') to = entity === 'payment' && validId ? '/student/payment-history/' + id : '/student/payment-history'
    }

    return { Icon, title, to, category: locale === 'en' ? english : arabic }
}

export function noticeTime(locale, timezone, value) {
    const options = { dateStyle: 'medium', timeStyle: 'short', timeZone: timezone || 'Asia/Amman' }
    try {
        return new Intl.DateTimeFormat(locale, options).format(new Date(value))
    } catch {
        return new Intl.DateTimeFormat(locale, { ...options, timeZone: 'Asia/Amman' }).format(new Date(value))
    }
}
