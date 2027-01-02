import { useRef, useState } from 'react'
import { CalendarDays } from 'lucide-react'
import { Link, Navigate, useLocation, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import api from '../../shared/api/axiosClient'
import useRequest from '../../shared/api/useRequest'
import FormFeedback from '../../shared/components/FormFeedback'
import ModalDialog from '../../shared/components/ModalDialog'
import { readFormValues } from '../../shared/utils/formValues'
import { useLocale } from '../../shared/i18n/locale'
import { announceSubscriptionBalanceUpdate } from '../subscriptions/subscriptionUpdates'
import { TeacherAvatar } from '../teacher-discovery/TeacherCard'
import ContactTeacher from '../messaging/ContactTeacher'
import { Availability } from '../teacher-discovery/TeacherProfileSections'
import { button, panel, primary } from '../teacher-discovery/teacherProfile'

const route = '/student/bookings'
const options = { skipSessionCheck: true }
const load = async (signal, path) => path === null ? null : (await api.get('/api' + route + path, { ...options, signal })).data
const categories = { upcoming: 'الدروس القادمة', awaiting_approval: 'بانتظار اعتماد الإكمال', completed: 'مكتمل',
    cancelled: 'ملغى', all: 'كل الحجوزات' }
const statuses = { ...categories, reserved: 'بانتظار تأكيد المعلّم', confirmed: 'مؤكّد', disputed: 'قيد النزاع', no_show: 'غياب' }
const empty = { upcoming: 'لا توجد حجوزات قادمة.', completed: 'لا توجد حجوزات مكتملة.', cancelled: 'لا توجد حجوزات ملغاة.' }
const errors = {
    booking_changed: 'تغيّر الحجز. راجع التفاصيل قبل التأكيد.',
    cancel_unavailable: 'لم يعد الإلغاء متاحًا.',
    reschedule_unavailable: 'لم يعد تغيير الموعد متاحًا.',
    dispute_unavailable: 'لم يعد الاعتراض متاحًا.',
    slot_unavailable: 'لم يعد الموعد متاحًا. اختر وقتًا آخر.',
    'الموعد غير متاح.': 'لم يعد الموعد متاحًا. اختر وقتًا آخر.',
    'مدة العرض تغيّرت.': 'مدة العرض تغيّرت.',
    'الاشتراك لا يغطي الموعد.': 'الاشتراك لا يغطي الموعد.',
}
const signIn = status => status === 401 || status === 419
const formatDate = (locale, timeZone, date) => new Intl.DateTimeFormat(locale, { dateStyle: 'full', timeZone }).format(new Date(date))
const formatTime = (locale, timeZone, date) => new Intl.DateTimeFormat(locale, { hour: '2-digit', minute: '2-digit',
    hourCycle: 'h23', timeZone }).format(new Date(date))
const toIso = value => new Date(value).toISOString()

function State({ request }) {
    const { t } = useLocale()
    if (request.loading) return <p role="status">{t('جارٍ تحميل الحجوزات…')}</p>
    if (!request.error) return null
    const status = request.error.response?.status
    return <div role="alert" className="flex flex-wrap items-center gap-2">
        <p>{t(status === 404 ? 'الحجز غير متاح.' : status === 403 ? 'هذه الصفحة متاحة لحساب الطالب فقط.' : 'تعذّر تحميل الحجوزات.')}</p>
        {(!status || status >= 500 || status === 429) && <button className={button} onClick={request.refetch}>{t('إعادة المحاولة')}</button>}
    </div>
}

function Appointment({ booking, zone, full }) {
    const { t, locale } = useLocale()
    return <div className="grid gap-1 text-sm">
        <time className="flex flex-wrap items-center gap-x-2" dateTime={booking.starts_at}>
            <CalendarDays size={16} aria-hidden="true" />
            <span>{formatDate(locale, zone, booking.starts_at)}</span>
            <bdi>{formatTime(locale, zone, booking.starts_at)}{full && '–' + formatTime(locale, zone, booking.ends_at)}</bdi>
            <span>· <bdi>{booking.duration}</bdi> {t('دقيقة')}</span>
        </time>
        {full && <p className="text-muted">{zone === 'Asia/Amman' ? t('توقيت عمّان') : <bdi>{zone}</bdi>}</p>}
    </div>
}

function BookingHeader({ booking, zone, children, full }) {
    const { t } = useLocale()
    const teacher = booking.teacher ?? { name: t('المعلّم غير متاح') }
    return <article className={panel + ' grid min-w-0 gap-3'}>
        <div className="flex min-w-0 flex-wrap items-center justify-between gap-3">
            <div className="flex min-w-0 items-start gap-3">
                <TeacherAvatar teacher={teacher} />
                <div className="grid min-w-0 gap-1">
                    <h2 className="wrap-anywhere text-xl font-extrabold"><bdi>{booking.is_trial ? t('حصة تجريبية مجانية') : t(booking.title)}</bdi></h2>
                    <p className="wrap-anywhere"><bdi>{teacher.name}</bdi>{full && teacher.profile_id && ' · ' + t('معلّم معتمد')}</p>
                    {full && booking.topic && <p className="text-sm text-muted">{t(booking.level)} · {t(booking.topic)}</p>}
                    {full && !booking.is_trial && <p className="text-sm text-muted">{t('درس مدفوع')}</p>}
                    <Appointment booking={booking} zone={zone} full={full} />
                    <p className="justify-self-start rounded-full bg-soft-surface px-2 py-0.5 text-xs font-bold">{t(statuses[booking.status])}</p>
                </div>
            </div>
            {children}
        </div>
    </article>
}

function BookingList({ account, request, filters, search }) {
    const { t } = useLocale()
    const list = request.data
    function href(overrides) {
        const query = new URLSearchParams({ ...filters, ...overrides })
        if (!query.get('kind')) query.delete('kind')
        return route + '?' + query
    }
    return <>
        <header className="flex flex-wrap items-end justify-between gap-3">
            <div className="grid gap-1"><h1 className="text-3xl font-extrabold">{t('حجوزاتي')}</h1>
                <p className="text-sm text-muted">{t('تابع دروسك ومواعيدك وأدر حجوزاتك.')}</p></div>
            {account?.can_book && <Link className={primary} to="/student/discover">{t('احجز درسًا')}</Link>}
        </header>
        <nav aria-label={t('فئات الحجز')} className="flex flex-wrap gap-2">
            {Object.entries(categories).map(([key, label]) => <Link key={key} to={href({ category: key, page: 1 })}
                aria-current={filters.category === key ? 'page' : undefined}
                className={filters.category === key ? primary : button}>{t(label)}</Link>)}
        </nav>
        <div className="flex flex-wrap gap-2" aria-label={t('نوع الدرس')}>
            {Object.entries({ '': 'كل الدروس', paid: 'درس مدفوع', trial: 'حصة تجريبية مجانية' }).map(([kind, label]) =>
                <Link key={kind} to={href({ kind, page: 1 })} aria-current={filters.kind === kind ? 'true' : undefined}
                    className={button + (filters.kind === kind ? ' bg-soft-surface' : '')}>{t(label)}</Link>)}
        </div>
        <State request={request} />
        {list && list.data.length === 0 && <p role="status">{t(empty[filters.category] ?? 'لا توجد حجوزات.')}</p>}
        {list?.data.map(booking => <BookingHeader key={booking.id} booking={booking} zone={list.timezone}>
            <div className="flex flex-wrap gap-2"><Link to={route + '/' + booking.id + search} className={button}>{t('عرض تفاصيل الدرس')}</Link>
                {booking.can_review && <Link to={route + '/' + booking.id + '/review'} className={button}>{t('قيّم المعلّم')}</Link>}</div>
        </BookingHeader>)}
        {list && (list.last_page > 1 || list.page > 1) && <nav className="flex flex-wrap gap-2" aria-label={t('صفحات الحجوزات')}>
            {list.page > 1 && <Link className={button} to={href({ page: Math.min(list.last_page, list.page - 1) })}>{t('السابق')}</Link>}
            <span className="self-center"><bdi>{list.page} / {list.last_page}</bdi></span>
            {list.page < list.last_page && <Link className={button} to={href({ page: list.page + 1 })}>{t('التالي')}</Link>}
        </nav>}
    </>
}

function Detail({ booking, mutate, request, busy, feedback, back, detailPath, account }) {
    const { t, locale } = useLocale()
    const [dialog, setDialog] = useState('')
    const [fieldError, setFieldError] = useState('')
    const creditLabels = { price: 'الرصيد المطلوب', reserved: 'الرصيد المحجوز', settled: 'الرصيد المستهلك', returned: 'الرصيد المعاد' }
    const number = new Intl.NumberFormat(locale, { minimumFractionDigits: 2, maximumFractionDigits: 2 })
    const cancellation = dialog === 'cancel'
    const label = cancellation ? 'إلغاء الحجز' : 'الاعتراض على إكمال الدرس'

    function submit(event) {
        event.preventDefault()
        if (cancellation) {
            const { reason } = readFormValues(event.currentTarget)
            if (!reason) {
                setFieldError('أدخل سبب الإلغاء.')
                return
            }
            void mutate('cancel', { reason, expected_start: toIso(booking.starts_at),
                expected_penalty: booking.cancellation_penalty ?? '0.00' }, () => { setDialog(''); request.refetch() })
        } else {
            void mutate('dispute', {}, () => { setDialog(''); request.refetch() })
        }
    }

    return <>
        <Link className={button + ' justify-self-start'} to={back}>{t('العودة إلى حجوزاتي')}</Link>
        <h1 className="text-3xl font-extrabold">{t('تفاصيل الدرس')}</h1>
        <BookingHeader booking={booking} zone={booking.timezone} full>
            {booking.teacher?.profile_id && <Link className={button} to={'/teachers/' + booking.teacher.profile_id}>{t('عرض الملف الشخصي')}</Link>}
            {booking.teacher?.profile_id && <ContactTeacher teacher={{ ...booking.teacher, id: booking.teacher.profile_id }} />}
        </BookingHeader>
        <div className="flex flex-wrap items-start gap-4">
            <section className={panel + ' grid flex-[2_1_19rem] gap-3'}>
                <h2 className="text-xl font-extrabold">{t('إدارة الحجز')}</h2>
                {booking.dispute_until && <p>{t('تُعتمد الجلسة تلقائيًا بعد مهلة الاعتراض.')}{' '}
                    <bdi>{formatDate(locale, booking.timezone, booking.dispute_until)} · {formatTime(locale, booking.timezone, booking.dispute_until)}</bdi>
                </p>}
                {booking.status === 'confirmed' && !booking.meeting_url && <p className="text-sm text-muted">{t('رابط الانضمام غير متاح حاليًا.')}</p>}
                {booking.status === 'disputed' && <p className="text-sm text-muted">{t('الإدارة تراجع الاعتراض.')}</p>}
                <div className="flex flex-wrap gap-2">
                    {booking.meeting_url && <a className={primary} href={booking.meeting_url} target="_blank" rel="noopener noreferrer">{t('انضم إلى الدرس')}</a>}
                    {booking.actions.reschedule && <Link className={button} to={detailPath + '/reschedule' + new URL(back, 'https://tajweed.invalid').search}>{t('غيّر الموعد')}</Link>}
                    {booking.actions.cancel && <button className={button} onClick={() => { setFieldError(''); setDialog('cancel') }}>{t('إلغاء الحجز')}</button>}
                    {booking.actions.dispute && <button className={button} onClick={() => setDialog('dispute')}>{t('الاعتراض على إكمال الدرس')}</button>}
                    {booking.actions.review && <Link to={detailPath + '/review'} className={button}>{t('قيّم المعلّم')}</Link>}
                    {booking.review_submitted && <Link to="/student/reviews" className={button}>{t('تقييماتي')}</Link>}
                    {account?.can_book && <Link className={button} to="/student/discover">{t('احجز درسًا')}</Link>}
                </div>
            </section>
            {booking.credits && <section className={panel + ' grid flex-[1_1_15rem] gap-2'}>
                <h2 className="text-xl font-extrabold">{t('ملخّص رصيد التعلّم')}</h2>
                <dl className="grid gap-2">{Object.entries(booking.credits).map(([key, value]) => <div key={key} className="flex justify-between gap-2">
                    <dt>{t(creditLabels[key])}</dt><dd><bdi>{number.format(value)}</bdi></dd>
                </div>)}</dl>
            </section>}
        </div>
        {dialog && <ModalDialog title={t(label)} subtitle={booking.is_trial ? t('حصة تجريبية مجانية') : booking.title}
            compact busy={busy} onClose={() => setDialog('')}>
            <form onSubmit={submit} className="grid gap-3">
                <Appointment booking={booking} zone={booking.timezone} full />
                {cancellation ? <>
                    <p>{t(booking.is_trial ? 'يمكنك حجز التجربة مجددًا إذا بقيت مؤهلًا.'
                        : 'الإلغاء قبل أقل من 6 ساعات يستهلك الرصيد المحجوز.')}</p>
                    {!booking.is_trial && booking.credits && <p>{t(Number(booking.cancellation_penalty) > 0
                        ? 'الرصيد الذي سيُستهلك' : 'الرصيد الذي سيعود')} · <bdi>{number.format(Number(booking.cancellation_penalty) > 0
                        ? booking.cancellation_penalty : booking.credits.price)}</bdi></p>}
                    <label className="grid gap-1">{t('السبب')}
                        <textarea className="rounded-control border border-line p-2" name="reason" required maxLength={1000} />
                    </label>
                </> : <p>{t('سيُحال الاعتراض إلى الإدارة لمراجعته.')}</p>}
                <FormFeedback message={fieldError || feedback ? t(fieldError || feedback) : ''} />
                <button type="submit" disabled={busy} className={primary + ' justify-self-start'}>
                    {t(cancellation ? 'تأكيد إلغاء الحجز' : 'إرسال الاعتراض')}
                </button>
            </form>
        </ModalDialog>}
    </>
}

function Reschedule({ booking, detail, mutate, request, busy }) {
    const { t, locale } = useLocale()
    const navigate = useNavigate()
    const [range, setRange] = useState(null)
    const [time, setTime] = useState(null)
    const week = range?.week ?? booking.today
    const day = range?.day ?? week
    const slots = useRequest(load, booking.actions.reschedule ? '/' + booking.id + '/reschedule-options?week=' + week : null)
    const dayOf = value => new Intl.DateTimeFormat('en-CA', { timeZone: booking.calendar_timezone }).format(new Date(value))
    const current = slots.data?.data.some(slot => slot.starts_at === time) ? time : null
    const profile = { today: booking.today, last_day: booking.last_day, timezone: booking.calendar_timezone }
    return <>
        <Link to={detail} className={button + ' justify-self-start'}>{t('عرض تفاصيل الدرس')}</Link>
        <h1 className="text-3xl font-extrabold">{t('تغيير موعد الدرس')}</h1>
        <section className={panel + ' grid gap-2'}>
            <h2 className="text-xl font-extrabold">{t('الموعد الحالي')}</h2>
            <Appointment booking={booking} zone={booking.timezone} full />
            <p className="text-sm text-muted">{t('يمكن تغيير الموعد قبل ساعتين على الأقل من بدء الدرس، حسب التوفر.')}</p>
            <p className="text-sm text-muted">{t('يحتاج الموعد الجديد إلى تأكيد المعلّم.')}</p>
        </section>
        {!booking.actions.reschedule ? <p role="alert">{t(errors.reschedule_unavailable)}</p> : <>
            {slots.error ? <State request={slots} /> : <Availability {...{ profile, week, day, dayOf, slots, t, locale }} selection={{ offer: { duration: booking.duration }, time }}
                setWeek={value => { setRange({ week: value, day: value }); setTime(null) }}
                setDay={value => { setRange({ week, day: value }); setTime(null) }} onTime={setTime} />}
            <div className="flex flex-wrap items-center gap-3">
                {current && <p>{t('الموعد الجديد')} · <bdi>{formatDate(locale, booking.timezone, current)} · {formatTime(locale, booking.timezone, current)}</bdi></p>}
                <button className={primary} disabled={!current || busy}
                    onClick={() => mutate('reschedule', { starts_at: toIso(current), expected_start: toIso(booking.starts_at) },
                        () => { request.refetch(); navigate(detail, { replace: true, state: { changed: true } }) },
                        () => { setTime(null); slots.refetch(); request.refetch() })}>
                    {t('تأكيد الموعد الجديد')}
                </button>
            </div>
        </>}
    </>
}

export default function MyBookingsPage({ account, session }) {
    const { t } = useLocale()
    const location = useLocation()
    const { bookingId } = useParams()
    const [search] = useSearchParams()
    const category = search.get('category')
    const kind = search.get('kind')
    const page = search.get('page')
    const filters = { category: Object.hasOwn(categories, category) ? category : 'upcoming',
        kind: ['paid', 'trial'].includes(kind) ? kind : '', page: /^[1-9][0-9]{0,5}$/.test(page ?? '') ? page : '1' }
    const listQuery = new URLSearchParams(filters)
    if (!filters.kind) listQuery.delete('kind')
    const validId = !bookingId || /^[1-9][0-9]*$/.test(bookingId)
    const key = account?.role !== 'student' || !validId ? null : bookingId ? '/' + bookingId : '?' + listQuery
    const request = useRequest(load, key)
    const [feedback, setFeedback] = useState(null)
    const [busy, setBusy] = useState(false)
    const running = useRef(false)
    const booking = request.data?.data
    const back = route + location.search
    const detailPath = route + '/' + bookingId

    async function mutate(action, payload, done, recover = request.refetch) {
        if (running.current) return
        running.current = true
        setBusy(true)
        setFeedback(null)
        try {
            await api.get('/sanctum/csrf-cookie', options)
            await api.patch('/api' + detailPath + '/' + action, payload, options)
            if (action === 'cancel') announceSubscriptionBalanceUpdate()
            done()
        } catch (error) {
            const status = error.response?.status
            if (signIn(status)) setFeedback('login')
            else {
                setFeedback(errors[error.response?.data?.message] ?? (status === 404
                    ? 'الحجز غير متاح.' : 'تعذّر إكمال الطلب. حاول مرة أخرى.'))
                if ([403, 404, 409].includes(status)) recover()
            }
        } finally {
            running.current = false
            setBusy(false)
        }
    }

    if (account === null || signIn(request.error?.response?.status) || feedback === 'login') {
        return <Navigate to="/login" replace state={{ from: location.pathname + location.search }} />
    }
    const operation = { mutate, busy, request, feedback }
    const rescheduling = location.pathname.endsWith('/reschedule')
    return <main className="mx-auto grid max-w-6xl gap-4 px-4 py-6 sm:px-6">
        {location.state?.changed && !rescheduling && <p role="status">{t('تم تغيير الموعد.')}</p>}
        {feedback && <FormFeedback message={t(feedback)} />}
        {!account ? <State request={session} />
            : account.role !== 'student' ? <p role="alert">{t('هذه الصفحة متاحة لحساب الطالب فقط.')}</p>
            : !validId ? <p role="alert">{t('الحجز غير متاح.')}</p>
            : !bookingId ? <BookingList {...{ account, request, filters }} search={location.search} />
            : !booking ? <><Link className={button + ' justify-self-start'} to={back}>{t('العودة إلى حجوزاتي')}</Link><State request={request} /></>
            : rescheduling ? <Reschedule key={booking.id} {...operation} booking={booking} detail={detailPath + location.search} />
            : <Detail key={booking.id} {...operation} {...{ booking, back, detailPath, account }} />}
    </main>
}
