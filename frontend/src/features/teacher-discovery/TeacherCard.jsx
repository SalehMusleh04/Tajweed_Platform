import { useState } from 'react'
import { CheckCircle2, Star, UserRound } from 'lucide-react'
import { Link, useLocation } from 'react-router-dom'
import { useLocale } from '../../shared/i18n/locale'
import ContactTeacher from '../messaging/ContactTeacher'

export function TeacherAvatar({ teacher }) {
    const [failedUrl, setFailedUrl] = useState(null)
    const frame = 'grid size-16 shrink-0 place-items-center rounded-card bg-soft-surface object-cover sm:size-24'
    return teacher.avatar_url && failedUrl !== teacher.avatar_url
        ? <img src={teacher.avatar_url} alt="" width={96} height={96} className={frame} loading="lazy"
            onError={() => setFailedUrl(teacher.avatar_url)} />
        : <span className={frame}><UserRound size={30} aria-hidden="true" /></span>
}

export default function TeacherCard({ teacher, canMessage = false }) {
    const { t, locale } = useLocale()
    const location = useLocation()
    const curriculum = new URLSearchParams(location.search).get('curriculum_lesson_id')
    const number = new Intl.NumberFormat(locale)
    const credits = new Intl.NumberFormat(locale, { minimumFractionDigits: 2, maximumFractionDigits: 2 })
    return <article className="grid min-w-0 grid-cols-[auto_minmax(0,1fr)] items-start gap-x-3 gap-y-3 rounded-card border border-line bg-surface p-4 sm:grid-cols-[auto_minmax(0,1fr)_auto] sm:items-center sm:gap-5 sm:p-6">
        <TeacherAvatar teacher={teacher} />
        <div className="grid min-w-0 gap-1">
            <div className="flex flex-wrap items-baseline gap-x-2 gap-y-0.5">
                <h3 className="wrap-anywhere text-xl leading-tight font-extrabold"><bdi>{teacher.name}</bdi></h3>
                <span className="inline-flex items-center gap-1 text-xs font-bold">
                    <CheckCircle2 size={14} className="shrink-0" aria-hidden="true" />{t('معلّم معتمد')}
                </span>
            </div>
            <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted sm:text-sm">
                <p className="inline-flex items-center gap-1">
                    <Star size={14} className="shrink-0 text-forest" aria-hidden="true" />
                    {teacher.rating === null ? t('لا توجد تقييمات بعد') : <>
                        <bdi className="font-bold text-forest">{number.format(teacher.rating)} / {number.format(5)}</bdi>
                        <span>(<bdi>{number.format(teacher.reviews)}</bdi> {t('تقييم')})</span>
                    </>}
                </p>
                {teacher.experience !== null && <p>{t('سنوات الخبرة')} · <bdi>{number.format(teacher.experience)}</bdi></p>}
            </div>
            {teacher.bio && <p dir="auto" className="line-clamp-2 wrap-anywhere text-start text-sm leading-5 text-heading">{teacher.bio}</p>}
            {teacher.offers_trial && <span className="justify-self-start rounded-full bg-sand px-2 py-0.5 text-xs font-bold">
                {t('حصة تجريبية مجانية')}
            </span>}
        </div>
        <div className="col-span-full flex min-w-0 flex-wrap items-end justify-between gap-2 border-t border-line pt-3 sm:col-auto sm:grid sm:min-w-32 sm:justify-start sm:border-0 sm:pt-0">
            <div className="grid gap-0.5 text-xs text-muted">
                <p>{t('يبدأ من')}</p>
                <p className="flex flex-wrap items-baseline gap-x-1 text-forest">
                    <strong className="text-xl leading-none"><bdi>{credits.format(teacher.price)}</bdi></strong> {t('رصيد تعلّم')}
                </p>
                <p><bdi>{number.format(teacher.duration)}</bdi> {t('دقيقة')}</p>
            </div>
            <div className="flex flex-wrap gap-2"><ContactTeacher teacher={teacher} canMessage={canMessage} /><Link className="inline-flex min-h-11 items-center justify-center rounded-control bg-forest px-4 py-2 text-center text-sm font-bold text-white hover:bg-sidebar-active"
                to={'/teachers/' + teacher.id + (curriculum ? '?' + new URLSearchParams({ curriculum_lesson_id: curriculum }) : '')}
                state={{ from: location.pathname + location.search }}
                aria-label={t('عرض الملف') + ' · ' + teacher.name}>{t('عرض الملف')}</Link></div>
        </div>
    </article>
}
