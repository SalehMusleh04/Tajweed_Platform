import { useEffect, useRef, useState } from 'react'
import { CheckCircle2, ChevronLeft, ChevronRight, Star } from 'lucide-react'
import useRequest from '../../shared/api/useRequest'

import { addDays, button, levels, loadProfileData, primary } from './teacherProfile'

const sectionStyle = 'scroll-mt-28 border-b border-line pb-6 sm:scroll-mt-24'

export function RequestState({ request, t, children }) {
    if (request.loading) return <p role="status" className="text-muted">{t('جارٍ التحميل…')}</p>
    if (request.error) return <div role="alert" className="flex flex-wrap items-center gap-2 text-heading">
        <p>{t(request.error.response?.status === 404 ? 'ملف المعلّم غير متاح.' : 'تعذّر تحميل البيانات.')}</p>
        <button type="button" className={button} onClick={request.refetch}>{t('إعادة المحاولة')}</button>
    </div>
    return children
}

export function Section({ id, title, children }) {
    return <section id={id} aria-labelledby={id + '-heading'} className={sectionStyle}>
        <h2 id={id + '-heading'} tabIndex={-1} className="mb-3 text-xl font-extrabold text-heading">{title}</h2>
        {children}
    </section>
}

export function SectionNavigation({ sections, t }) {
    const [active, setActive] = useState(sections[0]?.[0])
    const key = sections.map(([id]) => id).join(' ')
    useEffect(() => {
        const targets = key.split(' ').map(id => document.getElementById(id)).filter(Boolean)
        let frame = 0
        const update = () => {
            cancelAnimationFrame(frame)
            frame = requestAnimationFrame(() => {
                const header = document.querySelector('header.sticky')
                const offset = Math.max(0, header?.getBoundingClientRect().bottom ?? 0) + 55
                const visible = targets.filter(target => target.getBoundingClientRect().top <= offset)
                const atEnd = window.scrollY > 0 && window.scrollY + window.innerHeight >= document.documentElement.scrollHeight - 2
                setActive((atEnd ? targets.at(-1) : visible.at(-1) ?? targets[0])?.id)
            })
        }
        update()
        window.addEventListener('scroll', update, { passive: true })
        window.addEventListener('resize', update)
        return () => {
            cancelAnimationFrame(frame)
            window.removeEventListener('scroll', update)
            window.removeEventListener('resize', update)
        }
    }, [key])
    return <nav aria-label={t('أقسام الملف')} className="flex flex-wrap gap-1 border-b border-line">
        {sections.map(([id, name]) => <a key={id} href={'#' + id} aria-current={active === id ? 'location' : undefined}
            onClick={event => {
                if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return
                const section = document.getElementById(id)
                if (!section) return
                event.preventDefault()
                document.getElementById(id + '-heading')?.focus({ preventScroll: true })
                section.scrollIntoView({ block: 'start' })
            }}
            className={'inline-flex min-h-11 items-center rounded-t-control border-b-2 px-3 text-sm font-bold ' +
                (active === id ? 'border-forest bg-soft-surface' : 'border-transparent hover:bg-soft-surface')}>
            {t(name)}
        </a>)}
    </nav>
}

export function About({ bio, t }) {
    const [open, setOpen] = useState(false)
    const [long, setLong] = useState(false)
    const paragraph = useRef(null)
    useEffect(() => {
        if (open) return
        const element = paragraph.current
        const measure = () => setLong(element.scrollHeight > element.clientHeight + 1)
        const observer = new ResizeObserver(measure)
        measure()
        observer.observe(element)
        return () => observer.disconnect()
    }, [bio, open])
    return <Section id="teacher-about" title={t('نبذة عن المعلم')}>
        <p ref={paragraph} dir="auto" className={'wrap-anywhere whitespace-pre-line leading-7 text-heading ' + (open ? '' : 'line-clamp-4')}>{bio}</p>
        {long && <button type="button" className="min-h-11 font-bold underline underline-offset-4"
            aria-expanded={open} onClick={() => setOpen(!open)}>{t(open ? 'عرض أقل' : 'عرض المزيد')}</button>}
    </Section>
}

