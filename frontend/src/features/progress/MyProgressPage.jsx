import ProgressBar from './ProgressBar'
import { useState } from 'react'
import { Link, Navigate, useLocation } from 'react-router-dom'
import useRequest from '../../shared/api/useRequest'
import { useLocale } from '../../shared/i18n/locale'
import { button, panel, primary } from '../teacher-discovery/teacherProfile'
import ReportDetails from './ReportDetails'
import { loadProgress } from './progressApi'

const base = '/api/account/progress'
const levels = { تأسيسي: 'foundation', تكميلي: 'intermediate', متقدم: 'advanced' }
const section = panel + ' grid min-w-0 gap-3'
const curriculum = id => '/student/discover?curriculum_lesson_id=' + id
const loginRequired = request => [401, 419].includes(request.error?.response?.status)

function Status({ request }) {
    const { t } = useLocale()
    if (request.loading) return <p role="status">{t('جارٍ تحميل التقدّم…')}</p>
    if (!request.error) return null
    const denied = request.error.response?.status === 403
    return <div role="alert" className="flex flex-wrap items-center gap-2">
        <p>{t(denied ? 'هذه الصفحة متاحة لحساب الطالب فقط.' : 'تعذّر تحميل تقدّمك.')}</p>
        {!denied && <button type="button" className={button} onClick={request.refetch}>{t('إعادة المحاولة')}</button>}
    </div>
}

function CurriculumProgress({ data }) {
    const { t } = useLocale()
    const [level, setLevel] = useState(data.levels.find(item => item.assessed)?.name ?? data.levels[0]?.name)
    const topics = data.topics.filter(item => item.level === level)
    return <>
        <section className="grid gap-3">
            <h2 className="text-xl font-extrabold">{t('مسار التعلّم')}</h2>
            <div className="grid gap-4 md:grid-cols-3">{data.levels.map(item => <article className={panel + ' flex min-w-0 flex-col gap-3'} key={item.name}>
                <h3 className="font-extrabold">{t(item.name)}</h3>
                <ProgressBar item={item} label={t(item.name)} />
                <Link className={button + ' mt-auto self-start'} to={'/curriculum/' + levels[item.name]}>{t('استكشف المستوى')}</Link>
            </article>)}</div>
        </section>
        {data.completed_lessons > 0 && <section className="grid gap-3">
            <h2 className="text-xl font-extrabold">{t('التقدّم حسب الموضوع')}</h2>
            <div className="flex flex-wrap gap-2" role="group" aria-label={t('مستوى التعلّم')}>
                {data.levels.map(item => <button key={item.name} type="button" className={item.name === level ? primary : button}
                    aria-pressed={item.name === level} onClick={() => setLevel(item.name)}>{t(item.name)}</button>)}
            </div>
            {!topics.length && <p className="text-muted">{t('لا توجد عناوين منهج متاحة هنا.')}</p>}
            <div className="grid gap-4 md:grid-cols-2">{topics.map(topic => <article className={panel + ' flex min-w-0 flex-col gap-3'} key={topic.id}>
                <h3 className="wrap-anywhere font-extrabold">{t(topic.name)}</h3>
                <p className="text-sm text-muted">{t('عناوين المنهج')} · <bdi>{topic.total}</bdi>
                    {topic.assessed > 0 && <> · {t('تحتاج إلى تدريب')} <bdi>{topic.practice}</bdi></>}</p>
                <ProgressBar item={topic} label={t(topic.name)} />
                <Link className={button + ' mt-auto self-start'} to={'/curriculum/' + levels[level] + '/topics/' + topic.id}>{t('استكشف الموضوع')}</Link>
                <details>
                    <summary className="cursor-pointer font-bold">{t('إتقان الدروس')}</summary>
                    <ul className="mt-2 grid divide-y divide-line">{data.lessons.filter(lesson => lesson.topic_id === topic.id && lesson.active).map(lesson => <li
                        key={lesson.id} className="grid gap-1 py-2 text-sm sm:flex sm:justify-between">
                        <span className="wrap-anywhere">{t(lesson.title)}</span>
                        <strong>{t(!lesson.report_id ? 'بلا تقييم' : lesson.mastery_status === 'mastered' ? 'متقن'
                            : lesson.understanding_level === 'needs_practice' ? 'يحتاج إلى تدريب' : 'قيد التعلّم')}</strong>
                    </li>)}</ul>
                </details>
            </article>)}</div>
        </section>}
    </>
}

