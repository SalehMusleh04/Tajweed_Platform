import { useEffect, useState } from 'react'
import { BookOpen, CalendarDays, Coins, GraduationCap, Search, Video, ChevronDown } from 'lucide-react'
import { Link, useLocation, useSearchParams } from 'react-router-dom'
import { PublicWebsite } from '../../layouts/website/WebsiteLayout'
import { useLocale } from '../../shared/i18n/locale'
import { button, panel, primary } from '../teacher-discovery/teacherProfile'
import faq from './faqContent'
import { terms, privacy } from './policyDrafts'

const pages = {
    '/how-it-works': [['كيف تعمل المنصة؟', 'How It Works'],
        ['تعرّف على رحلة التعلّم في تجويد، من اختيار المعلّم إلى متابعة تقدّمك في التلاوة.',
            'Explore the Tajweed learning journey, from choosing a teacher to tracking your recitation progress.']],
    '/about': [['من نحن', 'About Us'],
        ['تجويد منصة تربط الطلاب بمعلّمي القرآن والتجويد في دروس فردية مباشرة عبر الإنترنت.',
            'Tajweed connects students with Quran and Tajweed teachers for live one-to-one online lessons.']],
    '/contact': [['تواصل معنا', 'Contact Us'],
        ['ابدأ بمركز المساعدة أو استخدم مسار البلاغ المخصص إذا كانت المشكلة تتعلّق بدرس أو بالسلامة.',
            'Start with the Help Center or use the dedicated reporting option for a lesson or safety concern.']],
    '/help-center': [['مركز المساعدة', 'Help Center'],
        ['ابحث عن إجابة حول حسابك أو دروسك أو اشتراكك.',
            'Find answers about your account, lessons or subscription.']],
    '/faq': [['الأسئلة الشائعة', 'Frequently Asked Questions'],
        ['إجابات عن الحجز والتجربة المجانية ورصيد التعلّم والتقييمات.',
            'Answers about bookings, the free trial, Learning Credits and reviews.']],
    '/terms': [['الشروط والأحكام', 'Terms & Conditions'],
        ['مسودة للمراجعة توضّح قواعد الحساب والدروس والحجوزات والاشتراكات.',
            'A draft for review covering account, lesson, booking and subscription rules.']],
    '/privacy': [['سياسة الخصوصية', 'Privacy Policy'],
        ['مسودة للمراجعة توضّح أنواع البيانات التي يستخدمها التطبيق وصلاحيات الوصول إليها.',
            'A draft for review explaining what information the application uses and who can access it.']],
}
const steps = [
    [Search, 'اختر معلّمًا', 'Find a teacher', 'تصفّح المعلّمين المعتمدين وقارن الدروس التي يقدمونها ومواعيدهم.',
        'Browse approved teachers and compare their offerings and availability.', '/find-teachers'],
    [BookOpen, 'استكشف المنهج', 'Explore the curriculum', 'اختر من المستويات التأسيسي والتكميلي والمتقدم. يحدّد كل عرض الدرس المنهجي الذي يقدّمه المعلّم.',
        'Explore Foundation, Intermediate and Advanced levels. Offerings are tied to the curriculum lesson each teacher teaches.', '/curriculum'],
    [CalendarDays, 'اختر درسًا وموعدًا', 'Choose a lesson and time', 'اختر معلّمًا وعرضًا متاحًا ومدة 30 أو 45 أو 60 دقيقة، ثم حدّد الموعد.',
        'Choose a teacher and an available 30-, 45- or 60-minute offering, then select a time.'],
    [Coins, 'احجز بالتجربة أو الاشتراك', 'Book a trial or use a subscription', 'يمكن للطالب المؤهّل تجربة حصة اختيارية مدتها 30 دقيقة لدى معلّم مشارك. يحتاج الدرس المدفوع إلى اشتراك يغطي الموعد ورصيد كافٍ.',
        'Eligible students can try an optional 30-minute lesson with a participating teacher. Paid lessons require a subscription that covers the time slot and enough Learning Credits.', '/pricing'],
    [Video, 'احضر الدرس', 'Attend the lesson', 'افتح تفاصيل الحجز المؤكّد للانضمام من خلال الرابط الخارجي الذي يضيفه المعلّم قبل الدرس.',
        'Open the confirmed booking details to join through the external meeting link provided by the teacher.'],
    [GraduationCap, 'تابع تقدّمك', 'Track your progress', 'راجع تقارير المعلّم وملاحظاته وتوصياته عند توفرها. يستند إتقان دروس المنهج إلى التقييم التعليمي.',
        'Read teacher reports, feedback and recommendations when available. Curriculum mastery is based on recorded assessments.'],
]
const creditSteps = [
    ['يصدر كامل رصيد التعلّم عند تفعيل الاشتراك.', 'All Learning Credits are issued when the subscription is activated.'],
    ['يُحجز سعر الدرس بالرصيد عند الحجز، وتُسوّى الأرصدة وفق نتيجة الحجز.', 'The lesson price in credits is reserved at booking and settled according to the outcome.'],
    ['ينتهي الرصيد مع مدة الاشتراك ولا يُرحّل المتبقي.', 'Credits expire at the end of the subscription term. Unused credits do not roll over.'],
]

