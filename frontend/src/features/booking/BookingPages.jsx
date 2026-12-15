import { useRef, useState } from 'react'
import { CalendarDays, CheckCircle2 } from 'lucide-react'
import { Link, Navigate, useLocation, useNavigate, useParams } from 'react-router-dom'
import api from '../../shared/api/axiosClient'
import useRequest from '../../shared/api/useRequest'
import FormFeedback from '../../shared/components/FormFeedback'
import { useLocale } from '../../shared/i18n/locale'
import { TeacherAvatar } from '../teacher-discovery/TeacherCard'
import { button, panel, primary } from '../teacher-discovery/teacherProfile'
import { FEATURES } from '../../config/features'
import { bookingReview, clearBookingVerification, rememberBookingVerification } from './bookingDraft'

const base = '/api/booking'
const options = { skipSessionCheck: true }
const load = async (signal, path) => path ? (await api.get(base + path, { ...options, signal })).data.data : null
const messages = {
    offer_changed: 'تغيّر سعر الدرس أو مدته. راجع العرض ثم أكّد من جديد.',
    slot_unavailable: 'لم يعد الموعد متاحًا. اختر وقتًا آخر.',
    teacher_unavailable: 'المعلّم غير متاح للحجز حاليًا.',
    offer_unavailable: 'عرض الدرس غير متاح حاليًا.',
    no_subscription: 'لا يوجد اشتراك فعّال يغطي هذا الموعد.',
    insufficient_credits: 'رصيد الاشتراك لا يكفي لهذا الدرس.',
    confirmation_unavailable: 'تأكيد الحجز غير متاح حاليًا.',
    request_mismatch: 'تعارض طلب التأكيد. أعد مراجعة الاختيار.',
    invalid_selection: 'اختيار الدرس أو الموعد غير صالح.',
    email_required: 'أكّد بريدك الإلكتروني لتتمكن من تأكيد الحجز.',
    guardian_required: FEATURES.parentExperience ? 'اطلب مساعدة ولي أمرك لمتابعة الحجز.' : 'الحجز غير متاح لهذا الحساب.',
    trial_not_offered: 'المعلّم لا يقدّم تجربة مجانية حاليًا.',
    trial_active: 'لديك حجز تجربة مجانية قيد المتابعة.',
    trial_completed: 'سبق أن أكملت تجربتك المجانية.',
}
const statusLabels = {
    reserved: 'بانتظار تأكيد المعلّم', confirmed: 'مؤكّد', awaiting_approval: 'بانتظار اعتماد الإكمال',
    completed: 'مكتمل', cancelled: 'ملغى', disputed: 'قيد النزاع', no_show: 'غياب',
}

function Page({ title, children }) {
    return <main className="mx-auto grid max-w-6xl gap-4 px-3 py-6 sm:px-6">
        <h1 className="text-3xl font-extrabold">{title}</h1>
        {children}
    </main>
}

function Appointment({ booking, locale, t }) {
    const timeZone = booking.timezone
    const date = new Intl.DateTimeFormat(locale, { dateStyle: 'full', timeZone })
    const clock = new Intl.DateTimeFormat(locale, { hour: '2-digit', minute: '2-digit', hourCycle: 'h23', timeZone })
    const start = new Date(booking.starts_at)
    return <div className="flex items-start gap-3">
        <CalendarDays size={22} className="mt-1 shrink-0" aria-hidden="true" />
        <div className="grid gap-1">
            <strong>{date.format(start)}</strong>
            <p><bdi>{clock.format(start)}–{clock.format(new Date(booking.ends_at))}</bdi> · <bdi>{booking.duration}</bdi> {t('دقيقة')}</p>
            <p className="text-sm text-muted">{timeZone === 'Asia/Amman' ? t('توقيت عمّان') : <bdi>{timeZone}</bdi>}</p>
        </div>
    </div>
}

function Teacher({ teacher, t, verified }) {
    return <div className="flex items-center gap-4">
        <TeacherAvatar teacher={teacher} />
        <div className="min-w-0">
            <p className="wrap-anywhere text-xl font-extrabold"><bdi>{teacher.name}</bdi></p>
            {verified && <p className="flex items-center gap-1 text-sm"><CheckCircle2 size={16} aria-hidden="true" />{t('معلّم معتمد')}</p>}
        </div>
    </div>
}

function readPending(key, account) {
    if (!key || !account?.id) return null
    try {
        const entry = JSON.parse(sessionStorage.getItem(key))
        return entry?.viewer === account.id ? entry.payload : null
    } catch {
        return null
    }
}

