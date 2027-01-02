import { useEffect, useState } from 'react'
import { CheckCircle2, Star } from 'lucide-react'
import { Link, useLocation, useNavigate, useParams } from 'react-router-dom'
import useRequest from '../../shared/api/useRequest'
import { useLocale } from '../../shared/i18n/locale'
import { TeacherAvatar } from './TeacherCard'
import ContactTeacher from '../messaging/ContactTeacher'
import { About, Availability, Lessons, RequestState, Reviews, Section, SectionNavigation } from './TeacherProfileSections'
import { addDays, button, loadProfileData, panel, primary } from './teacherProfile'

function Overview({ profile, t }) {
    return <section className="flex items-center gap-4 rounded-card border border-line bg-surface p-4 sm:gap-6 sm:p-6">
        <TeacherAvatar teacher={profile} />
        <div className="grid min-w-0 gap-2">
            <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                <h1 className="wrap-anywhere text-2xl font-extrabold text-heading sm:text-4xl"><bdi>{profile.name}</bdi></h1>
                <span className="inline-flex items-center gap-1 text-sm font-bold"><CheckCircle2 size={16} aria-hidden="true" />{t('معلّم معتمد')}</span>
            </div>
            <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-muted">
                <span className="inline-flex items-center gap-1"><Star size={16} aria-hidden="true" />
                    {profile.rating === null ? t('لا توجد تقييمات بعد') : <><bdi>{profile.rating} / 5</bdi> · {profile.review_count} {t('تقييم')}</>}
                </span>
                {profile.experience !== null && <span>{t('سنوات الخبرة')} · <bdi>{profile.experience}</bdi></span>}
                <span>{t('دروس مكتملة')} · <bdi>{profile.completed_lessons}</bdi></span>
                {profile.trial_offer && <span className="rounded-full bg-sand px-2 py-0.5 font-bold text-forest">{t('حصة تجريبية مجانية')}</span>}
            </div>
        </div>
    </section>
}

function scrollToSection(id) {
    const title = document.getElementById(id + '-heading')
    title?.focus({ preventScroll: true })
    document.getElementById(id)?.scrollIntoView({ block: 'start' })
}

