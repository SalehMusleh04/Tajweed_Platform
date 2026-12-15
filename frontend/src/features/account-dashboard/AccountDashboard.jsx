import ProgressBar from '../progress/ProgressBar'
import WebsiteLayout from '../../layouts/website/WebsiteLayout'
import { lazy, Suspense, useEffect, useEffectEvent, useState } from 'react'
import { Link, Navigate, useLocation } from 'react-router-dom'
import { Bell, BookOpen, CalendarDays, ChartNoAxesColumn, CreditCard, House, LifeBuoy, Search, Settings, Star, User, Users, Wallet } from 'lucide-react'
import useRequest from '../../shared/api/useRequest'
import { accountSessionChannel, announceAccountSessionChange, getChildren, getFamilyContext, getPublicAccount, getWebsiteAccount, logoutPublic } from '../auth/api/authApi'
import { FEATURES, featureUnavailableMessage, roleFeatureUnavailable } from '../../config/features'
import { loadProgress } from '../progress/progressApi'
import styles from '../../shared/styles/AdminDirectory.module.css'
import DashboardLayout from './DashboardLayout'
import { useLocale } from '../../shared/i18n/locale'
import AccountPassword from './AccountPassword'
import { ChildMode, ParentChildren } from '../auth/components/FamilyAccount'

const FamilyBookings = lazy(() => import('../auth/components/FamilyBookings'))
const ParentVerification = lazy(() => import('../auth/components/ParentVerification'))
const LearningOverview = lazy(() => import('../progress/LearningOverview'))
const SafetySupport = lazy(() => import('../progress/SafetySupport'))
const NotificationBell = lazy(() => import('../../layouts/admin/components/Header/NotificationBell'))

const TeacherAccount = lazy(() => import('../auth/pages/AccountPage'))

const tabs = {
    overview: ['', 'نظرة عامة', 'Overview', House],
    home: ['', 'الرئيسية', 'Home', House],
    children: ['children', 'أطفالي', 'My children', Users],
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
    parent: ['overview', 'children', 'discover', 'bookings', 'progress', 'subscriptions', 'payments', 'reviews', 'notifications', 'settings', 'support'],
    student: ['overview', 'discover', 'bookings', 'curriculum', 'progress', 'subscriptions', 'payments', 'reviews', 'notifications', 'support', 'settings'],
    child: ['home', 'lessons', 'curriculum', 'progress', 'notifications', 'profile', 'support'],
}

const verification = {
    approved: ['معتمد', 'Approved'], pending: ['قيد المراجعة', 'Under review'],
    rejected: ['مرفوض', 'Rejected'], unverified: ['غير معتمد', 'Unverified'],
}
const date = (value, locale) => new Intl.DateTimeFormat(locale === 'en' ? 'en-GB' : 'ar-JO', {
    timeZone: 'Asia/Amman', dateStyle: 'medium', timeStyle: 'short',
}).format(new Date(value))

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
        <div><NotificationBell basePath={'/' + mode} childMode={mode === 'child'} /></div>
    </Panel>
}

