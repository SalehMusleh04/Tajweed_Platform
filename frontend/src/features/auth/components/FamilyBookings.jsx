import { useLocale } from '../../../shared/i18n/locale'
import { useRef, useState } from 'react'
import axiosClient from '../../../shared/api/axiosClient'
import useRequest from '../../../shared/api/useRequest'
import FormFeedback from '../../../shared/components/FormFeedback'
import ModalDialog from '../../../shared/components/ModalDialog'
import styles from '../../../shared/styles/AdminDirectory.module.css'
import { formatDirectoryDate } from '../../../shared/utils/directoryLabels'

const options = { skipSessionCheck: true }
const formatTime = new Intl.DateTimeFormat('ar-JO', { timeZone: 'Asia/Amman', dateStyle: 'short', timeStyle: 'short' })
const today = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Amman' }).format(new Date())
const api = (id) => '/api/account/students/' + id
const statuses = { reserved:'قيد التأكيد', confirmed:'مؤكد', awaiting_approval:'بانتظار الإتمام', completed:'مكتمل',
    disputed:'قيد النزاع', cancelled:'ملغى', no_show:'غياب', pending:'قيد المعالجة', succeeded:'ناجحة', failed:'فشلت', active:'نشط', expired:'منتهٍ' }

async function load(signal, key) {
    if (!key) return null
    const { data } = await axiosClient.get(key, { ...options, signal })
    return data
}

