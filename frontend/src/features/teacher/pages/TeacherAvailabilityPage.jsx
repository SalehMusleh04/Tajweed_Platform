import { useLocale } from '../../../shared/i18n/locale'
import { useState } from 'react'
import { CalendarClock, CircleCheck, Pencil, Plus } from 'lucide-react'

import useRequest from '../../../shared/api/useRequest'
import styles from '../../../shared/styles/AdminDirectory.module.css'
import SectionStatus from '../../dashboard/components/SectionStatus'
import { getTeacherAvailability } from '../api/teacherAvailabilityApi'
import TeacherAvailabilityDialog from '../components/TeacherAvailabilityDialog'

const days = [
    [0, 'الأحد'], [1, 'الاثنين'], [2, 'الثلاثاء'], [3, 'الأربعاء'],
    [4, 'الخميس'], [5, 'الجمعة'], [6, 'السبت'],
]

export default function TeacherAvailabilityPage() {
    const { t } = useLocale()
    const request = useRequest(getTeacherAvailability)
    const [selection, setSelection] = useState(null)
    const [notice, setNotice] = useState('')

    function open(selection) {
        setNotice('')
        setSelection(selection)
    }

    return <section className={styles.page}>
        <header className="flex flex-wrap items-center justify-between gap-3">
            <div className={styles.heading}>
                <div className={styles.headingIcon}><CalendarClock size={26} aria-hidden="true" /></div>
                <div>
                    <h1 className="text-3xl font-extrabold text-forest">{t('أوقات التوفر')}</h1>
                    {request.data && <p className="mt-1 text-sm text-muted">
                        {t('توقيت حسابك')} <bdi>{request.data.meta.timezone}</bdi>
                    </p>}
                </div>
            </div>
            <button type="button" className={styles.primary} onClick={() => open({})}>
                <Plus size={17} aria-hidden="true" /> {t('إضافة فترة')}
            </button>
        </header>
        <p className="text-sm text-muted">{t('تتكرر الفترات كل أسبوع. تعديل التوفر يؤثر في المواعيد المتاحة للحجز مستقبلًا، وتبقى الحجوزات القائمة في مواعيدها.')}</p>
        {notice && <p role="status" className={styles.notice}><CircleCheck size={18} aria-hidden="true" />{notice}</p>}
        <SectionStatus request={request} loadingText={t('جارٍ تحميل جدول التوفر…')} errorText={t('تعذّر تحميل جدول التوفر.')} />
        {request.data && <div className="grid items-start gap-4 sm:grid-cols-2 xl:grid-cols-3">
            {days.map(([day, name]) => {
                const periods = request.data.data.filter((period) => period.day_of_week === day)
                return <section key={day} className="min-w-0 rounded-card border border-line bg-surface p-4" aria-label={t(name)}>
                    <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <h2 className="font-extrabold text-forest">{t(name)}</h2>
                        <button type="button" className={styles.secondary} aria-label={`${t('إضافة فترة ليوم')} ${t(name)}`}
                            onClick={() => open({ selectedDay: day })}><Plus size={16} aria-hidden="true" /> {t('إضافة')}</button>
                    </div>
                    {periods.length === 0 ? <p className="py-2 text-sm text-muted">{t('لا توجد فترات لهذا اليوم.')}</p> :
                        <ul className="grid gap-2">
                            {periods.map((period) => {
                                const time = `${period.start_time.slice(0, 5)} – ${period.end_time.slice(0, 5)}`
                                return <li key={period.id}
                                    className="flex flex-wrap items-center justify-between gap-2 rounded-control bg-ivory px-3 py-2 text-sm">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <bdi className="font-bold" dir="ltr">{time}</bdi>
                                        <span className={styles.badge} data-status={period.is_available ? 'approved' : undefined}>
                                            {t(period.is_available ? 'مفعّلة' : 'معطّلة')}
                                        </span>
                                    </div>
                                    <button type="button" className={styles.rowAction} onClick={() => open({ period })}
                                        aria-label={`${t('تعديل فترة')} ${t(name)} ${time}`}><Pencil size={15} aria-hidden="true" /> {t('تعديل')}</button>
                                </li>
                            })}
                        </ul>}
                </section>
            })}
        </div>}
        {selection && <TeacherAvailabilityDialog {...selection} days={days} onClose={() => setSelection(null)}
            onChanged={(message) => {
                setSelection(null)
                setNotice(message)
                request.refetch()
            }} />}
    </section>
}
