import { useEffect, useRef, useState } from 'react'
import { Search, SlidersHorizontal, X } from 'lucide-react'
import { Link, useSearchParams } from 'react-router-dom'
import client from '../../shared/api/axiosClient'
import useRequest from '../../shared/api/useRequest'
import TeacherCard from './TeacherCard'
import { useLocale } from '../../shared/i18n/locale'

const endpoint = '/api/teacher-discovery'
const levels = ['تأسيسي', 'تكميلي', 'متقدم']
const sorts = {
    recommended: 'موصى به', rating: 'الأعلى تقييمًا', reviews: 'الأكثر مراجعات',
    price_asc: 'السعر: من الأقل للأعلى', price_desc: 'السعر: من الأعلى للأقل',
    experience: 'الأكثر خبرة', availability: 'أقرب موعد',
}
const filters = ['curriculum_lesson_id', 'levels[]', 'topics[]', 'gender', 'min_price', 'max_price', 'duration', 'trial', 'date', 'rating', 'experience']
const arrayFilters = ['levels[]', 'topics[]']
const labels = {
    gender: 'الجنس', min_price: 'أقل سعر', max_price: 'أعلى سعر', duration: 'مدة الدرس',
    trial: 'حصة تجريبية مجانية', date: 'تاريخ التوفر', rating: 'أدنى تقييم', experience: 'سنوات الخبرة',
}
const control = 'min-h-11 w-full min-w-0 rounded-control border border-line bg-surface px-3 py-2 text-heading'
const action = 'inline-flex min-h-11 items-center justify-center gap-2 rounded-control border border-forest px-3 py-2 text-center font-bold'
const button = action + ' text-forest hover:bg-soft-surface'
const primary = action + ' bg-forest text-white hover:bg-forest-hover hover:text-white'
const panel = 'rounded-card border border-line bg-surface p-4 shadow-sm'
const loadResults = async (signal, query) => (await client.get(endpoint + '?' + query, { signal })).data
const loadFilters = async (signal) => (await client.get(endpoint + '/filters', { signal })).data

function Field({ label, children }) {
    return <label className="grid gap-1 text-sm font-bold">{label}{children}</label>
}

