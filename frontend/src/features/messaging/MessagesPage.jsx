import { useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { MessageSquare, Search } from 'lucide-react'
import { useLocale } from '../../shared/i18n/locale'
import api from '../../shared/api/axiosClient'
import useRequest from '../../shared/api/useRequest'
import MessageThread from './MessageThread'
import useMessagingEnabled from './useMessagingEnabled'

async function loadConversations(signal, search) {
    return (await api.get('/api/messages/conversations', {
        signal, skipSessionCheck: true, params: { search },
    })).data.data
}

function Inbox({ teacher }) {
    const { locale } = useLocale()
    const tr = (ar, en) => locale === 'en' ? en : ar
    const [params, setParams] = useSearchParams()
    const selected = Number(params.get('participant'))
    const [search, setSearch] = useState('')
    const list = useRequest(loadConversations, search, { refreshInterval: 15000, channel: 'tajweed-messaging' })
    const active = list.data?.find(item => item.participant.id === selected)?.participant
    const hasThread = Number.isSafeInteger(selected) && selected > 0
    return <section className="mx-auto grid max-w-6xl gap-4 p-4 sm:p-6">
        <h1 className="text-2xl font-bold">{tr('الرسائل', 'Messages')}</h1>
        <div className="grid items-start gap-4 md:grid-cols-[minmax(12rem,18rem)_minmax(0,1fr)]">
            <aside className={(hasThread ? 'hidden md:grid' : 'grid') + ' min-w-0 gap-2 rounded-card border border-line bg-surface p-3'}>
                <label className="flex min-h-11 min-w-0 items-center gap-2 rounded-control border border-line px-3 focus-within:border-forest">
                    <Search size={17} className="shrink-0 text-muted" aria-hidden="true" />
                    <input className="min-w-0 flex-1 bg-transparent py-2 text-sm" aria-label={tr('بحث في المحادثات', 'Search conversations')}
                        placeholder={tr('بحث في المحادثات', 'Search conversations')} value={search} onChange={event => setSearch(event.target.value)} />
                </label>
                {list.loading && <p role="status">{tr('جارٍ التحميل…', 'Loading…')}</p>}
                {list.error && <p role="alert">{tr('تعذّر تحميل المحادثات.', 'Could not load conversations.')}</p>}
                {list.data?.length === 0 && <p>{tr('لا توجد محادثات بعد.', 'No conversations yet.')}</p>}
                {list.data?.map(({ participant, unread_count, latest }) => <button key={participant.id}
                    onClick={() => setParams({ participant: participant.id })} aria-pressed={selected === participant.id}
                    className={'flex min-w-0 items-center gap-3 rounded-control p-2 text-start hover:bg-ivory ' + (selected === participant.id ? 'bg-soft-surface' : '')}>
                    <span aria-hidden="true" className="grid size-9 shrink-0 place-items-center rounded-full bg-soft-surface font-bold text-forest">{participant.first_name?.slice(0, 1)}</span>
                    <span className="min-w-0 flex-1"><strong className="block truncate">{participant.first_name} {participant.last_name}</strong>
                        <span dir="auto" className="block truncate text-sm text-muted">{latest?.body}</span></span>
                    {unread_count > 0 && <span className="shrink-0 rounded-full bg-forest px-2 text-xs text-white">{unread_count}</span>}
                </button>)}
            </aside>
            {hasThread ? <div className="grid min-w-0 gap-4 rounded-card border border-line bg-surface p-3 sm:p-4">
                <header className="flex min-w-0 flex-wrap items-center justify-between gap-2 border-b border-line pb-3">
                    <h2 className="min-w-0 wrap-anywhere font-bold">{active ? active.first_name + ' ' + active.last_name : tr('المحادثة', 'Conversation')}</h2>
                    <button className="rounded-control border border-line px-3 py-2 text-sm font-bold md:hidden"
                        onClick={() => setParams({})}>{tr('كل المحادثات', 'All conversations')}</button>
                </header>
                <MessageThread key={selected} id={selected} student={!teacher} />
            </div> : <div className="hidden items-center gap-3 rounded-card border border-line bg-surface p-6 text-sm text-muted md:flex">
                <MessageSquare size={21} aria-hidden="true" />{tr('اختر محادثة من القائمة.', 'Choose a conversation from the list.')}
            </div>}
        </div>
    </section>
}

export default function MessagesPage({ teacher = false }) {
    const enabled = useMessagingEnabled()
    const { locale } = useLocale()
    return enabled ? <Inbox teacher={teacher} /> : <p role="status" className="p-4">
        {locale === 'en' ? 'Messaging is currently unavailable.' : 'المراسلة غير متاحة حاليًا.'}
    </p>
}
