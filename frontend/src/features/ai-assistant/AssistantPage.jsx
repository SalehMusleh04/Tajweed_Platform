import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { BookOpen, CircleHelp, LoaderCircle, MessageSquarePlus, Send, Trash2 } from 'lucide-react'
import { Link } from 'react-router-dom'
import { useLocale } from '../../shared/i18n/locale'
import {
    askAssistant, createConversation, deleteAllConversations, deleteConversation,
    getAssistantQuota, getConversation, getConversations,
} from './api/assistantApi'

const en = {
    title: 'Tajweed assistant', subtitle: 'Ask a Tajweed question in your own words.',
    placeholder: 'Ask a Tajweed question in your own words', send: 'Send question', sending: 'Checking verified evidence…',
    quotaLoading: 'Checking your guest allowance.', quotaUnavailable: 'Could not check the guest allowance. Check your connection and retry.',
    remaining: 'Guest questions remaining', newChat: 'New conversation', history: 'Your conversations',
    delete: 'Delete', deleteAll: 'Delete all', login: 'Sign in or create an account to continue.',
    loginAction: 'Sign in', registerAction: 'Create account', clarify: 'I need more detail to verify this question. Please add the surah and ayah or clarify whether you are connecting or stopping.',
    outside: 'Verified Quran text is available, but reviewed Tajweed occurrence coverage currently covers Surahs 108–114 only.',
    error: 'The request could not be completed. Check your connection and retry.',
    retry: 'Retry', empty: 'Ask a question to get started.', loadingHistory: 'Loading conversations…',
    noHistory: 'No saved conversations yet.', accountRequired: 'The assistant is available to guests and eligible students only.',
    generic: 'This answer is based on the platform’s validated local knowledge.',
}
const ar = {
    quotaLoading: '\u062c\u0627\u0631\u064d \u0627\u0644\u062a\u062d\u0642\u0642 \u0645\u0646 \u0627\u0644\u0623\u0633\u0626\u0644\u0629 \u0627\u0644\u0645\u062a\u0628\u0642\u064a\u0629.',
    quotaUnavailable: '\u062a\u0639\u0630\u0631 \u0627\u0644\u062a\u062d\u0642\u0642 \u0645\u0646 \u0627\u0644\u062d\u0635\u0629. \u062a\u062d\u0642\u0642 \u0645\u0646 \u0627\u0644\u0627\u062a\u0635\u0627\u0644 \u062b\u0645 \u0623\u0639\u062f \u0627\u0644\u0645\u062d\u0627\u0648\u0644\u0629.',
    catalog: '\u0642\u0627\u0639\u062f\u0629 \u062a\u062c\u0648\u064a\u062f\u064a\u0629 \u0639\u0627\u0645\u0629',
    quran: '\u0627\u0644\u0642\u0631\u0622\u0646', surah: '\u0633\u0648\u0631\u0629', ayah: '\u0622\u064a\u0629',
    title: 'مساعد التجويد', subtitle: 'اسأل عن التجويد بلغتك.',
    placeholder: 'اسأل عن آية أو حكم أو سياق قراءة', send: 'أرسل السؤال', sending: 'جارٍ التحقق من الأدلة المعتمدة…',
    remaining: 'الأسئلة المتبقية للزائر', newChat: 'محادثة جديدة', history: 'محادثاتك',
    delete: 'حذف', deleteAll: 'حذف الكل', login: 'سجّل الدخول أو أنشئ حساباً للمتابعة.',
    loginAction: 'تسجيل الدخول', registerAction: 'إنشاء حساب',
    clarify: 'أحتاج إلى تفاصيل إضافية للتحقق من السؤال. أضف اسم السورة ورقم الآية، أو وضّح هل تقرأ وصلاً أم تقف.',
    outside: 'نص القرآن متاح للتحقق، لكن تغطية مواضع التجويد المراجعة تقتصر حالياً على السور 108–114.',
    error: 'تعذر إكمال الطلب. تحقق من الاتصال ثم أعد المحاولة.',
    retry: 'إعادة المحاولة', empty: 'ستظهر الإجابة المتحققة هنا.', loadingHistory: 'جارٍ تحميل المحادثات…',
    noHistory: 'لا توجد محادثات محفوظة بعد.', accountRequired: 'المساعد متاح للزوار والطلاب المؤهلين فقط.',
    generic: 'تعتمد هذه الإجابة على المعرفة المحلية المتحققة في المنصة.',
}

