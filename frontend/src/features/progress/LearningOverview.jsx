import ProgressBar from './ProgressBar'
import { useState } from 'react'
import useRequest from '../../shared/api/useRequest'
import ModalDialog from '../../shared/components/ModalDialog'
import styles from '../../shared/styles/AdminDirectory.module.css'
import SectionStatus from '../dashboard/components/SectionStatus'
import ReportDetails from './ReportDetails'
import { loadProgress } from './progressApi'

export default function LearningOverview({ student, locale = 'ar', showHeading = true }) {
    const tr = (ar, english) => locale === 'en' ? english : ar
    const base = student ? '/api/account/students/' + student + '/progress' : '/api/account/progress'
    const request = useRequest(loadProgress, base)
    const [view, setView] = useState('')
    const [page, setPage] = useState(1)
    const overview = request.data?.data
    const records = useRequest(loadProgress, view ? base + '/' + view + '?page=' + page : null)

    function open(value) {
        setPage(1)
        setView(value)
    }

    return <section id="learning-progress" className="grid gap-3" aria-label={tr("تقدّم التعلّم", "Learning progress")}>
        {showHeading && <h2 className="font-bold text-forest">{tr("تقدّم التعلّم", "Learning progress")}</h2>}
        <SectionStatus request={request} loadingText={tr("جارٍ تحميل التقدّم…", "Loading progress…")} errorText={tr("تعذّر تحميل التقدّم.", "Could not load progress.")} />
        {overview && <>
            <dl className={styles.detailsGrid}>
                <div><dt>{tr("الدروس المكتملة", "Completed lessons")}</dt><dd>{overview.completed_lessons}</dd></div>
                <div><dt>{tr("ساعات التعلّم", "Learning hours")}</dt><dd>{overview.learning_hours}</dd></div>
                <div><dt>{tr("جلسات مقيّمة", "Assessed sessions")}</dt><dd>{overview.assessed_sessions}</dd></div>
                <div><dt>{tr("الدروس المتقنة", "Mastered lessons")}</dt><dd>{overview.mastery.mastered} / {overview.mastery.total}</dd></div>
            </dl>
            {overview.levels.map((level) => <ProgressBar key={level.name} item={level} label={level.name} showLabel variant="compact" />)}
            <details><summary className="cursor-pointer font-bold">{tr("التقدّم حسب الموضوع", "Progress by topic")}</summary>
                <div className="mt-2 grid gap-2">{overview.topics.map((topic) => <ProgressBar key={topic.id} item={topic} label={topic.name} showLabel variant="compact" />)}</div>
            </details>
            {!!overview.practice.length && <details><summary className="cursor-pointer font-bold">{tr("دروس تحتاج إلى تدريب", "Lessons to practise")}</summary>
                <ul className="mt-2 list-disc ps-5">{overview.practice.map((lesson) => <li key={lesson.id}>{lesson.title}</li>)}</ul>
            </details>}
            {!!overview.recent_assessments.length && <details><summary className="cursor-pointer font-bold">{tr("آخر التقييمات", "Recent assessments")}</summary>
                {overview.recent_assessments.map((report) => <article className="mt-2 border-b border-line pb-2" key={report.id}>
                    <h3 className="font-bold">{report.title}</h3><ReportDetails report={report} />
                </article>)}
            </details>}
            <div className="flex flex-wrap gap-2">
                <button className={styles.secondary} onClick={() => open('history')}>{tr("سجل الدروس", "Lesson history")}</button>
                <button className={styles.secondary} onClick={() => open('recommendations')}>{tr("توصيات المعلّمين", "Teacher recommendations")}</button>
            </div>
        </>}
        {view && <ModalDialog title={view === 'history' ? tr('سجل الدروس المكتملة', 'Completed lessons') : tr('توصيات المعلّمين', 'Teacher recommendations')} direction={locale === "en" ? "ltr" : "rtl"} onClose={() => setView('')}>
            <SectionStatus request={records} loadingText={tr("جارٍ التحميل…", "Loading…")} errorText={tr("تعذّر تحميل السجل.", "Could not load history.")} />
            {records.data?.data.length === 0 && <p className="text-muted">{tr("لا توجد سجلات.", "No records.")}</p>}
            {records.data?.data.map((record) => <article className="grid gap-1 border-b border-line pb-2" key={record.id}>
                <strong>{record.title}</strong>
                <time dateTime={record.ends_at}>{new Date(record.ends_at).toLocaleDateString(locale === 'en' ? 'en-GB' : 'ar-JO', { timeZone: 'Asia/Amman' })}</time>
                {(view === 'recommendations' || record.report) && <ReportDetails report={record.report ?? record} />}
            </article>)}
            {records.data?.last_page > 1 && <div className="flex gap-2">
                <button className={styles.secondary} disabled={page <= 1} onClick={() => setPage(page - 1)}>{tr("السابق", "Previous")}</button>
                <button className={styles.secondary} disabled={page >= records.data.last_page} onClick={() => setPage(page + 1)}>{tr("التالي", "Next")}</button>
            </div>}
        </ModalDialog>}
    </section>
}
