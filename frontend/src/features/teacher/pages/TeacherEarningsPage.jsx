import { useLocale } from '../../../shared/i18n/locale'
import { useState } from 'react'
import { Wallet } from 'lucide-react'
import { useSearchParams } from 'react-router-dom'

import useRequest from '../../../shared/api/useRequest'
import FormFeedback from '../../../shared/components/FormFeedback'
import ModalDialog from '../../../shared/components/ModalDialog'
import styles from '../../../shared/styles/AdminDirectory.module.css'
import { formatDirectoryDate } from '../../../shared/utils/directoryLabels'
import { readFormValues } from '../../../shared/utils/formValues'
import SectionStatus from '../../dashboard/components/SectionStatus'
import { bookingStatuses, formatCurrency, formatMonth, reportingTimezone } from '../../dashboard/utils/dashboardHelpers'
import { getTeacherFinancial } from '../api/teacherApi'
import { getTeacherBookingEarnings, getTeacherEarnings } from '../api/teacherEarningsApi'
import TeacherEarningsChart from '../components/TeacherEarningsChart'

const time = new Intl.DateTimeFormat('en-GB', { timeZone: reportingTimezone, hour: '2-digit', minute: '2-digit' })
const percent = new Intl.NumberFormat('en', { style: 'percent' })
const labels = [
    ['revenue', 'إيراد الحجز'], ['teacher_earnings', 'حصة المعلّم'], ['platform_earnings', 'عمولة المنصّة'],
]

function Amount({ value }) {
    const { t } = useLocale()
    return value == null ? '—' : <><bdi>{formatCurrency(value)}</bdi> {t('د.أ')}</>
}

function EarningsSummary({ data }) {
    const { t, locale } = useLocale()
    const metrics = [
        ['إجمالي المستحقات المحتسبة', data.total_teacher_earnings, !data.is_complete],
        [`${t('مستحقات')} ${formatMonth(data.current_month.month, locale)}`, data.current_month.teacher_earnings, !data.current_month.is_complete],
        ['إيراد الحجوزات المؤهلة', data.total_revenue, !data.is_complete],
        ['عمولة المنصّة', data.total_platform_earnings, !data.is_complete],
    ]
    return <>
        {!data.is_complete && <p role="status" className="rounded-control border border-warning/30 bg-surface p-3 text-sm text-warning">
            الإجمالي جزئي. تعذّر تسعير بعض الحجوزات.
        </p>}
        <dl className="grid gap-5 sm:grid-cols-2 xl:grid-cols-4 sm:[&>div]:row-span-2 sm:[&>div]:grid-rows-subgrid">
            {metrics.map(([label, value, partial]) => <div key={label} className="grid min-w-0 content-start gap-2 rounded-card border border-line bg-surface p-5">
                <dt className="text-sm font-bold text-muted">{t(label)}</dt>
                <dd className="wrap-anywhere text-2xl font-extrabold text-forest">
                    <Amount value={value} />
                    {partial && <span className="mt-1 block text-xs font-medium text-warning">{t('مبلغ جزئي')}</span>}
                </dd>
            </div>)}
        </dl>
    </>
}

function Distribution({ data }) {
    const { t } = useLocale()
    return <section className="grid gap-3 rounded-card border border-line bg-surface p-5">
        <h2 className="text-xl font-bold">{t('توزيع الإيراد')}</h2>
        <div className="flex h-2.5 overflow-hidden rounded-full bg-sand" aria-hidden="true">
            <span className="bg-forest" style={{ width: percent.format(data.teacher_rate) }} />
        </div>
        <dl className="grid gap-3 text-sm">
            <div className="flex flex-wrap justify-between gap-2">
                <dt>{t('حصة المعلّم')} <bdi>{percent.format(data.teacher_rate)}</bdi></dt>
                <dd className="font-bold"><Amount value={data.total_teacher_earnings} /></dd>
            </div>
            <div className="flex flex-wrap justify-between gap-2">
                <dt>{t('عمولة المنصّة')} <bdi>{percent.format(data.platform_rate)}</bdi></dt>
                <dd className="font-bold"><Amount value={data.total_platform_earnings} /></dd>
            </div>
        </dl>
    </section>
}