function errorMessage(error, t) {
    const code = error?.response?.data?.code
    if (code === 'guest_limit_reached') return t.login
    if (code === 'assistant_disabled') return t.error
    return t.error
}
export default function AssistantPage({ account }) {
    const { locale } = useLocale()
    const language = locale === 'en' ? en : ar
    const direction = locale === 'ar' ? 'rtl' : 'ltr'
    const isStudent = account?.role === 'student'
    const restrictedRole = Boolean(account && !isStudent)
    const [quota, setQuota] = useState(null)
    const [quotaLoading, setQuotaLoading] = useState(true)
    const [quotaError, setQuotaError] = useState(false)
    const [history, setHistory] = useState([])
    const [conversationId, setConversationId] = useState(null)
    const [messages, setMessages] = useState([])
    const [question, setQuestion] = useState('')
    const [busy, setBusy] = useState(false)
    const [error, setError] = useState('')
    const [retryText, setRetryText] = useState('')
    const [historyBusy, setHistoryBusy] = useState(isStudent)
    const [retryRequest, setRetryRequest] = useState(null)
    const bottom = useRef(null)
    const activeRequest = useRef(null)
    const canAsk = !restrictedRole && !busy && (isStudent || (!quotaLoading && quota?.can_ask_question === true))

    const refreshQuota = useCallback(async (signal) => {
        setQuotaLoading(true)
        setQuotaError(false)
        try {
            const result = await getAssistantQuota(signal)
            if (!signal?.aborted) setQuota(result)
            return result
        } catch (failure) {
            if (!signal?.aborted) {
                setQuota(null)
                setQuotaError(true)
            }
            throw failure
        } finally {
            if (!signal?.aborted) setQuotaLoading(false)
        }
    }, [])

    const refreshHistory = useCallback(async (signal) => {
        if (!isStudent) return
        setHistoryBusy(true)
        try { setHistory(await getConversations(signal)) } catch { setError(language.error) }
        finally { setHistoryBusy(false) }
    }, [isStudent, language.error])

    useEffect(() => {
        const controller = new AbortController()
        getAssistantQuota(controller.signal).then((result) => {
            if (!controller.signal.aborted) { setQuota(result); setQuotaLoading(false); setQuotaError(false) }
        }).catch(() => {
            if (!controller.signal.aborted) { setQuota(null); setQuotaLoading(false); setQuotaError(true) }
        })
        if (isStudent) {
            getConversations(controller.signal).then(setHistory).catch(() => setError(language.error)).finally(() => setHistoryBusy(false))
        }
        return () => controller.abort()
    }, [isStudent, language.error, refreshQuota])

    useEffect(() => { bottom.current?.scrollIntoView({ behavior: 'smooth', block: 'end' }) }, [messages, busy])

    const statusMessage = useMemo(() => error, [error])

    async function selectConversation(id) {
        setBusy(true); setError(''); setMessages([])
        try {
            const item = await getConversation(id)
            setConversationId(item.id)
            setMessages((item.messages ?? []).map((message) => ({ role: message.role, answer: message.body, claims: [] })))
        } catch (failure) { setError(errorMessage(failure, language)) }
        finally { setBusy(false) }
    }

    function newConversation() {
        setConversationId(null); setMessages([]); setQuestion(''); setError(''); setRetryText('')
    }

    async function submit(event, value = question, replay = null) {
        event?.preventDefault()
        const text = value.trim()
        if (!text || busy || restrictedRole || !isStudent && (quotaLoading || quota?.can_ask_question !== true)) return
        setBusy(true); setError(''); setRetryText('')
        setMessages((current) => [...current, { role: 'user', answer: text, locale }])
        setQuestion('')
        activeRequest.current = { text }
        const idempotencyKey = replay?.idempotencyKey ?? crypto.randomUUID()
        let conversation = replay?.conversationId ?? conversationId
        try {
            if (isStudent && !conversation) {
                const created = await createConversation(locale)
                conversation = created.id
                setConversationId(conversation)
            }
            const response = await askAssistant({ question: text, locale, conversationId: conversation, idempotencyKey })
            setRetryRequest(null)
            setQuotaError(false)
            setMessages((current) => [...current, { role: 'assistant', answer: response.answer, locale: response.locale ?? locale, status: response.status, claims: response.claims ?? [], limitations: response.limitations ?? [] }])
            setQuota((current) => current ? { ...current, questions_used: response.questions_used ?? current.questions_used, questions_remaining: response.questions_remaining ?? current.questions_remaining, can_ask_question: response.can_ask_question ?? current.can_ask_question } : current)
            if (isStudent) refreshHistory()
        } catch (failure) {
            setMessages((current) => current.slice(0, -1))
            setError(errorMessage(failure, language)); setRetryText(text)
            setRetryRequest({ conversationId: conversation, idempotencyKey })
            await refreshQuota()
        } finally { setBusy(false); activeRequest.current = null }
    }

    async function removeConversation(id) {
        try {
            await deleteConversation(id)
            setHistory((items) => items.filter((item) => item.id !== id))
            if (conversationId === id) newConversation()
        } catch (failure) { setError(errorMessage(failure, language)) }
    }

    async function removeAll() {
        try { await deleteAllConversations(); setHistory([]); newConversation() }
        catch (failure) { setError(errorMessage(failure, language)) }
    }

    return <main dir={direction} className="mx-auto grid w-full max-w-6xl gap-5 px-4 py-6 sm:px-6 lg:grid-cols-[minmax(0,1fr)_18rem] lg:py-10">
        <section className="min-w-0 overflow-hidden rounded-card border border-line bg-surface shadow-sm">
            <header className="border-b border-line bg-soft-surface px-5 py-5 sm:px-7">
                <div className="flex items-start gap-3"><span className="grid size-11 shrink-0 place-items-center rounded-control bg-forest text-white"><BookOpen size={22} /></span><div><h1 className="text-2xl font-extrabold text-forest">{language.title}</h1><p className="mt-1 text-sm text-muted">{language.subtitle}</p></div></div>
            </header>
            <div className="grid min-h-[22rem] content-start gap-4 p-4 sm:min-h-[28rem] sm:p-6" aria-live="polite">
                {messages.length === 0 && <div className="mx-auto mt-8 max-w-lg text-center text-sm text-muted"><CircleHelp className="mx-auto mb-3 text-forest" size={32} /><p>{language.empty}</p></div>}
                {messages.map((message, index) => <article key={`${index}-${message.role}`} dir={message.locale === 'ar' ? 'rtl' : message.locale === 'en' ? 'ltr' : direction} className={`max-w-[92%] rounded-card px-4 py-3 sm:max-w-[80%] ${message.role === 'user' ? 'ms-auto bg-forest text-white' : 'me-auto border border-line bg-ivory text-heading'}`}>
                    <p className="whitespace-pre-wrap leading-7">{message.answer}</p>
                </article>)}
                {busy && <div className="me-auto flex items-center gap-2 text-sm text-muted"><LoaderCircle size={17} className="animate-spin" />{language.sending}</div>}
                {!isStudent && quotaLoading && !quota && <p role="status" className="text-sm text-muted">{language.quotaLoading}</p>}
                {!isStudent && quotaError && <p role="alert" className="rounded-control border border-danger/30 bg-danger/5 p-3 text-sm text-danger">
                    {language.quotaUnavailable} <button type="button" className="ms-2 font-bold underline" onClick={() => refreshQuota().catch(() => {})}>{language.retry}</button>
                </p>}
                {statusMessage && <div role="alert" className="rounded-control border border-danger/30 bg-danger/5 p-3 text-sm text-danger">{statusMessage}{retryText && retryRequest && <button type="button" className="ms-3 font-bold animated-underline" onClick={() => submit(null, retryText, retryRequest)}>{language.retry}</button>}</div>}
                {quota?.can_ask_question === false && !isStudent && <div className="grid gap-2 rounded-control bg-sand/40 p-4 text-sm"><p>{language.login}</p><div className="flex flex-wrap gap-2"><Link className="primary-action" to="/login">{language.loginAction}</Link><Link className="secondary-action" to="/register">{language.registerAction}</Link></div></div>}
                <div ref={bottom} />
            </div>
            {!restrictedRole && <form onSubmit={submit} className="flex items-end gap-2 border-t border-line p-3 sm:p-4">
                <label className="sr-only" htmlFor="assistant-question">{language.placeholder}</label>
                <textarea id="assistant-question" rows="2" maxLength="2000" value={question} onChange={(event) => setQuestion(event.target.value)} placeholder={language.placeholder} className="min-h-12 min-w-0 flex-1 resize-y rounded-control border border-line bg-white px-3 py-2.5 outline-none focus:border-forest" disabled={!canAsk} onKeyDown={(event) => { if (event.key === 'Enter' && !event.shiftKey) { event.preventDefault(); submit(event) } }} />
                <button type="submit" disabled={!canAsk || !question.trim()} className="primary-action shrink-0"><Send size={17} />{language.send}</button>
            </form>}
        </section>
        <aside className="grid content-start gap-4">
            {!isStudent && quota && <section className="rounded-card border border-line bg-surface p-4"><p className="text-sm font-bold">{language.remaining}</p><p className="mt-1 text-2xl font-extrabold text-forest">{quota.questions_remaining ?? 0} / {quota.question_limit ?? 3}</p></section>}
            {restrictedRole && <p role="alert" className="rounded-card border border-warning/30 bg-warning/5 p-4 text-sm">{language.accountRequired}</p>}
            {isStudent && <section className="rounded-card border border-line bg-surface p-4"><div className="flex items-center justify-between gap-2"><h2 className="font-extrabold text-forest">{language.history}</h2><button type="button" onClick={newConversation} className="rounded-control p-2 hover:bg-soft-surface" aria-label={language.newChat}><MessageSquarePlus size={18} /></button></div>
                {historyBusy ? <p className="mt-3 text-sm text-muted">{language.loadingHistory}</p> : history.length === 0 ? <p className="mt-3 text-sm text-muted">{language.noHistory}</p> : <ul className="mt-3 grid gap-2">{history.map((item) => <li key={item.id} className="flex items-center gap-1"><button type="button" onClick={() => selectConversation(item.id)} className={`min-w-0 flex-1 truncate rounded-control px-2 py-2 text-start text-sm hover:bg-soft-surface ${conversationId === item.id ? 'bg-soft-surface font-bold' : ''}`}>{item.locale === 'ar' ? 'محادثة عربية' : 'English conversation'} · {item.messages_count}</button><button type="button" className="rounded-control p-2 text-danger hover:bg-danger/5" aria-label={`${language.delete} ${item.id}`} onClick={() => removeConversation(item.id)}><Trash2 size={16} /></button></li>)}</ul>}
                {history.length > 0 && <button type="button" className="mt-3 text-sm font-bold text-danger animated-underline" onClick={removeAll}>{language.deleteAll}</button>}
            </section>}
        </aside>
    </main>
}
