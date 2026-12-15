import { useLocale } from '../../../shared/i18n/locale'
import { useState } from 'react'
import { Star } from 'lucide-react'
import { useSearchParams } from 'react-router-dom'

import useRequest from '../../../shared/api/useRequest'
import ModalDialog from '../../../shared/components/ModalDialog'
import styles from '../../../shared/styles/AdminDirectory.module.css'
import { formatDirectoryDate, personName } from '../../../shared/utils/directoryLabels'
import SectionStatus from '../../dashboard/components/SectionStatus'
import { getTeacherReviews } from '../api/teacherReviewsApi'

const sorts = {
    newest: 'الأحدث', oldest: 'الأقدم', highest: 'الأعلى تقييمًا', lowest: 'الأقل تقييمًا',
}
const ratings = [5, 4, 3, 2, 1]

function Rating({ value }) {
    const { t } = useLocale()
    return <span className="inline-flex items-center gap-1.5 font-bold text-forest" aria-label={`${value} ${t('من')} 5`}>
        <Star size={16} className="fill-sand text-forest" aria-hidden="true" />
        <bdi>{value} / 5</bdi>
    </span>
}

function ReviewSummary({ summary }) {
    const { t } = useLocale()
    return <section className="grid items-start gap-5 rounded-card border border-line bg-surface p-5 lg:grid-cols-2" aria-label={t('ملخص التقييمات')}>
        <dl className="grid grid-cols-2 gap-4 rounded-control bg-ivory p-4">
            <div>
                <dt className="text-sm text-muted">{t('إجمالي التقييمات')}</dt>
                <dd className="mt-1 text-2xl font-extrabold text-forest">{summary.total}</dd>
            </div>
            <div>
                <dt className="text-sm text-muted">{t('المتوسط')}</dt>
                <dd className="mt-1 text-2xl font-extrabold text-forest">
                    {summary.average === null ? '—' : <bdi>{summary.average} / 5</bdi>}
                </dd>
            </div>
        </dl>
        <div className="grid gap-2">
            <h2 className="font-bold text-forest">{t('توزيع النجوم')}</h2>
            <ul className="grid gap-2">
                {[...summary.distribution].reverse().map(({ rating, count }) => (
                    <li key={rating} className="grid grid-cols-[2rem_minmax(0,1fr)_2.5rem] items-center gap-2 text-sm">
                        <span className="flex items-center gap-1" aria-label={`${rating} ${t('من')} 5`}>
                            {rating} <Star size={14} className="fill-sand text-forest" aria-hidden="true" />
                        </span>
                        <div aria-hidden="true" className="h-2 overflow-hidden rounded-full bg-soft-surface">
                            <div className="h-full rounded-full bg-forest" style={{ width: `${summary.total ? count / summary.total * 100 : 0}%` }} />
                        </div>
                        <bdi className="text-end font-bold">{count}</bdi>
                    </li>
                ))}
            </ul>
        </div>
    </section>
}

