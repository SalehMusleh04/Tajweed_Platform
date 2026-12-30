import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { Bot, ChevronDown, CircleHelp, LoaderCircle, MessageCircle, Minimize2, Plus, Send, Trash2, X } from 'lucide-react'
import { Link, useLocation } from 'react-router-dom'
import { accountSessionChannel, getWebsiteAccount } from '../auth/api/authApi'
import useRequest from '../../shared/api/useRequest'
import { useLocale } from '../../shared/i18n/locale'
import {
    askAssistant, createConversation, deleteAllConversations, deleteConversation,
    getAssistantQuota, getConversation, getConversations,
} from './api/assistantApi'

const invitationKey = 'tajweed-assistant-invitation-dismissed-v1'

const copy = {
    en: {
        title: 'Tajweed Assistant',
        invitation: 'Want to learn a Tajweed rule?',
        invitationHelp: 'Ask me about Tajweed or how to use the platform.',
        closeInvitation: 'Dismiss assistant invitation',
        placeholder: 'Ask about Tajweed or the platform',
        send: 'Send',
        sending: 'Preparing an answer…',
        remaining: 'Questions left',
        history: 'Previous conversations',
        hideHistory: 'Hide conversations',
        newChat: 'New conversation',
        delete: 'Delete conversation',
        deleteAll: 'Delete all conversations',
        noHistory: 'No saved conversations.',
        login: 'You have used the three free questions. Sign in or create an account to continue.',
        signIn: 'Sign in',
        register: 'Create account',
        error: 'I could not reach the assistant. Check your connection and retry.',
        retry: 'Retry',
        empty: 'Ask me about a Tajweed rule or using the platform.',
        close: 'Close assistant',
        minimize: 'Minimize chat',
        restore: 'Restore chat',
        suggestions: [
            'What Tajweed rule applies in this verse?',
            'What is the difference between natural and separate madd?',
            'How do I book a lesson?',
            'How do I review my learning?',
        ],
        links: {
            'account.registration.v1': 'Create an account',
            'teacher.discovery.v1': 'Find a teacher',
            'teacher.lessons.v1': 'Browse lessons',
            'student.booking.navigation.v1': 'My bookings',
            'student.subscriptions-payments.v1': 'Subscriptions and payments',
            'curriculum.levels.v1': 'View the curriculum',
            'student.learning-progress.v1': 'My learning',
            'student.profile.v1': 'My profile',
        },
    },
    ar: {
        title: 'مساعد التجويد',
        invitation: 'هل تريد معرفة الحكم التجويدي؟',
        invitationHelp: 'اسألني عن التجويد أو كيفية استخدام المنصة.',
        closeInvitation: 'إخفاء دعوة المساعد',
        placeholder: 'اسأل عن التجويد أو استخدام المنصة',
        send: 'إرسال',
        sending: 'أجهّز لك الإجابة…',
        remaining: 'الأسئلة المتبقية',
        history: 'محادثات سابقة',
        hideHistory: 'إخفاء المحادثات',
        newChat: 'محادثة جديدة',
        delete: 'حذف المحادثة',
        deleteAll: 'حذف كل المحادثات',
        noHistory: 'لا توجد محادثات محفوظة.',
        login: 'استخدمت الأسئلة المجانية الثلاثة. سجّل الدخول أو أنشئ حساباً للمتابعة.',
        signIn: 'تسجيل الدخول',
        register: 'إنشاء حساب',
        error: 'تعذّر الاتصال بالمساعد. تحقّق من الاتصال ثم أعد المحاولة.',
        retry: 'إعادة المحاولة',
        empty: 'اسألني عن حكم تجويدي أو عن استخدام المنصة.',
        close: 'إغلاق المساعد',
        minimize: 'تصغير المحادثة',
        restore: 'استعادة المحادثة',
        suggestions: [
            'ما الحكم التجويدي في آية؟',
            'ما الفرق بين المد الطبيعي والمد المنفصل؟',
            'كيف أحجز حصة؟',
            'كيف أتابع تعلّمي؟',
        ],
        links: {
            'account.registration.v1': 'إنشاء حساب',
            'teacher.discovery.v1': 'ابحث عن معلم',
            'teacher.lessons.v1': 'استعراض الحصص',
            'student.booking.navigation.v1': 'حجوزاتي',
            'student.subscriptions-payments.v1': 'الاشتراكات والمدفوعات',
            'curriculum.levels.v1': 'عرض المنهج',
            'student.learning-progress.v1': 'تعلّمي',
            'student.profile.v1': 'ملفي الشخصي',
        },
    },
}

