import HomeHero from '../../features/public-home/HomeHero'
import { useEffect, useEffectEvent, useRef, useState } from 'react'
import { BookOpen, ChevronDown, Globe, Menu, X } from 'lucide-react'
import { Link, NavLink, useLocation } from 'react-router-dom'
import { getWebsiteAccount, logoutPublic, announceAccountSessionChange, accountSessionChannel } from '../../features/auth/api/authApi'
import useRequest from '../../shared/api/useRequest'
import { useLocale } from '../../shared/i18n/locale'
import NotificationBell from '../admin/components/Header/NotificationBell'
import MessagingBadge from '../../features/messaging/MessagingBadge'
import { publicReturn } from '../../features/auth/api/authNavigation'
import WebsiteFooter from './WebsiteFooter'
import { aiAssistantEnabled, roleFeatureUnavailable } from '../../config/features'
import FeatureUnavailable from '../../shared/components/FeatureUnavailable'
import { CreditBalanceLink, CreditBalanceProvider } from '../../features/subscriptions/CreditBalanceProvider'

const publicLinks = [
    ['الرئيسية', '/'],
    ['ابحث عن معلم', '/find-teachers', '/student/discover', true],
    ['الاشتراكات', '/pricing'],
]
const accountLinks = [
    ['ملفي الشخصي', '/student/profile'],
    ['حجوزاتي', '/student/bookings'],
    ['تقدمي التعليمي', '/student/my-progress'],
    ['اشتراكي', '/student/my-subscription', true],
    ['سجل المدفوعات', '/student/payment-history', true],
    ['تقييماتي', '/student/reviews', true],
    ['إعدادات الحساب', '/student/settings'],
]

const action = 'inline-flex min-h-11 items-center gap-2 rounded-control px-3 font-bold focus-visible:outline-2 focus-visible:outline-offset-2'
const item = action + ' hover:bg-soft-surface'
const primary = action + ' bg-forest text-white hover:bg-forest-hover hover:text-white'

function Brand({ inverse = false }) {
    const { t } = useLocale()
    return <Link to="/" className="inline-flex min-h-11 shrink-0 items-center gap-2 text-xl font-extrabold">
        <span className={'grid size-10 place-items-center rounded-control ' + (inverse ? 'bg-ivory text-forest' : 'bg-forest text-white')}>
            <BookOpen size={22} aria-hidden="true" /></span>
        {t('تجويد')}
    </Link>
}

function Language({ compact = false }) {
    const { locale, setLocale, t } = useLocale()
    return <button type="button" className={compact ? 'inline-flex min-h-9 items-center gap-2 rounded px-2 focus-visible:outline-2' : item}
        aria-label={t('تغيير اللغة')} onClick={() => setLocale(locale === 'ar' ? 'en' : 'ar')}>
        <Globe size={16} aria-hidden="true" />
        <span lang={locale === 'ar' ? 'en' : 'ar'}>{locale === 'ar' ? 'English' : 'العربية'}</span>
    </button>
}

function SiteLink({ label, to, utility = false, onNavigate, hint }) {
    const { locale, t } = useLocale()
    const name = label === 'الاشتراكات' && locale === 'en' ? 'Pricing' : t(label)
    const unavailable = t('غير متاح حاليًا')
    if (!to) return <span aria-disabled="true" title={hint ?? unavailable}
        className={utility ? 'px-2 text-sidebar-text' : item + ' text-muted hover:bg-transparent'}>{name}<span className="sr-only"> · {unavailable}</span></span>
    return <NavLink end={to !== '/curriculum'} to={to} title={hint} onClick={onNavigate} className={({ isActive }) => utility
        ? 'inline-flex min-h-9 items-center rounded px-2  animated-underline focus-visible:outline-2'
        : item + (isActive ? ' bg-soft-surface text-forest' : '')}>{name}{hint && <span className="sr-only"> · {hint}</span>}</NavLink>
}

function Navigation({ links, student, canBook, onNavigate }) {
    return <>
        {links.map(([label, guest, signedIn, adult]) =>
            <SiteLink key={label} label={label} to={student && (!adult || canBook) ? signedIn ?? guest : guest} onNavigate={onNavigate} />)}
        {student && <SiteLink label="رحلتي التعليمية" to="/student/my-learning" onNavigate={onNavigate} />}
    </>
}

function AccountActions({ links, onNavigate, busy, onLogout }) {
    const { t } = useLocale()
    return <>
        {links.map(([label, path]) => <Link key={path} className={item} to={path} onClick={onNavigate}>{t(label)}</Link>)}
        <button className={item} type="button" disabled={busy} onClick={onLogout}>{t('تسجيل الخروج')}</button>
    </>
}