export default function TeacherReviewsPage() {
    const { t, locale } = useLocale()
    const [params, setParams] = useSearchParams()
    const [selected, setSelected] = useState(null)
    const rating = ratings.find((value) => String(value) === params.get('rating')) ?? ''
    const sortValue = params.get('sort')
    const sort = Object.hasOwn(sorts, sortValue) ? sortValue : 'newest'
    const pageValue = Number(params.get('page'))
    const page = Number.isSafeInteger(pageValue) && pageValue > 0 ? pageValue : 1
    const query = new URLSearchParams({ page, sort })
    if (rating) query.set('rating', rating)
    const request = useRequest(getTeacherReviews, query.toString())
    const result = request.data

    function change(key, value) {
        setParams((current) => {
            const next = new URLSearchParams(current)
            if (key !== 'page') next.delete('page')
            if (value) next.set(key, value)
            else next.delete(key)
            return next
        })
    }

    return <section className={styles.page}>
        <div className={styles.heading}>
            <div className={styles.headingIcon}><Star size={25} aria-hidden="true" /></div>
            <h1 className="text-3xl font-extrabold text-forest">{t('تقييماتي')}</h1>
        </div>
        {result && <ReviewSummary summary={result.summary} />}
        <section className={styles.directory} aria-label={t('قائمة التقييمات')} aria-busy={request.loading}>
            <div className={styles.directoryHead}>
                <h2 className="text-xl font-extrabold text-forest">{t('التقييمات')}</h2>
                <div className="flex flex-wrap gap-2">
                    <select value={rating} onChange={(event) => change('rating', event.target.value)}
                        aria-label={t('عدد النجوم')} className={styles.select}>
                        <option value="">{t('كل التقييمات')}</option>
                        {ratings.map((value) => <option key={value} value={value}>{value} {t('من')} 5</option>)}
                    </select>
                    <select value={sort} onChange={(event) => change('sort', event.target.value)}
                        aria-label={t('ترتيب التقييمات')} className={styles.select}>
                        {Object.entries(sorts).map(([value, label]) => <option key={value} value={value}>{t(label)}</option>)}
                    </select>
                    {rating && <button type="button" className={styles.clear} onClick={() => change('rating', '')}>{t('مسح الفلتر')}</button>}
                </div>
            </div>
            <SectionStatus request={request} loadingText={t('جارٍ تحميل التقييمات…')} errorText={t('تعذّر تحميل التقييمات.')} />
            {result?.data.length === 0 && <p className={styles.empty}>
                {t(result.summary.total === 0 ? 'لا توجد تقييمات بعد.' : 'لا توجد تقييمات في هذه الصفحة.')}
            </p>}
            {!!result?.data.length && <table className={styles.table}>
                <thead><tr>
                    <th scope="col">{t('الدرس')}</th><th scope="col">{t('المقيّم')}</th><th scope="col">{t('التقييم')}</th>
                    <th scope="col">{t('التاريخ')}</th><th scope="col">{t('التفاصيل')}</th>
                </tr></thead>
                <tbody>{result.data.map((review) => <tr key={review.id}>
                    <td className={`${styles.identity} wrap-anywhere font-bold text-forest`}>{review.lesson ?? '—'}</td>
                    <td data-label={t('المقيّم')} className="wrap-anywhere">{personName(review.reviewer, 'غير متاح')}</td>
                    <td data-label={t('التقييم')}><Rating value={review.rating} /></td>
                    <td data-label={t('التاريخ')}>{formatDirectoryDate(review.created_at, locale)}</td>
                    <td className={styles.actionCell}><button type="button" className={styles.rowAction}
                        aria-label={`${t('تفاصيل تقييم')} ${review.lesson ?? 'الدرس'}`} onClick={() => setSelected(review)}>
                        {t('التفاصيل')}
                    </button></td>
                </tr>)}</tbody>
            </table>}
            {result && (result.meta.last_page > 1 || page > 1) && <nav className={styles.pagination} aria-label={t('صفحات التقييمات')}>
                <span className="text-sm text-muted">{t('الصفحة')} {page} {t('من')} {result.meta.last_page}</span>
                <div className="flex gap-2">
                    <button type="button" className={styles.secondary} disabled={page <= 1}
                        onClick={() => change('page', Math.min(page - 1, result.meta.last_page))}>{t('السابق')}</button>
                    <button type="button" className={styles.secondary} disabled={page >= result.meta.last_page}
                        onClick={() => change('page', page + 1)}>{t('التالي')}</button>
                </div>
            </nav>}
        </section>
        {selected && <ModalDialog compact title={selected.lesson ?? 'تفاصيل التقييم'} onClose={() => setSelected(null)}>
            <dl className={styles.detailsGrid}>
                <div><dt>{t('المقيّم')}</dt><dd>{personName(selected.reviewer, 'غير متاح')}</dd></div>
                <div><dt>{t('التقييم')}</dt><dd><Rating value={selected.rating} /></dd></div>
                <div><dt>{t('التاريخ')}</dt><dd>{formatDirectoryDate(selected.created_at, locale)}</dd></div>
            </dl>
            <section className={styles.detailsText}>
                <h3>{t('التعليق')}</h3>
                <p dir="auto">{selected.comment?.trim() || t('بدون تعليق.')}</p>
            </section>
        </ModalDialog>}
    </section>
}
