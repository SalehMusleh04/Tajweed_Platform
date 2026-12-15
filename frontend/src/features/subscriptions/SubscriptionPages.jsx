import { useLocation, Link, Navigate, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { useRef, useState } from 'react'
import api from '../../shared/api/axiosClient'
import useRequest from '../../shared/api/useRequest'
import FormFeedback from '../../shared/components/FormFeedback'
import { useLocale } from '../../shared/i18n/locale'
import { button, panel, primary } from '../teacher-discovery/teacherProfile'
import { bookingReview } from '../booking/bookingDraft'

const base = '/api/subscription-purchase'
const options = { skipSessionCheck: true }
const load = async (signal, path) => path ? (await api.get(base + path, { ...options, signal })).data.data : null
const id = value => /^[1-9][0-9]*$/.test(value ?? '')
const amount = (locale, value, currency = 'JOD') =>
    new Intl.NumberFormat(locale, { style: 'currency', currency, currencyDisplay: 'code' }).format(value)
const durations = { 1: 'شهر واحد', 3: '3 أشهر', 6: '6 أشهر', 12: '12 شهرًا' }

function saveBooking(payment, draft) {
    if (!draft) return
    try {
        sessionStorage.setItem('tajweed-payment-booking:' + payment, JSON.stringify(draft))
    } catch {
        // Checkout is still available with browser storage disabled.
    }
}

function Page({ title, children }) {
    return <main className="mx-auto grid max-w-6xl gap-5 px-4 py-7 sm:px-6">
        <h1 className="text-3xl font-extrabold">{title}</h1>
        {children}
    </main>
}

function Plan({ plan, children }) {
    const { t, locale } = useLocale()
    return <article className={panel + ' flex min-w-0 flex-col gap-3'}>
        <h2 className="wrap-anywhere text-xl font-extrabold"><bdi>{plan.name}</bdi></h2>
        <div><bdi className="text-2xl font-extrabold">{amount(locale, plan.price_jod)}</bdi> · {t(durations[plan.duration_months])}</div>
        <div className="flex flex-col gap-3">
            <p><bdi>{new Intl.NumberFormat(locale).format(plan.credits)}</bdi> {t('رصيد تعلّم')}</p>
            {plan.description && <p className="wrap-anywhere text-sm text-muted" dir="auto">{plan.description}</p>}
            {children}
        </div>
    </article>
}

function RequestState({ request }) {
    const { t } = useLocale()
    if (request.loading) return <p role="status">{t('جارٍ التحميل…')}</p>
    if (!request.error) return null
    const status = request.error.response?.status
    return <div className="grid justify-items-start gap-2">
        <p role="alert">{t(status === 404 ? 'الطلب غير متاح.' : status === 403 ? 'الدفع غير متاح لهذا الحساب.' : 'تعذّر إكمال الطلب. حاول مرة أخرى.')}</p>
        {(!status || status >= 500 || status === 429) && <button className={button} type="button" onClick={request.refetch}>{t('إعادة المحاولة')}</button>}
    </div>
}

export function PricingPage({ account }) {
    const { t } = useLocale()
    const location = useLocation()
    const request = useRequest(load, '/plans')
    const [duration, setDuration] = useState(null)
    const plans = request.data ?? []
    const terms = [...new Set(plans.map(plan => plan.duration_months))]
    const selected = terms.includes(duration) ? duration : null
    const canChoose = account === null || (account?.role === 'student' && account.can_book)

    return <Page title={t('اختر الاشتراك المناسب لك')}>
        <p className="text-muted">{t('استخدم رصيد التعلّم لحجز دروس مع معلّمين معتمدين.')}</p>
        <RequestState request={request} />
        {request.data && !plans.length && <p role="status">{t('لا توجد خطط اشتراك متاحة حاليًا.')}</p>}
        {terms.length > 1 && <div className="flex flex-wrap gap-2" role="group" aria-label={t('مدة الاشتراك')}>
            {[null, ...terms].map(term => <button key={term ?? 'all'} aria-pressed={selected === term}
                type="button" className={selected === term ? primary : button} onClick={() => setDuration(term)}>
                {t(term ? durations[term] : 'كل المدد')}
            </button>)}
        </div>}
        {plans.length > 0 && <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 sm:[&>article]:row-span-3 sm:[&>article]:grid sm:[&>article]:grid-rows-subgrid">
            {plans.filter(plan => !selected || plan.duration_months === selected).map(plan => <Plan key={plan.id} plan={plan}>
                <p className="text-sm text-muted">{t('تنتهي الأرصدة غير المستخدمة بانتهاء مدة الاشتراك.')}</p>
                {canChoose && <Link className={primary + ' mt-auto'} to={'/checkout/subscription/' + plan.id}
                    state={location.state}>{t('اختر الاشتراك')}</Link>}
            </Plan>)}
        </div>}
        {request.data && <section className="grid max-w-3xl gap-3 border-t border-line pt-4">
            <h2 className="text-xl font-extrabold">{t('كيف يعمل رصيد التعلّم؟')}</h2>
            <ol className="grid list-decimal gap-1 ps-5 text-muted">
                {['اختر خطة، ويُضاف رصيد المدة كاملًا عند التفعيل.', 'يحدّد كل معلّم سعر دروسه برصيد التعلّم.',
                    'يُحجز الرصيد عند الحجز ويُسوّى وفق حالة الدرس.', 'تنتهي الأرصدة غير المستخدمة بانتهاء مدة الاشتراك.']
                    .map(line => <li key={line}>{t(line)}</li>)}
            </ol>
            <details className={panel}>
                <summary className="cursor-pointer font-bold">{t('هل يتجدّد الاشتراك تلقائيًا؟')}</summary>
                <p className="mt-2 text-muted">{t('هذه دفعة واحدة. ينتهي الاشتراك في نهاية مدته دون تجديد تلقائي.')}</p>
            </details>
        </section>}
    </Page>
}

export function CheckoutPage() {
    const { t } = useLocale()
    const { planId } = useParams()
    const location = useLocation()
    const navigate = useNavigate()
    const request = useRequest(load, id(planId) ? '/plans/' + planId : null)
    const [errorText, setErrorText] = useState('')
    const [busy, setBusy] = useState(false)
    const inFlight = useRef(false)
    const attempt = useRef(null)
    const login = { from: location.pathname, bookingDraft: location.state?.bookingDraft }
    const checkout = request.data
    const review = bookingReview(location.state?.bookingDraft)
    const [slotUnavailable, setSlotUnavailable] = useState(false)
    const blocked = checkout?.active_subscription || (checkout?.pending_payment && checkout.pending_payment.plan_id !== checkout.plan.id)
    const error = request.error?.response

    async function pay() {
        if (inFlight.current || blocked || slotUnavailable || !checkout) return
        inFlight.current = true
        setBusy(true)
        setErrorText('')
        try {
            if (review) await api.get('/api' + review.path + '?' + review.query, options)
            await api.get('/sanctum/csrf-cookie', options)
            if (attempt.current?.plan !== planId) attempt.current = { plan: planId, key: crypto.randomUUID() }
            const { data } = await api.post(base + '/checkout', { plan_id: checkout.plan.id, request_id: attempt.current.key }, options)
            const { payment_id: payment, checkout_url: destination } = data.data
            saveBooking(payment, location.state?.bookingDraft)
            if (!destination) {
                navigate('/payment/success?payment=' + payment)
            } else {
                const url = new URL(destination)
                if (url.origin !== 'https://checkout.stripe.com') throw new Error('Invalid checkout destination')
                window.location.assign(url.href)
            }
        } catch (failure) {
            if ([401, 419].includes(failure.response?.status)) {
                navigate('/login', { replace: true, state: login })
                return
            }
            const message = failure.response?.data?.message
            if (review && ['slot_unavailable', 'offer_unavailable', 'teacher_unavailable'].includes(message)) {
                setSlotUnavailable(true)
            }
            setErrorText(({ slot_unavailable: 'لم يعد الموعد متاحًا. اختر وقتًا آخر.',
                offer_unavailable: 'عرض الدرس غير متاح حاليًا.', teacher_unavailable: 'المعلّم غير متاح للحجز حاليًا.',
                active_subscription: 'لديك اشتراك فعّال بالفعل.', checkout_pending: 'لديك عملية دفع قيد المتابعة.',
                email_required: 'تحقّق من بريدك الإلكتروني أولًا.' })[message] ??
                (failure.response?.status === 503 ? 'الدفع التجريبي غير مهيأ حاليًا.' : 'تعذّر بدء الدفع. حاول مرة أخرى.'))
        } finally {
            inFlight.current = false
            setBusy(false)
        }
    }

    if (error?.status === 401) return <Navigate to="/login" replace state={login} />
    return <Page title={t('مراجعة الاشتراك')}>
        <Link className={button + ' justify-self-start'} to="/pricing" state={location.state}>{t('غيّر خطة الاشتراك')}</Link>
        {!id(planId) ? <p role="alert">{t('الطلب غير متاح.')}</p> : error?.data?.message === 'email_required'
            ? <Link className={button + ' justify-self-start'} to="/verify-email">{t('تحقّق من بريدك الإلكتروني أولًا.')}</Link>
            : <RequestState request={request} />}
        {checkout && <div className="grid items-start gap-4 md:grid-cols-2">
            <Plan plan={checkout.plan} />
            <section className={panel + ' grid gap-3'}>
                <h2 className="text-xl font-extrabold">{t('تفاصيل الدفع')}</h2>
                <p>{t('هذه دفعة واحدة. ينتهي الاشتراك في نهاية مدته دون تجديد تلقائي.')}</p>
                <p>{t('تنتهي الأرصدة غير المستخدمة بانتهاء مدة الاشتراك.')}</p>
                <p>{t('نافذة طلب الاسترداد 48 ساعة إذا بقي الاشتراك دون استخدام.')}</p>
                <p>{t('ستنتقل إلى صفحة Stripe لإتمام الدفع التجريبي بالبطاقة.')}</p>
                {checkout.active_subscription && <p role="status">{t('لديك اشتراك فعّال بالفعل.')}</p>}
                {checkout.pending_payment && <Link className={button} to={'/payment/success?payment=' + checkout.pending_payment.id}
                    onClick={() => saveBooking(checkout.pending_payment.id, location.state?.bookingDraft)}>
                    {t('راجع حالة الدفع')}</Link>}
                <FormFeedback message={t(errorText)} />
                {slotUnavailable && <Link className={button} to={review.path} state={location.state.bookingDraft}>
                    {t('العودة إلى مراجعة الحجز')}</Link>}
                <button type="button" className={primary} onClick={pay} disabled={busy || Boolean(blocked) || slotUnavailable}>
                    {t(busy ? 'جارٍ بدء الدفع…' : 'المتابعة إلى الدفع')}
                </button>
            </section>
        </div>}
    </Page>
}

function savedBooking(payment) {
    try {
        const draft = JSON.parse(sessionStorage.getItem('tajweed-payment-booking:' + payment))
        return draft?.selection && !draft.selection.trial && Number.isFinite(Date.parse(draft.selection.time)) ? draft : null
    } catch {
        return null
    }
}

export function PaymentResultPage({ account, cancelled = false }) {
    const { t, locale } = useLocale()
    const location = useLocation()
    const [params] = useSearchParams()
    const payment = params.get('payment')
    const request = useRequest(load, id(payment) ? '/payments/' + payment : null)
    const result = request.data
    const activated = result?.status === 'succeeded' && result.subscription
    const active = activated && result.subscription.is_active
    const pending = result?.status === 'pending'
    const booking = result && account?.role === 'student' ? savedBooking(payment) : null
    const title = active ? 'تم تفعيل اشتراكك بنجاح' : activated ? 'تفاصيل الاشتراك'
        : pending && !cancelled ? 'جارٍ التحقق من الدفع' : 'حالة الدفع'

    if (request.error?.response?.status === 401) {
        return <Navigate to="/login" replace state={{ from: location.pathname + location.search }} />
    }
    return <Page title={t(title)}>
        {!id(payment) ? <p role="alert">{t('الطلب غير متاح.')}</p> : <RequestState request={request} />}
        {result && <section className={panel + ' grid max-w-2xl gap-3'}>
            <h2 className="wrap-anywhere text-xl font-extrabold"><bdi>{result.plan_name}</bdi></h2>
            {activated ? <>
                <p>{t('المبلغ المدفوع')} · <bdi>{amount(locale, result.amount, result.currency)}</bdi></p>
                <p>{t(durations[result.duration_months])} · <bdi>{result.subscription.credits_total}</bdi> {t('رصيد تعلّم')}</p>
                <p>{t('ينتهي الاشتراك في')} <bdi>{new Intl.DateTimeFormat(locale, { dateStyle: 'long' }).format(new Date(result.subscription.expires_at))}</bdi></p>
                <p>{active ? t('اشتراك فعّال') : t(({ active: 'اشتراك منتهٍ', expired: 'اشتراك منتهٍ', cancelled: 'اشتراك ملغى' })[result.subscription.status] ?? 'تفاصيل الاشتراك')}</p>
            </> : <p role="status">{t(pending ? cancelled ? 'غادرت صفحة الدفع. يمكنك استكمال المحاولة أو مراجعة حالتها.'
                : 'ننتظر تأكيد الدفع وتفعيل الاشتراك.' : ({ failed: 'لم تكتمل عملية الدفع.', cancelled: 'أُغلقت جلسة الدفع.',
                    refunded: 'تم استرداد المبلغ.' })[result.status] ?? 'تعذّر التحقق من الاشتراك.')}</p>}
            <div className="flex flex-wrap gap-2">
                {pending && <button type="button" className={button} onClick={request.refetch}>{t('راجع حالة الدفع')}</button>}
                {!activated && <Link className={button} to={'/checkout/subscription/' + result.plan_id}
                    state={{ bookingDraft: booking }}>{t('راجع خطة الاشتراك')}</Link>}
                {active && booking && <Link className={primary} to="/booking/review" state={booking}>{t('تابع الحجز')}</Link>}
                {activated && <Link className={button} to="/student/discover">{t('ابحث عن معلم')}</Link>}
                {activated && <Link className={button} to="/curriculum">{t('المنهج التعليمي')}</Link>}
                {activated && <Link className={button} to="/student/my-subscription">{t('اشتراكي')}</Link>}
            </div>
        </section>}
        <Link className={button + ' justify-self-start'} to="/pricing" state={{ bookingDraft: booking }}>{t('استكشف خطط الاشتراك')}</Link>
    </Page>
}