const textStyle = 'max-w-prose text-sm leading-relaxed text-muted sm:text-base'
const headingStyle = 'text-xl font-extrabold sm:text-2xl'
const focusStyle = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-forest'
const faqPath = '/faq'
const helpPath = '/help-center'

function useCopy() {
    const { locale } = useLocale()
    return locale === 'en' ? 1 : 0
}

function Answer({ entry, open, compact = false }) {
    const lang = useCopy()
    const [question, answer, to] = entry
    return <details open={open} className={compact ? 'border-b border-line last:border-0' : 'rounded-control border border-line bg-surface px-3'}>
        <summary className={'flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 rounded-control py-2 font-bold marker:hidden [&::-webkit-details-marker]:hidden ' + focusStyle}>
            <span>{question[lang]}</span><ChevronDown aria-hidden="true" size={17} className="shrink-0" />
        </summary>
        <div className="grid justify-items-start gap-1 pb-3">
            <p className={textStyle}>{answer[lang]}</p>
            {to && <Link to={to} aria-label={(lang ? 'Open related page for ' : 'عرض الصفحة المرتبطة بسؤال ') + question[lang]}
                className={'inline-flex min-h-9 items-center rounded-sm text-sm font-bold underline underline-offset-4 ' + focusStyle}>
                {lang ? 'Open related page' : 'عرض الصفحة المرتبطة'}</Link>}
        </div>
    </details>
}

function QuestionsPreview({ entries }) {
    const lang = useCopy()
    return <section className={panel + ' grid gap-2'}>
        <h2 className={headingStyle}>{lang ? 'Common questions' : 'أسئلة شائعة'}</h2>
        <div>{entries.map(entry => <Answer key={entry[0][1]} entry={entry} compact />)}</div>
        <Link to={faqPath} className={button + ' justify-self-start'}>{lang ? 'View all FAQs' : 'عرض كل الأسئلة الشائعة'}</Link>
    </section>
}

function HowItWorks() {
    const lang = useCopy()
    return <>
        <ol className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            {steps.map(([Icon, ar, en, arText, enText, to], index) => <li key={en} className={panel + ' flex flex-col items-start gap-3'}>
                <div className="flex items-center gap-2">
                    <span className="grid size-9 place-items-center rounded-control bg-soft-surface"><Icon size={18} aria-hidden="true" /></span>
                    <bdi className="text-sm font-bold text-muted">{index + 1}</bdi>
                </div>
                <h2 className="text-lg font-extrabold">{lang ? en : ar}</h2>
                <p className={textStyle}>{lang ? enText : arText}</p>
                {to && <Link to={to} className={button + ' mt-auto'}>{{
                    '/find-teachers': ['ابحث عن معلم', 'Find Teachers'],
                    '/curriculum': ['استكشف المنهج', 'Explore Curriculum'],
                    '/pricing': ['عرض الاشتراكات', 'View Plans'],
                }[to][lang]}</Link>}
            </li>)}
        </ol>
        <section className="grid gap-2 rounded-card bg-soft-surface p-4 sm:p-5">
            <h2 className={headingStyle}>{lang ? 'How Learning Credits work' : 'كيف يعمل رصيد التعلّم؟'}</h2>
            <ul className="grid list-disc gap-1 ps-5 text-sm leading-relaxed sm:text-base">{creditSteps.map(line => <li key={line[1]}>{line[lang]}</li>)}</ul>
        </section>
        <QuestionsPreview entries={[faq[2].articles[0], faq[3].articles[3], faq[4].articles[1]]} />
        <div className="flex flex-wrap gap-2">
            <Link to="/find-teachers" className={primary}>{lang ? 'Find Teachers' : 'ابحث عن معلم'}</Link>
            <Link to="/curriculum" className={button}>{lang ? 'Explore Curriculum' : 'استكشف المنهج'}</Link>
        </div>
    </>
}

