import { useLocale } from '../../../shared/i18n/locale'
import { useState } from 'react'
import { CalendarDays, CircleCheck, Search } from 'lucide-react'
import { useSearchParams } from 'react-router-dom'

import useRequest from '../../../shared/api/useRequest'
import styles from '../../../shared/styles/AdminDirectory.module.css'
import { formatDirectoryDate, personName } from '../../../shared/utils/directoryLabels'
import { readFormValues } from '../../../shared/utils/formValues'
import SectionStatus from '../../dashboard/components/SectionStatus'
import { bookingStatuses, reportingTimezone } from '../../dashboard/utils/dashboardHelpers'
import { getTeacherBookings } from '../api/teacherBookingsApi'
import TeacherBookingDialog from '../components/TeacherBookingDialog'

const time = new Intl.DateTimeFormat('en-GB', { timeZone: reportingTimezone, hour: '2-digit', minute: '2-digit' })

export default function TeacherBookingsPage() {
    const { t, locale } = useLocale()
    const [params, setParams] = useSearchParams()
    const [selected, setSelected] = useState(null)
    const [notice, setNotice] = useState('')
    const search = (params.get('search') ?? '').trim().slice(0, 255)
    const status = bookingStatuses.find(({ key }) => key === params.get('status'))?.key ?? ''
    const date = /^\d{4}-\d{2}-\d{2}$/.test(params.get('date') ?? '') ? params.get('date') : ''
    const requestedPage = Number(params.get('page'))
    const page = Number.isSafeInteger(requestedPage) && requestedPage > 0 ? requestedPage : 1
    const query = new URLSearchParams({ page })
    for (const [key, value] of Object.entries({ search, status, date })) {
        if (value) query.set(key, value)
    }
    const request = useRequest(getTeacherBookings, query.toString())
    const records = request.data?.data
    const meta = request.data?.meta

    function filter(key, value) {
        setNotice('')
        setParams((previous) => {
            const next = new URLSearchParams(previous)
            if (key !== 'page') next.delete('page')
            if (value) next.set(key, value)
            else next.delete(key)
            return next
        })
    }

    function changed(message) {
        setSelected(null)
        setNotice(message)
        request.refetch()
    }

    return <section className={styles.page}>
        <div className={styles.heading}>
            <div className={styles.headingIcon}><CalendarDays size={26} aria-hidden="true" /></div>
            <h1 className="text-3xl font-extrabold text-forest">{t('حجوزاتي')}</h1>
        </div>
        <section className={styles.directory} aria-label={t('قائمة الحجوزات')} aria-busy={request.loading}>
            <div className={styles.directoryHead}>
                <h2 className="text-xl font-extrabold text-forest">{t('الحجوزات')}</h2>
                <div className="flex flex-wrap gap-2">
                    <form key={search} className={styles.search} onSubmit={(event) => {
                        event.preventDefault()
                        filter('search', readFormValues(event.currentTarget).search)
                    }}>
                        <Search size={16} aria-hidden="true" />
                        <input type="search" name="search" aria-label={t('بحث باسم الطالب أو الدرس')}
                            placeholder={t('اسم الطالب أو الدرس')} defaultValue={search} maxLength={255} />
                        <button type="submit" className={styles.secondary}>{t('بحث')}</button>
                    </form>
                    <select value={status} className={styles.select} aria-label={t('حالة الحجز')}
                        onChange={(event) => filter('status', event.target.value)}>
                        <option value="">{t('كل الحالات')}</option>
                        {bookingStatuses.map(({ key, label }) => <option key={key} value={key}>{t(label)}</option>)}
                    </select>
                    <input type="date" className={styles.select} aria-label={t('تاريخ الحجز')} value={date}
                        onChange={(event) => filter('date', event.target.value)} />
                    {(search || status || date) && <button className={styles.clear} type="button" onClick={() => {
                        setParams({})
                        setNotice('')
                    }}>{t('مسح الفلاتر')}</button>}
                </div>
            </div>
            {notice && <p role="status" className={styles.notice}><CircleCheck size={18} aria-hidden="true" />{notice}</p>}
            <SectionStatus request={request} loadingText={t('جارٍ تحميل الحجوزات…')} errorText={t('تعذّر تحميل الحجوزات.')} />
            {records?.length === 0 && <p className={styles.empty}>{t(search || status || date ? 'لا توجد حجوزات مطابقة.' : 'لا توجد حجوزات في هذه الصفحة.')}</p>}
            {!!records?.length && <table className={styles.table}>
                <thead><tr>
                    <th scope="col">{t('الدرس')}</th><th scope="col">{t('الطالب')}</th><th scope="col">{t('الموعد بتوقيت عمّان')}</th>
                    <th scope="col">{t('الحالة')}</th><th scope="col">{t('التفاصيل')}</th>
                </tr></thead>
                <tbody>{records.map((record) => <tr key={record.id}>
                    <td className={`${styles.identity} wrap-anywhere font-bold text-forest`}>{record.lesson}</td>
                    <td data-label={t('الطالب')} className="wrap-anywhere">{personName(record.student, 'غير متاح')}</td>
                    <td data-label={t('الموعد')}><bdi>{formatDirectoryDate(record.starts_at, locale)}</bdi> <bdi dir="ltr">{time.format(new Date(record.starts_at))}</bdi></td>
                    <td data-label={t('الحالة')}><span className={styles.badge} data-status={record.status}>
                        {t(bookingStatuses.find(({ key }) => key === record.status)?.label)}
                    </span></td>
                    <td className={styles.actionCell}><button className={styles.rowAction} type="button"
                        aria-label={`${t('تفاصيل حجز')} ${record.lesson}`} onClick={() => setSelected(record.id)}>{t('التفاصيل')}</button></td>
                </tr>)}</tbody>
            </table>}
            {meta && (meta.last_page > 1 || page > 1) && <nav className={styles.pagination} aria-label={t('صفحات الحجوزات')}>
                <span className="text-sm text-muted">{t('الصفحة')} {page} {t('من')} {meta.last_page}</span>
                <div className="flex gap-2">
                    <button type="button" className={styles.secondary} disabled={page <= 1}
                        onClick={() => filter('page', Math.min(page - 1, meta.last_page))}>{t('السابق')}</button>
                    <button type="button" className={styles.secondary} disabled={page >= meta.last_page}
                        onClick={() => filter('page', page + 1)}>{t('التالي')}</button>
                </div>
            </nav>}
        </section>
        {selected !== null && <TeacherBookingDialog id={selected} onClose={() => setSelected(null)} onChanged={changed} />}
    </section>
}
