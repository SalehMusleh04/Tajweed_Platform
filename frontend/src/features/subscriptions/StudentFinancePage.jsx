import { Link, Navigate, useLocation, useParams, useSearchParams } from 'react-router-dom'
import api from '../../shared/api/axiosClient'
import useRequest from '../../shared/api/useRequest'
import { useLocale } from '../../shared/i18n/locale'
import { subscriptionBalanceChannel } from './subscriptionUpdates'
import { button, panel, primary } from '../teacher-discovery/teacherProfile'

const paymentHistory = '/student/payment-history'
const mySubscription = '/student/my-subscription'
const labels = { pending: 'قيد المعالجة', succeeded: 'ناجحة', failed: 'فشلت', cancelled: 'ملغاة', refunded: 'مستردّة' }
const durations = { 1: 'شهر واحد', 3: '3 أشهر', 6: '6 أشهر', 12: '12 شهرًا' }
const card = panel + ' grid items-start gap-3'
const load = async (signal, path) => path ? (await api.get('/api/student/' + path, { signal, skipSessionCheck: true })).data : null

function Status({ request }) {
    const { t } = useLocale()
    if (request.loading) return <p role="status">{t('جارٍ التحميل…')}</p>
    if (!request.error) return null
    const status = request.error.response?.status
    return <div role="alert" className="flex flex-wrap items-center gap-2">
        <p>{t(status === 403 ? 'هذه المعلومات المالية غير متاحة لهذا الحساب.'
            : status === 404 ? 'عملية الدفع غير متاحة.' : 'تعذّر تحميل البيانات.')}</p>
        {(!status || status >= 500 || status === 429) && <button type="button" className={button} onClick={request.refetch}>{t('إعادة المحاولة')}</button>}
    </div>
}

function Fields({ fields }) {
    const { t } = useLocale()
    return <dl className="grid gap-2 text-sm">
        {fields.map(([label, value]) => <div key={label} className="flex flex-wrap justify-between gap-x-3">
            <dt className="text-muted">{t(label)}</dt><dd className="font-bold"><bdi>{value}</bdi></dd>
        </div>)}
    </dl>
}

function Pager({ result, setPage }) {
    const { t } = useLocale()
    if (result.last_page <= 1 && result.current_page <= 1) return null
    return <nav className="flex flex-wrap items-center gap-2" aria-label={t('الصفحات')}>
        <button className={button} type="button" disabled={result.current_page <= 1}
            onClick={() => setPage(Math.min(result.last_page, result.current_page - 1))}>{t('السابق')}</button>
        <bdi>{result.current_page} / {result.last_page}</bdi>
        <button className={button} type="button" disabled={result.current_page >= result.last_page}
            onClick={() => setPage(result.current_page + 1)}>{t('التالي')}</button>
    </nav>
}

function formatDate(locale, value) {
    return value ? new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeZone: 'Asia/Amman' }).format(new Date(value)) : '—'
}

