import { useRef, useState } from 'react'
import { Link, Navigate, useLocation, useSearchParams } from 'react-router-dom'
import useRequest from '../../shared/api/useRequest'
import FormFeedback from '../../shared/components/FormFeedback'
import { useLocale } from '../../shared/i18n/locale'
import { button, panel, primary } from '../teacher-discovery/teacherProfile'
import { getNotifications, notificationChannel, noticeTime, presentNotification, readNotification } from './notificationFeed'

const options = { channel: notificationChannel, refreshInterval: 30000 }
const loadFeed = (signal, key) => key ? getNotifications(signal, Object.fromEntries(new URLSearchParams(key))) : null
const filters = { all: ['الكل', 'All'], unread: ['غير مقروءة', 'Unread'], read: ['مقروءة', 'Read'] }
const expired = error => [401, 419].includes(error?.response?.status)

export default function StudentNotifications({ account, session }) {
    const { locale } = useLocale()
    const tr = (ar, en) => locale === 'en' ? en : ar
    const location = useLocation()
    const [search, update] = useSearchParams()
    const requested = search.get('state')
    const state = Object.hasOwn(filters, requested) ? requested : 'all'
    const cursor = search.get('cursor')
    const query = new URLSearchParams({ state })
    if (cursor) query.set('cursor', cursor)
    const enabled = account?.role === 'student'
    const feed = useRequest(loadFeed, enabled ? query.toString() : null, enabled ? options : undefined)
    const [busy, setBusy] = useState(false)
    const [error, setError] = useState(null)
    const [sessionEnded, setSessionEnded] = useState(false)
    const saving = useRef(false)

    async function mark(id) {
        if (saving.current) return false
        saving.current = true
        setBusy(true)
        setError(null)
        try {
            await readNotification(id)
            feed.refetch()
            return true
        } catch (failure) {
            if (expired(failure)) setSessionEnded(true)
            else setError(tr('تعذّر تحديث الإشعارات.', 'Could not update notifications.'))
            return false
        } finally {
            saving.current = false
            setBusy(false)
        }
    }

    if (account === null || sessionEnded || expired(feed.error)) {
        return <Navigate to="/login" replace state={{ from: location.pathname + location.search }} />
    }
    const next = feed.data?.meta.next_cursor
    const priorCursors = location.state?.notificationCursors ?? []
    const unread = feed.data?.meta.unread_count
    return <main className="mx-auto grid max-w-4xl gap-4 px-4 py-6 sm:px-6">
        <header className="flex flex-wrap items-center justify-between gap-3">
            <div className="grid gap-1">
                <h1 className="text-3xl font-extrabold">{tr('الإشعارات', 'Notifications')}</h1>
                <p className="text-sm text-muted">{tr('تابع تحديثات دروسك وحسابك.', 'Keep up with your lessons and account.')}</p>
                {enabled && unread != null && <p className="text-sm font-bold text-forest" aria-live="polite">
                    {tr('غير مقروءة', 'Unread')} <bdi>{unread}</bdi></p>}
            </div>
            {enabled && unread > 0 && <button className={button} disabled={busy} onClick={() => void mark()}>
                {tr('تحديد الكل كمقروء', 'Mark all as read')}</button>}
        </header>
        {!enabled ? <p role={account || session.error ? 'alert' : 'status'}>{account
            ? tr('هذه الصفحة متاحة لحساب الطالب فقط.', 'This page is available to student accounts.')
            : session.error ? tr('تعذّر التحقق من الجلسة.', 'Could not check your session.')
                : tr('جارٍ التحقق من الجلسة…', 'Checking your session…')}</p> : <>
            <nav className="flex flex-wrap gap-2" aria-label={tr('تصفية الإشعارات', 'Filter notifications')}>
                {Object.entries(filters).map(([value, label]) => <Link key={value} to={'?state=' + value}
                    aria-current={state === value ? 'page' : undefined} className={state === value ? primary : button}>
                    {label[locale === 'en' ? 1 : 0]}</Link>)}
            </nav>
            {feed.loading && <p role="status">{tr('جارٍ تحميل الإشعارات…', 'Loading notifications…')}</p>}
            {feed.error && <p role="alert">{tr('تعذّر تحميل الإشعارات.', 'Could not load notifications.')}{' '}
                <button className="animated-underline" onClick={feed.refetch}>{tr('إعادة المحاولة', 'Try again')}</button></p>}
            {feed.data?.data.length === 0 && <p className={panel} role="status">{state === 'unread'
                ? tr('لا توجد إشعارات غير مقروءة.', 'No unread notifications.')
                : state === 'read' ? tr('لا توجد إشعارات مقروءة.', 'No read notifications.') : tr('لا توجد إشعارات.', 'No notifications.')}</p>}
            {feed.data?.data.length > 0 && <ul className={panel + ' divide-y divide-line'}>
                {feed.data.data.map(notice => {
                    const { Icon, title, to, category } = presentNotification(notice, locale)
                    return <li key={notice.id} className="flex min-w-0 items-start gap-3 py-3 first:pt-0 last:pb-0">
                        <Icon className="mt-1 shrink-0 text-forest" size={19} aria-hidden="true" />
                        <div className="grid min-w-0 flex-1 gap-1">
                            <div className="flex flex-wrap items-center gap-x-2 text-xs text-muted">
                                <span>{category}</span>
                                <time dateTime={notice.created_at}>{noticeTime(locale, feed.data.meta.timezone, notice.created_at)}</time>
                                {!notice.read_at && <span className="rounded-full bg-soft-surface px-2 font-bold text-forest">{tr('غير مقروءة', 'Unread')}</span>}
                            </div>
                            <h2 className="wrap-anywhere font-extrabold" dir="auto">{locale === 'en' && to ? title : notice.data.title || title}</h2>
                            {notice.data.message && <p className="wrap-anywhere text-sm text-muted" dir="auto">{notice.data.message}</p>}
                            {(to || !notice.read_at) && <div className="flex flex-wrap items-center gap-x-3 text-sm font-bold text-forest">
                                {to && <Link className="inline-flex min-h-9 items-center animated-underline" to={to}>{tr('عرض التفاصيل', 'View details')}</Link>}
                                {notice.data.can_review && to && <Link className="inline-flex min-h-9 items-center animated-underline"
                                    to={to + '/review'}>{tr('قيّم المعلّم', 'Rate Teacher')}</Link>}
                                {!notice.read_at && <button disabled={busy} className="min-h-9 animated-underline disabled:opacity-50"
                                    onClick={() => void mark(notice.id)}>{tr('تحديد كمقروء', 'Mark as read')}</button>}
                            </div>}
                        </div>
                    </li>
                })}
            </ul>}
            {(cursor || next) && <nav className="flex flex-wrap gap-2" aria-label={tr('صفحات الإشعارات', 'Notification pages')}>
                {cursor && <button className={button} onClick={() => {
                    const previous = priorCursors.at(-1)
                    update(previous ? { state, cursor: previous } : { state },
                        { state: { notificationCursors: priorCursors.slice(0, -1) } })
                }}>{tr('السابق', 'Previous')}</button>}
                {next && <button className={button} onClick={() => update({ state, cursor: next },
                    { state: { notificationCursors: [...priorCursors, cursor] } })}>{tr('التالي', 'Next')}</button>}
            </nav>}
        </>}
        <FormFeedback message={error} />
    </main>
}
