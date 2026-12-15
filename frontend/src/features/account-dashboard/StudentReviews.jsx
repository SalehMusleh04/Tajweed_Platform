import { useRef, useState } from 'react'
import { Star } from 'lucide-react'
import { Link, Navigate, useLocation, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import api from '../../shared/api/axiosClient'
import useRequest from '../../shared/api/useRequest'
import FormFeedback from '../../shared/components/FormFeedback'
import { useLocale } from '../../shared/i18n/locale'
import { readFormValues } from '../../shared/utils/formValues'
import { TeacherAvatar } from '../teacher-discovery/TeacherCard'
import { button, panel, primary } from '../teacher-discovery/teacherProfile'
import { noticeTime } from './notificationFeed'

const options = { skipSessionCheck: true }
const reviewPath = '/student/reviews'
const bookingPath = '/student/bookings/'
const load = async (signal, url) => url ? (await api.get('/api' + url, { ...options, signal })).data : null
const scale = [1, 2, 3, 4, 5]

function Lesson({ booking, timezone }) {
    const { t, locale } = useLocale()
    const teacher = booking.teacher ?? { name: t('المعلّم غير متاح') }
    return <div className="flex min-w-0 items-start gap-3">
        <TeacherAvatar teacher={teacher} />
        <div className="grid min-w-0 gap-1">
            <h2 className="wrap-anywhere text-lg font-extrabold"><bdi>{teacher.name}</bdi></h2>
            <p className="wrap-anywhere text-sm">{t(booking.is_trial ? 'حصة تجريبية مجانية' : booking.title)}</p>
            <time dateTime={booking.starts_at} className="text-sm text-muted">{noticeTime(locale, timezone, booking.starts_at)}</time>
        </div>
    </div>
}

function ReviewForm({ account, booking, refetch }) {
    const { locale } = useLocale()
    const tr = (ar, en) => locale === 'en' ? en : ar
    const navigate = useNavigate()
    const location = useLocation()
    const [rating, setRating] = useState(0)
    const [busy, setBusy] = useState(false)
    const [error, setError] = useState('')
    const [invalidRating, setInvalidRating] = useState(false)
    const first = useRef(null)
    const saving = useRef(false)

    async function submit(event) {
        event.preventDefault()
        if (saving.current) return
        if (!rating) {
            setInvalidRating(true)
            setError(tr('اختر تقييمًا من 1 إلى 5.', 'Select a rating from 1 to 5.'))
            first.current.focus()
            return
        }
        const { comment } = readFormValues(event.currentTarget)
        setBusy(true)
        setError('')
        saving.current = true
        try {
            await api.get('/sanctum/csrf-cookie', options)
            await api.post('/api/account/students/' + account.id + '/bookings/' + booking.id + '/review', { rating, comment }, options)
            navigate(reviewPath, { replace: true, state: { submitted: true } })
        } catch (failure) {
            const status = failure.response?.status
            if ([401, 419].includes(status)) navigate('/login', { replace: true, state: { from: location.pathname } })
            else if ([403, 404, 409].includes(status)) refetch()
            else if (failure.response?.data?.errors?.comment) setError(tr('التعليق يجب ألا يتجاوز 3000 حرف.', 'Keep the comment within 3,000 characters.'))
            else if (failure.response?.data?.errors?.rating) setError(tr('اختر تقييمًا من 1 إلى 5.', 'Select a rating from 1 to 5.'))
            else setError(tr('تعذّر إرسال التقييم. حاول مرة أخرى.', 'Could not submit your review. Try again.'))
        } finally {
            saving.current = false
            setBusy(false)
        }
    }

    return <form className={panel + ' grid gap-4'} onSubmit={submit}>
        <Lesson booking={booking} timezone={booking.timezone} />
        <fieldset disabled={busy}>
            <legend className="mb-1 font-bold">{tr('التقييم', 'Rating')}</legend>
            <div className="flex flex-wrap gap-1">
                {scale.map(value => <label key={value} className="grid min-h-11 min-w-11 cursor-pointer place-items-center rounded-control border border-line has-focus-visible:outline-2 has-focus-visible:outline-forest">
                    <input type="radio" name="rating" value={value} className="sr-only" checked={value === rating}
                        ref={value === 1 ? first : undefined} aria-invalid={invalidRating || undefined}
                        aria-label={value + tr(' من 5', ' out of 5')} onChange={() => { setRating(value); setInvalidRating(false); setError('') }} />
                    <Star size={23} className={value <= rating ? 'fill-current text-forest' : 'text-muted'} aria-hidden="true" />
                </label>)}
            </div>
        </fieldset>
        <label className="grid gap-1 text-sm font-bold">{tr('تعليق اختياري', 'Optional comment')}
            <textarea name="comment" rows={4} maxLength={3000} disabled={busy}
                className="w-full rounded-control border border-line p-3 font-normal focus-visible:outline-2 focus-visible:outline-forest" />
        </label>
        <div className="flex flex-wrap gap-2">
            <button type="submit" disabled={busy} className={primary}>{busy
                ? tr('جارٍ إرسال التقييم…', 'Submitting review…') : tr('إرسال التقييم', 'Submit review')}</button>
            <Link className={button} to={bookingPath + booking.id}>{tr('عرض الحجز', 'View booking')}</Link>
        </div>
        <FormFeedback message={error} />
    </form>
}

export default function StudentReviews({ account, session }) {
    const { locale } = useLocale()
    const tr = (ar, en) => locale === 'en' ? en : ar
    const location = useLocation()
    const { bookingId } = useParams()
    const [search] = useSearchParams()
    const page = /^[1-9][0-9]{0,4}$/.test(search.get('page') ?? '') ? Number(search.get('page')) : 1
    const valid = !bookingId || /^[1-9][0-9]{0,15}$/.test(bookingId)
    const student = account?.role === 'student'
    const request = useRequest(load, student && valid ? bookingId ? bookingPath + bookingId : reviewPath + '?page=' + page : null)
    const status = request.error?.response?.status
    if (account === null || [401, 419].includes(status)) {
        return <Navigate to="/login" replace state={{ from: location.pathname + location.search }} />
    }

    const booking = bookingId ? request.data?.data : null
    const history = !bookingId ? request.data : null
    return <main className="mx-auto grid max-w-4xl gap-4 px-4 py-6 sm:px-6">
        <header className="grid gap-1"><h1 className="text-3xl font-extrabold">{bookingId
            ? tr('قيّم المعلّم', 'Rate Teacher') : tr('تقييماتي', 'My Reviews')}</h1>
            {!bookingId && <p className="text-sm text-muted">{tr('راجع التقييمات التي أرسلتها بعد دروسك.', 'See the reviews you submitted after your lessons.')}</p>}
        </header>
        {location.state?.submitted && <p role="status" className="font-bold text-forest">{tr('تم إرسال تقييمك.', 'Your review was submitted.')}</p>}
        {!account ? <p role={session.error ? 'alert' : 'status'}>{session.error ? tr('تعذّر التحقق من الجلسة.', 'Could not check your session.')
            : tr('جارٍ التحقق من الجلسة…', 'Checking your session…')}</p>
            : !student || status === 403 ? <p role="alert">{tr('التقييمات غير متاحة لهذا الحساب.', 'Reviews are unavailable for this account.')}</p>
            : !valid || status === 404 ? <p role="alert">{tr('الحجز غير متاح.', 'This booking is unavailable.')}</p>
            : request.loading ? <p role="status">{tr('جارٍ التحميل…', 'Loading…')}</p>
            : request.error ? <p role="alert">{tr('تعذّر تحميل التقييمات.', 'Could not load reviews.')}{' '}
                <button className="underline" onClick={request.refetch}>{tr('إعادة المحاولة', 'Try again')}</button></p>
            : null}
        {booking && (booking.actions.review ? <ReviewForm key={booking.id} account={account} booking={booking} refetch={request.refetch} />
            : <section className={panel + ' grid gap-3'}>
                <Lesson booking={booking} timezone={booking.timezone} />
                <p role="status">{booking.review_submitted ? tr('سبق إرسال تقييم لهذا الحجز.', 'This booking has already been reviewed.')
                    : tr('هذا الحجز غير مؤهل للتقييم.', 'This booking is not eligible for a review.')}</p>
                <Link className={button + ' justify-self-start'} to={booking.review_submitted ? reviewPath : bookingPath + booking.id}>
                    {booking.review_submitted ? tr('تقييماتي', 'My Reviews') : tr('عرض الحجز', 'View booking')}</Link>
            </section>)}
        {history?.data.length === 0 && <section className={panel + ' grid gap-2'}>
            <p>{tr('لا توجد تقييمات مرسلة.', 'No reviews submitted yet.')}</p>
            <Link className={button + ' justify-self-start'} to="/student/bookings?category=completed">
                {tr('عرض الحجوزات المكتملة', 'View completed bookings')}</Link>
        </section>}
        {history?.data.map(review => <article key={review.id} className={panel + ' grid gap-3'}>
            <Lesson booking={review.booking} timezone={history.timezone} />
            <div className="flex flex-wrap items-center gap-2 text-sm text-muted">
                <span className="inline-flex items-center gap-1 font-bold text-forest">
                    <Star size={16} className="fill-current" aria-hidden="true" /><bdi>{review.rating}/5</bdi>
                </span>
                <time dateTime={review.created_at}>{noticeTime(locale, history.timezone, review.created_at)}</time>
            </div>
            {review.comment && <p className="wrap-anywhere whitespace-pre-wrap text-sm" dir="auto">{review.comment}</p>}
            <div className="flex flex-wrap gap-2">
                <Link className={button} to={bookingPath + review.booking.id}>{tr('عرض الحجز', 'View booking')}</Link>
                {review.booking.teacher?.profile_id && <Link className={button} to={'/teachers/' + review.booking.teacher.profile_id}>
                    {tr('عرض المعلّم', 'View Teacher')}</Link>}
            </div>
        </article>)}
        {history && (page > 1 || page < history.last_page) && <nav className="flex flex-wrap gap-2" aria-label={tr('صفحات التقييمات', 'Review pages')}>
            {page > 1 && <Link className={button} to={'?page=' + (page - 1)}>{tr('السابق', 'Previous')}</Link>}
            {page < history.last_page && <Link className={button} to={'?page=' + (page + 1)}>{tr('التالي', 'Next')}</Link>}
        </nav>}
    </main>
}
