import { useLocale } from '../../shared/i18n/locale'

export default function ProgressBar({ item, label, variant = 'standard', showLabel = false }) {
    const { t, locale } = useLocale()
    const { total, assessed, percentage } = item
    const mastered = item.mastered ?? item.completed
    const unassessed = assessed === 0 || item.lessons?.every(lesson => lesson.status === 'not_started')
    const unavailable = !total || unassessed || percentage == null
    const count = new Intl.NumberFormat(locale)
    const percent = new Intl.NumberFormat(locale, { style: 'percent', maximumFractionDigits: 1 })

    return <div className="learning-meter" data-variant={variant}>
        <div className="flex flex-wrap items-center justify-between gap-2 font-bold">
            <span className="wrap-anywhere">{showLabel ? t(label) : t('عناوين أتقنتها')}</span>
            {!unavailable && <bdi className="text-base text-forest">{percent.format(percentage / 100)}</bdi>}
        </div>
        {unavailable ? <p className="text-muted">
            {t(total ? 'لا يوجد تقييم مسجّل.' : 'لا توجد عناوين منهج متاحة هنا.')}
        </p> : <>
            <div className="meter-track" role="progressbar" aria-label={showLabel ? t(label) : label}
                aria-valuemin={0} aria-valuemax={100} aria-valuenow={percentage}>
                <div style={{ width: percentage + '%' }} />
            </div>
            <p className="text-muted">{showLabel && t('عناوين أتقنتها')}{' '}
                <bdi>{count.format(mastered)} / {count.format(total)}</bdi>
            </p>
        </>}
    </div>
}