function formatCredits(locale, value) {
    return new Intl.NumberFormat(locale, { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(value)
}

function formatMoney(locale, payment) {
    return new Intl.NumberFormat(locale, { style: 'currency', currency: payment.currency, currencyDisplay: 'code' }).format(payment.amount)
}

function SubscriptionCard({ item, current }) {
    const { t, locale } = useLocale()
    const status = { active: item.is_active ? 'اشتراك فعّال' : 'اشتراك مجدول', expired: 'اشتراك منتهٍ', cancelled: 'اشتراك ملغى' }
    const fields = [['مدة الاشتراك', t(durations[item.duration_months] ?? 'المدة غير محفوظة')],
        ['تاريخ التفعيل', formatDate(locale, item.starts_at)], ['تاريخ الانتهاء', formatDate(locale, item.expires_at)],
        ['الرصيد الصادر', formatCredits(locale, item.credits_total)]]
    return <article className={panel + ' flex min-w-0 flex-col gap-3'}>
        <div className="flex flex-wrap items-baseline justify-between gap-2">
            <h3 className="wrap-anywhere text-lg font-extrabold"><bdi>{item.plan_name}</bdi></h3>
            <span className="rounded-full bg-soft-surface px-2 py-1 text-xs font-bold">{t(status[item.status])}</span>
        </div>
        <Fields fields={fields} />
        {current && item.expires_soon && <p className="text-sm text-muted">{t('ينتهي اشتراكك خلال سبعة أيام.')}</p>}
        {!item.credits_consistent && <p role="status">{t('رصيد هذا الاشتراك يحتاج إلى مراجعة.')}</p>}
        {current && <CreditSummary item={item} />}
        {item.payment_id && <Link to={paymentHistory + '/' + item.payment_id} className={button + ' mt-auto self-start'}>{t('تفاصيل الدفع')}</Link>}
    </article>
}

function CreditSummary({ item }) {
    const { t, locale } = useLocale()
    const showBar = item.credits_consistent && item.is_active && Number(item.credits_total) > 0
    const pieces = [
        ['الرصيد المتاح', item.credits_available, 'bg-forest'],
        ['الرصيد المحجوز', item.credits_reserved, 'bg-sand'],
        ['الرصيد المستهلك', item.credits_used, 'bg-soft-surface'],
    ]
    return <div className="grid gap-2 border-t border-line pt-3">
        <h4 className="font-extrabold">{t('ملخّص رصيد التعلّم')}</h4>
        {showBar && <div aria-hidden="true" className="flex h-2 overflow-hidden rounded-full border border-line">
            {pieces.map(([label, amount, color]) => <span key={label} className={color} style={{ flexGrow: Number(amount) }} />)}
        </div>}
        <Fields fields={pieces.map(([label, amount]) => [label, amount === null ? '—' : formatCredits(locale, amount)])} />
    </div>
}

function SubscriptionView({ data, setPage }) {
    const { t } = useLocale()
    return <>
        <section className="grid gap-3">
            <h2 className="text-xl font-extrabold">{t('الاشتراك الحالي')}</h2>
            {data.current ? <SubscriptionCard item={data.current} current /> : <p>{t('لا يوجد اشتراك مسجّل.')}</p>}
            <div className="flex flex-wrap gap-2">
                {data.pending_payment && <Link className={primary} to={paymentHistory + '/' + data.pending_payment.id}>{t('راجع حالة الدفع')}</Link>}
                {data.can_purchase && <Link className={primary} to="/pricing">{t('استكشف خطط الاشتراك')}</Link>}
                {Number(data.current?.credits_available) > 0 && <Link className={button} to="/student/discover">{t('احجز درسًا')}</Link>}
                <Link className={button} to={paymentHistory}>{t('سجل المدفوعات')}</Link>
            </div>
        </section>
        {(data.history.data.length > 0 || data.history.current_page > 1) && <section className="grid gap-3">
            <h2 className="text-xl font-extrabold">{t('الاشتراكات السابقة')}</h2>
            <div className="grid gap-4 md:grid-cols-2">{data.history.data.map(item => <SubscriptionCard key={item.id} item={item} />)}</div>
            <Pager result={data.history} setPage={setPage} />
        </section>}
        <section className={card}>
            <h2 className="text-xl font-extrabold">{t('سياسة الاشتراك')}</h2>
            <p>{t('هذه دفعة واحدة. ينتهي الاشتراك في نهاية مدته دون تجديد تلقائي.')}</p>
            <p>{t('تنتهي الأرصدة غير المستخدمة بانتهاء مدة الاشتراك.')}</p>
            <p>{t('نافذة طلب الاسترداد 48 ساعة إذا بقي الاشتراك دون استخدام.')}</p>
        </section>
    </>
}

function PaymentList({ result, filter, filterTo, setPage, search }) {
    const { t, locale } = useLocale()
    return <>
        <nav className="flex flex-wrap gap-2" aria-label={t('حالة الدفع')}>
            {Object.entries({ all: 'الكل', ...labels }).map(([status, label]) => <Link key={status}
                aria-current={filter === status ? 'page' : undefined} className={filter === status ? primary : button}
                to={filterTo(status)}>{t(label)}</Link>)}
        </nav>
        {result?.data.length === 0 && <p role="status">{t('لا توجد مدفوعات بهذه الحالة.')}</p>}
        {result?.data.map(payment => <article className={card + ' sm:flex sm:flex-wrap sm:items-center sm:justify-between'} key={payment.id}>
            <div className="grid min-w-0 gap-1">
                <h2 className="wrap-anywhere font-extrabold"><bdi>{payment.plan_name}</bdi></h2>
                <p className="text-sm text-muted"><bdi>#{payment.id}</bdi> · {formatDate(locale, payment.date)} · {t(labels[payment.status])}</p>
            </div>
            <div className="flex flex-wrap items-center gap-3">
                <strong><bdi>{formatMoney(locale, payment)}</bdi></strong>
                <Link className={button} to={paymentHistory + '/' + payment.id + search}>{t('تفاصيل الدفع')}</Link>
            </div>
        </article>)}
        {result && <Pager result={result} setPage={setPage} />}
    </>
}

function PaymentDetail({ payment, search }) {
    const { t, locale } = useLocale()
    const fields = [['مرجع الدفعة', '#' + payment.id], ['تاريخ الدفعة', formatDate(locale, payment.date)],
        ['حالة الدفع', t(labels[payment.status])], ['مدة الاشتراك', t(durations[payment.duration_months] ?? 'المدة غير محفوظة')]]
    if (payment.credits_issued !== null) fields.push(['الرصيد الصادر', formatCredits(locale, payment.credits_issued)])
    if (payment.subscription) fields.push(['الاشتراك المرتبط', '#' + payment.subscription.id],
        ['تاريخ الانتهاء', formatDate(locale, payment.subscription.expires_at)])
    return <>
        <Link className={button + ' justify-self-start'} to={paymentHistory + search}>{t('سجل المدفوعات')}</Link>
        <article className={card + ' max-w-2xl'}>
            <div className="flex flex-wrap justify-between gap-2">
                <h2 className="wrap-anywhere text-xl font-extrabold"><bdi>{payment.plan_name}</bdi></h2>
                <strong><bdi>{formatMoney(locale, payment)}</bdi></strong>
            </div>
            <Fields fields={fields} />
            {payment.refund_eligible && <p className="text-sm">{t('تستوفي الدفعة شروط الاسترداد المبدئية. معالجة الاسترداد غير متاحة من هذه الصفحة.')}</p>}
            <div className="flex flex-wrap gap-2">
                {payment.checkout_plan_id && <Link className={primary} to={'/checkout/subscription/' + payment.checkout_plan_id}>
                    {t(payment.status === 'pending' ? 'استئناف الدفع' : 'إعادة المحاولة')}</Link>}
                {payment.subscription && <Link className={button} to={mySubscription}>{t('اشتراكي')}</Link>}
            </div>
        </article>
    </>
}

export default function StudentFinancePage({ account, session, subscription }) {
    const { t } = useLocale()
    const location = useLocation()
    const { paymentId } = useParams()
    const [params, setParams] = useSearchParams()
    const filter = Object.hasOwn(labels, params.get('status')) ? params.get('status') : 'all'
    const page = /^[1-9][0-9]{0,5}$/.test(params.get('page') ?? '') ? params.get('page') : '1'
    const path = subscription ? 'subscriptions?page=' + page : paymentId ? 'payments/' + paymentId
        : 'payments?' + new URLSearchParams({ page, ...(filter !== 'all' ? { status: filter } : {}) })
    const permitted = account?.role === 'student' && account.can_book && account.email_verified
    const request = useRequest(load, permitted ? path : null, { channel: subscriptionBalanceChannel })
    const title = subscription ? 'اشتراكي' : paymentId ? 'تفاصيل الدفع' : 'سجل المدفوعات'
    const setPage = value => setParams({ page: value, ...(filter !== 'all' ? { status: filter } : {}) })
    const filterTo = value => paymentHistory + (value === 'all' ? '' : '?status=' + value)
    if (account === null || [401, 419].includes(request.error?.response?.status)) return <Navigate to="/login" replace
        state={{ from: location.pathname + location.search }} />
    return <main className="mx-auto grid max-w-5xl gap-4 px-4 py-6 sm:px-6">
        <h1 className="text-3xl font-extrabold">{t(title)}</h1>
        {!account ? <Status request={session} /> : !permitted ? <p role="alert">{t('هذه المعلومات المالية غير متاحة لهذا الحساب.')}</p>
            : <>
                <Status request={request} />
                {subscription && request.data && <SubscriptionView data={request.data.data} setPage={setPage} />}
                {!subscription && paymentId && request.data && <PaymentDetail payment={request.data.data} search={location.search} />}
                {!subscription && !paymentId && <PaymentList result={request.data} {...{ filter, filterTo, setPage }} search={location.search} />}
            </>}
    </main>
}
