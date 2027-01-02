import WebsiteLayout from '../../layouts/website/WebsiteLayout'
import { lazy, Suspense, useEffect, useEffectEvent, useState } from 'react'
import { Link, Navigate, useLocation } from 'react-router-dom'
import { Bell, BookOpen, CalendarDays, ChartNoAxesColumn, CreditCard, LifeBuoy, Search, Settings, Star, User, Wallet } from 'lucide-react'
import useRequest from '../../shared/api/useRequest'
import { accountSessionChannel, announceAccountSessionChange, getWebsiteAccount, logoutPublic } from '../auth/api/authApi'
import { loadProgress } from '../progress/progressApi'
import styles from '../../shared/styles/AdminDirectory.module.css'
import DashboardLayout from './DashboardLayout'
import { useLocale } from '../../shared/i18n/locale'
import AccountPassword from './AccountPassword'
import { CreditBalanceProvider } from '../subscriptions/CreditBalanceProvider'

const LearningOverview = lazy(() => import('../progress/LearningOverview'))
const NotificationBell = lazy(() => import('../../layouts/admin/components/Header/NotificationBell'))

const TeacherAccount = lazy(() => import('../auth/pages/AccountPage'))

const tabs = {
    discover: ['discover', 'ابحث عن معلّم', 'Find teachers', Search],
    bookings: ['bookings', 'الحجوزات', 'Bookings', CalendarDays],
    lessons: ['lessons', 'دروسي', 'My lessons', CalendarDays],
    curriculum: ['curriculum', 'المنهج', 'Curriculum', BookOpen],
    progress: ['progress', 'تقدّم التعلّم', 'Learning progress', ChartNoAxesColumn],
    subscriptions: ['subscriptions', 'الاشتراكات', 'Subscriptions', Wallet],
    payments: ['payments', 'الدفعات', 'Payments', CreditCard],
    reviews: ['reviews', 'التقييمات', 'Reviews', Star],
    notifications: ['notifications', 'الإشعارات', 'Notifications', Bell],
    settings: ['settings', 'الإعدادات', 'Settings', Settings],
    profile: ['profile', 'ملفي', 'My profile', User],
    support: ['support', 'المساعدة والدعم', 'Help and support', LifeBuoy],
}

const navigation = {
    student: ['discover', 'bookings', 'curriculum', 'progress', 'subscriptions', 'payments', 'reviews', 'notifications', 'support', 'settings'],
}

function Skeleton() {
    return <div role="status" aria-label="Loading · جارٍ التحميل" className="grid gap-2">
        {[1, 2, 3].map((item) => <div key={item} className="h-10 rounded-control border border-line bg-soft-surface" />)}
    </div>
}

function DataState({ request, tr }) {
    if (request.loading) return <Skeleton />
    if (!request.error) return null
    return <div role="alert" className="flex flex-wrap items-center gap-2">
        <p>{tr('تعذّر تحميل البيانات.', 'Could not load data.')}</p>
        <button type="button" className={styles.secondary} onClick={request.refetch}>{tr('إعادة المحاولة', 'Try again')}</button>
    </div>
}

function Panel({ children }) {
    return <section className="grid gap-3 rounded-control border border-line bg-surface p-3 sm:p-4">{children}</section>
}

function NotificationSection({ mode, tr }) {
    return <Panel>
        <p>{tr('عرض الإشعارات وتحديث حالة قراءتها.', 'Read and manage your notifications.')}</p>
        <div><NotificationBell basePath={'/' + mode} /></div>
    </Panel>
}

function Curriculum({ tr }) {
    const request = useRequest(loadProgress, '/api/account/progress')
    const data = request.data?.data
    return <Panel>
        <DataState request={request} tr={tr} />
        {data?.levels.map((level) => <section key={level.name} className="grid gap-2">
            <h2 className="font-bold" dir="auto">{level.name}</h2>
            {data.topics.filter((topic) => topic.level === level.name).map((topic) => <details key={topic.id} className="rounded-control border border-line p-2">
                <summary className="cursor-pointer font-bold" dir="auto">{topic.name}</summary>
                <ul className="mt-2 grid gap-1 ps-4">{data.lessons.filter((lesson) => lesson.topic_id === topic.id && lesson.active)
                    .map((lesson) => <li key={lesson.id} className="flex justify-between gap-2">
                        <span dir="auto">{lesson.title}</span>
                        {lesson.mastery_status === 'mastered' && <span>{tr('متقن', 'Mastered')}</span>}
                    </li>)}</ul>
            </details>)}
            {level.total === 0 && <p className="text-muted">{tr('لا توجد دروس في هذا المستوى.', 'No lessons at this level.')}</p>}
        </section>)}
    </Panel>
}

async function loadSession(signal) {
    return { user: await getWebsiteAccount(signal) }
}

