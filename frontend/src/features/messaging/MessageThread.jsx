import { useLayoutEffect, useRef, useState } from 'react'
import { CheckCheck, ChevronDown, Send, Shield } from 'lucide-react'
import api from '../../shared/api/axiosClient'
import useRequest from '../../shared/api/useRequest'
import { useLocale } from '../../shared/i18n/locale'
import ModalDialog from '../../shared/components/ModalDialog'
import FormFeedback from '../../shared/components/FormFeedback'
import { quickReplies } from './quickReplies'

const options = { skipSessionCheck: true }
const channel = 'tajweed-messaging'
const button = 'rounded-control border border-line px-3 py-2 font-bold'

function announceRead() {
    if (typeof BroadcastChannel !== 'function') return
    const updates = new BroadcastChannel(channel)
    updates.postMessage('read')
    updates.close()
}

async function loadThread(signal, id) {
    const path = '/api/messages/' + id
    const response = await api.get(path, { ...options, signal })
    const page = response.data.data
    const incoming = page.data.find(message => message.sender_id === id && !message.read_at)
    if (incoming && !document.hidden) {
        await api.patch(path + '/read', { through: incoming.id }, { ...options, signal })
        announceRead()
    }
    return page
}

export default function MessageThread({ id, student }) {
    const { locale } = useLocale()
    const tr = (ar, en) => locale === 'en' ? en : ar
    const path = '/api/messages/' + id
    const thread = useRequest(loadThread, id, { refreshInterval: 3000 })
    const [body, setBody] = useState('')
    const [error, setError] = useState('')
    const [busy, setBusy] = useState(false)
    const [action, setAction] = useState(null)
    const [notice, setNotice] = useState('')
    const [older, setOlder] = useState(null)
    const history = useRef(null)
    const follow = useRef(true)
    const messages = [...new Map([...(older?.items ?? []), ...(thread.data?.data ?? [])]
        .map(message => [message.id, message])).values()].sort((a, b) => a.id - b.id)
    const cursor = older ? older.cursor : thread.data?.next_cursor
    const latestId = messages.at(-1)?.id

    useLayoutEffect(() => {
        if (latestId && follow.current && history.current) {
            history.current.scrollTop = history.current.scrollHeight
        }
    }, [latestId])

    async function run(operation) {
        if (busy) return
        setBusy(true)
        setError('')
        try { await operation() } catch {
            setError(tr('تعذّر إكمال طلب المراسلة.', 'Could not complete the messaging request.'))
        } finally { setBusy(false) }
    }

    return <div className="grid min-w-0 gap-3">
        {thread.loading && <p role="status">{tr('جارٍ التحميل…', 'Loading…')}</p>}
        {thread.error && <p role="alert">{tr('سجّل الدخول بحساب مؤهل لفتح المحادثة.', 'Sign in with an eligible account to open the conversation.')}
            {' '}<button onClick={thread.refetch}>{tr('أعد المحاولة', 'Retry')}</button></p>}
        {cursor && <button className={button + ' justify-self-center text-sm'} disabled={busy} onClick={() => run(async () => {
            const { data } = await api.get(path, { ...options, params: { cursor } })
            setOlder({ cursor: data.data.next_cursor, items: [...(older?.items ?? []), ...data.data.data] })
        })}>{tr('رسائل أقدم', 'Older messages')}</button>}
        {thread.data && !messages.length && <p className="rounded-control bg-ivory px-4 py-5 text-center text-sm text-muted">{tr('لا توجد رسائل بعد.', 'No messages yet.')}</p>}
        {!!messages.length && <div ref={history}
            onScroll={event => {
                const list = event.currentTarget
                follow.current = list.scrollHeight - list.scrollTop - list.clientHeight < 64
            }}
            className="grid max-h-[42dvh] gap-3 overflow-auto overscroll-contain rounded-card bg-ivory p-3 sm:p-4"
            aria-label={tr('سجل المحادثة', 'Conversation history')}>
            {messages.map(message => {
                const outgoing = message.sender_id !== id
                return <article key={message.id} className={`grid min-w-0 max-w-[88%] gap-1 px-3 py-2 text-sm leading-6 ${outgoing
                    ? 'justify-self-end rounded-2xl rounded-ee-sm bg-forest text-white'
                    : 'justify-self-start rounded-2xl rounded-es-sm border border-line bg-surface text-heading'}`}>
                    <p dir="auto" className="whitespace-pre-wrap wrap-anywhere">{message.body}</p>
                    <div className="flex flex-wrap items-center justify-between gap-x-3 text-xs">
                        <small className={'inline-flex items-center gap-1 text-xs ' + (outgoing ? 'text-white/85' : 'text-muted')}>
                            {new Date(message.created_at).toLocaleTimeString(locale, { hour: '2-digit', minute: '2-digit' })}
                            {outgoing && message.read_at && <><CheckCheck size={14} aria-hidden="true" /><span className="sr-only">{tr('تمت القراءة', 'Seen')}</span></>}
                        </small>
                    </div>
                </article>
            })}
        </div>}
        {thread.data && <>
            <details className="justify-self-start text-sm">
                <summary className="flex cursor-pointer list-none items-center gap-2 rounded-control px-2 py-1.5 text-muted hover:bg-soft-surface hover:text-forest">
                    <Shield size={15} aria-hidden="true" />{tr('خيارات المحادثة', 'Conversation options')}<ChevronDown size={14} aria-hidden="true" />
                </summary>
                <div className="mt-2 flex flex-wrap gap-2">
                <button className={button} onClick={() => setAction({ kind: 'block' })}>{tr('حظر', 'Block')}</button>
                <button className={button} onClick={() => setAction({ kind: 'unblock' })}>{tr('إلغاء الحظر', 'Unblock')}</button>
                </div>
            </details>
            {student && <div className="flex min-w-0 gap-2 overflow-x-auto pb-1" aria-label={tr('ردود سريعة', 'Quick replies')}>{quickReplies[locale === 'en' ? 'en' : 'ar'].map(reply =>
                <button className="shrink-0 rounded-full border border-line bg-surface px-3 py-2 text-xs font-bold hover:bg-soft-surface" type="button" key={reply} onClick={() => setBody(reply)}>{reply}</button>)}</div>}
            <form className="flex min-w-0 items-end gap-2 rounded-card border border-line bg-surface p-2 focus-within:border-forest" onSubmit={event => {
                event.preventDefault()
                if (!body.trim()) return
                void run(async () => {
                    await api.post(path, { body: body.trim() }, options)
                    follow.current = true
                    setBody('')
                    thread.refetch()
                })
            }}>
                <textarea className="min-w-0 flex-1 resize-none rounded-control bg-transparent p-2 text-sm" rows={2} maxLength={1000} dir="auto"
                    placeholder={tr('اكتب رسالة…', 'Write a message…')} aria-label={tr('الرسالة', 'Message')} value={body} onChange={event => setBody(event.target.value)} />
                <button className="inline-flex min-h-11 shrink-0 items-center gap-2 rounded-control bg-forest px-3 font-bold text-white hover:bg-sidebar-active disabled:opacity-50"
                    disabled={busy || !body.trim()}><Send size={16} aria-hidden="true" />{tr('إرسال', 'Send')}</button>
            </form>
            {body.length >= 900 && <small className="text-muted">{body.length} / 1000</small>}
        </>}
        {!action && <FormFeedback message={error} />}
        {notice && <p role="status">{notice}</p>}
        {action && <ModalDialog title={action.kind === 'block' ? tr('حظر التواصل', 'Block communication') : tr('إلغاء الحظر', 'Unblock communication')}
            onClose={() => setAction(null)} busy={busy}>
            <form className="grid gap-3" onSubmit={event => {
                event.preventDefault()
                void run(async () => {
                    if (action.kind === 'block') await api.post(path + '/block', {}, options)
                    else await api.delete(path + '/block', options)
                    setNotice(tr('تم حفظ الإجراء.', 'Action saved.'))
                    setAction(null)
                })
            }}>
                <FormFeedback message={error} />
                <button className={button} disabled={busy}>{tr('تأكيد', 'Confirm')}</button>
            </form>
        </ModalDialog>}
    </div>
}