export default function WebsiteLayout({ student, signOut, loading = false, children }) {
    const { t, locale } = useLocale()
    const location = useLocation()
    const loginReturn = publicReturn(location.pathname + location.search + location.hash)
    const loginState = loginReturn ? { from: loginReturn } : undefined
    const drawer = useRef(null)
    const profile = useRef(null)
    const drawerClose = useRef(null)
    const [open, setOpen] = useState(false)
    const [busy, setBusy] = useState(false)
    const [error, setError] = useState('')
    const name = [student?.first_name, student?.last_name].filter(Boolean).join(' ')
    const canBook = student?.can_book === true
    const links = aiAssistantEnabled
        ? [...publicLinks, [locale === 'en' ? 'Tajweed assistant' : 'مساعد التجويد', '/assistant']]
        : publicLinks
    const visibleAccountLinks = accountLinks.filter(([, , adult]) => !adult || canBook)
    if (student?.email_verified === false) visibleAccountLinks.push(['تحقّق من بريدك الإلكتروني', '/verify-email'])

    useEffect(() => {
        if (!student || !['#profile', '#account-settings'].includes(location.hash)) return
        const frame = requestAnimationFrame(() => document.getElementById(location.hash.slice(1))?.scrollIntoView())
        return () => cancelAnimationFrame(frame)
    }, [location.hash, student])

    useEffect(() => {
        drawer.current?.close()
        if (profile.current) profile.current.open = false
    }, [location.key])

    useEffect(() => {
        const desktop = window.matchMedia('(min-width: 64rem)')
        const closeOnDesktop = () => { if (desktop.matches) drawer.current?.close() }
        desktop.addEventListener('change', closeOnDesktop)
        return () => desktop.removeEventListener('change', closeOnDesktop)
    }, [])

    useEffect(() => {
        if (!open) return
        const previous = document.body.style.overflow
        document.body.style.overflow = 'hidden'
        return () => { document.body.style.overflow = previous }
    }, [open])

    useEffect(() => {
        const closeOutside = (event) => {
            if (profile.current?.open && !profile.current.contains(event.target)) profile.current.open = false
        }
        document.addEventListener('pointerdown', closeOutside)
        return () => document.removeEventListener('pointerdown', closeOutside)
    }, [])

    async function logout() {
        if (busy) return
        setBusy(true)
        setError('')
        try {
            await signOut()
            drawer.current?.close()
        } catch {
            setError(t('تعذّر تسجيل الخروج.'))
        } finally {
            setBusy(false)
        }
    }

    function openDrawer() {
        drawer.current.showModal()
        drawerClose.current.focus()
        setOpen(true)
    }

    function closeDrawer() { drawer.current?.close() }
    function closeProfile() { if (profile.current) profile.current.open = false }

    return <div className="flex min-h-dvh flex-col bg-ivory text-forest">
        <a className="sr-only rounded bg-white px-3 py-2 focus:not-sr-only" href="#website-content">{t('انتقل إلى المحتوى')}</a>
        <div className="bg-forest text-white">
            <nav aria-label={t('روابط المساعدة')} className="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-x-3 px-3 text-sm sm:px-6">
                <div className="flex flex-wrap items-center gap-x-1">
                    <SiteLink utility label="تواصل معنا" to="/contact" />
                    <SiteLink utility label="مركز المساعدة" to="/help-center" />
                    <SiteLink utility label="حصة تجريبية مجانية" hint={t('حصة لمدة 30 دقيقة')}
                        to={student ? (canBook ? '/student/discover?trial=1' : null) : '/find-teachers?trial=1'} />
                </div>
                <Language compact />
            </nav>
        </div>
        <header className="sticky top-0 z-30 border-b border-line bg-surface shadow-sm">
            <div className="mx-auto flex min-h-17 max-w-7xl flex-nowrap items-center justify-between gap-2 px-2 py-2 sm:gap-3 sm:px-6">
                <Brand />
                <nav aria-label={t('القائمة الرئيسية')} className="hidden flex-wrap items-center justify-center gap-0.5 lg:flex"><Navigation {...{ links, student, canBook }} /></nav>
                <div className="flex shrink-0 items-center gap-1 sm:gap-2">
                    {student ? <>
                        {canBook && <CreditBalanceLink compact />}
                        <NotificationBell key={student.id} basePath="/student" showCountStatus />
                        <MessagingBadge basePath="/student" />
                        <details ref={profile} className="relative hidden lg:block" onKeyDown={(event) => {
                            if (event.key === 'Escape' && event.currentTarget.open) {
                                event.stopPropagation()
                                event.currentTarget.open = false
                                event.currentTarget.querySelector('summary').focus()
                            }
                        }}>
                            <summary className={item + ' cursor-pointer list-none'}>
                                {student.avatar_url ? <img src={student.avatar_url} alt="" className="size-8 rounded-full object-cover" />
                                    : <span aria-hidden="true" className="grid size-8 place-items-center rounded-full bg-soft-surface">{name.charAt(0)}</span>}
                                <bdi className="max-w-32 truncate">{name}</bdi><ChevronDown size={16} aria-hidden="true" />
                            </summary>
                            <div className="absolute end-0 top-full mt-2 grid w-56 rounded-card border border-line bg-surface p-2 shadow-md">
                                <AccountActions links={visibleAccountLinks} busy={busy} onLogout={logout} onNavigate={closeProfile} />
                            </div>
                        </details>
                    </> : !loading && <div className="hidden lg:block"><Link className={primary} to="/login" state={loginState}>{t('تسجيل الدخول')}</Link></div>}
                    <div className="lg:hidden">
                        <button type="button" className={item} aria-label={t('فتح القائمة')} aria-controls="website-drawer"
                            aria-expanded={open} onClick={openDrawer}>
                            <Menu size={22} aria-hidden="true" />
                        </button>
                    </div>
                </div>
            </div>
            {error && !open && <p role="alert" className="px-4 pb-2 text-sm text-danger">{error}</p>}
        </header>
        <dialog ref={drawer} id="website-drawer" aria-label={t('القائمة الرئيسية')} onClose={() => setOpen(false)}
            className="fixed inset-y-0 start-0 end-auto m-0 h-dvh max-h-none w-80 max-w-[90vw] overflow-y-auto bg-surface text-forest backdrop:bg-forest/40"
            onClick={(event) => { if (event.target === event.currentTarget) drawer.current.close() }}>
            <div className="grid min-h-full content-start gap-3 p-4">
                <div className="flex items-center justify-between gap-2">
                    <Brand />
                    <button type="button" ref={drawerClose} className={item} aria-label={t('إغلاق')} onClick={() => drawer.current.close()}>
                        <X size={22} aria-hidden="true" />
                    </button>
                </div>
                <nav className="grid gap-1" aria-label={t('القائمة الرئيسية')}><Navigation {...{ links, student, canBook }} onNavigate={closeDrawer} /></nav>
                <div className="grid gap-1 border-t border-line pt-2">
                    <Language />
                    {student ? <>
                        <p className="px-3 font-bold" dir="auto">{name}</p>
                        <AccountActions links={visibleAccountLinks} busy={busy} onLogout={logout} onNavigate={closeDrawer} />
                    </> : !loading && <Link className={primary} to="/login" state={loginState} onClick={() => drawer.current.close()}>{t('تسجيل الدخول')}</Link>}
                    {error && <p role="alert" className="text-sm text-danger">{error}</p>}
                </div>
            </div>
        </dialog>
        <div id="website-content" tabIndex={-1} className="flex-1">{children}</div>
        <WebsiteFooter brand={<Brand inverse />} language={<Language compact />} />
    </div>
}