const about = [
    [['مهمتنا المقترحة', 'Proposed mission'],
        ['تيسير تعلّم تلاوة القرآن والتجويد من خلال دروس فردية واضحة الخطوات، تراعي احتياج الطالب ووقته.',
            'Make Quran recitation and Tajweed easier to learn through structured individual lessons that fit each learner’s needs and schedule.']],
    [['رؤيتنا المقترحة', 'Proposed vision'],
        ['مسار تعلّم يساعد الطالب على تحسين تلاوته بثقة، مع معلّم مناسب وتقدّم يمكن متابعته.',
            'A learning path that helps students improve their recitation with confidence, a suitable teacher and visible progress.']],
    [['التعليم والخصوصية', 'Learning and privacy'],
        ['يعتمد التعلّم على دروس فردية ومواعيد مرنة ومنهج يبدأ من التأسيس. يراجع فريق الإدارة مستندات اعتماد المعلّمين، ويُسجّل المعلّم تقدّم الطالب في تقارير خاصة بالحسابات المخوّلة.',
            'Students learn through individual lessons, flexible scheduling and a curriculum that starts with the foundations. Administrators review teacher verification documents. Teachers record progress in reports available to authorized accounts.']],
]
function About() {
    const lang = useCopy()
    return <>
        <p className={textStyle}>{lang ? 'Tajweed initially focuses on Jordan and supports Arabic and English.' : 'تركّز تجويد في مرحلتها الأولى على الأردن، وتدعم العربية والإنجليزية.'}</p>
        <div className="grid gap-4 md:grid-cols-3">{about.map(([heading, body]) =>
            <section key={heading[1]} className={panel + ' grid content-start gap-2'}><h2 className={headingStyle}>{heading[lang]}</h2>
                <p className={textStyle}>{body[lang]}</p></section>)}</div>
        <div className="flex flex-wrap gap-2">
            <Link to="/curriculum" className={primary}>{lang ? 'Explore Curriculum' : 'استكشف المنهج'}</Link>
            <Link to="/find-teachers" className={button}>{lang ? 'Find Teachers' : 'ابحث عن معلم'}</Link>
        </div>
    </>
}

function Contact({ account }) {
    const lang = useCopy()
    return <>
        <div className="grid gap-4 sm:grid-cols-2">
            <section className={panel + ' flex flex-col items-start gap-3'}>
                <h2 className={headingStyle}>{lang ? 'General enquiries' : 'الاستفسارات العامة'}</h2>
                <p className={textStyle}>{lang ? 'General contact channels are currently unavailable. Look up an answer in the Help Center.' :
                    'قنوات التواصل العام غير متاحة حاليًا. ابحث عن إجابة في مركز المساعدة.'}</p>
                <Link to={helpPath} className={primary + ' mt-auto'}>{lang ? 'Help Center' : 'مركز المساعدة'}</Link>
            </section>
            <section className={panel + ' flex flex-col items-start gap-3'}>
                <h2 className={headingStyle}>{lang ? 'Lesson and safety reports' : 'بلاغات الدروس والسلامة'}</h2>
                <p className={textStyle}>{lang ? 'Use the reporting option in your student account for inappropriate conduct or a lesson or safety concern.' :
                    'استخدم الإبلاغ من حساب الطالب عند حدوث تصرف غير مناسب أو مشكلة في درس أو بالسلامة.'}</p>
                {account?.role === 'student' ? <Link className={button + ' mt-auto'} to="/student/support">
                    {lang ? 'Open student reporting' : 'فتح الإبلاغ من حساب الطالب'}</Link>
                    : <Link className={button + ' mt-auto'} to="/login" state={{ from: '/student/support' }}>
                        {lang ? 'Sign in as a student to report' : 'سجّل دخولك كطالب للإبلاغ'}</Link>}
            </section>
        </div>
        <QuestionsPreview entries={[faq[3].articles[4], faq[7].articles[0]]} />
    </>
}