function writePending(key, value) {
    try {
        if (value) sessionStorage.setItem(key, JSON.stringify(value))
        else sessionStorage.removeItem(key)
    } catch {
        // A blocked browser store still permits a retry while this page remains open.
    }
}

function Recover({ code, links, retry, t }) {
    const message = messages[code] ?? (code === 403 ? 'الحجز غير متاح لهذا الحساب.'
        : code === 404 ? 'الحجز غير متاح.' : code === 429 ? 'محاولات كثيرة. حاول مجددًا بعد دقيقة.' : 'تعذّر إكمال الطلب. حاول مرة أخرى.')
    return <div role="alert" className={panel + ' grid gap-3'}>
        <p>{t(message)}</p>
        <div className="flex flex-wrap gap-2">
            {links}
            {retry && <button type="button" className={button} onClick={retry}>{t('إعادة المحاولة')}</button>}
        </div>
    </div>
}

export function BookingReviewPage({ account, trial = false }) {
    const { t, locale } = useLocale()
    const location = useLocation()
    const navigate = useNavigate()
    const { selection, discoveryFrom, curriculum } = location.state ?? {}
    const route = bookingReview(location.state)
    const valid = route?.path === (trial ? '/booking/trial/review' : '/booking/review')
    const query = valid ? route.query.toString() : null
    const flow = trial ? '/trial' : ''
    const review = useRequest(load, query && account?.role === 'student' ? flow + '/review?' + query : null)
    const quote = review.data
    const draft = valid ? {
        selection: { ...selection, duration: quote?.duration ?? selection.duration }, discoveryFrom, curriculum,
    } : null
    const requestKey = query ? 'tajweed-booking:' + (trial ? 'trial:' : 'paid:') + query : null
    const [pendingState, setPendingState] = useState(null)
    const pending = pendingState?.viewer === account?.id ? pendingState?.payload ?? readPending(requestKey, account) : readPending(requestKey, account)
    const busyRef = useRef(false)
    const [busy, setBusy] = useState(false)
    const [confirmationError, setConfirmationError] = useState(null)
    const number = new Intl.NumberFormat(locale, { minimumFractionDigits: 2, maximumFractionDigits: 2 })
    const safeDiscovery = typeof discoveryFrom === 'string' && /^\/(?:find-teachers|student\/discover)(?:\?[^#]*)?$/.test(discoveryFrom)
        ? discoveryFrom : '/find-teachers'
    const teacherPath = valid ? '/teachers/' + selection.teacher + (/^[1-9][0-9]*$/.test(curriculum ?? '')
        ? '?' + new URLSearchParams({ curriculum_lesson_id: curriculum }) : '') : '/find-teachers'
    const go = (edit, label) => <Link to={teacherPath} state={{ from: safeDiscovery, edit, selection: edit === 'time' ? selection : null }}
        className={button}>{t(label)}</Link>
    const loginState = { from: '/booking' + flow + '/review', bookingDraft: draft, message: 'سجّل الدخول لمراجعة الحجز.' }
    const mustVerify = account?.role === 'student' && ((account.email_verified ?? quote?.email_verified) === false
        || confirmationError === 'email_required')
    const unusable = ['slot_unavailable', 'offer_unavailable', 'teacher_unavailable', 'trial_active', 'trial_completed', 404].includes(confirmationError)
    const canConfirm = Boolean(account?.role === 'student' && quote?.confirmation_enabled && !mustVerify && !unusable
        && (trial ? quote.trial_eligible : quote.credits.status === 'ready'))
    const code = review.error?.response?.data?.message ?? review.error?.response?.status

    async function confirm() {
        if (busyRef.current || (!pending && !canConfirm)) return
        const payload = pending ?? {
            ...Object.fromEntries(new URLSearchParams(query)), request_id: crypto.randomUUID(),
            ...(trial ? {} : { subscription_id: quote.credits.subscription_id, expected_price: quote.price, expected_duration: quote.duration }),
        }
        busyRef.current = true
        setBusy(true)
        setConfirmationError(null)
        const attempt = { viewer: account?.id, payload }
        setPendingState(attempt)
        writePending(requestKey, attempt)
        try {
            const response = await api.post(base + flow + '/confirm', payload, options)
            setPendingState(null)
            writePending(requestKey, null)
            clearBookingVerification(account.id, draft)
            navigate('/booking/success/' + response.data.data.id, { replace: true })
        } catch (error) {
            const status = error.response?.status
            const message = error.response?.data?.message
            if (status === 401 || status === 419) {
                navigate('/login', { replace: true, state: loginState })
                return
            }
            if (status && status < 500 && status !== 429) {
                setPendingState(null)
                writePending(requestKey, null)
                if (['offer_changed', 'no_subscription', 'insufficient_credits'].includes(message)) review.refetch()
            }
            setConfirmationError(messages[message] ? message : status ?? 'network')
        } finally {
            busyRef.current = false
            setBusy(false)
        }
    }

    if (valid && (account === null || [401, 419].includes(review.error?.response?.status))) {
        return <Navigate to="/login" replace state={loginState} />
    }
    if (valid && account && account.role !== 'student') {
        return <Page title={t(trial ? 'مراجعة التجربة المجانية' : 'مراجعة الحجز')}>
            <Recover code={403} links={go('lesson', 'غيّر الدرس')} t={t} />
        </Page>
    }
    const recoveryLinks = ['trial_active', 'trial_completed'].includes(code) ? <Link className={button} to="/student/bookings">{t('حجوزاتي')}</Link>
        : ['teacher_unavailable', 'trial_not_offered'].includes(code) ? <Link className={button} to={trial ? '/find-teachers?trial=1' : safeDiscovery}>{t('ابحث عن معلم')}</Link>
            : code === 'slot_unavailable' ? go('time', 'غيّر الموعد') : go('lesson', 'غيّر الدرس')
    return <Page title={t(trial ? 'مراجعة التجربة المجانية' : 'مراجعة الحجز')}>
        {!valid ? <Recover code="invalid_selection" links={<Link to="/find-teachers" className={button}>{t('ابحث عن معلم')}</Link>} t={t} />
            : <>
                {pending && <div className={panel + ' grid gap-2'}>
                    <p role="status">{t('إذا انقطع الاتصال، أعد نفس طلب التأكيد للتحقق من نتيجته.')}</p>
                    <button type="button" className={primary + ' justify-self-start'} disabled={busy} onClick={confirm}>{t('أعد محاولة التأكيد')}</button>
                </div>}
                {review.loading && <p role="status">{t('جارٍ التحقق من الحجز…')}</p>}
                {mustVerify && (quote || confirmationError === 'email_required') && <div className={panel + ' grid justify-items-start gap-3'}>
                    <p role="status">{t(messages.email_required)}</p>
                    <Link className={primary} to="/verify-email" state={{ destination: route.path, destinationState: draft }}
                        onClick={() => rememberBookingVerification(account.id, draft)}>{t('تحقّق من بريدك الإلكتروني')}</Link>
                </div>}
                {review.error && <Recover code={messages[code] ? code : review.error.response?.status}
                    links={recoveryLinks} retry={!review.error.response || review.error.response.status >= 500 ? review.refetch : null} t={t} />}
                <FormFeedback message={confirmationError && confirmationError !== 'email_required'
                    ? t(messages[confirmationError] ?? 'تعذّر إكمال الطلب. حاول مرة أخرى.') : ''} />
                {confirmationError && ['slot_unavailable', 'offer_unavailable', 404].includes(confirmationError)
                    && go(confirmationError === 'slot_unavailable' ? 'time' : 'lesson', confirmationError === 'slot_unavailable' ? 'غيّر الموعد' : 'غيّر الدرس')}
                {confirmationError === 'trial_active' && <Link className={button} to="/student/bookings">{t('حجوزاتي')}</Link>}
                {quote && <div className="grid items-start gap-4 lg:grid-cols-[minmax(0,3fr)_minmax(17rem,2fr)]">
                    <section className={panel + ' grid gap-5'}>
                        <Teacher teacher={quote.teacher} t={t} verified />
                        <div className="grid gap-1 border-t border-line pt-3">
                            <h2 className="wrap-anywhere text-xl font-extrabold">{t(trial ? 'حصة تجريبية مجانية' : quote.title)}</h2>
                            {!trial && <p className="text-muted">{t(quote.level)} · {t(quote.topic)}</p>}
                        </div>
                        <Appointment booking={quote} {...{ locale, t }} />
                        <div className="flex flex-wrap gap-2">{!trial && go('lesson', 'غيّر الدرس')}{go('time', 'غيّر الموعد')}</div>
                        <div className="grid gap-1 border-t border-line pt-3 text-sm text-muted">
                            <h3 className="font-extrabold text-heading">{t('سياسة الحجز')}</h3>
                            <p>{t(trial ? 'يمكنك إلغاء التجربة قبل بدء الدرس.' : 'يمكنك الإلغاء قبل بدء الدرس. الإلغاء قبل أقل من 6 ساعات يستهلك الرصيد المحجوز.')}</p>
                            <p>{t('يمكن تغيير الموعد قبل ساعتين على الأقل من بدء الدرس، حسب التوفر.')}</p>
                        </div>
                    </section>
                    <aside className={panel + ' grid gap-3'}>
                        <h2 className="text-xl font-extrabold">{t(trial ? 'ملخّص التجربة' : 'ملخّص رصيد التعلّم')}</h2>
                        {trial ? <p>{t('التكلفة الإجمالية')} · <strong>{t('مجانًا')}</strong></p> : <>
                        <dl className="grid gap-2 text-sm">
                            {Object.entries({ 'الرصيد المتاح': quote.credits.available, 'الرصيد المطلوب': quote.price,
                                'المتبقي بعد الحجز': quote.credits.remaining }).map(([label, value]) => <div key={label} className="flex justify-between gap-2">
                                <dt>{t(label)}</dt><dd><bdi>{value == null ? '—' : number.format(value)}</bdi> {t('رصيد تعلّم')}</dd>
                            </div>)}
                        </dl>
                        {quote.credits.status !== 'ready' && <div className="grid gap-2 rounded-control bg-soft-surface p-3">
                            <p>{t(messages[quote.credits.status])}</p>
                            {account?.can_book && <Link className={button} to="/pricing" state={{ bookingDraft: draft }}>
                                {t('استكشف خطط الاشتراك')}
                            </Link>}
                        </div>}
                        </>}
                        {!quote.confirmation_enabled && <p className="rounded-control bg-soft-surface p-3 text-sm" role="status">{t(messages.confirmation_unavailable)}</p>}
                        <button type="button" className={primary} onClick={confirm} disabled={busy || !!pending || !canConfirm}>
                            {t(busy ? 'جارٍ تأكيد الحجز…' : trial ? 'تأكيد حجز التجربة المجانية' : 'تأكيد الحجز')}
                        </button>
                    </aside>
                </div>}
            </>}
    </Page>
}

export function BookingSuccessPage() {
    const { bookingId } = useParams()
    const { t, locale } = useLocale()
    const valid = /^[1-9][0-9]*$/.test(bookingId)
    const booking = useRequest(load, valid ? '/' + bookingId : null)
    const data = booking.data
    if (booking.error?.response?.status === 401) return <Navigate to="/login" replace state={{ from: '/booking/success/' + bookingId }} />
    return <Page title={t(data ? data.is_trial ? 'تم حجز تجربتك المجانية بنجاح' : 'تم حجز درسك بنجاح' : 'تفاصيل الحجز')}>
        {!valid || booking.error ? <Recover code={valid ? booking.error.response?.status : 404}
            links={<Link to="/student/bookings" className={button}>{t('حجوزاتي')}</Link>}
            retry={valid && (!booking.error.response || booking.error.response.status >= 500) ? booking.refetch : null} t={t} />
            : booking.loading ? <p role="status">{t('جارٍ التحميل…')}</p> : data && <section className={panel + ' grid max-w-2xl gap-4'}>
                <Teacher teacher={data.teacher} t={t} />
                <div>
                    <p className="text-sm text-muted">{t('مرجع الحجز')} <bdi>#{data.id}</bdi></p>
                    <h2 className="text-xl font-extrabold">{t(data.is_trial ? 'حصة تجريبية مجانية' : data.title)}</h2>
                </div>
                <Appointment booking={data} {...{ locale, t }} />
                {data.is_trial ? <p>{t('التكلفة الإجمالية')} · <strong>{t('مجانًا')}</strong></p>
                    : <p>{t(data.status === 'reserved' || data.status === 'confirmed' ? 'الرصيد المحجوز' : 'الرصيد المطلوب')} · <bdi>{new Intl.NumberFormat(locale, { minimumFractionDigits: 2 }).format(data.price)}</bdi> {t('رصيد تعلّم')}</p>}
                <p className="font-bold">{t(statusLabels[data.status] ?? 'تفاصيل الحجز')}</p>
                {data.status === 'reserved' && <p className="text-sm text-muted">{t(data.is_trial ? 'تابع حالة التجربة من حجوزاتك.' : 'الرصيد محجوز الآن. تابع حالة الدرس من حجوزاتك.')}</p>}
                <div className="flex flex-wrap gap-2">
                    <Link className={primary} to={'/student/bookings/' + data.id}>{t('عرض تفاصيل الدرس')}</Link>
                    <Link className={button} to="/student/bookings">{t('حجوزاتي')}</Link>
                    <Link className={button} to="/find-teachers">{t('ابحث عن معلم')}</Link>
                    <Link className={button} to="/curriculum">{t('المنهج التعليمي')}</Link>
                </div>
            </section>}
    </Page>
}
