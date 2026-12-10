import { useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { ArrowDownLeft, ChevronLeft, ChevronRight, CircleCheck, Plus, Search } from 'lucide-react'

import useRequest from '../../shared/api/useRequest'
import styles from '../../shared/styles/AdminDirectory.module.css'
import { getResourceList } from './resourceApi'
import { readValue, resourcePages } from './resourcePages'
import ResourceDialog from './ResourceDialog'

const pageSize = 10
const badgeTones = {
    pending: 'pending', awaiting_approval: 'pending', reserved: 'pending', disputed: 'pending',
    approved: 'approved', active: 'approved', completed: 'approved', succeeded: 'approved', confirmed: 'approved',
    rejected: 'rejected', failed: 'rejected', cancelled: 'rejected', no_show: 'rejected',
}

function searchRows(rows, config, search) {
    if (!search) return rows
    const keys = [...config.columns.map(([, key]) => key), ...(config.searchFields ?? [])]
    const terms = search.toLocaleLowerCase().split(/\s+/)
    return rows.filter((row) => {
        const text = keys.map((key) => readValue(row, key)).join(' ').toLocaleLowerCase()
        return terms.every((term) => text.includes(term))
    })
}

export default function AdminResourcePage({ resource }) {
    const config = resourcePages[resource]
    const Icon = config.icon
    const [params, setParams] = useSearchParams()
    const query = new URLSearchParams()

    for (const item of config.filters ?? []) {
        const value = params.get(item.name)
        if (value && (item.type === 'date' ? /^\d{4}-\d{2}-\d{2}$/.test(value)
            : item.options.some(([id]) => String(id) === value))) query.set(item.name, value)
    }
    if (!query.has('date_from')) query.delete('date_to')

    const search = (params.get('search') ?? '').trim().slice(0, 255)
    const index = Number(params.get('page'))
    const request = useRequest(getResourceList, resource + '|' + query.toString())
    const list = request.data
    const [selected, setSelected] = useState(null)
    const [notice, setNotice] = useState('')
    const creating = Boolean(config.editor && params.get('action') === 'create')
    const rows = searchRows(list?.rows ?? [], config, search)
    const pages = Math.max(1, Math.ceil(rows.length / pageSize))
    const page = Math.min(pages, Number.isSafeInteger(index) && index > 0 ? index : 1)
    const visible = rows.slice((page - 1) * pageSize, page * pageSize)

    function update(values) {
        setParams((previous) => {
            const next = new URLSearchParams(previous)
            if (!Object.hasOwn(values, 'page') && !Object.hasOwn(values, 'action')) next.delete('page')
            for (const [key, value] of Object.entries(values)) {
                if (value) next.set(key, value)
                else next.delete(key)
            }
            if (Object.hasOwn(values, 'date_from') && !values.date_from) next.delete('date_to')
            return next
        })
    }

    function close() {
        if (creating) update({ action: '' })
        setSelected(null)
    }

    function changed(message) {
        close()
        request.refetch()
        setNotice(message)
    }

    return (
        <section className={styles.page}>
            <header className="flex flex-wrap items-center justify-between gap-3">
                <div className={styles.heading}>
                    <div className={styles.headingIcon}><Icon size={26} strokeWidth={1.7} aria-hidden="true" /></div>
                    <div>
                        <h1 className="text-3xl font-extrabold text-forest">{config.title}</h1>
                        <p className="mt-1 text-sm text-muted">{config.description}</p>
                    </div>
                </div>
                <div className="flex flex-wrap gap-2">
                    {config.link && <Link className={styles.secondary} to={config.link[0]}>{config.link[1]}</Link>}
                    {config.editor && <button type="button" className={styles.primary}
                        onClick={() => update({ action: 'create' })}><Plus size={17} aria-hidden="true" />إضافة {config.editor.item}</button>}
                </div>
            </header>

            {list?.totals && <div className={styles.metrics}>
                {list.totals.map(([label, value]) => <div className={styles.metric} key={label}>
                    <span className="grid min-w-0 gap-1">
                        <span className="text-sm font-bold">{label}</span>
                        <strong className="wrap-anywhere text-lg"><bdi>{value}</bdi></strong>
                    </span>
                </div>)}
            </div>}
            {list?.warning && <p role="status" className="rounded-control border border-line bg-surface p-3 text-sm text-warning">{list.warning}</p>}

            <section className={styles.directory} aria-labelledby="resource-list-title" aria-busy={request.loading}>
                <div className={styles.directoryHead}>
                    <div className="flex flex-wrap items-center gap-3">
                        <h2 id="resource-list-title" className="text-xl font-extrabold text-forest">السجلّات</h2>
                        {list && <span className="rounded-full bg-soft-surface px-3 py-1 text-xs font-bold text-forest">{rows.length} نتيجة</span>}
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <form key={search} className={styles.search + ' min-w-[min(100%,18rem)] flex-1'} onSubmit={(event) => {
                            event.preventDefault()
                            update({ search: new FormData(event.currentTarget).get('search').trim() })
                        }}>
                            <Search size={18} aria-hidden="true" />
                            <input type="search" name="search" aria-label={config.search} placeholder={config.search}
                                defaultValue={search} maxLength={255} />
                            <button type="submit" className={styles.secondary}>بحث</button>
                        </form>
                        {config.filters?.map((item) => (
                            item.type === 'date' ? (
                                <label key={item.name} className="flex items-center gap-2 text-xs text-muted">
                                    {item.label}
                                    <input className={styles.select} type="date" value={query.get(item.name) ?? ''}
                                        min={item.name === 'date_to' ? query.get('date_from') ?? undefined : undefined}
                                        max={item.name === 'date_from' ? query.get('date_to') ?? undefined : undefined}
                                        disabled={item.name === 'date_to' && !query.has('date_from')}
                                        onChange={(event) => {
                                            if (event.target.validity.valid) update({ [item.name]: event.target.value })
                                        }} />
                                </label>
                            ) : (
                                <select key={item.name} className={styles.select} aria-label={item.label}
                                    value={query.get(item.name) ?? ''} onChange={(event) => update({ [item.name]: event.target.value })}>
                                    <option value="">كل الخيارات — {item.label}</option>
                                    {item.options.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                                </select>
                            )
                        ))}
                        {(search || query.size > 0) && <button type="button" className={styles.clear} onClick={() => setParams({})}>مسح الفلاتر</button>}
                    </div>
                </div>

                {notice && <p role="status" className={styles.notice}><CircleCheck size={18} aria-hidden="true" />{notice}</p>}
                {request.loading && <p role="status" className={styles.empty}>جارٍ تحميل البيانات…</p>}
                {request.error && <p role="alert" className={styles.empty}>
                    تعذّر تحميل البيانات. <button type="button" className="font-bold underline" onClick={request.refetch}>إعادة المحاولة</button>
                </p>}
                {list && !rows.length && <p className={styles.empty}>لا توجد نتائج مطابقة.</p>}
                {!!visible.length && <table className={styles.table}>
                    <thead><tr>
                        {config.columns.map(([label]) => <th key={label} scope="col">{label}</th>)}
                        <th scope="col">الإجراء</th>
                    </tr></thead>
                    <tbody>
                        {visible.map((row) => {
                            const id = row[config.identity ?? 'id']
                            const name = readValue(row, config.columns[0][1]) ?? 'السجل'
                            return <tr key={id}>
                                {config.columns.map(([label, key], column) => {
                                    const value = readValue(row, key) ?? '—'
                                    const isStatus = label === 'الحالة' || label === 'الحالة المسجّلة'
                                    const tone = row.status ? badgeTones[row.status] : row.is_active ? 'approved' : undefined
                                    return <td key={label} data-label={column ? label : undefined}
                                        className={column ? 'wrap-anywhere' : styles.identity + ' wrap-anywhere font-bold text-forest'}>
                                        {isStatus ? <span className={styles.badge} data-status={tone}>{value}</span> : value}
                                    </td>
                                })}
                                <td className={styles.actionCell}>
                                    <button type="button" aria-label={'تفاصيل ' + name} className={styles.rowAction}
                                        onClick={() => setSelected(id)}>التفاصيل <ArrowDownLeft size={15} aria-hidden="true" /></button>
                                </td>
                            </tr>
                        })}
                    </tbody>
                </table>}

                {pages > 1 && <nav className={styles.pagination} aria-label="صفحات السجلّات">
                    <span className="text-sm text-muted">الصفحة {page} من {pages}</span>
                    <div className="flex gap-2">
                        <button type="button" className={styles.secondary} disabled={page <= 1} onClick={() => update({ page: page - 1 })}>
                            <ChevronRight size={16} aria-hidden="true" /> السابق
                        </button>
                        <button type="button" className={styles.secondary} disabled={page >= pages} onClick={() => update({ page: page + 1 })}>
                            التالي <ChevronLeft size={16} aria-hidden="true" />
                        </button>
                    </div>
                </nav>}
            </section>

            {(creating || selected !== null) && <ResourceDialog key={creating ? 'create' : selected}
                resource={resource} config={config} selection={creating ? 'create' : selected} onClose={close} onChanged={changed} />}
        </section>
    )
}
