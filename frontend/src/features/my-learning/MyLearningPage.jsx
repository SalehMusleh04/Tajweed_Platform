import ProgressBar from '../progress/ProgressBar'
import { useState } from 'react'
import { CalendarDays } from 'lucide-react'
import { Link, Navigate } from 'react-router-dom'
import api from '../../shared/api/axiosClient'
import ModalDialog from '../../shared/components/ModalDialog'
import useRequest from '../../shared/api/useRequest'
import { useLocale } from '../../shared/i18n/locale'
import { TeacherAvatar } from '../teacher-discovery/TeacherCard'
import { button, panel, primary } from '../teacher-discovery/teacherProfile'
import { FEATURES } from '../../config/features'

const route = '/student/my-learning'
const restrictedBooking = FEATURES.parentExperience ? 'اطلب مساعدة ولي أمرك لمتابعة الحجز.' : 'الحجز غير متاح لهذا الحساب.'
const load = async (signal, path) => path === null ? null
    : (await api.get('/api' + route + (path ?? ''), { signal, skipSessionCheck: true })).data.data
const levels = { تأسيسي: 'foundation', تكميلي: 'intermediate', متقدم: 'advanced' }
const statuses = { reserved: 'بانتظار تأكيد المعلّم', confirmed: 'مؤكّد', awaiting_approval: 'بانتظار اعتماد الإكمال',
    completed: 'مكتمل', cancelled: 'ملغى', disputed: 'قيد النزاع', no_show: 'غياب' }

function DataState({ request, message }) {
    const { t } = useLocale()
    if (request.loading) return <p role="status" className="text-sm text-muted">{t('جارٍ التحميل…')}</p>
    if (!request.error) return null
    const status = request.error.response?.status
    return <div role="alert" className="flex flex-wrap items-center gap-2 text-sm">
        <p>{t(status === 403 ? 'هذه الصفحة متاحة لحساب الطالب فقط.' : status === 404 ? 'الدرس غير متاح.' : message)}</p>
        {(!status || status >= 500 || status === 429) && <button type="button" className={button} onClick={request.refetch}>
            {t('إعادة المحاولة')}
        </button>}
    </div>
}

function Lesson({ lesson, timezone, featured = false, open }) {
    const { locale, t } = useLocale()
    const date = new Intl.DateTimeFormat(locale, { dateStyle: 'full', timeZone: timezone })
    const clock = new Intl.DateTimeFormat(locale, { hour: '2-digit', minute: '2-digit', hourCycle: 'h23', timeZone: timezone })
    const start = new Date(lesson.starts_at)
    const teacher = lesson.teacher ?? { name: t('المعلّم غير متاح') }
    return <article className="grid min-w-0 gap-3 sm:flex sm:flex-wrap sm:items-center sm:justify-between">
        <div className="flex min-w-0 items-start gap-3">
            {featured && <TeacherAvatar teacher={teacher} />}
            <div className="grid min-w-0 gap-1">
                <h3 className="wrap-anywhere text-lg font-extrabold"><bdi>{lesson.is_trial ? t('حصة تجريبية مجانية') : lesson.title}</bdi></h3>
                <p className="wrap-anywhere text-sm"><bdi>{teacher.name}</bdi></p>
                <time dateTime={lesson.starts_at} className="flex flex-wrap items-center gap-x-2 text-sm text-muted">
                    <CalendarDays size={15} aria-hidden="true" />
                    <span>{date.format(start)}</span><bdi>{clock.format(start)}</bdi>
                    <span>· <bdi>{lesson.duration}</bdi> {t('دقيقة')}</span>
                </time>
                {featured && <p className="text-xs text-muted">{timezone === 'Asia/Amman' ? t('توقيت عمّان') : <bdi>{timezone}</bdi>}</p>}
                <p className="justify-self-start rounded-full bg-soft-surface px-2 py-0.5 text-xs font-bold">{t(statuses[lesson.status])}</p>
            </div>
        </div>
        {open && <button type="button" className={(featured ? primary : button) + ' justify-self-start'} onClick={() => open(lesson.id)}>
            {t('عرض تفاصيل الدرس')}
        </button>}
    </article>
}