function normalize(value) {
    return value.normalize('NFKD').toLowerCase().replace(/\p{M}|ـ/gu, '').replace(/[أإآٱ]/g, 'ا').replace(/ى/g, 'ي').trim()
}

function KnowledgeBase({ directory }) {
    const lang = useCopy()
    const [search, setSearch] = useSearchParams()
    const [query, setQuery] = useState('')
    const requested = search.get('category')
    const category = faq.some(group => group.id === requested) ? requested : ''
    const words = normalize(query).split(/\s+/).filter(Boolean)
    const matches = faq.filter(group => !category || group.id === category).map(group => ({
        ...group,
        articles: group.articles.filter(([question, answer]) => {
            const content = normalize([...group.label, ...question, ...answer].join(' '))
            return words.every(word => content.includes(word))
        }),
    })).filter(group => group.articles.length)
    const count = matches.reduce((total, group) => total + group.articles.length, 0)
    return <>
        <section className={panel + ' grid gap-3'} aria-label={lang ? 'Search and filter' : 'البحث والتصفية'}>
            <div className="grid items-end gap-2 sm:grid-cols-[minmax(0,1fr)_auto]">
                <label className="grid gap-1 text-sm font-bold">
                    {lang ? 'Search help topics' : 'ابحث في موضوعات المساعدة'}
                    <span className="flex min-w-0 items-center gap-2 rounded-control border border-line px-3 focus-within:outline-2 focus-within:outline-forest">
                        <Search size={18} aria-hidden="true" className="shrink-0" />
                        <input type="search" value={query} maxLength={150}
                            onChange={event => setQuery(event.target.value)} dir="auto"
                            className="min-h-11 min-w-0 flex-1 bg-transparent font-normal outline-none"
                            placeholder={lang ? 'For example: reschedule' : 'مثال: تغيير الموعد'} />
                    </span>
                </label>
                {query && <button className={button + ' justify-self-start'} onClick={() => setQuery('')}>
                    {lang ? 'Clear search' : 'مسح البحث'}</button>}
            </div>
            <label className="grid gap-1 text-sm font-bold sm:max-w-xs">
                {lang ? 'Category' : 'الفئة'}
                <select className={'min-h-11 rounded-control border border-line bg-surface px-3 font-normal ' + focusStyle}
                    value={category} onChange={event => setSearch(event.target.value ? { category: event.target.value } : {})}>
                    <option value="">{lang ? 'All categories' : 'كل الفئات'}</option>
                    {faq.map(group => <option value={group.id} key={group.id}>{group.label[lang]}</option>)}
                </select>
            </label>
        </section>
        {directory && !category && !words.length && <section className="grid gap-2">
            <h2 className={headingStyle}>{lang ? 'Browse by topic' : 'تصفّح حسب الموضوع'}</h2>
            <ul className="grid grid-cols-1 gap-3 min-[400px]:grid-cols-2 sm:grid-cols-3">{faq.map(group => <li key={group.id}>
                <Link to={'?category=' + group.id} className={button + ' h-full w-full text-center'}>{group.label[lang]}</Link>
            </li>)}</ul>
        </section>}
        {(words.length > 0 || category) && <p className="text-sm text-muted" role="status">
            {lang ? 'Results' : 'النتائج'} <bdi>{count}</bdi></p>}
        {count === 0 && <p className={panel}>{lang ? 'No matching answers. Try another search term or category.' :
            'لا توجد إجابات مطابقة. جرّب كلمة أخرى أو غيّر الفئة.'}</p>}
        {matches.map(group => <section key={group.id} className="grid gap-2">
            <h2 className={headingStyle}>{group.label[lang]}</h2>
            {group.articles.map(entry => <Answer key={entry[0][1]} entry={entry} open={words.length ? true : undefined} />)}
        </section>)}
        <div className="flex flex-wrap gap-2">
            <Link to={directory ? faqPath : helpPath} className={button}>{directory
                ? lang ? 'Frequently Asked Questions' : 'الأسئلة الشائعة'
                : lang ? 'Help Center' : 'مركز المساعدة'}</Link>
            <Link to="/contact" className={button}>{lang ? 'Contact Us' : 'تواصل معنا'}</Link>
        </div>
    </>
}