function Records({ kind, request, page, setPage, canDiscover }) {
    const { t, locale } = useLocale()
    const records = request.data?.data
    const recommendations = kind === 'recommendations'
    const empty = { activity: 'لا يوجد نشاط تعلّم مسجّل.', feedback: 'لا توجد ملاحظات من المعلّمين.', recommendations: 'لا توجد توصيات مسجّلة.' }
    return <>
        <Status request={request} />
        {records?.length === 0 && <p className="text-muted">{t(empty[kind])}</p>}
        {records?.map(record => <article className="grid gap-2 border-b border-line pb-3 last:border-b-0" key={record.id}>
            <h3 className="wrap-anywhere font-extrabold">{t(record.is_trial ? 'حصة تجريبية مجانية' : record.title)}</h3>
            <p className="text-sm text-muted">
                <time dateTime={record.ends_at}>{new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeZone: 'Asia/Amman' }).format(new Date(record.ends_at))}</time>
                {record.teacher && <> · <bdi>{record.teacher.first_name} {record.teacher.last_name}</bdi></>}
            </p>
            {recommendations && <p dir="auto" className="whitespace-pre-wrap wrap-anywhere">{record.recommendations}</p>}
            {kind === 'feedback' && <>
                {record.report && <ReportDetails report={record.report} />}
                {record.teacher_feedback && <p dir="auto" className="whitespace-pre-wrap wrap-anywhere">{record.teacher_feedback}</p>}
            </>}
            {kind === 'activity' && <p className="text-sm">{t(record.report ? 'جلسة مكتملة مع تقييم' : 'جلسة مكتملة بلا تقييم')}</p>}
            <div className="flex flex-wrap gap-2">
                <Link className={button} to={'/student/bookings/' + (record.booking_id ?? record.id)}>{t('عرض تفاصيل الدرس')}</Link>
                {recommendations && record.curriculum_lesson_id && canDiscover &&
                    <Link className={button} to={curriculum(record.curriculum_lesson_id)}>{t('ابحث عن معلم')}</Link>}
            </div>
        </article>)}
        {request.data?.last_page > 1 && <nav className="flex flex-wrap gap-2" aria-label={t('صفحات النشاط')}>
            <button type="button" className={button} disabled={page <= 1} onClick={() => setPage(page - 1)}>{t('السابق')}</button>
            <button type="button" className={button} disabled={page >= request.data.last_page} onClick={() => setPage(page + 1)}>{t('التالي')}</button>
        </nav>}
    </>
}

export default function MyProgressPage({ account, session }) {
    const { t, locale } = useLocale()
    const location = useLocation()
    const request = useRequest(loadProgress, account?.role === 'student' ? base : null)
    const data = request.data?.data
    const [tab, setTab] = useState('activity')
    const [page, setPage] = useState(1)
    const recordPath = tab === 'recommendations' ? '/recommendations?' : '/history?' + (tab === 'feedback' ? 'feedback=1&' : '')
    const records = useRequest(loadProgress, data?.completed_lessons ? base + recordPath + 'page=' + page : null)
    const number = new Intl.NumberFormat(locale)
    const tabs = { activity: 'نشاط التعلّم', feedback: 'ملاحظات المعلّمين', recommendations: 'التوصيات' }

    if (account === null || loginRequired(request) || loginRequired(records)) return <Navigate to="/login" replace state={{ from: location.pathname }} />
    return <main className="mx-auto grid max-w-6xl gap-5 px-4 py-6 sm:px-6">
        <header className="grid gap-1">
            <h1 className="text-3xl font-extrabold">{t('تقدمي التعليمي')}</h1>
            <p className="text-sm text-muted">{t('راجع دروسك وتقييمات معلّميك، واختر ما تريد مواصلة تعلّمه.')}</p>
        </header>
        {!account ? <Status request={session} /> : account.role === 'student' ? <Status request={request} />
            : <p role="alert">{t('هذه الصفحة متاحة لحساب الطالب فقط.')}</p>}
        {data && <>
            <section className={section}>
                {!data.completed_lessons ? <p>{t('يظهر تقدّمك هنا بعد إكمال الدروس وتسجيل تقييمات المعلّمين.')}</p> : <>
                    <h2 className="text-xl font-extrabold">{t('نظرة عامة على التعلّم')}</h2>
                    <div className="flex flex-wrap gap-x-5 gap-y-1">
                        <span><strong><bdi>{number.format(data.completed_lessons)}</bdi></strong> {t('جلسات مكتملة')}</span>
                        <span><strong><bdi>{number.format(data.learning_minutes)}</bdi></strong> {t('دقيقة مجدولة للجلسات المكتملة')}</span>
                        {data.mastery.assessed > 0 && <span><strong><bdi>{number.format(data.topics.filter(topic => topic.assessed).length)}</bdi></strong> {t('موضوعات مقيّمة')}</span>}
                    </div>
                    <ProgressBar variant="mastery" item={data.mastery} label={t('إتقان المنهج')} />
                </>}
                <div className="flex flex-wrap gap-2">
                    <Link className={data.completed_lessons ? button : primary} to="/curriculum">{t('المنهج التعليمي')}</Link>
                    {!data.completed_lessons && <Link className={button} to="/find-teachers">{t('ابحث عن معلم')}</Link>}
                    {data.completed_lessons > 0 && <Link className={button} to="/student/my-learning">{t('رحلتي التعليمية')}</Link>}
                </div>
            </section>
            <CurriculumProgress data={data} />
            {data.practice.length > 0 && <section className={section}>
                <h2 className="text-xl font-extrabold">{t('دروس تحتاج إلى تدريب')}</h2>
                <ul className="grid gap-2">{data.practice.map(lesson => <li key={lesson.id} className="flex flex-wrap items-center gap-2">
                    <span>{t(lesson.title)}</span>
                    {account.can_book && <Link className={button} to={curriculum(lesson.id)}>{t('ابحث عن معلم')}</Link>}
                </li>)}</ul>
            </section>}
            {data.completed_lessons > 0 && <section className={section}>
                <div className="flex flex-wrap gap-2" role="group" aria-label={t('نشاط التعلّم')}>
                    {Object.entries(tabs).map(([key, label]) => <button type="button" key={key} aria-pressed={tab === key}
                        className={tab === key ? primary : button} onClick={() => { setTab(key); setPage(1) }}>{t(label)}</button>)}
                </div>
                <Records kind={tab} request={records} {...{ page, setPage }} canDiscover={account.can_book} />
                {tab === 'recommendations' && records.data?.data.length === 0 &&
                    <Link className={button + ' justify-self-start'} to="/curriculum">{t('المنهج التعليمي')}</Link>}
            </section>}
        </>}
    </main>
}
