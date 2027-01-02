import { useLocale } from '../../../shared/i18n/locale'
import { useState } from 'react'
import { BookOpen, ChevronLeft, ChevronRight, CircleCheck, Plus } from 'lucide-react'
import { useOutletContext, useSearchParams } from 'react-router-dom'

import useRequest from '../../../shared/api/useRequest'
import styles from '../../../shared/styles/AdminDirectory.module.css'
import { lessonStatusLabels } from '../../../shared/utils/directoryLabels'
import { getTeacherLessons } from '../api/teacherLessonsApi'
import TeacherLessonDialog from '../components/TeacherLessonDialog'

export default function TeacherLessonsPage() {
    const { t } = useLocale()
    const { teacher } = useOutletContext()
    const [params, setParams] = useSearchParams()
    const pageParam = Number(params.get('page'))
    const page = Number.isSafeInteger(pageParam) && pageParam > 0 ? pageParam : 1
    const lessonId = params.get('lesson')
    const selection = params.get('action') === 'create' ? 'create' : /^\d+$/.test(lessonId ?? '') ? lessonId : null
    const request = useRequest(getTeacherLessons, page)
    const lessons = request.data?.data
    const meta = request.data?.meta
    const [notice, setNotice] = useState('')

    function select(value) {
        setNotice('')
        setParams((current) => {
            const next = new URLSearchParams(current)
            next.delete('action')
            next.delete('lesson')
            if (value === 'create') next.set('action', 'create')
            else if (value) next.set('lesson', value)
            return next
        })
    }

    function changePage(nextPage) {
        setParams(nextPage === 1 ? {} : { page: nextPage })
    }

    function changed(message) {
        if (selection === 'create') changePage(1)
        else select(null)
        setNotice(message)
        request.refetch()
    }

    return <section className={styles.page}>
        <header className="flex flex-wrap items-center justify-between gap-3">
            <div className={styles.heading}>
                <div className={styles.headingIcon}><BookOpen size={26} aria-hidden="true" /></div>
                <h1 className="text-3xl font-extrabold text-forest">{t('دروسي')}</h1>
            </div>
            <button type="button" className={styles.primary} onClick={() => select('create')}>
                <Plus size={17} aria-hidden="true" /> {t('إنشاء درس')}
            </button>
        </header>
        <section className={styles.directory} aria-label={t('قائمة الدروس')} aria-busy={request.loading}>
            <div className={styles.directoryHead}>
                <h2 className="text-xl font-extrabold text-forest">{t('الدروس')}</h2>
                {meta && <span className="text-sm text-muted">{meta.total} {t('درس')}</span>}
            </div>
            {notice && <p role="status" className={styles.notice}><CircleCheck size={18} aria-hidden="true" />{notice}</p>}
            {request.loading && <p role="status" className={styles.empty}>{t('جارٍ تحميل الدروس…')}</p>}
            {request.error && <p role="alert" className={styles.empty}>
                تعذّر تحميل الدروس. <button type="button" className="font-bold animated-underline" onClick={request.refetch}>{t('إعادة المحاولة')}</button>
            </p>}
            {lessons?.length === 0 && <p className={styles.empty}>
                {t(meta.total === 0 ? 'لا توجد دروس بعد.' : 'لا توجد دروس في هذه الصفحة.')}
            </p>}
            {Boolean(lessons?.length) && <table className={styles.table}>
                <thead><tr>
                    <th scope="col">{t('الدرس')}</th>
                    <th scope="col">{t('الموضوع')}</th>
                    <th scope="col">{t('المدة')}</th>
                    <th scope="col">{t('السعر')}</th>
                    <th scope="col">{t('الاعتماد')}</th>
                    <th scope="col">{t('الإجراء')}</th>
                </tr></thead>
                <tbody>{lessons.map((lesson) => <tr key={lesson.id}>
                    <td className={`${styles.identity} wrap-anywhere font-bold text-forest`}>{lesson.title}</td>
                    <td data-label={t('الموضوع')} className="wrap-anywhere">{lesson.topic?.name}</td>
                    <td data-label={t('المدة')}>{lesson.duration_minutes} {t('دقيقة')}</td>
                    <td data-label={t('السعر')}><bdi>{lesson.price_credits} {t('رصيد')}</bdi></td>
                    <td data-label={t('الاعتماد')}>
                        <span className={styles.badge} data-status={lesson.status}>{t(lessonStatusLabels[lesson.status])}</span>
                        {lesson.status === 'approved' && <span className="ms-2 text-xs text-muted">{t(lesson.is_active ? 'مفعّل' : 'متوقف')}</span>}
                    </td>
                    <td className={styles.actionCell}>
                        <button type="button" aria-label={`${t('تفاصيل')} ${lesson.title}`} className={styles.rowAction} onClick={() => select(lesson.id)}>
                            {t('التفاصيل')}
                        </button>
                    </td>
                </tr>)}</tbody>
            </table>}
            {meta && (meta.last_page > 1 || page > 1) && <nav className={styles.pagination} aria-label={t('صفحات الدروس')}>
                <span className="text-sm text-muted">{t('الصفحة')} {page} {t('من')} {meta.last_page}</span>
                <div className="flex gap-2">
                    <button type="button" className={styles.secondary} disabled={page <= 1}
                        onClick={() => changePage(Math.min(page - 1, meta.last_page))}><ChevronRight className="ltr:rotate-180" size={16} aria-hidden="true" /> {t('السابق')}</button>
                    <button type="button" className={styles.secondary} disabled={page >= meta.last_page}
                        onClick={() => changePage(page + 1)}>{t('التالي')} <ChevronLeft className="ltr:rotate-180" size={16} aria-hidden="true" /></button>
                </div>
            </nav>}
        </section>
        {selection && <TeacherLessonDialog key={selection} selection={selection} approvalStatus={teacher.approval_status}
            onClose={() => select(null)} onChanged={changed} />}
    </section>
}
