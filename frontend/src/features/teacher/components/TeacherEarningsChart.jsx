import { useLocale } from '../../../shared/i18n/locale'
import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'

import SectionStatus from '../../dashboard/components/SectionStatus'
import { formatCurrency, formatMonth } from '../../dashboard/utils/dashboardHelpers'

export default function TeacherEarningsChart({ reporting, period, setPeriod }) {
    const { t, locale } = useLocale()
    const data = reporting.data
    const series = data?.months.map((row) => ({
        month: formatMonth(row.month, locale),
        earnings: Number(row.teacher_earnings),
    }))

    return <section className="min-w-0 rounded-card border border-line bg-surface p-5">
        <div className="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 className="text-xl font-bold">{t('المستحقات الشهرية')}</h2>
                {data && <p className="mt-2 text-3xl font-extrabold text-forest">
                    <bdi>{formatCurrency(data.total_teacher_earnings)}</bdi> {t('د.أ')}
                </p>}
            </div>
            <select value={period} onChange={(event) => setPeriod(Number(event.target.value))}
                aria-label={t('فترة المستحقات')} className="min-h-11 rounded-control border border-line bg-surface px-3 py-2 text-sm text-muted">
                <option value={12}>{t('آخر 12 شهرًا')}</option>
                <option value={6}>{t('آخر 6 أشهر')}</option>
                <option value={3}>{t('آخر 3 أشهر')}</option>
            </select>
        </div>
        <SectionStatus request={reporting} loadingText={t('جارٍ تحميل المستحقات…')} errorText={t('تعذّر تحميل المستحقات الشهرية.')} />
        {data?.is_complete === false && <p role="status" className="mt-3 text-sm text-warning">
            إجمالي الفترة جزئي. تعذّر تسعير بعض الحجوزات المؤهلة.
        </p>}
        {series && (series.some((row) => row.earnings > 0) ? (
            <div dir="ltr" className="mt-4 h-[210px] w-full">
                <ResponsiveContainer width="100%" height="100%">
                    <BarChart data={series}>
                        <CartesianGrid strokeDasharray="3 4" vertical={false} stroke="var(--color-line)" />
                        <XAxis dataKey="month" axisLine={false} tickLine={false} tick={{ fontSize: 11 }} />
                        <YAxis width={40} axisLine={false} tickLine={false} tick={{ fontSize: 11 }} />
                        <Tooltip formatter={(value) => `${formatCurrency(value)} ${t('د.أ')}`} />
                        <Bar dataKey="earnings" name={t('مستحقات المعلّم')} fill="var(--color-forest)"
                            radius={[4, 4, 0, 0]} maxBarSize={24} isAnimationActive={false} />
                    </BarChart>
                </ResponsiveContainer>
            </div>
        ) : <p className="mt-3 text-sm text-muted">لا توجد مستحقات محسوبة لهذه الفترة.</p>)}
    </section>
}