export function PublicWebsite({ children, metadata, minimal = false }) {
    const { locale } = useLocale()
    const session = useRequest(getWebsiteAccount)
    const refresh = useEffectEvent(() => session.refetch())
    const hasAccount = Boolean(session.data)
    const { title, description } = metadata ?? {}
    useEffect(() => {
        const previous = document.title
        const brand = locale === 'en' ? 'Tajweed' : 'تجويد'
        document.title = title ? title + ' | ' + brand : brand
        const tag = description ? document.createElement('meta') : null
        if (tag) {
            tag.name = 'description'
            tag.content = description
            document.head.append(tag)
        }
        return () => {
            document.title = previous
            tag?.remove()
        }
    }, [locale, title, description])

    useEffect(() => {
        const channel = typeof BroadcastChannel === 'function' ? new BroadcastChannel(accountSessionChannel) : null
        const onChange = () => refresh()
        const onVisible = () => { if (document.visibilityState === 'visible') refresh() }
        channel?.addEventListener('message', onChange)
        document.addEventListener('visibilitychange', onVisible)
        return () => {
            channel?.close()
            document.removeEventListener('visibilitychange', onVisible)
        }
    }, [])

    useEffect(() => {
        if (!hasAccount) return
        const onExpired = () => refresh()
        window.addEventListener('account-session-expired', onExpired)
        return () => window.removeEventListener('account-session-expired', onExpired)
    }, [hasAccount])

    const student = session.data?.role === 'student' ? session.data : null
    const publicAccount = session.data?.role === 'admin' ? null : session.data
    async function signOut() {
        await logoutPublic()
        announceAccountSessionChange()
        session.refetch()
    }

    const content = roleFeatureUnavailable(session.data?.role)
        ? <main><FeatureUnavailable signOut={signOut} /></main>
        : typeof children === 'function' ? children(publicAccount, session) : children ??
            <HomeHero account={publicAccount} loading={session.loading} failed={Boolean(session.error)} retry={session.refetch} />
    if (minimal) return content
    return <CreditBalanceProvider student={student}>
        <WebsiteLayout student={student} loading={session.loading || Boolean(session.error)} signOut={signOut}>{content}</WebsiteLayout>
    </CreditBalanceProvider>
}