const linkByFact = {
    'account.registration.v1': '/register',
    'teacher.discovery.v1': '/find-teachers',
    'teacher.lessons.v1': '/find-teachers',
    'student.booking.navigation.v1': '/student/bookings',
    'student.subscriptions-payments.v1': '/student/my-subscription',
    'curriculum.levels.v1': '/curriculum',
    'student.learning-progress.v1': '/student/my-learning',
    'student.profile.v1': '/student/profile',
}

function shouldHide(pathname) {
    return pathname === '/assistant'
        || /^\/(?:admin|teacher)(?:\/|$)/.test(pathname)
        || /^\/(?:checkout|payment|booking)(?:\/|$)/.test(pathname)
        || /^\/student\/(?:bookings|messages)(?:\/|$)/.test(pathname)
}

function AssistantLink({ claim, labels }) {
    if (claim.type !== 'platform_fact' || !linkByFact[claim.fact_id]) return null
    return <Link className="inline-flex min-h-8 items-center rounded-full border border-forest/20 px-3 text-xs font-bold text-forest hover:bg-soft-surface focus-visible:outline-2"
        to={linkByFact[claim.fact_id]}>{labels[claim.fact_id]}</Link>
}

export default function FloatingAssistant() {
    const session = useRequest(getWebsiteAccount, 'floating-assistant', { channel: accountSessionChannel })
    const account = session.data
    const isAllowed = account === null || account?.role === 'student'
    if (session.loading || session.error || !isAllowed) return null

    return <FloatingAssistantChat key={account?.id ?? 'guest'} account={account} />
}