function FilterFields({ values, onChange, onCommit, topics, today, t }) {
    const selectedLevels = values.getAll('levels[]')
    const allowedTopics = topics.filter(topic => !selectedLevels.length || selectedLevels.includes(topic.level))
    const toggle = (name, value, checked) => {
        const next = new URLSearchParams(values)
        if (checked) next.append(name, value)
        else next.delete(name, value)
        if (name === 'levels[]') {
            const active = next.getAll(name)
            for (const topic of topics) if (active.length && !active.includes(topic.level)) next.delete('topics[]', String(topic.id))
        }
        onChange(next, true)
    }
    const change = (name, value, commit = true) => {
        const next = new URLSearchParams(values)
        if (value) next.set(name, value)
        else next.delete(name)
        onChange(next, commit)
    }
    const select = (name, options) => <Field label={t(labels[name])}>
        <select className={control} value={values.get(name) ?? ''} onChange={event => change(name, event.target.value)}>
            <option value="">{t('الكل')}</option>
            {options.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
        </select>
    </Field>
    const lastDay = today ? new Date(Date.parse(today) + 30 * 86400000).toISOString().slice(0, 10) : undefined
    return <div className="grid gap-4">
        <fieldset className="grid gap-1">
            <legend className="mb-1 font-extrabold">{t('المستوى التعليمي')}</legend>
            {levels.map(level => <label key={level} className="flex min-h-9 items-center gap-2 rounded-control px-2 has-checked:bg-soft-surface">
                <input type="checkbox" className="accent-forest" checked={selectedLevels.includes(level)}
                    onChange={event => toggle('levels[]', level, event.target.checked)} />{t(level)}
            </label>)}
        </fieldset>
        <fieldset className="grid max-h-48 gap-1 overflow-auto">
            <legend className="mb-1 font-extrabold">{t('الموضوعات')}</legend>
            {allowedTopics.map(topic => <label key={topic.id} className="flex min-h-9 items-center gap-2 rounded-control px-2 has-checked:bg-soft-surface">
                <input type="checkbox" className="accent-forest" checked={values.getAll('topics[]').includes(String(topic.id))}
                    onChange={event => toggle('topics[]', String(topic.id), event.target.checked)} />{t(topic.name)}
            </label>)}
        </fieldset>
        {select('gender', [['male', t('ذكر')], ['female', t('أنثى')]])}
        <div className="grid grid-cols-2 gap-2">
            {['min_price', 'max_price'].map(name => <Field key={name} label={t(labels[name])}>
                <input type="number" min="0" max="99999999.99" step=".01" className={control} value={values.get(name) ?? ''}
                    onChange={event => change(name, event.target.value, false)} onBlur={() => onCommit(values)}
                    onKeyDown={event => { if (event.key === 'Enter') event.currentTarget.blur() }} />
            </Field>)}
        </div>
        {select('duration', [30, 45, 60].map(n => [n, n + ' ' + t('دقيقة')]))}
        {select('rating', [[4, '4+'], [3, '3+']])}
        {select('experience', ['0-2', '3-5', '6-10', '11+'].map(range => [range, range]))}
        <Field label={t(labels.date)}>
            <input type="date" min={today} max={lastDay} className={control} value={values.get('date') ?? ''}
                onChange={event => change('date', event.target.value)} />
        </Field>
        <label className="flex min-h-11 items-center gap-2 rounded-control px-2 has-checked:bg-soft-surface">
            <input type="checkbox" className="accent-forest" checked={values.get('trial') === '1'}
                onChange={event => change('trial', event.target.checked ? '1' : '')} />{t(labels.trial)}
        </label>
    </div>
}

function DesktopFilters({ query, apply, clear, ...props }) {
    const [pending, setPending] = useState(null)
    const draft = pending?.query === query ? pending.values : new URLSearchParams(query)
    function commit(values) {
        setPending(null)
        apply(values)
    }
    return <aside className={panel + ' hidden self-start lg:block'}>
        <div className="mb-3 flex items-center justify-between gap-2">
            <h2 className="font-extrabold">{props.t('الفلاتر')}</h2>
            <button type="button" className="min-h-11 text-sm animated-underline" onClick={() => {
                setPending(null)
                clear()
            }}>{props.t('مسح الكل')}</button>
        </div>
        <FilterFields {...props} values={draft} onCommit={commit} onChange={(next, immediate) => {
            if (immediate) commit(next)
            else setPending({ query, values: next })
        }} />
    </aside>
}

function MobileFilters({ query, apply, ...props }) {
    const dialog = useRef(null)
    const trigger = useRef(null)
    const [draft, setDraft] = useState(() => new URLSearchParams(query))
    return <div className="lg:hidden">
        <button ref={trigger} type="button" className={button} aria-haspopup="dialog" onClick={() => {
            setDraft(new URLSearchParams(query))
            dialog.current.showModal()
        }}><SlidersHorizontal size={18} aria-hidden="true" />{props.t('الفلاتر')}</button>
        <dialog ref={dialog} aria-labelledby="discovery-filter-title" onClose={() => trigger.current.focus()}
            className="fixed inset-y-0 start-0 end-auto m-0 h-dvh max-h-none w-88 max-w-[92vw] overflow-auto bg-surface text-forest backdrop:bg-forest/40">
            <div className="grid gap-4 p-4">
                <div className="flex items-center justify-between gap-2">
                    <h2 id="discovery-filter-title" className="text-xl font-extrabold">{props.t('الفلاتر')}</h2>
                    <button type="button" className={button} aria-label={props.t('إغلاق')} onClick={() => dialog.current.close()}><X size={20} /></button>
                </div>
                <FilterFields {...props} values={draft} onCommit={() => {}} onChange={setDraft} />
                <div className="sticky bottom-0 flex flex-wrap gap-2 bg-surface py-2">
                    <button type="button" className={primary} onClick={() => { apply(draft); dialog.current.close() }}>{props.t('تطبيق الفلاتر')}</button>
                    <button type="button" className={button} onClick={() => setDraft(new URLSearchParams())}>{props.t('مسح الكل')}</button>
                </div>
            </div>
        </dialog>
    </div>
}

function RequestError({ error, retry, t }) {
    return <div role="alert" className={panel + ' grid justify-items-start gap-2'}>
        <p>{t(error.response?.status === 422 ? 'تحقّق من قيم الفلاتر.' : 'تعذّر تحميل البيانات.')}</p>
        <button type="button" className={button} onClick={retry}>{t('إعادة المحاولة')}</button>
    </div>
}

function PageLinks({ page, query, t }) {
    if (page.last_page <= 1) return null
    const current = page.current_page
    const numbers = [...new Set([1, current - 1, current, current + 1, page.last_page])].filter(i => i >= 1 && i <= page.last_page)
    const link = (number, label) => {
        const next = new URLSearchParams(query)
        next.set('page', number)
        return <Link key={label} className={number === current ? primary : button}
            aria-current={number === current ? 'page' : undefined} to={'?' + next.toString()}>{label}</Link>
    }
    return <nav aria-label={t('صفحات النتائج')} className="flex flex-wrap justify-center gap-2">
        {current > 1 && link(current - 1, t('السابق'))}
        {numbers.map(number => link(number, number))}
        {current < page.last_page && link(current + 1, t('التالي'))}
    </nav>
}

export default function FindTeachersPage() {
    const { t } = useLocale()
    const [params, setParams] = useSearchParams()
    const query = params.toString()
    const search = params.get('q') ?? ''
    const [input, setInput] = useState({ source: search, value: search })
    const searchValue = input.source === search ? input.value : search
    const results = useRequest(loadResults, query)
    const metadata = useRequest(loadFilters)
    const topics = metadata.data?.data ?? []
    const topicMap = new Map(topics.map(topic => [topic.id, topic]))
    const filterKey = new URLSearchParams([...params].filter(([key]) => filters.includes(key))).toString()

    useEffect(() => {
        if (searchValue.trim() === search) return
        const timer = setTimeout(() => setParams(previous => {
            const next = new URLSearchParams(previous)
            if (searchValue.trim()) next.set('q', searchValue.trim())
            else next.delete('q')
            next.delete('page')
            return next
        }, { replace: true }), 400)
        return () => clearTimeout(timer)
    }, [search, searchValue, setParams])

    const correctedPage = results.data?.current_page
    useEffect(() => {
        if (!correctedPage || !params.has('page') || Number(params.get('page')) === correctedPage) return
        const next = new URLSearchParams(params)
        if (correctedPage === 1) next.delete('page')
        else next.set('page', correctedPage)
        setParams(next, { replace: true })
    }, [correctedPage, params, setParams])

    function apply(draft) {
        const next = new URLSearchParams(params)
        for (const name of filters) {
            next.delete(name)
            for (const value of draft.getAll(name)) next.append(name, value)
        }
        const current = new URLSearchParams(next)
        current.delete('page')
        const previous = new URLSearchParams(params)
        previous.delete('page')
        current.sort()
        previous.sort()
        if (current.toString() !== previous.toString()) setParams(current)
    }

    const filterProps = { query: filterKey, apply, topics, today: metadata.data?.today, t }
    const chipValue = (key, value) => {
        if (key === 'curriculum_lesson_id') return t(results.data?.curriculum_context?.title ?? 'عنوان المنهج')
        if (key === 'topics[]') return t(topicMap.get(Number(value))?.name ?? t('الموضوعات'))
        if (key === 'levels[]') return t(value)
        if (key === 'gender') return t(value === 'male' ? 'ذكر' : 'أنثى')
        if (key === 'trial') return t(labels.trial)
        return t(labels[key]) + ' · ' + value
    }

    return <main className="mx-auto grid max-w-7xl gap-4 px-3 py-6 sm:px-6">
        <header className="grid gap-1">
            <h1 className="text-3xl font-extrabold sm:text-4xl">{t('ابحث عن معلمك')}</h1>
            <p className="text-heading">{t('اختر معلمًا معتمدًا يناسب مستواك واحتياجاتك التعليمية ومواعيدك.')}</p>
        </header>
        <label className="relative block">
            <span className="sr-only">{t('اسم المعلّم')}</span>
            <Search size={20} className="pointer-events-none absolute start-3 top-3" aria-hidden="true" />
            <input type="search" className={control + ' ps-10'} placeholder={t('ابحث باسم المعلّم')}
                maxLength={100} value={searchValue} onChange={event => setInput({ source: search, value: event.target.value })} />
        </label>
        <div className="flex flex-wrap items-center justify-between gap-2">
            <p role="status" className="font-extrabold">{results.loading ? t('جارٍ تحميل المعلّمين…')
                : results.data ? t('عدد المعلّمين') + ' · ' + results.data.total : null}</p>
            <div className="flex flex-wrap items-center gap-2">
                <MobileFilters {...filterProps} />
                <label className="flex min-w-0 items-center gap-2 text-sm font-bold">
                    <span>{t('الترتيب')}</span><select className={control} value={params.get('sort') ?? 'recommended'} onChange={event => {
                        const next = new URLSearchParams(params)
                        next.set('sort', event.target.value)
                        next.delete('page')
                        setParams(next)
                    }}>{Object.entries(sorts).map(([value, label]) => <option key={value} value={value}>{t(label)}</option>)}</select>
                </label>
            </div>
        </div>
        {(filterKey || search) && <div className="flex flex-wrap gap-2">
            {[...new URLSearchParams(filterKey), ...(search ? [['q', search]] : [])].map(([key, value]) => {
                const label = key === 'q' ? search : chipValue(key, value)
                return <button type="button" key={key + value} className={button + ' bg-soft-surface'} aria-label={t('إزالة الفلتر') + ' ' + label}
                    onClick={() => {
                        const next = new URLSearchParams(params)
                        next.delete(key, value)
                        next.delete('page')
                        if (arrayFilters.includes(key) && key === 'levels[]' && next.has(key)) {
                            for (const id of next.getAll('topics[]')) {
                                const topic = topicMap.get(Number(id))
                                if (topic && !next.getAll(key).includes(topic.level)) next.delete('topics[]', id)
                            }
                        }
                        setParams(next)
                    }}>{label}<X size={15} aria-hidden="true" /></button>
            })}
        </div>}
        {metadata.loading && <p role="status">{t('جارٍ تحميل الفلاتر…')}</p>}
        {metadata.error && <RequestError error={metadata.error} retry={metadata.refetch} t={t} />}
        <div className="grid items-start gap-4 lg:grid-cols-[15rem_minmax(0,1fr)] xl:grid-cols-[17rem_minmax(0,1fr)]">
            <DesktopFilters {...filterProps} clear={() => apply(new URLSearchParams())} />
            <section aria-label={t('نتائج البحث')} aria-busy={results.loading} className="grid min-w-0 gap-4">
                {results.loading && [1, 2, 3].map(key => <div key={key} className={panel + ' grid gap-3 motion-safe:animate-pulse'} aria-hidden="true">
                    <div className="h-6 w-1/3 rounded bg-soft-surface" /><div className="h-4 w-2/3 rounded bg-soft-surface" />
                    <div className="h-4 w-1/2 rounded bg-soft-surface" />
                </div>)}
                {results.error && <RequestError error={results.error} retry={results.refetch} t={t} />}
                {results.data?.total === 0 && <div className={panel}>
                    <h2 className="text-lg font-extrabold">{t(filterKey || search ? 'لا يوجد معلّمون مطابقون.' : 'لا يوجد معلّمون متاحون للعرض حاليًا.')}</h2>
                    {(filterKey || search) && <button type="button" className={button + ' mt-2'} onClick={() => setParams({})}>{t('مسح الكل')}</button>}
                </div>}
                {results.data?.data.map(teacher => <TeacherCard key={teacher.id} teacher={teacher} canMessage={results.data.viewer === 'student'} />)}
                {results.data && <PageLinks page={results.data} {...{ query, t }} />}
            </section>
        </div>
    </main>
}
