const lifetime = 24 * 60 * 60 * 1000
const verificationKey = accountId => 'tajweed-booking-verification:' + accountId

export function bookingReview(draft) {
    const selection = draft?.selection
    if (!Number.isSafeInteger(selection?.teacher) || selection.teacher < 1
        || !Number.isSafeInteger(selection?.lesson) || selection.lesson < 1
        || typeof selection?.time !== 'string' || !Number.isFinite(Date.parse(selection.time))) return null

    const path = selection.trial === true ? '/booking/trial/review' : '/booking/review'
    const query = new URLSearchParams({ teacher_id: selection.teacher, lesson_id: selection.lesson,
        starts_at: new Date(selection.time).toISOString() })
    return { path, query }
}

export function rememberBookingVerification(accountId, draft) {
    if (!accountId || !bookingReview(draft)) return
    try {
        localStorage.setItem(verificationKey(accountId), JSON.stringify({ draft, expires: Date.now() + lifetime }))
    } catch {
        // Route state still carries the selection when browser storage is unavailable.
    }
}

export function readBookingVerification(accountId) {
    if (!accountId) return null
    try {
        const entry = JSON.parse(localStorage.getItem(verificationKey(accountId)))
        if (entry?.expires > Date.now() && bookingReview(entry.draft)) return entry.draft
        localStorage.removeItem(verificationKey(accountId))
    } catch {
        // A draft is optional on the email verification page.
    }
    return null
}

export function clearBookingVerification(accountId, draft) {
    const current = bookingReview(readBookingVerification(accountId))
    const confirmed = bookingReview(draft)
    if (current?.path !== confirmed?.path || !current || String(current.query) !== String(confirmed.query)) return
    try {
        localStorage.removeItem(verificationKey(accountId))
    } catch {
        // The successful booking is already persisted.
    }
}
