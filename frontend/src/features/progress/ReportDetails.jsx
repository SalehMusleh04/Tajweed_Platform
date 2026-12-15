import { useLocale } from '../../shared/i18n/locale'
import { understanding, mastery } from './progressApi'

export default function ReportDetails({ report }) {
    const { t } = useLocale()
    return <div className="grid gap-2 text-sm">
        <p>{t(understanding[report.understanding_level])} · {t(mastery[report.mastery_status])}</p>
        {report.teacher_notes && <p className="whitespace-pre-wrap wrap-anywhere">{report.teacher_notes}</p>}
        {report.recommendations && <div className="grid gap-1">
            <strong>{t('التوصيات')}</strong>
            <p className="whitespace-pre-wrap wrap-anywhere">{report.recommendations}</p>
        </div>}
    </div>
}