function LessonDetails({ id, timezone, close }) {
    const { t } = useLocale()
    const request = useRequest(load, '/bookings/' + id)
    if (request.error?.response?.status === 401) return <Navigate to="/login" replace state={{ from: route }} />
    return <ModalDialog title={t('تفاصيل الدرس')} compact onClose={close}>
        <DataState request={request} message="تعذّر تحميل تفاصيل الدرس." />
        {request.data && <div className="grid gap-3">
            <Lesson lesson={request.data} timezone={timezone} featured />
            {request.data.meeting_url && <a className={primary + ' justify-self-start'} href={request.data.meeting_url}
                target="_blank" rel="noopener noreferrer">{t('انضم إلى الدرس')}</a>}
            <Link className={button + ' justify-self-start'} to={'/student/bookings/' + id}>{t('إدارة الحجز')}</Link>
        </div>}
    </ModalDialog>
}

function Progress({ data, promoted }) {
    const { t } = useLocale()
    const topicPath = data.active_topic && levels[data.level] ? '/curriculum/' + levels[data.level] + '/topics/' + data.topic_id : '/curriculum'
    return <section className={panel + ' grid gap-4'}>
        <div className="grid gap-1">
            <h2 className="text-xl font-extrabold">{t('تابع التعلّم')}</h2>
            <p className="text-sm text-muted">{t(data.level)} · <bdi>{t(data.topic)}</bdi></p>
            <h3 className="wrap-anywhere font-bold"><bdi>{t(data.title)}</bdi></h3>
            <p className="text-sm">{t(data.mastery_status === 'mastered' ? 'متقن' : 'قيد التعلّم')}</p>
        </div>
        {data.recommendations && <div className="grid gap-1 border-s-2 border-sand ps-3">
            <h3 className="font-bold">{t('توصية المعلّم')}</h3>
            <p dir="auto" className="whitespace-pre-wrap wrap-anywhere text-sm text-muted">{data.recommendations}</p>
        </div>}
        {data.curriculum_progress && <div className="grid gap-4 border-t border-line pt-4">
            <h3 className="font-bold">{t('تقدّم التعلّم')}</h3>
            {[['المنهج التعليمي', data.curriculum_progress], ['الموضوع الحالي', data.topic_progress]].map(([label, item]) => item && (
                <ProgressBar key={label} item={item} label={t(label)} showLabel />
            ))}
        </div>}
        <Link to={topicPath} className={(promoted ? primary : button) + ' justify-self-start'}>
            {t(topicPath === '/curriculum' ? 'المنهج التعليمي' : 'استكشف الموضوع')}
        </Link>
        <Link to="/student/my-progress" className={button + ' justify-self-start'}>{t('تقدمي التعليمي')}</Link>
    </section>
}

function Credits({ credits, timezone, purchase }) {
    const { t, locale } = useLocale()
    const active = credits.status === 'active'
    const number = new Intl.NumberFormat(locale, { minimumFractionDigits: 2, maximumFractionDigits: 2 })
    return <section className={panel + ' grid gap-3'}>
        <h2 className="text-xl font-extrabold">{t('ملخّص رصيد التعلّم')}</h2>
        <p className="text-sm font-bold">{t(active ? 'اشتراك فعّال' : 'اشتراك منتهٍ')}</p>
        {active && <dl className="grid gap-2 text-sm">
            {[['الرصيد المتاح', credits.credits_available], ['الرصيد المحجوز', credits.credits_reserved]].map(([label, value]) =>
                <div key={label} className="flex flex-wrap justify-between gap-x-2"><dt>{t(label)}</dt><dd><bdi>{number.format(value)}</bdi></dd></div>)}
        </dl>}
        <p className="text-sm text-muted">{t(active ? 'ينتهي الاشتراك في' : 'انتهى الاشتراك في')}{' '}
            <bdi>{new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeZone: timezone }).format(new Date(credits.expires_at))}</bdi>
        </p>
        <Link to="/student/my-subscription" className={button + ' justify-self-start'}>{t('اشتراكي')}</Link>
        {!active && purchase && <Link to="/pricing" className={button + ' justify-self-start'}>{t('استكشف خطط الاشتراك')}</Link>}
    </section>
}

