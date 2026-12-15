import { adminResourceUnavailable, roleFeatureUnavailable } from '../../../config/features'

const teacherProfile = /^\/teachers\/[1-9][0-9]*$/
const curriculum = /^\/curriculum(?:\/(?:foundation|intermediate|advanced)(?:\/topics\/[1-9][0-9]*)?)?$/
const studentPage = /^\/student(?:\/(?:my-learning|my-progress|my-subscription|payment-history(?:\/[1-9][0-9]*)?|discover|bookings|curriculum|progress|subscriptions|payments|reviews|notifications|profile|settings|support))?$/
const bookingPage = /^\/booking\/(?:review|trial\/review|success\/[1-9][0-9]*)$/
const studentBookingPage = /^\/student\/bookings\/[1-9][0-9]*(?:\/reschedule)?$/
const checkoutPage = /^\/checkout\/subscription\/[1-9][0-9]*$/
const paymentPage = /^\/payment\/(?:success|cancelled)$/

function internal(value) {
    if (typeof value !== 'string' || !/^\/[a-z]/.test(value) || value.includes('\\')
        || Array.from(value).some(character => character.charCodeAt(0) <= 32)) return null
    const url = new URL(value, 'https://tajweed.invalid')
    if (url.origin !== 'https://tajweed.invalid' || url.pathname !== value.split(/[?#]/, 1)[0]) return null
    return url
}

export function publicReturn(value) {
    const url = internal(value)
    return url && (['/find-teachers', '/pricing'].includes(url.pathname) || teacherProfile.test(url.pathname) || curriculum.test(url.pathname))
        ? url.pathname + url.search + url.hash : null
}

export function accountDestination(account, state) {
    const path = internal(state?.from)
    const intended = path ? path.pathname + path.search + path.hash : null
    if (roleFeatureUnavailable(account.role)) return '/feature-unavailable'
    if (account.role === 'admin') return path && /^\/admin(?:\/|$)/.test(path.pathname) && !/^\/admin\/login\/?$/.test(path.pathname)
        && !adminResourceUnavailable(path.pathname.split('/')[2]?.toLowerCase()) ? intended : '/admin'
    if (['student', 'teacher'].includes(account.role) && path?.pathname === '/verify-email') return '/verify-email'
    if (account.role === 'teacher') return path && /^\/teacher(?:\/|$)/.test(path.pathname) ? intended : '/teacher'
    if (account.role === 'parent') return '/parent'
    if (account.role === 'child') return '/child'
    return publicReturn(intended) ?? (path && [studentPage, studentBookingPage, bookingPage, checkoutPage, paymentPage].some(pattern => pattern.test(path.pathname))
        ? intended : '/student')
}

export function authReturnState(destination, state) {
    const pathname = destination.split(/[?#]/, 1)[0]
    if (pathname === '/booking/review' || pathname === '/booking/trial/review') return state?.bookingDraft
    if (checkoutPage.test(pathname)) return { bookingDraft: state?.bookingDraft }
    return teacherProfile.test(pathname) ? { from: state?.discoveryFrom, selection: state?.selection } : undefined
}

