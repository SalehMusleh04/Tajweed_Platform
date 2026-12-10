import { useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { ArrowDownLeft, ChevronLeft, ChevronRight, CircleCheck, Search, ShieldOff, UserRound, Users } from 'lucide-react'

import useRequest from '../../../shared/api/useRequest'
import { accountLabels, formatDirectoryDate, personName } from '../../../shared/utils/directoryLabels'
import styles from '../../../shared/styles/AdminDirectory.module.css'
import { getStudents } from '../api/studentsApi'
import StudentDetails from '../components/StudentDetails'

const metrics = [
    { key: 'total', label: 'إجمالي الطلاب', icon: Users },
    { key: 'active', label: 'حسابات نشطة', icon: CircleCheck, filters: { status: 'active' } },
    { key: 'linked', label: 'مرتبطون بولي أمر', icon: UserRound, tone: 'pending', filters: { has_parent: '1' } },
    { key: 'suspended', label: 'حسابات موقوفة', icon: ShieldOff, tone: 'rejected', filters: { status: 'suspended' } },
]

function StudentRow({ student, onSelect }) {
    const name = personName(student, 'طالب')
    const initials = [student.first_name, student.last_name].map((part) => part?.trim().at(0)).filter(Boolean).join('')

    return (
        <tr>
            <td className={styles.identity}>
                <div className={styles.person}>
                    <span className={styles.avatar} aria-hidden="true">{initials || <UserRound size={19} />}</span>
                    <div className="min-w-0">
                        <div className="wrap-anywhere font-extrabold text-heading">{name}</div>
                        {student.email && <bdi className="wrap-anywhere text-xs text-muted">{student.email}</bdi>}
                    </div>
                </div>
            </td>
            <td data-label="حالة الحساب"><span className={styles.accountStatus} data-status={student.status}>
                {accountLabels[student.status] ?? 'غير متاحة'}</span></td>
            <td data-label="نوع الحساب"><span className={styles.badge} data-status={student.parent_id ? 'approved' : undefined}>
                {student.parent_id ? 'مرتبط بولي أمر' : 'مستقل'}</span></td>
            <td data-label="ولي الأمر" className="wrap-anywhere">
                {student.parent ? personName(student.parent, 'ولي الأمر') : '—'}
            </td>
            <td data-label="تاريخ التسجيل">{formatDirectoryDate(student.created_at)}</td>
            <td className={styles.actionCell}>
                <button type="button" className={styles.rowAction} aria-label={`فتح ملف ${name}`}
                    onClick={() => onSelect(student.id)}>التفاصيل <ArrowDownLeft size={15} aria-hidden="true" /></button>
            </td>
        </tr>
    )
}

export default function StudentDirectoryPage() {
    const [params, setParams] = useSearchParams()
    const status = Object.hasOwn(accountLabels, params.get('status')) ? params.get('status') : ''
    const linked = ['0', '1'].includes(params.get('has_parent')) ? params.get('has_parent') : ''
    const search = (params.get('search') ?? '').trim().slice(0, 255)
    const rawPage = Number(params.get('page'))
    const page = Number.isSafeInteger(rawPage) && rawPage > 0 ? rawPage : 1
    const query = new URLSearchParams({ page: String(page), per_page: '10' })
    if (status) query.set('status', status)
    if (linked) query.set('has_parent', linked)
    if (search) query.set('search', search)

    const request = useRequest(getStudents, query.toString())
    const list = request.data
    const [lastSummary, setLastSummary] = useState(null)
    const [selected, setSelected] = useState(null)
    const [notice, setNotice] = useState('')
    const summary = list?.summary ?? lastSummary

    function changeFilters(values = {}, reset = false) {
        if (list) setLastSummary(list.summary)
        setNotice('')
        setParams((previous) => {
            const next = reset ? new URLSearchParams() : new URLSearchParams(previous)
            if (!Object.hasOwn(values, 'page')) next.delete('page')
            for (const [key, value] of Object.entries(values)) {
                if (value) next.set(key, value)
                else next.delete(key)
            }
            return next
        })
    }

    function updated(action) {
        setSelected(null)
        if (list) setLastSummary(list.summary)
        const newStatus = action === 'activate' ? 'active' : 'suspended'
        if (status && status !== newStatus && page > 1 && list?.data.length === 1) {
            changeFilters({ page: page - 1 })
        } else {
            request.refetch()
        }
        setNotice(action === 'activate' ? 'تم تفعيل حساب الطالب.' : 'تم إيقاف حساب الطالب.')
    }

    return (
        <section className={styles.page}>
            <header className={styles.heading}>
                <div className={styles.headingIcon}><Users size={26} strokeWidth={1.7} aria-hidden="true" /></div>
                <div>
                    <h1 className="text-3xl font-extrabold text-forest">الطلاب</h1>
                    <p className="mt-1 text-sm text-muted">حسابات الطلاب وارتباطها بأولياء الأمور.</p>
                </div>
            </header>

            <div className={styles.metrics} role="group" aria-label="تصفية الطلاب">
                {metrics.map(({ key, label, icon: Icon, tone, filters = {} }) => (
                    <button key={key} type="button" className={styles.metric} data-tone={tone}
                        aria-pressed={!search && status === (filters.status ?? '') && linked === (filters.has_parent ?? '')}
                        onClick={() => changeFilters(filters, true)}>
                        <span className={styles.metricIcon}><Icon size={20} aria-hidden="true" /></span>
                        <span className="grid gap-1">
                            <span className="text-xs font-bold">{label}</span>
                            <strong className="text-2xl leading-none">{summary?.[key] ?? '—'}</strong>
                        </span>
                    </button>
                ))}
            </div>

            <section className={styles.directory} aria-labelledby="student-directory-title" aria-busy={request.loading}>
                <div className={styles.directoryHead}>
                    <div className="flex flex-wrap items-center gap-3">
                        <h2 id="student-directory-title" className="text-xl font-extrabold text-forest">قائمة الطلاب</h2>
                        {list && <span className="rounded-full bg-soft-surface px-3 py-1 text-xs font-bold text-forest">
                            {list.pagination.total} نتيجة
                        </span>}
                    </div>
                    <form key={search} className={styles.filters} onSubmit={(event) => {
                        event.preventDefault()
                        changeFilters({ search: new FormData(event.currentTarget).get('search').trim() })
                    }}>
                        <div className={styles.search}>
                            <Search size={18} aria-hidden="true" />
                            <input type="search" aria-label="البحث عن طالب أو ولي أمر" placeholder="ابحث بالاسم أو البريد"
                                name="search" maxLength={255} defaultValue={search} />
                            <button type="submit" className={styles.secondary}>بحث</button>
                        </div>
                        <select aria-label="حالة الحساب" className={styles.select} value={status}
                            onChange={(event) => changeFilters({ status: event.target.value })}>
                            <option value="">جميع حالات الحساب</option>
                            {Object.entries(accountLabels).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
                        </select>
                        <select aria-label="ارتباط ولي الأمر" className={styles.select} value={linked}
                            onChange={(event) => changeFilters({ has_parent: event.target.value })}>
                            <option value="">جميع أنواع الحساب</option>
                            <option value="1">مرتبط بولي أمر</option>
                            <option value="0">مستقل</option>
                        </select>
                        {(search || status || linked) && <button type="button" className={styles.clear}
                            onClick={() => changeFilters({}, true)}>مسح الفلاتر</button>}
                    </form>
                </div>

                {notice && <p role="status" className={styles.notice}><CircleCheck size={18} aria-hidden="true" />{notice}</p>}
                {request.loading && <p role="status" className={styles.empty}>جارٍ تحميل قائمة الطلاب…</p>}
                {request.error && <p role="alert" className={styles.empty}>
                    تعذّر تحميل القائمة. <button type="button" className="font-bold underline" onClick={request.refetch}>إعادة المحاولة</button>
                </p>}
                {list?.data.length === 0 && <div className={styles.empty}>
                    <Users size={28} className="mx-auto mb-3 text-soft-green" aria-hidden="true" />
                    <p className="font-bold text-heading">لا توجد نتائج مطابقة.</p>
                    {(search || status || linked) && <p className="mt-1 text-sm">غيّر البحث أو الفلاتر لعرض نتائج أخرى.</p>}
                </div>}
                {!!list?.data.length && (
                    <table className={styles.table}>
                        <thead><tr>
                            <th scope="col">الطالب</th><th scope="col">حالة الحساب</th><th scope="col">نوع الحساب</th>
                            <th scope="col">ولي الأمر</th><th scope="col">تاريخ التسجيل</th><th scope="col">الإجراء</th>
                        </tr></thead>
                        <tbody>{list.data.map((student) => <StudentRow key={student.id} student={student} onSelect={setSelected} />)}</tbody>
                    </table>
                )}
                {list && (page > 1 || list.pagination.last_page > 1) && (
                    <nav className={styles.pagination} aria-label="صفحات الطلاب">
                        <span className="text-sm text-muted">الصفحة {page} من {list.pagination.last_page}</span>
                        <div className="flex gap-2">
                            <button type="button" className={styles.secondary} disabled={page <= 1} onClick={() => changeFilters({ page: page - 1 })}>
                                <ChevronRight size={16} aria-hidden="true" /> السابق
                            </button>
                            <button type="button" className={styles.secondary} disabled={page >= list.pagination.last_page}
                                onClick={() => changeFilters({ page: page + 1 })}>التالي <ChevronLeft size={16} aria-hidden="true" /></button>
                        </div>
                    </nav>
                )}
            </section>

            {selected !== null && <StudentDetails id={selected} onClose={() => setSelected(null)}
                onUpdated={updated} onConflict={request.refetch} />}
        </section>
    )
}