function Policy({ document }) {
    const lang = useCopy()
    const sections = document === 'terms' ? terms : privacy
    return <div className="grid items-start gap-4 md:grid-cols-[12rem_minmax(0,1fr)]">
        <nav aria-label={lang ? 'On this page' : 'محتويات الصفحة'} className={panel + ' grid gap-2 md:sticky md:top-24'}>
            <h2 className="font-extrabold">{lang ? 'On this page' : 'محتويات الصفحة'}</h2>
            <ul className="grid gap-1">
                {sections.map(([id, heading]) => <li key={id}><Link className={'inline-flex min-h-8 items-center rounded-sm text-sm underline-offset-4 hover:underline ' + focusStyle}
                    to={'#' + id}>{heading[lang]}</Link></li>)}
            </ul>
        </nav>
        <div className={panel + ' grid gap-4'}>
            <p className="rounded-control border border-line bg-soft-surface p-3 text-sm font-bold">{lang
                ? 'Draft for business and legal review. Approval is pending.'
                : 'مسودة بانتظار مراجعة الأعمال والمراجعة القانونية والاعتماد.'}</p>
            {sections.map(([id, heading, body, to]) => <section id={id} key={id} tabIndex={-1} className="scroll-mt-24 border-t border-line pt-3">
                <h2 className="mb-1 text-lg font-extrabold">{heading[lang]}</h2>
                <p className={textStyle}>{body[lang]}</p>
                {to && <Link to={to} className={button + ' mt-2'}>{pages[to][0][lang]}</Link>}
            </section>)}
        </div>
    </div>
}

export default function SupportingPages() {
    const { pathname, hash } = useLocation()
    const path = pathname.replace(/\/$/, '').toLowerCase()
    useEffect(() => {
        const sections = path === '/terms' ? terms : path === '/privacy' ? privacy : []
        const target = sections.find(([id]) => hash === '#' + id)
        if (target) {
            const section = document.getElementById(target[0])
            section?.scrollIntoView({ block: 'start' })
            section?.focus({ preventScroll: true })
        } else if (!hash) window.scrollTo({ top: 0, behavior: 'instant' })
    }, [path, hash])
    const [[ar, en], descriptions] = pages[path]
    const lang = useCopy()
    const title = lang ? en : ar
    const description = descriptions[lang]
    return <PublicWebsite metadata={{ title, description }}>{account =>
        <main key={path} className="mx-auto grid w-full max-w-6xl gap-5 px-4 py-6 sm:px-6 sm:py-8">
            <header className="grid gap-2 border-b border-line pb-4">
                <h1 className="text-3xl font-extrabold sm:text-4xl">{title}</h1>
                <p className={textStyle}>{description}</p>
            </header>
            {path === '/how-it-works' && <HowItWorks />}
            {path === '/about' && <About />}
            {path === '/contact' && <Contact account={account} />}
            {path === helpPath && <KnowledgeBase directory />}
            {path === faqPath && <KnowledgeBase />}
            {path === '/terms' && <Policy document="terms" />}
            {path === '/privacy' && <Policy document="privacy" />}
        </main>}
    </PublicWebsite>
}