export function Lessons({ teacher, curriculum, selected, onSelect, t, format }) {
    const [filter, setFilter] = useState({ level: '', page: 1, matching: Boolean(curriculum) })
    const query = new URLSearchParams({ page: filter.page })
    if (filter.level) query.set('level', filter.level)
    if (filter.matching) query.set('curriculum_lesson_id', curriculum)
    const request = useRequest(loadProfileData, '/' + teacher + '/lessons?' + query)
    return <Section id="teacher-lessons" title={t('الدروس')}>
        {curriculum && <div className="mb-3 flex flex-wrap gap-2">
            {[true, false].map(matching => <button key={String(matching)} type="button" className={matching === filter.matching ? primary : button}
                aria-pressed={matching === filter.matching} onClick={() => setFilter({ matching, level: '', page: 1 })}>
                {t(matching ? 'عروض عنوان المنهج' : 'كل الدروس')}
            </button>)}
        </div>}
        {!filter.matching &&
        <div className="mb-3 flex flex-wrap gap-2">
            {['', ...levels].map(level => <button key={level} type="button" aria-pressed={filter.level === level}
                className={filter.level === level ? primary : button} onClick={() => setFilter({ ...filter, level, page: 1 })}>{t(level || 'جميع المستويات')}</button>)}
        </div>}
        <RequestState request={request} t={t}>
            {request.data?.data.length === 0 && <p className="text-muted">{t(filter.matching ? 'لا توجد عروض متاحة لهذا العنوان.' : 'لا توجد دروس متاحة لهذا المستوى.')}</p>}
            {levels.map(level => {
                const rows = request.data?.data.filter(offer => offer.level === level) ?? []
                if (!rows.length) return null
                return <div key={level} className="mb-4">
                    <h3 className="border-b border-line pb-2 font-extrabold">{t(level)}</h3>
                    <ul className="divide-y divide-line">
                        {rows.map(offer => <li key={offer.id} className={'flex flex-wrap items-center justify-between gap-2 rounded-control p-3 ' +
                            (selected === offer.id ? 'bg-soft-surface' : '')}>
                            <div className="min-w-0 flex-1 basis-52 text-heading">
                                <h4 className="wrap-anywhere font-extrabold">{t(offer.title)}</h4>
                                {String(offer.curriculum_lesson_id) === curriculum &&
                                    <span className="rounded-full bg-soft-surface px-2 py-0.5 text-xs font-bold">{t('مطابق لعنوان المنهج')}</span>}
                                <p className="text-sm text-muted">{t(offer.topic)}</p>
                                {offer.description && <p dir="auto" className="line-clamp-2 wrap-anywhere text-sm">{offer.description}</p>}
                                <p className="mt-1 text-sm font-bold"><bdi>{format(offer.price)}</bdi> {t('رصيد تعلّم')} · <bdi>{offer.duration}</bdi> {t('دقيقة')}</p>
                            </div>
                            <button type="button" className={selected === offer.id ? primary : button}
                                aria-pressed={selected === offer.id} onClick={() => onSelect(offer)}>{t(selected === offer.id ? 'الدرس المختار' : 'اختر درسًا')}</button>
                        </li>)}
                    </ul>
                </div>
            })}
            {(request.data?.last_page ?? 0) > 1 && <div className="flex flex-wrap items-center gap-2">
                <button type="button" className={button} disabled={filter.page === 1} onClick={() => setFilter({ ...filter, page: filter.page - 1 })}>{t('السابق')}</button>
                <span dir="ltr">{filter.page} / {request.data.last_page}</span>
                <button type="button" className={button} disabled={filter.page === request.data.last_page}
                    onClick={() => setFilter({ ...filter, page: filter.page + 1 })}>{t('التالي')}</button>
            </div>}
        </RequestState>
    </Section>
}