function NextStep({ data, hasProgress }) {
    const { t } = useLocale()
    const { can_book: canBook, credits, trial_eligible: trial } = data
    const hasCredits = credits?.status === 'active' && Number(credits.credits_available) > 0
    if (data.next_lesson || (hasProgress && !hasCredits)) return null

    return <section className={panel + ' grid gap-3'}>
        <h2 className="text-xl font-extrabold">{t(hasProgress ? 'الخطوة التالية' : 'ابدأ رحلتك في التجويد')}</h2>
        {!canBook && <p className="text-sm text-muted">{t(restrictedBooking)}</p>}
        <div className="flex flex-wrap gap-2">
            {hasCredits ? <Link to="/student/discover" className={primary}>{t('احجز درسًا')}</Link>
                : trial ? <Link to="/student/discover?trial=1" className={primary}>{t('احجز تجربة مجانية')}</Link>
                    : <Link to="/curriculum" className={primary}>{t('المنهج التعليمي')}</Link>}
            {!hasCredits && <Link to="/find-teachers" className={button}>{t('ابحث عن معلم')}</Link>}
            {trial && <Link to="/curriculum" className={button}>{t('المنهج التعليمي')}</Link>}
        </div>
    </section>
}

export default function MyLearningPage({ account, session }) {
    const { t, locale } = useLocale()
    const request = useRequest(load, account?.role === 'student' ? '' : null)
    const data = request.data
    const progress = useRequest(load, data ? '/progress' : null)
    const [booking, setBooking] = useState(null)
    if (account === null || request.error?.response?.status === 401 || request.error?.response?.status === 419) {
        return <Navigate to="/login" replace state={{ from: route }} />
    }
    const featured = data?.next_lesson
    const purchase = data?.can_purchase && !featured?.is_trial
    const hasCredits = data?.credits?.status === 'active' && Number(data.credits.credits_available) > 0
    const education = Boolean(data?.upcoming.length || progress.data || progress.error)
    return <main className="mx-auto grid max-w-6xl gap-4 px-4 py-6 sm:px-6 lg:gap-5">
        <header className="grid gap-1">
            <p className="text-sm font-bold text-muted">{t('رحلتي التعليمية')}</p>
            <h1 className="wrap-anywhere text-3xl font-extrabold">{data?.first_name
                ? <>{locale === 'en' ? 'Welcome,' : 'أهلًا بك،'} <bdi>{data.first_name}</bdi></> : t('أهلًا بك')}</h1>
            {data && <p className="text-sm text-muted">{t(featured ? 'راجع موعد درسك القادم واستعد له.'
                : progress.data ? 'تابع ما تعلّمته وراجع توصية معلّمك.' : 'اختر نقطة البداية التي تناسبك.')}</p>}
        </header>
        {account && account.role !== 'student' ? <p role="alert">{t('هذه الصفحة متاحة لحساب الطالب فقط.')}</p>
            : <DataState request={account ? request : session} message="تعذّر تحميل رحلتك التعليمية." />}
        {data && <>
            {featured ? <section className={panel + ' grid gap-3 border-s-4 border-s-forest'}>
                <h2 className="text-xl font-extrabold">{t('درسك القادم')}</h2>
                <Lesson lesson={featured} timezone={data.timezone} featured open={setBooking} />
            </section> : (!progress.loading || hasCredits) && <NextStep data={data} hasProgress={Boolean(progress.data)} />}
            {progress.loading && <p role="status" className="text-sm text-muted">{t('جارٍ تحميل التقدّم…')}</p>}
            {(education || data.credits) && <div className={'grid items-start gap-4' + (education && data.credits ? ' lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]' : '')}>
                {education && <div className="grid min-w-0 gap-4">
                    {data.upcoming.length > 0 && <section className={panel + ' grid gap-3'}>
                        <h2 className="text-xl font-extrabold">{t('الدروس القادمة')}</h2>
                        <ul className="grid divide-y divide-line">{data.upcoming.map(lesson => <li key={lesson.id} className="py-3 first:pt-0 last:pb-0">
                            <Lesson lesson={lesson} timezone={data.timezone} open={setBooking} />
                        </li>)}</ul>
                    </section>}
                    {progress.data && <Progress data={progress.data} promoted={!featured && !hasCredits} />}
                    {progress.error && <DataState request={progress} message="تعذّر تحميل تقدّمك." />}
                </div>}
                {data.credits && <Credits credits={data.credits} timezone={data.timezone} purchase={purchase} />}
            </div>}
            {featured && data.can_book && <Link to="/student/bookings" className={button + ' justify-self-start'}>{t('حجوزاتي')}</Link>}
            {purchase && !data.credits &&
                <Link to="/pricing" className={button + ' justify-self-start'}>{t('استكشف خطط الاشتراك')}</Link>}
            {!data.can_book && !featured && progress.data &&
                <p className="text-sm text-muted">{t(restrictedBooking)}</p>}
            {booking && <LessonDetails id={booking} timezone={data.timezone} close={() => setBooking(null)} />}
        </>}
    </main>
}
