import { useLocale } from '../../../shared/i18n/locale'
import { useState } from 'react'
import { Search, UserRound, UsersRound } from 'lucide-react'
import { useSearchParams } from 'react-router-dom'

import useRequest from '../../../shared/api/useRequest'
import styles from '../../../shared/styles/AdminDirectory.module.css'
import { personName } from '../../../shared/utils/directoryLabels'
import { readFormValues } from '../../../shared/utils/formValues'
import SectionStatus from '../../dashboard/components/SectionStatus'
import { getTeacherStudents } from '../api/teacherStudentsApi'
import TeacherStudentDialog, { FormatStudentBookingDate } from '../components/TeacherStudentDialog'

export default function TeacherStudentsPage() {
    const { t } = useLocale()
    const [params, setParams] = useSearchParams()
    const [selected, setSelected] = useState(null)
    const pageValue = Number(params.get('page'))
    const page = Number.isSafeInteger(pageValue) && pageValue > 0 ? pageValue : 1
    const search = (params.get('search') ?? '').trim().slice(0, 100)
    const query = new URLSearchParams({ page })
    if (search) query.set('search', search)
    const request = useRequest(getTeacherStudents, query.toString())
    const meta = request.data?.meta

    function goToPage(page) {
        setParams(search ? { search, page } : { page })
    }

    return <section className={styles.page}>
        <div className={styles.heading}>
            <div className={styles.headingIcon}><UsersRound size={26} aria-hidden="true" /></div>
            <h1 className="text-3xl font-extrabold text-forest">{t('طلابي')}</h1>
        </div>
        <section className={styles.directory} aria-label={t('قائمة الطلاب')} aria-busy={request.loading}>
            <div className={styles.directoryHead}>
                <h2 className="text-xl font-extrabold text-forest">{t('الطلاب')}</h2>
                <form className={styles.search} key={search} onSubmit={(event) => {
                    event.preventDefault()
                    const { search } = readFormValues(event.currentTarget)
                    setParams(search ? { search } : {})
                }}>
                    <Search size={16} aria-hidden="true" />
                    <input name="search" type="search" aria-label={t('بحث باسم الطالب')} placeholder={t('اسم الطالب')}
                        defaultValue={search} maxLength={100} />
                    <button className={styles.secondary} type="submit">{t('بحث')}</button>
                </form>
                {search && <button className={styles.clear} type="button" onClick={() => setParams({})}>{t('مسح البحث')}</button>}
            </div>
            <SectionStatus request={request} loadingText={t('جارٍ تحميل الطلاب…')} errorText={t('تعذّر تحميل الطلاب.')} />
            {request.data?.data.length === 0 && <p className={styles.empty}>{t('لا يوجد طلاب في هذه الصفحة.')}</p>}
            {!!request.data?.data.length && <table className={styles.table}>
                <thead><tr>
                    <th scope="col">{t('الطالب')}</th><th scope="col">{t('الدروس المكتملة')}</th><th scope="col">{t('آخر درس')}</th>
                    <th scope="col">{t('الحجز القادم')}</th><th scope="col">{t('السجل')}</th>
                </tr></thead>
                <tbody>{request.data.data.map((student) => {
                    const name = personName(student, 'الطالب')
                    return <tr key={student.id}>
                        <td className={styles.identity}>
                            <div className={styles.person}>
                                <span className={styles.avatar} aria-hidden="true">
                                    {student.profile_image
                                        ? <img src={student.profile_image} alt="" loading="lazy" referrerPolicy="no-referrer" className="size-full rounded-full object-cover" />
                                        : <UserRound size={18} />}
                                </span>
                                <strong className="wrap-anywhere">{name}</strong>
                            </div>
                        </td>
                        <td data-label={t('الدروس المكتملة')}>{student.completed_count}</td>
                        <td data-label={t('آخر درس')}><FormatStudentBookingDate value={student.last_lesson_at} /></td>
                        <td data-label={t('الحجز القادم')}><FormatStudentBookingDate value={student.upcoming_booking_at} /></td>
                        <td className={styles.actionCell}><button className={styles.rowAction} type="button"
                            aria-label={`${t('سجل')} ${name}`} onClick={() => setSelected(student)}>{t('عرض السجل')}</button></td>
                    </tr>
                })}</tbody>
            </table>}
            {meta && (meta.last_page > 1 || page > 1) && <nav className={styles.pagination} aria-label={t('صفحات الطلاب')}>
                <span className="text-sm text-muted">{page} / {meta.last_page}</span>
                <div className="flex gap-2">
                    <button className={styles.secondary} type="button" disabled={page <= 1}
                        onClick={() => goToPage(Math.min(page - 1, meta.last_page))}>{t('السابق')}</button>
                    <button className={styles.secondary} type="button" disabled={page >= meta.last_page}
                        onClick={() => goToPage(page + 1)}>{t('التالي')}</button>
                </div>
            </nav>}
        </section>
        {selected && <TeacherStudentDialog key={selected.id} student={selected} onClose={() => setSelected(null)} />}
    </section>
}