export default function AccountDashboard() {
    const route = useLocation()
    const session = useRequest(loadSession)
    const { user } = session.data ?? {}
    const { locale, setLocale } = useLocale()
    const [signedOut, setSignedOut] = useState(false)
    const tr = (ar, english) => locale === 'en' ? english : ar
    const mode = user?.role
    const [, routeMode, section = '', ...rest] = route.pathname.split('/')
    const allowed = Boolean(user?.can_book)

    const verifySession = useEffectEvent(() => session.refetch())
    useEffect(() => {
        const refresh = () => { if (document.visibilityState === 'visible') verifySession() }
        const expired = () => setSignedOut('expired')
        const channel = typeof BroadcastChannel === 'function' ? new BroadcastChannel(accountSessionChannel) : null
        channel?.addEventListener('message', verifySession)
        window.addEventListener('account-session-expired', expired)
        document.addEventListener('visibilitychange', refresh)
        window.addEventListener('pageshow', refresh)
        return () => {
            document.removeEventListener('visibilitychange', refresh)
            window.removeEventListener('pageshow', refresh)
            window.removeEventListener('account-session-expired', expired)
            channel?.close()
        }
    }, [])

    if (signedOut || [401, 403, 419].includes(session.error?.response?.status)) return <Navigate to="/login" replace
        state={routeMode === 'student' && signedOut !== true ? { from: route.pathname + route.search + route.hash, message: 'انتهت الجلسة. سجّل الدخول من جديد.' } : undefined} />
    if (!session.data) return <div className="mx-auto max-w-lg p-5"><DataState request={session} tr={tr} /></div>
    if (mode === 'admin') return <Navigate to="/admin" replace />
    if (mode === 'teacher') return routeMode === 'account'
        ? <Suspense fallback={<Skeleton />}><TeacherAccount /></Suspense> : <Navigate to="/teacher" replace />
    if (!navigation[mode]) return <Navigate to="/login" replace />
    if (routeMode !== mode) return <Navigate to={'/' + mode + route.search} replace />
    if (mode === 'student' && !section) return <Navigate to="/student/bookings" replace />

    const protectedTabs = ['discover', 'bookings', 'subscriptions', 'payments', 'reviews']
    const entries = navigation[mode].filter((key) => mode !== 'student' || allowed || key === 'bookings' || !protectedTabs.includes(key))
        .map((key) => {
            const [slug, ar, english, icon] = tabs[key]
            return { slug, ar, english, icon }
        })
    const current = entries.find((tab) => tab.slug === section)
    if (!current || rest.length) return <Navigate to={'/' + mode} replace />

    const profile = user
    let content
    if (section === 'curriculum') content = <Curriculum tr={tr} />
    else if (section === 'notifications') content = <NotificationSection mode={mode} tr={tr} />
    else if (section === 'support') content = <Panel>
        <p>{tr('ابحث عن إجابة أو تواصل معنا من صفحات المساعدة.', 'Find an answer or contact us through the help pages.')}</p>
        <div className="flex flex-wrap gap-2">
            <Link className={styles.primary} to="/help-center">{tr('مركز المساعدة', 'Help Center')}</Link>
            <Link className={styles.secondary} to="/contact">{tr('تواصل معنا', 'Contact Us')}</Link>
        </div>
    </Panel>
    else if (['profile', 'settings'].includes(section)) content = <Panel>
        <dl className={styles.detailsGrid}>
            <div id={mode === 'student' ? 'profile' : undefined} className="scroll-mt-24"><dt>{tr('الاسم', 'Name')}</dt><dd dir="auto">{profile.first_name} {profile.last_name}</dd></div>
                <div><dt>{tr('البريد الإلكتروني', 'Email')}</dt><dd dir="ltr">{profile.email}</dd></div>
        </dl>
        <div id="account-settings" className="scroll-mt-24"><AccountPassword tr={tr} /></div>
    </Panel>
    else if (section === 'progress') content = <Panel><LearningOverview locale={locale} showHeading={false} /></Panel>
    else content = <Navigate replace to={section === "subscriptions" ? "/student/my-subscription" : section === "payments" ? "/student/payment-history" : "/student"} />

    async function signOut() {
        await logoutPublic()
        announceAccountSessionChange()
        setSignedOut(true)
    }

    if (mode === 'student') return <CreditBalanceProvider student={user}>
        <WebsiteLayout student={user} signOut={signOut}>
            <main className="mx-auto grid w-full max-w-6xl gap-4 px-4 py-5 sm:px-6 sm:py-6">
                <h1 className="text-2xl font-extrabold">{tr(current.ar, current.english)}</h1>
                <Suspense key={section} fallback={<Skeleton />}>{content}</Suspense>
            </main>
        </WebsiteLayout>
    </CreditBalanceProvider>

    return <DashboardLayout key={mode + ':' + profile?.id} {...{ mode, profile, locale, setLocale }} tabs={entries}
        title={tr(current.ar, current.english)} refresh={session.refetch} signOut={signOut}>
        <Suspense key={section} fallback={<Skeleton />}>{content}</Suspense>
    </DashboardLayout>
}