function FloatingAssistantChat({ account }) {
    const { locale } = useLocale()
    const language = locale === 'en' ? copy.en : copy.ar
    const direction = locale === 'ar' ? 'rtl' : 'ltr'
    const location = useLocation()
    const student = account?.role === 'student'
    const visibleRole = account === null || student
    const hiddenRoute = shouldHide(location.pathname)
    const [modalOpen, setModalOpen] = useState(false)
    const [open, setOpen] = useState(false)
    const [minimized, setMinimized] = useState(false)
    const [invite, setInvite] = useState(() => {
        try { return localStorage.getItem(invitationKey) !== '1' } catch { return true }
    })
    const [quota, setQuota] = useState(null)
    const [messages, setMessages] = useState([])
    const [history, setHistory] = useState([])
    const [showHistory, setShowHistory] = useState(false)
    const [busy, setBusy] = useState(false)
    const [historyBusy, setHistoryBusy] = useState(false)
    const [error, setError] = useState('')
    const [question, setQuestion] = useState('')
    const [retry, setRetry] = useState(null)
    const [conversationId, setConversationId] = useState(null)
    const panelRef = useRef(null)
    const inputRef = useRef(null)
    const launcherRef = useRef(null)
    const bottomRef = useRef(null)

    const canAsk = !busy && (student || quota?.can_ask_question === true)
    const conversationCount = useMemo(() => history.length, [history.length])

    useEffect(() => {
        const checkDialogs = () => setModalOpen(Boolean(document.querySelector('dialog[open], [role="dialog"][aria-modal="true"]')))
        checkDialogs()
        const observer = new MutationObserver(checkDialogs)
        observer.observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['open', 'aria-modal'] })
        return () => observer.disconnect()
    }, [])

    useEffect(() => {
        if (!open || minimized) return
        inputRef.current?.focus()
    }, [open, minimized])

    useEffect(() => {
        bottomRef.current?.scrollIntoView({ behavior: 'smooth', block: 'end' })
    }, [messages, busy])

    useEffect(() => {
        if (!open) return undefined
        const onKeyDown = (event) => {
            if (event.key === 'Escape') {
                setOpen(false)
                setMinimized(false)
                launcherRef.current?.focus()
            }
        }
        document.addEventListener('keydown', onKeyDown)
        if (window.matchMedia('(max-width: 639px)').matches) {
            const previousOverflow = document.body.style.overflow
            document.body.style.overflow = 'hidden'
            return () => {
                document.body.style.overflow = previousOverflow
                document.removeEventListener('keydown', onKeyDown)
            }
        }
        return () => document.removeEventListener('keydown', onKeyDown)
    }, [open])

    const refreshQuota = useCallback(async (signal) => {
        const data = await getAssistantQuota(signal)
        setQuota(data)
        return data
    }, [])

    const refreshHistory = useCallback(async (signal) => {
        if (!student) return
        setHistoryBusy(true)
        try { setHistory(await getConversations(signal)) }
        finally { setHistoryBusy(false) }
    }, [student])



    function dismissInvite() {
        setInvite(false)
        try { localStorage.setItem(invitationKey, '1') } catch { /* The invitation still stays dismissed for this session. */ }
    }

    async function openAssistant() {
        dismissInvite()
        setError('')
        setOpen(true)
        setMinimized(false)
        try {
            await refreshQuota()
            if (student) await refreshHistory()
        } catch { setError(language.error) }
    }

    function startNewConversation() {
        setConversationId(null)
        setMessages([])
        setQuestion('')
        setError('')
        setRetry(null)
        setShowHistory(false)
    }

    async function selectConversation(id) {
        setBusy(true)
        setError('')
        try {
            const response = await getConversation(id)
            setConversationId(response.id)
            setMessages((response.messages ?? []).map((message) => ({
                role: message.role,
                answer: message.body,
                locale: response.locale ?? locale,
                claims: [],
            })))
            setShowHistory(false)
        } catch { setError(language.error) }
        finally { setBusy(false) }
    }

    async function submit(event, value = question, replay = null) {
        event?.preventDefault()
        const text = value.trim()
        if (!text || !canAsk || !visibleRole) return
        setBusy(true)
        setError('')
        setRetry(null)
        setQuestion('')
        setMessages((current) => [...current, { role: 'user', answer: text, locale }])
        const idempotencyKey = replay?.idempotencyKey ?? crypto.randomUUID()
        let activeConversation = replay?.conversationId ?? conversationId
        try {
            if (student && !activeConversation) {
                const created = await createConversation(locale)
                activeConversation = created.id
                setConversationId(activeConversation)
            }
            const response = await askAssistant({
                question: text,
                locale,
                conversationId: activeConversation,
                idempotencyKey,
            })
            setMessages((current) => [...current, {
                role: 'assistant',
                answer: response.answer,
                locale: response.locale ?? locale,
                claims: response.claims ?? [],
            }])
            setRetry(null)
            if (!student) {
                setQuota((current) => current ? {
                    ...current,
                    questions_used: response.questions_used ?? current.questions_used,
                    questions_remaining: response.questions_remaining ?? current.questions_remaining,
                    can_ask_question: response.can_ask_question ?? current.can_ask_question,
                } : current)
            }
            if (student) await refreshHistory()
        } catch {
            setMessages((current) => current.slice(0, -1))
            setError(language.error)
            setRetry({ question: text, conversationId: activeConversation, idempotencyKey })
            try { await refreshQuota() } catch { /* Keep the last server quota value. */ }
        } finally { setBusy(false) }
    }

    async function removeConversation(id) {
        try {
            await deleteConversation(id)
            setHistory((current) => current.filter((item) => item.id !== id))
            if (conversationId === id) startNewConversation()
        } catch { setError(language.error) }
    }

    async function removeAllConversations() {
        try {
            await deleteAllConversations()
            setHistory([])
            startNewConversation()
        } catch { setError(language.error) }
    }

    if (!visibleRole || hiddenRoute || modalOpen) return null

    const content = <div dir={direction} className="font-sans">
        {invite && !open && <div className="fixed bottom-[calc(env(safe-area-inset-bottom)+5.25rem)] right-4 z-[61] w-[min(19rem,calc(100vw-2rem))] rounded-2xl border border-line bg-surface p-4 text-start shadow-lg motion-safe:animate-[assistant-pop_180ms_ease-out] motion-reduce:animate-none sm:right-5">
            <button type="button" aria-label={language.closeInvitation} onClick={dismissInvite} className="absolute end-2 top-2 grid size-8 place-items-center rounded-full text-muted hover:bg-soft-surface focus-visible:outline-2"><X size={16} /></button>
            <button type="button" onClick={openAssistant} className="block w-full pe-5 text-start">
                <span className="block font-extrabold text-forest">{language.invitation}</span>
                <span className="mt-1 block text-sm text-muted">{language.invitationHelp}</span>
            </button>
        </div>}

        {open && <section ref={panelRef} role="dialog" aria-label={language.title} aria-modal="false"
            className={`fixed inset-x-2 bottom-[calc(env(safe-area-inset-bottom)+5.25rem)] z-[60] flex ${minimized ? 'h-16' : 'h-[min(42rem,calc(100dvh-7rem))]'} flex-col overflow-hidden rounded-2xl border border-line bg-surface text-heading shadow-2xl motion-safe:animate-[assistant-pop_180ms_ease-out] motion-reduce:animate-none sm:inset-x-auto sm:bottom-24 sm:right-5 sm:w-[min(25rem,calc(100vw-2.5rem))]`}>
            <header className="flex shrink-0 items-center justify-between gap-3 border-b border-line bg-forest px-4 py-3 text-white">
                <div className="flex min-w-0 items-center gap-3">
                    <span className="grid size-10 shrink-0 place-items-center rounded-full bg-white/15"><Bot size={22} aria-hidden="true" /></span>
                    <div className="min-w-0">
                        <h2 className="truncate font-extrabold">{language.title}</h2>
                        {!student && quota && <p className="text-xs text-white/80">{language.remaining}: {quota.questions_remaining ?? 0}/3</p>}
                    </div>
                </div>
                <div className="flex shrink-0 items-center gap-1">
                    {student && <button type="button" onClick={startNewConversation} aria-label={language.newChat} className="grid size-9 place-items-center rounded-full hover:bg-white/15 focus-visible:outline-2"><Plus size={18} /></button>}
                    <button type="button" onClick={() => setMinimized((value) => !value)} aria-label={minimized ? language.restore : language.minimize} className="grid size-9 place-items-center rounded-full hover:bg-white/15 focus-visible:outline-2">{minimized ? <ChevronDown size={18} /> : <Minimize2 size={17} />}</button>
                    <button type="button" onClick={() => { setOpen(false); setMinimized(false); launcherRef.current?.focus() }} aria-label={language.close} className="grid size-9 place-items-center rounded-full hover:bg-white/15 focus-visible:outline-2"><X size={19} /></button>
                </div>
            </header>

            {!minimized && <>
                <div className="min-h-0 flex-1 overflow-y-auto overscroll-contain p-3 sm:p-4" aria-live="polite">
                    {messages.length === 0 && <div className="grid gap-3 py-3">
                        <p className="flex items-start gap-2 text-sm text-muted"><CircleHelp size={18} className="mt-0.5 shrink-0 text-forest" />{language.empty}</p>
                        <div className="grid gap-2">
                            {language.suggestions.map((suggestion) => <button key={suggestion} type="button" disabled={!canAsk} onClick={() => submit(null, suggestion)}
                                className="rounded-xl border border-line px-3 py-2 text-start text-sm hover:border-forest/40 hover:bg-soft-surface disabled:cursor-not-allowed disabled:opacity-50">{suggestion}</button>)}
                        </div>
                    </div>}
                    <div className="grid gap-3">
                        {messages.map((message, index) => <article key={`${index}-${message.role}`} dir={message.locale === 'ar' ? 'rtl' : message.locale === 'en' ? 'ltr' : direction}
                            className={`max-w-[92%] whitespace-pre-wrap rounded-2xl px-3 py-2.5 text-sm leading-6 ${message.role === 'user' ? 'ms-auto bg-forest text-white' : 'me-auto border border-line bg-ivory text-heading'}`}>
                            {message.answer}
                            {message.role === 'assistant' && message.claims?.some((claim) => claim.type === 'platform_fact') && <div className="mt-2 flex flex-wrap gap-1.5">
                                {message.claims.map((claim, claimIndex) => <AssistantLink key={`${claim.fact_id}-${claimIndex}`} claim={claim} labels={language.links} />)}
                            </div>}
                        </article>)}
                        {busy && <div className="me-auto flex items-center gap-2 text-sm text-muted"><LoaderCircle size={16} className="animate-spin" />{language.sending}</div>}
                        {error && <div role="alert" className="rounded-xl border border-danger/30 bg-danger/5 p-3 text-sm text-danger">{error}{retry && <button type="button" className="ms-2 font-bold underline" onClick={() => submit(null, retry.question, retry)}>{language.retry}</button>}</div>}
                        {!student && quota?.can_ask_question === false && <div className="grid gap-2 rounded-xl bg-sand/40 p-3 text-sm">
                            <p>{language.login}</p>
                            <div className="flex flex-wrap gap-2"><Link className="primary-action" to="/login">{language.signIn}</Link><Link className="secondary-action" to="/register">{language.register}</Link></div>
                        </div>}
                        <div ref={bottomRef} />
                    </div>
                </div>

                {student && <div className="shrink-0 border-t border-line px-3 pt-2">
                    <button type="button" aria-expanded={showHistory} onClick={() => setShowHistory((value) => !value)} className="flex min-h-8 w-full items-center justify-between text-start text-xs font-bold text-muted hover:text-forest">
                        <span>{language.history}{conversationCount ? ` (${conversationCount})` : ''}</span><ChevronDown size={15} className={showHistory ? 'rotate-180' : ''} />
                    </button>
                    {showHistory && <div className="max-h-28 overflow-y-auto pb-2">
                        {historyBusy ? <p className="py-2 text-xs text-muted">{language.sending}</p> : history.length === 0 ? <p className="py-2 text-xs text-muted">{language.noHistory}</p> : <ul className="grid gap-1">
                            {history.map((item) => <li key={item.id} className="flex items-center gap-1">
                                <button type="button" onClick={() => selectConversation(item.id)} className={`min-w-0 flex-1 truncate rounded-lg px-2 py-1.5 text-start text-xs hover:bg-soft-surface ${conversationId === item.id ? 'bg-soft-surface font-bold' : ''}`}>
                                    {item.locale === 'en' ? 'English conversation' : 'محادثة عربية'} · {item.messages_count}
                                </button>
                                <button type="button" aria-label={`${language.delete} ${item.id}`} onClick={() => removeConversation(item.id)} className="grid size-7 place-items-center rounded-lg text-danger hover:bg-danger/5"><Trash2 size={14} /></button>
                            </li>)}
                        </ul>}
                        {history.length > 0 && <button type="button" onClick={removeAllConversations} className="mt-1 text-xs font-bold text-danger underline">{language.deleteAll}</button>}
                    </div>}
                </div>}

                {!student && quota?.can_ask_question === false ? null : <form onSubmit={submit} className="flex shrink-0 items-end gap-2 border-t border-line p-3">
                    <label htmlFor="floating-assistant-question" className="sr-only">{language.placeholder}</label>
                    <textarea ref={inputRef} id="floating-assistant-question" rows={2} maxLength={2000} value={question} onChange={(event) => setQuestion(event.target.value)}
                        placeholder={language.placeholder} disabled={!canAsk} onKeyDown={(event) => { if (event.key === 'Enter' && !event.shiftKey) { event.preventDefault(); submit(event) } }}
                        className="min-h-11 min-w-0 flex-1 resize-none rounded-xl border border-line bg-white px-3 py-2 text-sm outline-none focus:border-forest disabled:bg-soft-surface" />
                    <button type="submit" disabled={!canAsk || !question.trim()} aria-label={language.send} className="grid size-11 shrink-0 place-items-center rounded-xl bg-forest text-white hover:bg-forest-hover disabled:cursor-not-allowed disabled:opacity-50"><Send size={17} /></button>
                </form>}
            </>}
        </section>}

        <button ref={launcherRef} type="button" aria-label={language.title} aria-expanded={open} onClick={open ? () => { setOpen(false); setMinimized(false) } : openAssistant}
            className="fixed bottom-[calc(env(safe-area-inset-bottom)+1rem)] right-4 z-[62] grid size-14 place-items-center rounded-full bg-forest text-white shadow-xl transition-transform hover:scale-105 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-forest motion-reduce:transition-none sm:right-5">
            {open ? <X size={23} aria-hidden="true" /> : <span className="relative"><MessageCircle size={25} aria-hidden="true" /><span className="absolute -end-1 -top-1 grid size-3 place-items-center rounded-full border-2 border-forest bg-white" /></span>}
        </button>
    </div>

    return createPortal(content, document.body)
}