export default function FamilyBookings({ student, section = 'all', parent = true }) {
    const { locale, t } = useLocale()
    const timeFormat = locale === 'en' ? new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Amman', dateStyle: 'short', timeStyle: 'short' }) : formatTime
    const base = api(student.id)
    const [level, setLevel] = useState('')
    const [topic, setTopic] = useState('')
    const [title, setTitle] = useState('')
    const [duration, setDuration] = useState('')
    const [status, setStatus] = useState('')
    const [period, setPeriod] = useState('')
    const [paymentPage, setPaymentPage] = useState(1)
    const [profile, setProfile] = useState(null)
    const [details, setDetails] = useState(null)
    const show = (...sections) => section === 'all' || sections.includes(section)
    const [offeringPage, setOfferingPage] = useState(1)
    const [historyPage, setHistoryPage] = useState(1)
    const [lesson, setLesson] = useState('')
    const [date, setDate] = useState(today)
    const [operation, setOperation] = useState(null)
    const [error, setError] = useState('')
    const [notice, setNotice] = useState('')
    const [clock, setClock] = useState(Date.now)
    const [busy, setBusy] = useState(false)
    const running = useRef(false)
    const subscriptions = useRequest(load, show('subscriptions', 'discover') ? base + '/subscriptions' : null)
    const payments = useRequest(load, show('payments') ? base + '/payments?page=' + paymentPage : null)
    const offerings = useRequest(load, show('discover') ? base + '/offerings?' + new URLSearchParams({
        page: offeringPage, ...(level ? { level } : {}), ...(topic ? { topic_id: topic } : {}),
        ...(title ? { curriculum_lesson_id: title } : {}), ...(duration ? { duration } : {}),
    }) : null)
    const curriculum = useRequest(load, show('discover') ? (parent ? base : '/api/account') + '/progress' : null)
    const catalog = curriculum.data?.data.lessons.filter((entry) => entry.active && (!level || entry.level === level)) ?? []
    const topics = [...new Map(catalog.map((entry) => [entry.topic_id, entry.topic])).entries()]
    const history = useRequest(load, show('bookings', 'reviews') ? base + '/bookings?' + new URLSearchParams({
        page: historyPage, ...(status ? { status } : {}), ...(period ? { period } : {}), ...(section === 'reviews' ? { reviews: 1 } : {}),
    }) : null)
    const selectedOffering = offerings.data?.data.find((item) => String(item.id) === lesson)
    const selected = operation?.kind === 'reschedule' ? operation.booking.lesson_id : lesson
    const slots = useRequest(load, selected && date ? base + '/offerings/' + selected + '/slots?date=' + date : null)
    const active = subscriptions.data?.data.subscriptions.data.filter((sub) => sub.status === 'active' && Date.parse(sub.expires_at) > clock) ?? []

    async function perform(action, success) {
        if (running.current) return
        running.current = true
        setBusy(true)
        setError('')
        setNotice('')
        try {
            await action()
            setClock(Date.now())
            setOperation(null)
            setNotice(success)
            history.refetch()
            subscriptions.refetch()
            slots.refetch()
        } catch (failure) {
            const message = failure.response?.data?.message
            setError(typeof message === 'string' && /[\u0600-\u06ff]/.test(message) ? message : 'تعذّر تنفيذ الطلب. تحقّق من البيانات.')
        } finally {
            running.current = false
            setBusy(false)
        }
    }

    function checkout(event) {
        event.preventDefault()
        const plan = new FormData(event.currentTarget).get('plan')
        const key = 'tajweed-checkout-' + student.id + '-' + plan
        const reference = sessionStorage.getItem(key) ?? crypto.randomUUID()
        sessionStorage.setItem(key, reference)
        void perform(async () => {
            try {
                const response = await axiosClient.post(base + '/checkout', { plan_id: plan, request_id: reference }, options)
                window.location.assign(response.data.data.checkout_url)
            } catch (failure) {
                if (failure.response?.status === 409) sessionStorage.removeItem(key)
                throw failure
            }
        }, 'جاري فتح الدفع التجريبي.')
    }

    function sendBooking(event) {
        event.preventDefault()
        const fields = new FormData(event.currentTarget)
        const trial = fields.get('subscription') === 'trial'
        const starts_at = new Date(String(fields.get('starts_at'))).toISOString().replace(/\.\d+Z$/, '+00:00')
        if (operation?.kind === 'reschedule') {
            void perform(() => axiosClient.patch(base + '/bookings/' + operation.booking.id + '/reschedule', { starts_at }, options), 'تم تغيير الموعد.')
        } else {
            void perform(() => axiosClient.post(base + '/bookings', {
                lesson_id: lesson, starts_at, trial, ...(trial ? {} : { subscription_id: fields.get('subscription') }),
            }, options), 'أُرسل الحجز لتأكيد المعلّم.')
        }
    }

    function submitOperation(event) {
        event.preventDefault()
        const fields = Object.fromEntries(new FormData(event.currentTarget))
        const path = base + '/bookings/' + operation.booking.id + '/' + operation.kind
        void perform(() => axiosClient.request({ url:path, method:operation.kind === 'review' ? 'post' : 'patch', data:fields, ...options }),
            'تم حفظ التغيير.')
    }

    const timeSelect = <label className="grid gap-1">الموعد بتوقيت عمّان
        <select className={styles.select} name="starts_at" required>
            <option value="">{t(slots.loading ? 'جارٍ تحميل المواعيد…' : slots.data?.data.slots.length ? 'اختر وقتًا' : 'لا توجد مواعيد متاحة')}</option>
            {slots.data?.data.slots.map((time) => <option key={time} value={time}>{timeFormat.format(new Date(time))}</option>)}
        </select>
        {slots.error && <button type="button" className={styles.secondary} onClick={slots.refetch}>{t('إعادة تحميل المواعيد')}</button>}
    </label>
    const dateInput = <label className="grid gap-1">{t('اليوم')}<input className={styles.select} type="date" min={today()}
        defaultValue={date} onInput={(event) => setDate(event.currentTarget.value)} required /></label>

    return <section className="grid gap-4" lang={locale} dir={locale === 'en' ? 'ltr' : 'rtl'}>
        {notice && <p role="status">{notice}</p>}
        {show('subscriptions') && <>{subscriptions.loading && <p role="status">{t('جارٍ تحميل الاشتراكات…')}</p>}
        {subscriptions.error && <button type="button" className={styles.secondary} onClick={subscriptions.refetch}>{t('إعادة تحميل الاشتراكات')}</button>}
        {subscriptions.data?.data.subscriptions.data.map((sub) => <p key={sub.id} className="text-sm">
            {sub.plan?.name} · {t(statuses[sub.status])} · {sub.credits_available} متاح · {sub.credits_reserved} محجوز · {sub.credits_used} مستخدم · ينتهي {formatDirectoryDate(sub.expires_at)}
        </p>)}
        {subscriptions.data && !active.length && <form onSubmit={checkout} className="grid gap-2">
            <label className="grid gap-1">{t('خطة الاشتراك')}<select name="plan" className={styles.select} required>
                <option value="">{t('اختر خطة')}</option>
                {subscriptions.data.data.plans.map((plan) => <option key={plan.id} value={plan.id}>{plan.name} · {plan.price_jod} د.أ · {plan.credits} رصيد</option>)}
            </select></label>
            <button className={styles.primary} disabled={busy}>{t('الدفع التجريبي')}</button>
        </form>}
        </>}
        {show('payments') && <section className="grid gap-2">
            <div className="flex items-center justify-between gap-2"><h3 className="font-bold">{t('الدفعات')}</h3>
                <button type="button" className={styles.secondary} onClick={() => { payments.refetch(); subscriptions.refetch() }}>{t('تحديث حالة الدفع')}</button></div>
            {payments.loading && <p role="status">{t('جارٍ تحميل الدفعات…')}</p>}
            {payments.error && <p role="alert">{t('تعذّر تحميل الدفعات.')}</p>}
            {payments.data?.data.length === 0 && <p className="text-muted">{t('لا توجد دفعات.')}</p>}
            {payments.data?.data.map((payment) => <p className="text-sm" key={payment.id}>
                {payment.amount} {payment.currency} · {t(statuses[payment.status] ?? payment.status)}
                {payment.subscription_id && ' · الاشتراك رقم ' + payment.subscription_id}
            </p>)}
            <Pager page={paymentPage} last={payments.data?.last_page} change={setPaymentPage} />
        </section>}
        {show('discover') && <form onSubmit={sendBooking} className="grid gap-2">
            <h3 className="font-bold">{t('حجز درس')}</h3>
            <label className="grid gap-1">{t('المستوى')}<select className={styles.select} value={level} onChange={(event) => {
                setLevel(event.target.value); setTopic(''); setTitle(''); setLesson(''); setOfferingPage(1)
            }}><option value="">{t('كل المستويات')}</option>{['تأسيسي','تكميلي','متقدم'].map((value) => <option key={value}>{value}</option>)}</select></label>
            <div className="grid gap-2 sm:grid-cols-3">
                <label className="grid gap-1">{t('الموضوع')}<select className={styles.select} value={topic} onChange={(event) => {
                    setTopic(event.target.value); setTitle(''); setLesson(''); setOfferingPage(1)
                }}><option value="">{t('كل المواضيع')}</option>{topics.map(([id, name]) => <option key={id} value={id}>{name}</option>)}</select></label>
                <label className="grid gap-1">{t('درس المنهج')}<select className={styles.select} value={title} onChange={(event) => {
                    setTitle(event.target.value); setLesson(''); setOfferingPage(1)
                }}><option value="">{t('كل الدروس')}</option>{catalog.filter((entry) => !topic || String(entry.topic_id) === topic)
                    .map((entry) => <option key={entry.id} value={entry.id}>{entry.title}</option>)}</select></label>
                <label className="grid gap-1">{t('المدة')}<select className={styles.select} value={duration} onChange={(event) => {
                    setDuration(event.target.value); setLesson(''); setOfferingPage(1)
                }}><option value="">{t('كل المدد')}</option>{[30, 45, 60].map((value) => <option key={value} value={value}>{value} دقيقة</option>)}</select></label>
            </div>
            <label className="grid gap-1">{t('العرض')}<select className={styles.select} value={lesson} onChange={(event) => setLesson(event.target.value)} required>
                <option value="">{t(offerings.loading ? 'جارٍ تحميل العروض…' : 'اختر العرض')}</option>
                {offerings.data?.data.map((item) => <option key={item.id} value={item.id}>
                    {item.topic?.name} · {item.curriculum_lesson?.title} · {item.teacher?.first_name} {item.teacher?.last_name} · {item.duration_minutes} دقيقة · {item.price_credits} رصيد
                </option>)}
            </select></label>
            {offerings.error && <button type="button" className={styles.secondary} onClick={offerings.refetch}>{t('إعادة تحميل العروض')}</button>}
            <Pager page={offeringPage} last={offerings.data?.last_page} change={(page) => { setOfferingPage(page); setLesson('') }} />
            {offerings.data?.data.length === 0 && <p className="text-muted">{t('لا توجد عروض مطابقة.')}</p>}
            {selectedOffering && <button type="button" className={styles.secondary} onClick={() => setProfile(selectedOffering)}>{t('ملف المعلّم والتقييمات')}</button>}
            {lesson && !operation && <>{dateInput}{timeSelect}
                <label className="grid gap-1">{t('طريقة الحجز')}<select className={styles.select} name="subscription" required>
                    <option value="">{t('اختر الاشتراك أو التجربة')}</option>
                    {active.map((sub) => <option key={sub.id} value={sub.id}>{sub.plan?.name} · {sub.credits_available} رصيد</option>)}
                    {slots.data?.data.trial_available && <option value="trial">{t('تجربة مجانية')}</option>}
                </select></label>
                <button className={styles.primary} disabled={busy || !slots.data?.data.slots.length}>{t('إرسال الحجز')}</button>
            </>}
        </form>}
        {show('bookings', 'reviews') && <section className="grid gap-2">
            <h3 className="font-bold">{section === 'reviews' ? 'الدروس المكتملة والتقييمات' : 'سجل الحجوزات'}</h3>
            {section !== 'reviews' && <div className="flex flex-wrap gap-2">
                <label className="grid gap-1">{t('الفترة')}<select className={styles.select} value={period} onChange={(event) => {
                    setPeriod(event.target.value); setHistoryPage(1)
                }}><option value="">{t('الكل')}</option><option value="upcoming">{t('القادمة')}</option><option value="history">{t('السابقة')}</option></select></label>
                <label className="grid gap-1">{t('الحالة')}<select className={styles.select} value={status} onChange={(event) => {
                    setStatus(event.target.value); setHistoryPage(1)
                }}><option value="">{t('كل الحالات')}</option>{['reserved','confirmed','awaiting_approval','completed','disputed','cancelled','no_show']
                    .map((value) => <option key={value} value={value}>{t(statuses[value])}</option>)}</select></label>
            </div>}
            {history.loading && <p role="status">{t('جارٍ تحميل الحجوزات…')}</p>}
            <h3 className="sr-only">{t('سجل الحجوزات')}</h3>
            {history.error && <button type="button" className={styles.secondary} onClick={history.refetch}>{t('إعادة تحميل الحجوزات')}</button>}
            {history.data?.data.length === 0 && <p className="text-muted">{t('لا توجد حجوزات.')}</p>}
            {history.data?.data.map((booking) => <article key={booking.id} className="grid gap-1 rounded-control border border-line p-2">
                <strong>{booking.lesson?.title}</strong>
                <p className="text-sm">{timeFormat.format(new Date(booking.starts_at))} · {t(statuses[booking.status])}</p>
                <div className="flex flex-wrap gap-2">
                    {booking.can_manage && ['reserved','confirmed'].includes(booking.status) && Date.parse(booking.starts_at) > clock && <>
                        <button className={styles.secondary} onClick={() => { setError(''); setOperation({ kind:'cancel',booking }) }}>{t('إلغاء')}</button>
                        <button className={styles.secondary} onClick={() => { setError(''); setOperation({ kind:'reschedule',booking }) }}>{t('تغيير الموعد')}</button>
                    </>}
                    <button type="button" className={styles.secondary} onClick={() => setDetails(booking)}>{t('التفاصيل')}</button>
                    {booking.review && <p className="text-sm">{booking.review.rating} / 5{booking.review.comment && ' · ' + booking.review.comment}</p>}
                    {booking.can_manage && booking.status === 'completed' && !booking.review_exists &&
                        <button className={styles.secondary} onClick={() => { setError(''); setOperation({ kind:'review',booking }) }}>{t('إضافة تقييم')}</button>}
                    {booking.can_manage && booking.status === 'awaiting_approval' &&
                        <button className={styles.secondary} onClick={() => { setError(''); setOperation({ kind:'dispute',booking }) }}>{t('فتح نزاع')}</button>}
                </div>
            </article>)}
            <Pager page={historyPage} last={history.data?.last_page} change={setHistoryPage} />
        </section>}
        {profile && <ModalDialog title={[profile.teacher?.first_name, profile.teacher?.last_name].filter(Boolean).join(' ')} onClose={() => setProfile(null)}>
            <p>{profile.teacher?.teacher_profile?.bio || 'لا توجد نبذة متاحة.'}</p>
            {profile.teacher?.teacher_profile?.experience_years != null && <p>سنوات الخبرة {profile.teacher.teacher_profile.experience_years}</p>}
            <p>{Number(profile.teacher_review_count) ? Number(profile.teacher_rating).toFixed(1) + ' / 5 · ' + profile.teacher_review_count + ' تقييم' : 'لا توجد تقييمات.'}</p>
        </ModalDialog>}
        {details && <ModalDialog title={details.lesson?.title ?? 'تفاصيل الحجز'} onClose={() => setDetails(null)}>
            <p>{details.lesson?.teacher?.first_name} {details.lesson?.teacher?.last_name}</p>
            <p>{timeFormat.format(new Date(details.starts_at))} · {details.lesson?.duration_minutes} دقيقة</p>
            <p>{t(statuses[details.status])}{details.price_credits != null && ' · ' + details.price_credits + ' رصيد'}</p>
            {details.status === 'confirmed' && /^https:\/\//i.test(details.meeting_url ?? '') &&
                <a href={details.meeting_url} rel="noopener noreferrer" target="_blank" className="underline">{t('رابط الدرس')}</a>}
        </ModalDialog>}
        {operation && <ModalDialog compact busy={busy} title={{ reschedule:'تغيير الموعد',cancel:'إلغاء الحجز',review:'إضافة تقييم',dispute:'فتح نزاع' }[operation.kind]}
            onClose={() => { setOperation(null); setError('') }}>
            <form className="grid gap-2" onSubmit={operation.kind === 'reschedule' ? sendBooking : submitOperation}>
                {operation.kind === 'reschedule' && <>{dateInput}{timeSelect}</>}
                {operation.kind === 'cancel' && <label className="grid gap-1">{t('السبب')}<textarea name="reason" className={styles.reason} required maxLength={1000} /></label>}
                {operation.kind === 'review' && <>
                    <label className="grid gap-1">{t('التقييم')}<select name="rating" className={styles.select} required>{[5,4,3,2,1].map((rating) => <option key={rating}>{rating}</option>)}</select></label>
                    <label className="grid gap-1">{t('ملاحظة')}<textarea name="comment" className={styles.reason} maxLength={3000} /></label>
                </>}
                <button className={styles.primary} disabled={busy}>{t('تأكيد')}</button>
                <FormFeedback message={error} />
            </form>
        </ModalDialog>}
        {!operation && <FormFeedback message={error} />}
    </section>
}

function Pager({ page, last, change }) {
    const { t } = useLocale()
    if (!last || last < 2) return null
    return <div className="flex gap-2">
        <button type="button" className={styles.secondary} disabled={page === 1} onClick={() => change(page - 1)}>{t('السابق')}</button>
        <button type="button" className={styles.secondary} disabled={page >= last} onClick={() => change(page + 1)}>{t('التالي')}</button>
    </div>
}