function ProfileContent({ profile, resume, from, curriculum, edit, t, locale }) {
    const navigate = useNavigate()
    const format = value => new Intl.NumberFormat(locale, { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(value)
    const dayOf = value => new Intl.DateTimeFormat('en-CA', { timeZone: profile.timezone, year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date(value))
    const date = new Intl.DateTimeFormat(locale, { timeZone: profile.timezone, dateStyle: 'medium' })
    const clock = new Intl.DateTimeFormat(locale, { timeZone: profile.timezone, timeStyle: 'short' })
    const appointment = (value, duration) => {
        const start = new Date(value)
        return date.format(start) + ' · ' + clock.format(start) + ' – ' + clock.format(new Date(start.getTime() + duration * 60000))
    }
    const hasResume = resume?.teacher === profile.id && Number.isSafeInteger(resume.lesson)
        && typeof resume.time === 'string' && Number.isFinite(Date.parse(resume.time))
    const resumeDay = hasResume ? dayOf(resume.time) : null
    const validDay = resumeDay && resumeDay >= profile.today && resumeDay <= profile.last_day
    const base = '/' + profile.id + '/lessons/'
    const resumePath = hasResume && validDay ? base + resume.lesson + '/eligibility?trial=' + Number(resume.trial === true) : null
    const resumed = useRequest(loadProfileData, resumePath)
    const [choice, setChoice] = useState(undefined)
    const selection = choice === undefined && resumed.data?.data.offer
        ? { offer: resumed.data.data.offer, trial: resume.trial === true, time: edit ? null : resume.time } : choice
    const [range, setRange] = useState(null)
    const weekDays = validDay ? Math.floor((Date.parse(resumeDay) - Date.parse(profile.today)) / (7 * 86400000)) * 7 : 0
    const week = range?.week ?? addDays(profile.today, weekDays)
    const day = range?.day ?? (validDay ? resumeDay : profile.today)
    const trialStatus = useRequest(loadProfileData, profile.trial_offer ? base + profile.trial_offer.id + '/eligibility?trial=1' : null)
    const slots = useRequest(loadProfileData, selection ? base + selection.offer.id + '/slots?' +
        new URLSearchParams({ week, trial: Number(selection.trial) }) : null,
    { refreshInterval: selection ? 3000 : 0 })
    const slotIsListed = !['restricted', 'trial_unavailable'].includes(slots.data?.viewer)
        && slots.data?.data.some(slot => slot.starts_at === selection?.time && dayOf(slot.starts_at) === day)
    const slotSnapshotReady = slots.data && !['restricted', 'trial_unavailable'].includes(slots.data.viewer)
    const selectedSlotUnavailable = Boolean(selection?.time && slotSnapshotReady && !slotIsListed)
    const expired = choice === undefined && hasResume && (!validDay || resumed.error)
    const trialAllowed = ['guest', 'student'].includes(trialStatus.data?.data.status)
    const trialNotice = {
        trial_active: 'لديك حجز تجربة مجانية قيد المتابعة.',
        trial_completed: 'سبق أن أكملت تجربتك المجانية.',
    }[trialStatus.data?.data.trial_status]
    const offer = selection?.offer ?? profile.starting_offer
    const cost = selection?.trial ? 0 : offer.price
    const selectedTime = slotIsListed ? selection.time : null
    const sections = [
        ...(profile.bio?.trim() ? [['teacher-about', 'نبذة عن المعلم']] : []),
        ...(profile.qualifications?.trim() ? [['teacher-qualifications', 'المؤهلات']] : []),
        ['teacher-lessons', 'الدروس'], ['teacher-times', 'المواعيد'], ['teacher-reviews', 'التقييمات'],
    ]

    function choose(offer, trial = false) {
        if (selection?.offer.id !== offer.id || selection.trial !== trial) {
            setChoice({ offer, trial, time: null })
            setRange({ week: profile.today, day: profile.today })
        }
        scrollToSection('teacher-times')
    }

    const selectTime = selection?.trial ? 'اختر موعد التجربة' : 'اختر موعدًا'
    const next = selectedTime ? (selection.trial ? 'متابعة التجربة' : 'متابعة الحجز') : selection ? selectTime : 'اختر درسًا'
    useEffect(() => {
        if (edit === 'lesson' || (edit === 'time' && resumed.data)) {
            scrollToSection(edit === 'lesson' ? 'teacher-lessons' : 'teacher-times')
        }
    }, [edit, resumed.data])
    const nextAction = () => {
        if (!selectedTime) return scrollToSection(selection ? 'teacher-times' : 'teacher-lessons')
        navigate(selection.trial ? '/booking/trial/review' : '/booking/review', { state: {
            selection: { teacher: profile.id, lesson: selection.offer.id, duration: selection.offer.duration,
                time: selectedTime, trial: selection.trial },
            discoveryFrom: from, curriculum,
        } })
    }
    return <>
        <Overview {...{ profile, t }} />
        <div className="flex justify-start"><ContactTeacher teacher={profile} canMessage={slots.data?.viewer === 'student'} /></div>
        <SectionNavigation {...{ sections, t }} />
        {hasResume && validDay && resumed.loading && <p role="status">{t('جارٍ التحقق من اختيارك…')}</p>}
        {expired && <p role="status" className="rounded-control bg-soft-surface p-3">{t('لم يعد اختيارك السابق صالحًا.')}</p>}
        <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,7fr)_minmax(16rem,3fr)]">
            <div className="grid min-w-0 gap-6">
                {profile.bio?.trim() && <About bio={profile.bio} t={t} />}
                {profile.qualifications?.trim() && <Section id="teacher-qualifications" title={t('المؤهلات')}>
                    <p dir="auto" className="wrap-anywhere whitespace-pre-line leading-7 text-heading">{profile.qualifications}</p>
                </Section>}
                {trialAllowed && <div className="flex flex-wrap items-center justify-between gap-2 rounded-card bg-soft-surface px-4 py-2 lg:hidden">
                    <span className="font-bold">{t('حصة تجريبية مجانية')} · 30 {t('دقيقة')}</span>
                    <button type="button" className={button} onClick={() => choose(profile.trial_offer, true)}>{t('اختر التجربة')}</button>
                </div>}
                {profile.trial_offer && trialStatus.error && <RequestState request={trialStatus} t={t} />}
                {profile.trial_offer && trialStatus.data?.data.status === 'guest' &&
                    <p className="text-sm text-muted">{t('تُفحص أهلية التجربة بعد تسجيل الدخول.')}</p>}
                {trialNotice && <p className="text-sm text-muted">{t(trialNotice)}</p>}
                <Lessons key={curriculum} teacher={profile.id} selected={selection?.trial ? null : selection?.offer.id} onSelect={choose} {...{ curriculum, t, format }} />
                <Availability {...{ profile, selection, week, day, slots, t, locale, dayOf }}
                    setWeek={value => { setRange({ week: value, day: value }); setChoice({ ...selection, time: null }) }}
                    setDay={value => { setRange({ week, day: value }); setChoice({ ...selection, time: null }) }}
                    onTime={time => { setRange({ week, day: dayOf(time) }); setChoice({ ...selection, time }) }} />
                {selectedSlotUnavailable && <p role="status" className="rounded-control bg-soft-surface p-3 text-sm">
                    {t('لم يعد الموعد المختار متاحًا. اختر موعدًا آخر.')}
                </p>}
                <Reviews {...{ profile, t, locale }} />
            </div>
            <aside aria-label={t('اختيار الدرس والموعد')} className={panel + ' hidden max-h-[calc(100dvh-7rem)] overflow-auto lg:sticky lg:top-24 lg:grid lg:gap-3'}>
                <h2 className="text-lg font-extrabold">{t(selection?.trial ? 'حصة تجريبية مجانية' : selection ? selection.offer.title : 'اختيار الدرس والموعد')}</h2>
                {!selection && <p className="text-sm text-muted">{t('يبدأ من')}</p>}
                {selection && <p className="text-sm text-muted">{t(selection.offer.level)}</p>}
                {selection && <ContactTeacher teacher={profile} canMessage={slots.data?.viewer === 'student'} />}
                <p><bdi className="text-xl font-extrabold">{format(cost)}</bdi> {t('رصيد تعلّم')} · <bdi>{offer.duration}</bdi> {t('دقيقة')}</p>
                {selectedTime && <p className="text-sm text-heading"><bdi>{appointment(selectedTime, offer.duration)}</bdi></p>}
                <button type="button" className={primary} onClick={nextAction}>{t(next)}</button>
                {selection && <button type="button" className={button} onClick={() => scrollToSection('teacher-lessons')}>{t('غيّر الدرس')}</button>}
                {selectedTime && <button type="button" className={button} onClick={() => scrollToSection('teacher-times')}>{t('غيّر الموعد')}</button>}
                {trialAllowed && !selection?.trial && <button type="button" className={button}
                    onClick={() => choose(profile.trial_offer, true)}>{t('اختر التجربة')} · 30 {t('دقيقة')}</button>}
            </aside>
        </div>
        <div className="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-surface px-3 pt-2 pb-[max(.5rem,env(safe-area-inset-bottom))] lg:hidden">
            <div className="mx-auto flex max-w-xl flex-wrap items-center justify-between gap-2">
                <div className="text-sm"><strong><bdi>{format(cost)}</bdi> {t('رصيد تعلّم')}</strong><br /><bdi>{offer.duration}</bdi> {t('دقيقة')}</div>
                <button type="button" className={primary} onClick={nextAction}>{t(next)}</button>
            </div>
        </div>

    </>
}

export default function TeacherProfileEntry() {
    const { teacherId } = useParams()
    const { state, search } = useLocation()
    const rawCurriculum = new URLSearchParams(search).get('curriculum_lesson_id')
    const curriculum = /^[1-9][0-9]*$/.test(rawCurriculum ?? '') ? rawCurriculum : null
    const { t, locale } = useLocale()
    const validId = /^[1-9][0-9]*$/.test(teacherId)
    const teacher = useRequest(loadProfileData, validId ? '/' + teacherId : null)
    const from = typeof state?.from === 'string' && /^\/(?:find-teachers|student\/discover)(?:\?[^#]*)?$/.test(state.from)
        ? state.from : '/find-teachers'

    return <main className="mx-auto grid max-w-7xl gap-4 px-3 pt-4 pb-[calc(7rem+env(safe-area-inset-bottom))] sm:px-6 lg:pb-8">
        <Link to={from} className="inline-flex min-h-11 items-center gap-2 justify-self-start rounded-control font-bold  animated-underline">
            {t('العودة إلى نتائج البحث')}
        </Link>
        {!validId || teacher.error?.response?.status === 404
            ? <h1 className="text-xl font-extrabold">{t('ملف المعلّم غير متاح.')}</h1>
            : <RequestState request={teacher} t={t}>
                {teacher.data && <ProfileContent key={teacherId} profile={teacher.data.data} resume={state?.selection} edit={state?.edit} {...{ curriculum, from, t, locale }} />}
            </RequestState>}
    </main>
}
