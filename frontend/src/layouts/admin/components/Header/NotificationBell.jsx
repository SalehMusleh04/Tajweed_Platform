import { useLocale } from '../../../../shared/i18n/locale'
import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { Bell } from 'lucide-react'

import axiosClient from '../../../../shared/api/axiosClient'
import useRequest from '../../../../shared/api/useRequest'
import FormFeedback from '../../../../shared/components/FormFeedback'
import ModalDialog from '../../../../shared/components/ModalDialog'
import controls from '../../../../shared/styles/AdminDirectory.module.css'
import styles from './Header.module.css'
import { button } from '../../../../features/teacher-discovery/teacherProfile'
import { getNotifications, notificationChannel, noticeTime, presentNotification, readNotification } from '../../../../features/account-dashboard/notificationFeed'
import { adminResourceUnavailable, roleFeatureUnavailable } from '../../../../config/features'

const endpoint = '/api/notifications'
const options = { skipSessionCheck: true }
const refresh = { refreshInterval: 30000 }
const date = new Intl.DateTimeFormat('ar-JO', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Amman' })

const adminSections = {
    parent: 'parent-verifications',
    teacher: 'teachers', teacher_profile: 'teachers', lesson: 'lessons', topic: 'topics',
    curriculum_lesson: 'topics', booking: 'bookings', review: 'reviews', payment: 'payments',
    subscription: 'subscriptions', payout: 'earnings',
}
const teacherSections = {
    teacher: 'profile', teacher_profile: 'profile', lesson: 'lessons', topic: 'lessons',
    curriculum_lesson: 'lessons', booking: 'bookings', review: 'reviews', payout: 'earnings',
}

function destination(basePath, notice) {
    if (roleFeatureUnavailable(basePath.slice(1))) return null
    const { entity, entity_id: id } = notice.data
    const type = notice.type.replace(/^demo\./, '')
    if (['/parent', '/student', '/child'].includes(basePath)) {
        if (type.startsWith('progress.')) return basePath + '/progress'
        if (type.startsWith('booking.')) {
            if (basePath === '/student' && entity === 'booking' && Number.isSafeInteger(id) && id > 0) return '/student/bookings/' + id
            return basePath + (basePath === '/child' ? '/lessons' : '/bookings')
        }
        if (basePath === '/parent' && type.startsWith('payment.')) return '/parent/payments'
        if (basePath === '/parent' && type.startsWith('subscription.')) return '/parent/subscriptions'
        if (basePath === '/parent' && type.startsWith('parent.')) return '/parent/settings'
        return null
    }
    const review = ['review.created', 'demo.review'].includes(notice.type)
    if (basePath === '/teacher' && entity === 'lesson' && Number.isSafeInteger(id) && id > 0) {
        return `/teacher/lessons?lesson=${id}`
    }
    const sections = basePath === '/teacher' ? teacherSections : adminSections
    const section = review ? 'reviews' : sections[entity]
    return section && !(basePath === '/admin' && adminResourceUnavailable(section)) ? `${basePath}/${section}` : null
}

async function countUnread(signal, source) {
    const { data } = await axiosClient.get(source + '/unread-count', { ...options, signal })
    return data.data.unread_count
}

async function loadNotifications(signal, key) {
    const [source, cursor] = key.split('|')
    const feed = source === endpoint ? source : source + '/feed'
    const { data } = await axiosClient.get(feed, { ...options, signal, params: cursor ? { cursor } : {} })
    return data
}

function NotificationList({ basePath, source, unread, onClose, onRead }) {
    const { t, locale } = useLocale()
    const format = locale === 'en' ? new Intl.DateTimeFormat('en-GB', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Amman' }) : date
    const [cursor, setCursor] = useState('')
    const [combined, setCombined] = useState({ items: [], next: null, loaded: false })
    const [busy, setBusy] = useState(false)
    const [error, setError] = useState('')
    const saving = useRef(false)
    const readOverrides = useRef({ ids: new Set(), through: null })
    const scroller = useRef(null)
    const tail = useRef(null)
    const list = useRequest(loadNotifications, source + '|' + cursor)

    useEffect(() => {
        if (!list.data) return
        const { data, meta } = list.data
        setCombined((previous) => {
            const known = new Set(previous.items.map(({ id }) => id))
            const additions = data.filter(({ id }) => !known.has(id)).map((notice) => {
                const read = readOverrides.current
                return read.ids.has(notice.id) || (read.through && Date.parse(notice.created_at) <= read.through)
                    ? { ...notice, read_at: notice.read_at ?? new Date().toISOString() } : notice
            })
            return { items: [...previous.items, ...additions], next: meta.next_cursor, loaded: true }
        })
    }, [list.data])

    useEffect(() => {
        if (!combined.next || combined.next === cursor || list.loading || list.error || !tail.current) return
        const root = scroller.current
        const observer = new IntersectionObserver(([entry]) => {
            if (entry.isIntersecting) setCursor(combined.next)
        }, { root, rootMargin: '0px 0px 80px' })
        observer.observe(tail.current)
        return () => observer.disconnect()
    }, [combined.next, cursor, list.loading, list.error])

    async function markRead(id) {
        if (saving.current) return
        saving.current = true
        setBusy(true)
        setError('')
        try {
            await axiosClient.patch(source + (id ? `/${id}/read` : '/read-all'), {}, options)
            if (id) readOverrides.current.ids.add(id)
            else readOverrides.current.through = Date.now()
            const timestamp = new Date().toISOString()
            setCombined((previous) => ({ ...previous, items: previous.items.map((notice) =>
                !notice.read_at && (!id || notice.id === id) ? { ...notice, read_at: timestamp } : notice) }))
            onRead()
        } catch {
            setError(t('تعذّر تحديث الإشعارات.'))
        } finally {
            saving.current = false
            setBusy(false)
        }
    }

    return <ModalDialog title={t('الإشعارات')} compact busy={busy} onClose={onClose}>
        {unread > 0 && <button type="button" className={controls.secondary} disabled={busy}
            onClick={() => markRead()}>{t('تحديد الكل كمقروء')}</button>}
        <div ref={scroller} className="max-h-[55vh] overflow-y-auto">
            {combined.loaded && combined.items.length === 0 && <p className="text-sm text-muted">{t('لا توجد إشعارات.')}</p>}
            {combined.items.length > 0 && <ul className="divide-y divide-line">
                {combined.items.map((notice) => {
                    const to = destination(basePath, notice)
                    const content = <>
                        <strong className="text-forest">{notice.data.title}</strong>
                        {notice.data.message && <p className="wrap-anywhere text-muted">{notice.data.message}</p>}
                        <time dateTime={notice.created_at} className="text-xs text-muted">{format.format(new Date(notice.created_at))}</time>
                    </>
                    return <li key={notice.id} className="flex flex-wrap items-start justify-between gap-x-2 gap-y-1 py-2 text-sm">
                        {to ? <Link to={to} className="grid min-w-0 flex-1 gap-0.5 rounded-control px-1 leading-snug hover:bg-soft-surface"
                            onClick={(event) => {
                                if (event.metaKey || event.ctrlKey || event.altKey || event.shiftKey) return
                                if (!notice.read_at && !saving.current) void markRead(notice.id)
                                onClose()
                            }}>{content}</Link> : <div className="grid min-w-0 flex-1 gap-0.5 px-1 leading-snug">{content}</div>}
                        {!notice.read_at && <button type="button" className={controls.secondary} disabled={busy}
                            aria-label={`تحديد «${notice.data.title}» كمقروء`}
                            onClick={() => markRead(notice.id)}>{t('تحديد كمقروء')}</button>}
                    </li>
                })}
            </ul>}
            {list.loading && <p className="py-2 text-sm text-muted" role="status">{t('جارٍ تحميل الإشعارات…')}</p>}
            {list.error && <p className="py-2 text-sm" role="alert">{t('تعذّر تحميل الإشعارات.')}{' '}
                <button type="button" className="underline" onClick={list.refetch}>{t('إعادة المحاولة')}</button></p>}
            {combined.next && <div className="h-px" ref={tail} aria-hidden="true" />}
        </div>
        <FormFeedback message={error} />
    </ModalDialog>
}

const studentRefresh = { ...refresh, channel: notificationChannel }
const recentOptions = { channel: notificationChannel }
const loadRecent = signal => getNotifications(signal, { limit: 5 })

function StudentPreview({ unread, onClose, onRead, anchor }) {
    const { t, locale } = useLocale()
    const feed = useRequest(loadRecent, 'recent', recentOptions)
    const [busy, setBusy] = useState(false)
    const [error, setError] = useState('')
    async function markAll() {
        setBusy(true)
        setError('')
        try {
            await readNotification()
            feed.refetch()
            onRead()
        } catch {
            setError(t('تعذّر تحديث الإشعارات.'))
        } finally {
            setBusy(false)
        }
    }

    return <ModalDialog title={t('الإشعارات')} compact busy={busy} onClose={onClose} className={styles.studentPreview}
        style={{ '--preview-top': anchor.bottom + 8 + 'px', '--preview-center': anchor.left + anchor.width / 2 + 'px' }}>
        {feed.loading && <p role="status">{t('جارٍ تحميل الإشعارات…')}</p>}
        {feed.error && <p role="alert">{t('تعذّر تحميل الإشعارات.')}{' '}
            <button className="underline" onClick={feed.refetch}>{t('إعادة المحاولة')}</button></p>}
        {feed.data?.data.length === 0 && <p className="text-sm text-muted">{t('لا توجد إشعارات.')}</p>}
        {feed.data?.data.length > 0 && <ul className="divide-y divide-line">
            {feed.data.data.map(notice => {
                const { Icon, title, to } = presentNotification(notice, locale)
                const content = <>
                    <Icon size={17} className="mt-0.5 shrink-0 text-forest" aria-hidden="true" />
                    <span className="grid min-w-0 gap-0.5">
                        <strong className="wrap-anywhere text-sm text-forest">{title}</strong>
                        <time className="text-xs text-muted" dateTime={notice.created_at}>{noticeTime(locale, feed.data.meta.timezone, notice.created_at)}</time>
                    </span>
                    {!notice.read_at && <span className="ms-auto rounded-full bg-soft-surface px-2 text-xs font-bold text-forest">
                        {locale === 'en' ? 'Unread' : 'غير مقروءة'}</span>}
                </>
                const row = 'flex min-w-0 items-start gap-2 rounded-control px-1 py-2'
                return <li key={notice.id}>{to
                    ? <Link className={row + ' hover:bg-soft-surface'} to={to} onClick={onClose}>{content}</Link>
                    : <div className={row}>{content}</div>}</li>
            })}
        </ul>}
        <div className="flex flex-wrap gap-2">
            <Link className={button} to="/student/notifications" onClick={onClose}>
                {locale === 'en' ? 'View all notifications' : 'عرض كل الإشعارات'}</Link>
            {unread > 0 && <button type="button" className={button} disabled={busy}
                onClick={markAll}>{t('تحديد الكل كمقروء')}</button>}
        </div>
        <FormFeedback message={error} />
    </ModalDialog>
}

export default function NotificationBell({ basePath, childMode = false, showCountStatus = false }) {
    const { t, locale } = useLocale()
    const [open, setOpen] = useState(null)
    const source = childMode ? '/api/account/family-mode/notifications' : endpoint
    const student = basePath === '/student'
    const count = useRequest(countUnread, source, student ? studentRefresh : refresh)
    const unread = count.data ?? 0

    return <>
        <button type="button" className={`${styles.iconButton} ${styles.notificationButton} relative`}
            aria-label={unread && locale === 'en' ? 'Notifications, ' + unread + ' unread' : unread ? `الإشعارات، ${unread} غير مقروءة` : t('الإشعارات')}
            aria-busy={showCountStatus && count.loading ? true : undefined}
            title={showCountStatus && count.error ? (locale === 'en' ? 'Unread count unavailable' : 'تعذّر تحميل عدد الإشعارات') : undefined}
            aria-haspopup="dialog" aria-expanded={Boolean(open)} onClick={(event) => {
                setOpen(event.currentTarget.getBoundingClientRect())
                if (!student) count.refetch()
            }}>
            <Bell size={21} strokeWidth={1.8} aria-hidden="true" />
            {unread > 0 && <span className="absolute -end-1 -top-1 rounded-full bg-forest px-1.5 text-xs text-white"
                aria-hidden="true">{unread > 99 ? '99+' : unread}</span>}
        </button>
        {open && (student ? <StudentPreview anchor={open} unread={unread} onClose={() => setOpen(null)} onRead={count.refetch} />
            : <NotificationList basePath={basePath} source={source} unread={unread} onClose={() => setOpen(null)} onRead={count.refetch} />)}
    </>
}
