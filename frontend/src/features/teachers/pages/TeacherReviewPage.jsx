import { useLocale } from '../../../shared/i18n/locale'
import { useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { ChevronLeft, ChevronRight, CircleCheck, Clock3, GraduationCap, Search, UserRound, XCircle } from 'lucide-react'

import useRequest from '../../../shared/api/useRequest'
import { announceTeacherReviewChange, teacherReviewChannel } from '../../../shared/api/teacherReviewUpdates'
import { getTeachers } from '../api/teachersApi'
import TeacherDetails from '../components/TeacherDetails'
import styles from '../../../shared/styles/AdminDirectory.module.css'
import { approvalLabels } from '../teacherLabels'
import { accountLabels, formatDirectoryDate, personName } from '../../../shared/utils/directoryLabels'

const metrics = [
    { key: 'total', label: 'إجمالي الملفات', icon: GraduationCap },
    { key: 'pending', label: 'بانتظار المراجعة', icon: Clock3 },
    { key: 'approved', label: 'معتمدون', icon: CircleCheck },
    { key: 'rejected', label: 'مرفوضون', icon: XCircle },
]

function readFilter(params, key, labels) {
    const value = params.get(key)
    return Object.hasOwn(labels, value) ? value : ''
}

function TeacherRow({ teacher, onSelect }) {
    const { t, locale } = useLocale()
    const user = teacher.user
    const name = personName(user, 'معلّم')
    const initials = [user?.first_name, user?.last_name].map((part) => part?.trim().at(0)).filter(Boolean).join('')

    return (
        <tr>
            <td className={styles.identity}>
                <div className={styles.person}>
                    <span className={styles.avatar} aria-hidden="true">{initials || <UserRound size={19} />}</span>
                    <div className="min-w-0">
                        <div className="wrap-anywhere font-extrabold text-heading">{name}</div>
                        {user?.email && <bdi className="wrap-anywhere text-xs text-muted">{user.email}</bdi>}
                    </div>
                </div>
            </td>
            <td data-label={t('الاعتماد')}><span className={styles.badge} data-status={teacher.approval_status}>
                {t(approvalLabels[teacher.approval_status] ?? 'غير متاحة')}</span></td>
            <td data-label={t('الحساب')}><span className={styles.accountStatus} data-status={user?.status}>
                {t(accountLabels[user?.status] ?? 'غير متاحة')}</span></td>
            <td data-label={t('الخبرة')}>{teacher.experience_years == null ? '—' : `${teacher.experience_years} ${t('سنة')}`}</td>
            <td data-label={t('إنشاء الملف')}>{formatDirectoryDate(teacher.created_at, locale)}</td>
            <td className={styles.actionCell}>
                <button type="button" className={styles.rowAction} aria-label={`${t('فتح ملف')} ${name}`} onClick={() => onSelect(teacher.id)}>
                    {t('التفاصيل')}
                </button>
            </td>
        </tr>
    )
}

export default function TeacherReviewPage() {
    const { t } = useLocale()
    const [params, setParams] = useSearchParams()
    const approval = readFilter(params, 'approval_status', approvalLabels)
    const status = readFilter(params, 'status', accountLabels)
    const search = (params.get('search') ?? '').trim().slice(0, 100)
    const rawPage = Number(params.get('page'))
    const page = Number.isSafeInteger(rawPage) && rawPage > 0 ? rawPage : 1
    const query = new URLSearchParams({ page: String(page) })
    if (approval) query.set('approval_status', approval)
    if (status) query.set('status', status)
    if (search) query.set('search', search)

    const request = useRequest(getTeachers, query.toString(), { refreshInterval: 5000, channel: teacherReviewChannel })
    const list = request.data
    const [lastSummary, setLastSummary] = useState(null)
    const [selected, setSelected] = useState(null)
    const [notice, setNotice] = useState('')
    const summary = list?.summary ?? lastSummary

    function rememberSummary() {
        if (list) setLastSummary(list.summary)
    }

    function changeFilters(values) {
        rememberSummary()
        setNotice('')
        setParams((previous) => {
            const next = new URLSearchParams(previous)
            if (!Object.hasOwn(values, 'page')) next.delete('page')
            for (const [key, value] of Object.entries(values)) {
                if (value) next.set(key, value)
                else next.delete(key)
            }
            return next
        })
    }

    function reviewed(decision) {
        announceTeacherReviewChange()
        setSelected(null)
        rememberSummary()
        const removedFromFilter = approval === 'pending'
        if (removedFromFilter && page > 1 && list?.data.length === 1) changeFilters({ page: page - 1 })
        else request.refetch()
        setNotice(decision === 'approve' ? 'تم اعتماد المعلّم.' : 'تم رفض الطلب، ويمكن للمعلّم مراجعة السبب من حسابه.')
    }

    return (
        <section className={styles.page}>
            <header className={styles.heading}>
                <div className={styles.headingIcon}><GraduationCap size={26} strokeWidth={1.7} aria-hidden="true" /></div>
                <div>
                    <h1 className="text-3xl font-extrabold text-forest">{t('المعلّمون')}</h1>
                    <p className="mt-1 text-sm text-muted">{t('ملفات المعلّمين وحالة الاعتماد ومراجعة المؤهلات.')}</p>
                </div>
            </header>

            <div className={styles.metrics} role="group" aria-label={t('تصفية المعلّمين حسب الاعتماد')}>
                {metrics.map(({ key, label, icon: Icon }) => (
                    <button key={key} type="button" className={styles.metric} data-tone={key}
                        aria-pressed={approval === (key === 'total' ? '' : key)}
                        onClick={() => changeFilters({ approval_status: key === 'total' ? '' : key })}>
                        <span className={styles.metricIcon}><Icon size={20} aria-hidden="true" /></span>
                        <span className="grid gap-1">
                            <span className="text-xs font-bold">{t(label)}</span>
                            <strong className="text-2xl leading-none">{summary?.[key] ?? '—'}</strong>
                        </span>
                    </button>
                ))}
            </div>

            <section className={styles.directory} aria-labelledby="teacher-directory-title" aria-busy={request.loading}>
                <div className={styles.directoryHead}>
                    <div className="flex flex-wrap items-center gap-3">
                        <h2 id="teacher-directory-title" className="text-xl font-extrabold text-forest">{t('قائمة المعلّمين')}</h2>
                        {list && <span className="rounded-full bg-soft-surface px-3 py-1 text-xs font-bold text-forest">
                            {list.pagination.total} {t('نتيجة')}
                        </span>}
                    </div>
                    <form key={search} className={styles.filters} onSubmit={(event) => {
                        event.preventDefault()
                        changeFilters({ search: new FormData(event.currentTarget).get('search').trim() })
                    }}>
                        <div className={styles.search}>
                            <Search size={18} aria-hidden="true" />
                            <input type="search" aria-label={t('البحث عن معلّم')} placeholder={t('ابحث بالاسم أو البريد')}
                                name="search" maxLength={100} defaultValue={search} />
                            <button type="submit" className={styles.secondary}>{t('بحث')}</button>
                        </div>
                        <select aria-label={t('حالة الاعتماد')} className={styles.select} value={approval}
                            onChange={(event) => changeFilters({ approval_status: event.target.value })}>
                            <option value="">{t('جميع حالات الاعتماد')}</option>
                            {Object.entries(approvalLabels).map(([key, label]) => <option key={key} value={key}>{t(label)}</option>)}
                        </select>
                        <select aria-label={t('حالة الحساب')} className={styles.select} value={status}
                            onChange={(event) => changeFilters({ status: event.target.value })}>
                            <option value="">{t('جميع حالات الحساب')}</option>
                            {Object.entries(accountLabels).map(([key, label]) => <option key={key} value={key}>{t(label)}</option>)}
                        </select>
                        {(search || approval || status) && <button type="button" className={styles.clear}
                            onClick={() => {
                                rememberSummary()
                                setNotice('')
                                setParams({})
                            }}>{t('مسح الفلاتر')}</button>}
                    </form>
                </div>

                {notice && <p role="status" className={styles.notice}><CircleCheck size={18} aria-hidden="true" />{notice}</p>}
                {request.loading && <p role="status" className={styles.empty}>{t('جارٍ تحميل قائمة المعلّمين…')}</p>}
                {request.error && <p role="alert" className={styles.empty}>
                    تعذّر تحميل القائمة. <button type="button" className="font-bold animated-underline" onClick={request.refetch}>{t('إعادة المحاولة')}</button>
                </p>}
                {list?.data.length === 0 && <div className={styles.empty}>
                    <GraduationCap size={28} className="mx-auto mb-3 text-soft-green" aria-hidden="true" />
                    <p className="font-bold text-heading">{t('لا توجد نتائج مطابقة.')}</p>
                    {(search || status || approval) && <p className="mt-1 text-sm">{t('غيّر البحث أو الفلاتر لعرض نتائج أخرى.')}</p>}
                </div>}
                {!!list?.data.length && (
                    <table className={styles.table}>
                        <thead><tr>
                            <th scope="col">{t('المعلّم')}</th><th scope="col">{t('حالة الاعتماد')}</th><th scope="col">{t('حالة الحساب')}</th>
                            <th scope="col">{t('الخبرة')}</th><th scope="col">{t('إنشاء الملف')}</th><th scope="col">{t('الإجراء')}</th>
                        </tr></thead>
                        <tbody>{list.data.map((teacher) => <TeacherRow key={teacher.id} teacher={teacher} onSelect={setSelected} />)}</tbody>
                    </table>
                )}
                {list && (page > 1 || list.pagination.last_page > 1) && (
                    <nav className={styles.pagination} aria-label={t('صفحات المعلّمين')}>
                        <span className="text-sm text-muted">{t('الصفحة')} {page} {t('من')} {list.pagination.last_page}</span>
                        <div className="flex gap-2">
                            <button type="button" className={styles.secondary} disabled={page <= 1} onClick={() => changeFilters({ page: page - 1 })}>
                                <ChevronRight size={16} className="ltr:rotate-180" aria-hidden="true" /> {t('السابق')}
                            </button>
                            <button type="button" className={styles.secondary} disabled={page >= list.pagination.last_page}
                                onClick={() => changeFilters({ page: page + 1 })}>{t('التالي')} <ChevronLeft size={16} className="ltr:rotate-180" aria-hidden="true" /></button>
                        </div>
                    </nav>
                )}
            </section>

            {selected !== null && <TeacherDetails id={selected} onClose={() => setSelected(null)}
                onReviewed={reviewed} onChanged={request.refetch} />}
        </section>
    )
}