export default function TeacherEarningsPage() {
    const { t, locale } = useLocale()
    const [params, setParams] = useSearchParams()
    const [period, setPeriod] = useState(12)
    const [selected, setSelected] = useState(null)
    const [dateError, setDateError] = useState('')
    const summary = useRequest(getTeacherEarnings)
    const chart = useRequest(getTeacherFinancial, period)
    const pageValue = Number(params.get('page'))
    const page = Number.isSafeInteger(pageValue) && pageValue > 0 ? pageValue : 1
    const query = new URLSearchParams({ page })
    const from = params.get('date_from') ?? ''
    const to = params.get('date_to') ?? ''
    if (from) query.set('date_from', from)
    if (to) query.set('date_to', to)
    const request = useRequest(getTeacherBookingEarnings, query.toString())
    const meta = request.data?.meta
    const invalidDates = request.error?.response?.status === 422

    function filter(event) {
        event.preventDefault()
        const { date_from, date_to } = readFormValues(event.currentTarget)
        if (date_from && date_to && date_from > date_to) {
            setDateError('تاريخ النهاية يسبق البداية.')
            return
        }
        setDateError('')
        setParams(Object.fromEntries(Object.entries({ date_from, date_to }).filter(([, value]) => value)))
    }

    function goToPage(next) {
        const updated = new URLSearchParams(params)
        updated.set('page', next)
        setParams(updated)
    }

    return <section className={styles.page}>
        <div className={styles.heading}>
            <div className={styles.headingIcon}><Wallet size={26} aria-hidden="true" /></div>
            <div>
                <h1 className="text-3xl font-extrabold text-forest">{t('مستحقاتي')}</h1>
                <p className="mt-1 text-sm text-muted">{t('مبالغ محتسبة من الحجوزات. التحويلات تُدار خارج المنصّة.')}</p>
            </div>
        </div>
        <SectionStatus request={summary} loadingText={t('جارٍ تحميل ملخص المستحقات…')} errorText={t('تعذّر تحميل ملخص المستحقات.')} />
        {summary.data && <EarningsSummary data={summary.data} />}
        <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]">
            <TeacherEarningsChart reporting={chart} period={period} setPeriod={setPeriod} />
            {summary.data && <Distribution data={summary.data} />}
        </div>

        <section className={styles.directory} aria-label={t('تفاصيل مستحقات الحجوزات')} aria-busy={request.loading}>
            <div className={styles.directoryHead}>
                <h2 className="text-xl font-extrabold text-forest">{t('مستحقات الحجوزات')}</h2>
                <form key={`${from}:${to}`} onSubmit={filter} onChange={() => setDateError('')} className="flex flex-wrap items-end gap-2">
                    <label className="grid gap-1 text-sm font-bold">{t('من تاريخ')}
                        <input className={styles.select} type="date" name="date_from" defaultValue={from} />
                    </label>
                    <label className="grid gap-1 text-sm font-bold">{t('إلى تاريخ')}
                        <input className={styles.select} type="date" name="date_to" defaultValue={to}
                            aria-invalid={dateError ? true : undefined} />
                    </label>
                    <button type="submit" className={styles.secondary}>{t('تصفية')}</button>
                    {(from || to) && <button type="button" className={styles.clear} onClick={() => {
                        setDateError('')
                        setParams({})
                    }}>{t('مسح التاريخ')}</button>}
                </form>
            </div>
            <FormFeedback message={dateError || (invalidDates ? 'تحقّق من تواريخ الفلتر.' : '')} />
            {!invalidDates && <SectionStatus request={request} loadingText={t('جارٍ تحميل الحجوزات…')} errorText={t('تعذّر تحميل الحجوزات.')} />}
            {request.data?.data.length === 0 && <p className={styles.empty}>{t('لا توجد حجوزات مؤهلة في هذه الصفحة.')}</p>}
            {!!request.data?.data.length && <table className={styles.table}>
                <thead><tr>
                    <th scope="col">{t('الدرس')}</th><th scope="col">{t('الموعد بتوقيت عمّان')}</th><th scope="col">{t('حصة المعلّم')}</th><th scope="col">{t('التفاصيل')}</th>
                </tr></thead>
                <tbody>{request.data.data.map((booking) => <tr key={booking.id}>
                    <td className={`${styles.identity} wrap-anywhere font-bold text-forest`}>{booking.lesson}</td>
                    <td data-label={t('الموعد')}><bdi>{formatDirectoryDate(booking.starts_at, locale)}</bdi> <bdi dir="ltr">{time.format(new Date(booking.starts_at))}</bdi></td>
                    <td data-label={t('حصة المعلّم')}>{booking.amounts ? <Amount value={booking.amounts.teacher_earnings} />
                        : <span className="text-warning">{t('تعذّر التسعير')}</span>}</td>
                    <td className={styles.actionCell}><button type="button" className={styles.rowAction}
                        aria-label={`${t('تفاصيل مستحقات')} ${booking.lesson}`} onClick={() => setSelected(booking)}>{t('التفاصيل')}</button></td>
                </tr>)}</tbody>
            </table>}
            {meta && (meta.last_page > 1 || page > 1) && <nav className={styles.pagination} aria-label={t('صفحات المستحقات')}>
                <span className="text-sm text-muted">{t('الصفحة')} {page} {t('من')} {meta.last_page}</span>
                <div className="flex gap-2">
                    <button type="button" className={styles.secondary} disabled={page <= 1}
                        onClick={() => goToPage(Math.min(page - 1, meta.last_page))}>{t('السابق')}</button>
                    <button type="button" className={styles.secondary} disabled={page >= meta.last_page}
                        onClick={() => goToPage(page + 1)}>{t('التالي')}</button>
                </div>
            </nav>}
        </section>
        {selected && <ModalDialog compact title={selected.lesson ?? 'مستحقات الحجز'}
            subtitle={formatDirectoryDate(selected.starts_at, locale)} onClose={() => setSelected(null)}>
            <p className="text-sm font-bold text-forest">
                {t(bookingStatuses.find(({ key }) => key === selected.status)?.label)}
            </p>
            {selected.amounts ? <dl className={styles.detailsGrid}>
                {labels.map(([key, label]) => <div key={key}><dt>{t(label)}</dt><dd><Amount value={selected.amounts[key]} /></dd></div>)}
            </dl> : <p role="status" className="text-sm text-warning">{t('تعذّر تسعير هذا الحجز.')}</p>}
        </ModalDialog>}
    </section>
}