function Overview({ mode, locale, profile, allowed, tr }) {
    const request = useRequest(loadProgress, '/api/account/dashboard')
    const data = request.data?.data
    const status = verification[data?.verification_status] ?? verification.unverified
    const upcoming = (data?.students ?? []).flatMap((row) => row.upcoming.map((lesson) => ({ ...lesson, student: row.student })))
        .sort((a, b) => Date.parse(a.starts_at) - Date.parse(b.starts_at)).slice(0, mode === 'child' ? 1 : 5)

    return <div className="grid items-start gap-3 md:grid-cols-2">
        <Panel>
            <h2 className="font-bold">{tr('أهلًا،', 'Welcome,')} <bdi>{profile?.first_name}</bdi></h2>
            <DataState request={request} tr={tr} />
            {data && <dl className={styles.detailsGrid}>
                {mode === 'parent' && <>
                    <div><dt>{tr('الأطفال', 'Children')}</dt><dd>{data.managed_children}</dd></div>
                    <div><dt>{tr('الاعتماد', 'Verification')}</dt><dd>{tr(...status)}</dd></div>
                </>}
                <div><dt>{tr('الدروس المكتملة', 'Completed lessons')}</dt>
                    <dd>{data.students.reduce((sum, row) => sum + row.completed, 0)}</dd></div>
                {allowed && mode !== 'child' && <div><dt>{tr('الاشتراكات النشطة', 'Active subscriptions')}</dt>
                    <dd>{data.students.reduce((sum, row) => sum + (row.active_subscriptions ?? 0), 0)}</dd></div>}
            </dl>}
            {mode === 'parent' && <Link className={styles.secondary} to={allowed ? '/parent/children' : '/parent/settings'}>
                {allowed ? tr('إدارة حسابات الأطفال', 'Manage children') : tr('متابعة الاعتماد', 'Manage verification')}
            </Link>}
        </Panel>
        <Panel>
            <h2 className="font-bold">{tr('الدروس القادمة', 'Upcoming lessons')}</h2>
            {data && !upcoming.length && <p className="text-muted">{tr('لا توجد دروس قادمة.', 'No upcoming lessons.')}</p>}
            {upcoming.map((lesson) => <div key={lesson.id} className="grid gap-1 border-b border-line pb-2">
                <strong dir="auto">{lesson.title}</strong>
                {mode === 'parent' && <span dir="auto">{lesson.student.first_name}</span>}
                <time dateTime={lesson.starts_at}>{date(lesson.starts_at, locale)}</time>
            </div>)}
            {(allowed || mode !== 'parent') && <Link className={styles.secondary} to={'/' + mode + (mode === 'child' ? '/lessons' : '/bookings')}>
                {tr('عرض الدروس', 'View lessons')}
            </Link>}
        </Panel>
        {data?.students.length > 0 && <Panel>
            <h2 className="font-bold">{tr('تقدّم التعلّم', 'Learning progress')}</h2>
            {data.students.map((row) => <div key={row.student.id} className="grid gap-1">
                <ProgressBar item={row.mastery} label={row.student.first_name + ' · ' + tr('إتقان المنهج', 'Curriculum mastery')} showLabel variant="compact" />
                {mode === 'child' && row.recommendations.map((record) => <p key={record.id} dir="auto" className="whitespace-pre-wrap wrap-anywhere">
                    {record.recommendations}
                </p>)}
            </div>)}
            <Link className={styles.secondary} to={'/' + mode + '/progress'}>{tr('عرض التقدّم', 'View progress')}</Link>
        </Panel>}
        <Panel>
            <h2 className="font-bold">{tr('الإشعارات الأخيرة', 'Recent notifications')}</h2>
            {data?.notifications.length === 0 && <p className="text-muted">{tr('لا توجد إشعارات.', 'No notifications.')}</p>}
            {data?.notifications.map((notice) => <p dir="auto" key={notice.id}>{notice.title}</p>)}
            <Link className={styles.secondary} to={'/' + mode + '/notifications'}>{tr('عرض الإشعارات', 'View notifications')}</Link>
        </Panel>
    </div>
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

function ParentSelection({ section, locale, tr }) {
    const request = useRequest(getChildren)
    const [selected, setSelected] = useState('')
    const children = request.data?.filter((child) => child.status === 'active') ?? []
    const current = children.find((item) => String(item.id) === selected) ?? children[0]

    return <Panel>
        <DataState request={request} tr={tr} />
        {request.data && !children.length && <p className="text-muted">{tr('أضف ملف طفل نشطًا للمتابعة.', 'Add an active child to continue.')}</p>}
        {current && <>
            <label className="grid max-w-sm gap-1">{tr('اختر الطفل', 'Select child')}
                <select className={styles.select} value={current.id} onChange={(event) => setSelected(event.target.value)}>
                    {children.map((child) => <option key={child.id} value={child.id}>{child.first_name} {child.last_name}</option>)}
                </select>
            </label>
            {section === 'progress' ? <LearningOverview key={current.id} student={current.id} locale={locale} showHeading={false} />
                : <FamilyBookings key={current.id} student={current} section={section} />}
        </>}
    </Panel>
}

async function loadSession(signal) {
    if (!FEATURES.parentExperience && !FEATURES.childMode) return { user: await getWebsiteAccount(signal) }
    const context = await getFamilyContext(signal)
    return { context, user: context.mode === 'child' ? null : await getPublicAccount(signal) }
}

export default function AccountDashboard() {
    const route = useLocation()
    const session = useRequest(loadSession)
    const { user, context } = session.data ?? {}
    const { locale, setLocale } = useLocale()
    const [signedOut, setSignedOut] = useState(false)
    const tr = (ar, english) => locale === 'en' ? english : ar
    const mode = context?.mode === 'child' ? 'child' : user?.role
    const [, routeMode, section = '', ...rest] = route.pathname.split('/')
    const parent = mode === 'parent'
    const child = mode === 'child'
    const allowed = parent ? context?.eligible : Boolean(user?.can_book)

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
    if (roleFeatureUnavailable(mode)) return <Navigate to="/feature-unavailable" replace />
    if (mode === 'admin') return <Navigate to="/admin" replace />
    if (mode === 'teacher') return routeMode === 'account'
        ? <Suspense fallback={<Skeleton />}><TeacherAccount /></Suspense> : <Navigate to="/teacher" replace />
    if (!navigation[mode]) return <Navigate to="/login" replace />
    if (routeMode !== mode) return <Navigate to={'/' + mode + route.search} replace />

    const protectedTabs = ['discover', 'bookings', 'subscriptions', 'payments', 'reviews']
    const entries = navigation[mode].filter((key) => mode !== 'student' || allowed || key === 'bookings' || !protectedTabs.includes(key))
        .map((key) => {
            const [slug, ar, english, icon] = tabs[key]
            return { slug, ar, english, icon }
        })
    const current = entries.find((tab) => tab.slug === section)
    if (!current || rest.length) return <Navigate to={'/' + mode} replace />

    const profile = child ? context.child : user
    let content
    if (child && !profile) {
        content = <Panel><p>{tr('ملف الطفل غير متاح. ارجع إلى وضع ولي الأمر.', 'This child profile is unavailable. Return to Parent mode.')}</p></Panel>
    } else if (parent && !allowed && ['children', 'progress', ...protectedTabs].includes(section)) {
        content = <Panel><p>{tr('تتوفر هذه الصفحة بعد اعتماد حساب ولي الأمر.', 'This page is available after parent verification.')}</p>
            <Link to="/parent/settings" className={styles.secondary}>{tr('متابعة الاعتماد', 'Manage verification')}</Link>
        </Panel>
    } else if (!section) content = <Overview {...{ mode, locale, profile, allowed, tr }} />
    else if (section === 'children') content = <Panel><ParentChildren context={context} refresh={session.refetch} /></Panel>
    else if (mode === 'student' && !allowed && section === 'bookings') content = <Panel><ChildMode child={user} mode="student" /></Panel>
    else if (section === 'lessons') content = <Panel><ChildMode child={profile} refresh={session.refetch} /></Panel>
    else if (section === 'curriculum') content = <Curriculum tr={tr} />
    else if (section === 'notifications') content = <NotificationSection mode={mode} tr={tr} />
    else if (section === 'support') content = <Panel>{parent
        ? <p>{FEATURES.childMode
            ? tr('يمكن للطفل إرسال بلاغ خاص من قسم المساعدة في وضع الطفل.', 'Children can submit a confidential report from Help in Child mode.')
            : tr(featureUnavailableMessage, 'This feature is not available in the current version of the platform.')}</p>
        : <SafetySupport />}</Panel>
    else if (['profile', 'settings'].includes(section)) content = <Panel>
        <dl className={styles.detailsGrid}>
            <div id={mode === 'student' ? 'profile' : undefined} className="scroll-mt-24"><dt>{tr('الاسم', 'Name')}</dt><dd dir="auto">{profile.first_name} {profile.last_name}</dd></div>
            {child ? <div><dt>{tr('تاريخ الميلاد', 'Date of birth')}</dt><dd>{profile.date_of_birth}</dd></div>
                : <div><dt>{tr('البريد الإلكتروني', 'Email')}</dt><dd dir="ltr">{profile.email}</dd></div>}
        </dl>
        {!child && (mode === 'student' ? <div id="account-settings" className="scroll-mt-24"><AccountPassword tr={tr} /></div> : <AccountPassword tr={tr} />)}
        {parent && <><ParentVerification />{allowed && FEATURES.childMode && <ParentChildren context={context} refresh={session.refetch} pinOnly />}</>}
    </Panel>
    else if (parent) content = <ParentSelection section={section} locale={locale} tr={tr} />
    else if (section === 'progress') content = <Panel><LearningOverview locale={locale} showHeading={false} /></Panel>
    else content = <Panel><FamilyBookings student={user} section={section} parent={false} /></Panel>

    async function signOut() {
        await logoutPublic()
        announceAccountSessionChange()
        setSignedOut(true)
    }

    if (mode === 'student') return <WebsiteLayout student={user} signOut={signOut}>
        <main className="mx-auto max-w-7xl px-3 py-6 sm:px-6">
            <h1 className="mb-4 text-2xl font-extrabold">{tr(current.ar, current.english)}</h1>
            <Suspense key={section} fallback={<Skeleton />}>{content}</Suspense>
            {!section && allowed && <Link to="/student/reviews" className={styles.secondary + ' mt-4'}>
                {tr('تقييماتي', 'My reviews')}
            </Link>}
        </main>
    </WebsiteLayout>

    return <DashboardLayout key={mode + ':' + profile?.id} {...{ mode, profile, locale, setLocale }} tabs={entries}
        title={tr(current.ar, current.english)} refresh={session.refetch} signOut={signOut}>
        <Suspense key={section} fallback={<Skeleton />}>{content}</Suspense>
    </DashboardLayout>
}