export function Availability({ profile, selection, week, day, setWeek, setDay, slots, onTime, t, locale, dayOf }) {
    const dateLabel = new Intl.DateTimeFormat(locale, { timeZone: 'UTC', weekday: 'short', day: 'numeric', month: 'short' })
    const time = new Intl.DateTimeFormat(locale, { timeZone: profile.timezone, hour: '2-digit', minute: '2-digit' })
    const days = Array.from({ length: 7 }, (_, index) => addDays(week, index))
    const restricted = ['guardian', 'restricted', 'trial_unavailable'].includes(slots.data?.viewer)
    const grouped = Map.groupBy(restricted ? [] : slots.data?.data ?? [], slot => dayOf(slot.starts_at))
    const Prev = locale === 'ar' ? ChevronRight : ChevronLeft
    const Next = locale === 'ar' ? ChevronLeft : ChevronRight
    const activeDay = grouped.has(day) ? day : days.find(date => grouped.has(date))
    const slotList = grouped.get(activeDay) ?? []
    return <Section id="teacher-times" title={t('المواعيد')}>
        {!selection ? <p className="text-muted">{t('اختر درسًا لعرض مواعيده.')}</p> : <>
            <p className="mb-2 text-sm text-muted">{t('توقيت عمّان')} · {selection.offer.duration} {t('دقيقة')}</p>
            <div className="mb-2 flex items-center justify-between gap-2">
                <button type="button" className={button} disabled={week <= profile.today} aria-label={t('الأسبوع السابق')}
                    onClick={() => setWeek(addDays(week, -7))}><Prev size={16} aria-hidden="true" /></button>
                <p className="text-sm font-bold"><bdi>{dateLabel.format(new Date(days[0]))}</bdi> – <bdi>{dateLabel.format(new Date(days[6]))}</bdi></p>
                <button type="button" className={button} disabled={addDays(week, 7) > profile.last_day} aria-label={t('الأسبوع التالي')}
                    onClick={() => setWeek(addDays(week, 7))}><Next size={16} aria-hidden="true" /></button>
            </div>
            <div className="mb-3 grid grid-cols-7 gap-1">
                {days.map(date => <button key={date} type="button" aria-pressed={activeDay === date} disabled={date > profile.last_day || !grouped.has(date)}
                    aria-label={dateLabel.format(new Date(date)) + ' · ' + t(grouped.has(date) ? 'مواعيد متاحة' : 'غير متاح حاليًا')}
                    className={'grid min-h-12 min-w-0 place-content-center rounded-control border px-0.5 text-center text-xs font-bold disabled:opacity-40 ' +
                        (activeDay === date ? 'border-forest bg-forest text-white' : 'border-line bg-surface enabled:hover:bg-soft-surface')}
                    onClick={() => setDay(date)}>
                    <span>{new Intl.DateTimeFormat(locale, { weekday: 'short', timeZone: 'UTC' }).format(new Date(date))}</span>
                    <span>{new Intl.NumberFormat(locale).format(Number(date.slice(-2)))}</span>
                    <span aria-hidden="true" className={'mx-auto size-1 rounded-full bg-current ' + (grouped.has(date) ? '' : 'invisible')} />
                </button>)}
            </div>
            <RequestState request={slots} t={t}>
                {restricted
                    ? <p className="text-muted">{t(selection.trial ? 'الحصة التجريبية غير متاحة لهذا الحساب.' : 'الحجز غير متاح لهذا الحساب.')}</p>
                    : slotList.length === 0 ? <p className="text-muted">{t('لا توجد مواعيد متاحة هذا الأسبوع.')}</p>
                        : <div className="flex flex-wrap gap-2">{slotList.map(slot => <button key={slot.starts_at} type="button"
                            className={selection.time === slot.starts_at ? primary : button} aria-pressed={selection.time === slot.starts_at}
                            onClick={() => onTime(slot.starts_at)}><bdi>{time.format(new Date(slot.starts_at))}</bdi></button>)}</div>}
            </RequestState>
        </>}
    </Section>
}

function ReviewPage({ teacher, page, t, locale }) {
    const [more, setMore] = useState(false)
    const request = useRequest(loadProfileData, '/' + teacher + '/reviews?page=' + page)
    const date = new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeZone: 'UTC' })
    return <RequestState request={request} t={t}>
        <ul className="divide-y divide-line">
            {request.data?.data.map((review, index) => <li key={index} className="grid gap-1 py-3 text-heading">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <strong>{t('متعلّم على تجويد')}</strong>
                    <span className="inline-flex items-center gap-1"><Star size={15} aria-hidden="true" /><bdi>{review.rating} / 5</bdi></span>
                </div>
                {review.comment && <p dir="auto" className="wrap-anywhere whitespace-pre-line">{review.comment}</p>}
                <p className="flex flex-wrap items-center gap-2 text-sm text-muted">
                    {review.date && <time dateTime={review.date}>{date.format(new Date(review.date))}</time>}
                    {review.verified && <span className="inline-flex items-center gap-1"><CheckCircle2 size={14} aria-hidden="true" />{t('درس مكتمل موثّق')}</span>}
                </p>
            </li>)}
        </ul>
        {more ? <ReviewPage {...{ teacher, t, locale }} page={page + 1} />
            : request.data?.current_page < request.data?.last_page && <button type="button" className={button}
                onClick={() => setMore(true)}>{t('تحميل المزيد من التقييمات')}</button>}
    </RequestState>
}

export function Reviews({ profile, t, locale }) {
    return <Section id="teacher-reviews" title={t('التقييمات')}>
        {profile.review_count === 0 ? <p className="text-muted">{t('لا توجد تقييمات بعد')}</p> : <>
            <p className="mb-2 flex flex-wrap items-center gap-2 font-bold">
                <Star size={18} aria-hidden="true" /><bdi>{profile.rating} / 5</bdi> · {profile.review_count} {t('تقييم')}
            </p>
            <ul className="mb-3 grid max-w-sm gap-1">
                {[5, 4, 3, 2, 1].map(rating => <li key={rating} className="grid grid-cols-[auto_1fr_2rem] items-center gap-2 text-sm">
                    <span>{rating} ★</span>
                    <progress className="h-2 w-full overflow-hidden rounded-full bg-soft-surface accent-forest [&::-webkit-progress-bar]:bg-soft-surface [&::-webkit-progress-value]:bg-forest"
                        aria-label={rating + ' ★'} value={profile.distribution[rating - 1]} max={profile.review_count} />
                    <span>{profile.distribution[rating - 1]}</span>
                </li>)}
            </ul>
            <ReviewPage teacher={profile.id} page={1} {...{ t, locale }} />
        </>}
    </Section>
}
