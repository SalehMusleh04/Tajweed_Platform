import learningImage from '../../assets/tajweed-hero-learning.jpg'
import heroSmall from '../../assets/tajweed-hero-learning-480.webp'
import heroMedium from '../../assets/tajweed-hero-learning-800.webp'
import heroLarge from '../../assets/tajweed-hero-learning-1199.webp'
import { useEffect, useRef, useState } from 'react'
import { loadPublicCollection } from './publicDataCache'
import api from '../../shared/api/axiosClient'
import useRequest from '../../shared/api/useRequest'
import { useLocale } from '../../shared/i18n/locale'
import { Link } from 'react-router-dom'
import { loadProgress } from '../progress/progressApi'
import { heroActions, resolveStudentHero } from './heroActions'
import { aiAssistantEnabled, roleFeatureUnavailable } from '../../config/features'
import faqContent from '../supporting-pages/faqContent'
import {
    ArrowUp, BadgeCheck, BookOpen, BookOpenCheck, CalendarDays, Check,
    ChevronDown, CircleDollarSign, GraduationCap, Layers3, ListChecks,
    Sparkles, Sprout, Star, Target, UserRound, UsersRound,
} from 'lucide-react'
import styles from './LandingPage.module.css'

const loadPlans = (signal) => loadPublicCollection('plans', '/api/subscription-purchase/plans', signal, 15_000)

const loadCurriculum = (signal) => loadPublicCollection('curriculum', '/api/curriculum/', signal)

const loadFeaturedTeachers = async (signal, key) => key
    ? (await api.get('/api/teacher-discovery?sort=rating&page=1', { signal, skipSessionCheck: true })).data
    : null

const levelIcons = { foundation: Sprout, intermediate: Layers3, advanced: GraduationCap }
const durations = { 1: 'شهر واحد', 3: '3 أشهر', 6: '6 أشهر', 12: '12 شهرًا' }
const roleDestinations = { admin: '/admin', teacher: '/teacher' }

function loadStudentState(signal, key) {
    if (!key) return null
    const [id, canBook] = key.split(':')
    return resolveStudentHero((path) => loadProgress(signal, path), Number(id), canBook === 'true')
}

const benefits = [
    { icon: BadgeCheck, title: 'معلمون معتمدون', text: 'تصفّح ملفات المعلّمين المعتمدين واختر من يناسب هدفك التعليمي.' },
    { icon: BookOpenCheck, title: 'جلسات فردية', text: 'تعلّم مباشرة مع المعلّم في درس يركّز على احتياجاتك.' },
    { icon: CalendarDays, title: 'مواعيد مرنة تناسبك', text: 'اطّلع على المواعيد المتاحة واحجز الوقت المناسب لك.' },
    { icon: Target, title: 'منهج متدرّج', text: 'ابدأ من المستوى التأسيسي وتقدّم عبر موضوعات مرتّبة.' },
]

const steps = [
    { icon: BookOpen, title: 'أنشئ حسابًا للطالب', text: 'سجّل حسابك وابدأ باستكشاف المنصة.', to: '/register?role=student', action: 'إنشاء حساب' },
    { icon: CircleDollarSign, title: 'اختر خطة التعلّم', text: 'قارن المدد والأرصدة المتاحة واختر ما يناسبك.', to: '/pricing', action: 'عرض الخطط' },
    { icon: CalendarDays, title: 'اختر المعلّم والموعد', text: 'تصفّح المعلّمين ودروسهم ومواعيدهم المتاحة.', to: '/find-teachers', action: 'تصفّح المعلّمين' },
    { icon: ListChecks, title: 'تعلّم وتابع تقدّمك', text: 'احضر دروسك وراجع تقدّمك التعليمي من حسابك.', to: '/how-it-works', action: 'كيف تعمل المنصة؟' },
]

function SectionHeading({ id, kicker, title, text, light = false }) {
    return <header className={styles.sectionHeading} data-light={light || undefined}>
        {kicker && <p className={styles.kicker}>{kicker}</p>}
        <h2 id={id}>{title}</h2>
        {text && <p>{text}</p>}
    </header>
}

function SectionError({ request, t }) {
    if (request.loading) return <p className={styles.loading} role="status">{t('جارٍ التحميل…')}</p>
    if (!request.error) return null
    return <div className={styles.loadError} role="alert">
        <p>{t('تعذّر تحميل البيانات.')}</p>
        <button type="button" onClick={request.refetch}>{t('إعادة المحاولة')}</button>
    </div>
}

function Benefits({ t }) {
    return <section className={styles.section} aria-labelledby="landing-benefits">
        <SectionHeading id="landing-benefits" kicker={t('تعلّم يراعي رحلتك')} title={t('لماذا تتعلّم عبر تجويد؟')}
            text={t('نجمع بين المعلّم والمنهج والمواعيد في تجربة واحدة تساعدك على مواصلة التعلّم بثبات.')} />
        <div className={styles.benefitLayout}>
            <aside className={styles.benefitNote}>
                <span className={styles.largeIcon}><BookOpenCheck size={34} aria-hidden="true" /></span>
                <h3>{t('تعلّم واضح من أول خطوة')}</h3>
                <p>{t('اعرف ما ستدرسه، اختر معلّمك، ثم تابع الدروس والتقدّم من حسابك.')}</p>
                <Link to="/how-it-works">{t('كيف تعمل المنصة؟')}</Link>
            </aside>
            <div className={styles.benefitGrid}>
                {benefits.map(({ icon: Icon, title, text }) => <article className={styles.benefitCard} key={title}>
                    <span className={styles.cardIcon}><Icon size={21} aria-hidden="true" /></span>
                    <h3>{t(title)}</h3>
                    <p>{t(text)}</p>
                </article>)}
            </div>
        </div>
    </section>
}

function Programs({ request, t, locale }) {
    const number = new Intl.NumberFormat(locale)
    return <section className={styles.programSection} aria-labelledby="landing-programs">
        <div className={styles.section}>
            <SectionHeading id="landing-programs" kicker={t('منهج تعليمي منظّم')} title={t('تقدّم في التلاوة على مراحل')}
                text={t('استكشف مستويات المنهج المنشورة واختر نقطة البداية المناسبة لك.')} />
            <SectionError request={request} t={t} />
            {request.data?.length > 0 && <div className={styles.programGrid}>
                {request.data.map((level) => {
                    const Icon = levelIcons[level.key] ?? BookOpen
                    return <article className={styles.programCard} key={level.key}>
                        <span className={styles.programIcon}><Icon size={24} aria-hidden="true" /></span>
                        <h3>{t(level.name)}</h3>
                        <p className={styles.programStats}>
                            <span>{t('الموضوعات')} · <bdi>{number.format(level.topic_count)}</bdi></span>
                            <span>{t('الدروس')} · <bdi>{number.format(level.lesson_count)}</bdi></span>
                        </p>
                        {locale === 'ar' && level.outcomes?.length > 0 && <ul className={styles.outcomes}>
                            {level.outcomes.slice(0, 2).map((outcome) => <li key={outcome}><Check size={15} aria-hidden="true" />{t(outcome)}</li>)}
                        </ul>}
                        <Link className={styles.textLink} to={'/curriculum/' + level.key}>{t('استكشف المستوى')}</Link>
                    </article>
                })}
            </div>}
            {request.data?.length === 0 && <p className={styles.loading}>{t('لا توجد مستويات منشورة حاليًا.')}</p>}
        </div>
    </section>
}

function Subscriptions({ request, t, locale }) {
    const number = new Intl.NumberFormat(locale)
    return <section className={styles.section} id="landing-subscriptions" aria-labelledby="landing-subscriptions-title">
        <SectionHeading id="landing-subscriptions-title" kicker={t('رصيد التعلّم')} title={t('اختر الخطة المناسبة لرحلتك')}
            text={t('تُضاف الأرصدة عند نجاح الدفع، وتستخدمها لحجز الدروس مع المعلّمين.')} />
        <SectionError request={request} t={t} />
        {request.data?.length > 0 && <div className={styles.planGrid}>
            {request.data.map((plan) => <article className={styles.planCard} key={plan.id}>
                <div className={styles.planTop}>
                    <h3><bdi>{t(plan.name)}</bdi></h3>
                    <p className={styles.planDuration}>{t(durations[plan.duration_months])}</p>
                </div>
                <p className={styles.planPrice}><bdi>{new Intl.NumberFormat(locale, { style: 'currency', currency: plan.checkout_currency ?? 'JOD', currencyDisplay: 'code' })
                    .format(Number(plan.checkout_amount ?? plan.price_jod))}</bdi></p>
                <p className={styles.planCredits}><CircleDollarSign size={18} aria-hidden="true" />
                    <bdi>{number.format(Number(plan.credits))}</bdi> {t('رصيد تعلّم')}</p>
                {plan.description && <p className={styles.planDescription} dir="auto">{t(plan.description)}</p>}
                <p className={styles.expiration}>{t('تنتهي الأرصدة غير المستخدمة بانتهاء مدة الاشتراك.')}</p>
                <Link className={styles.planAction} to={'/checkout/subscription/' + plan.id}>{t('اختر الاشتراك')}</Link>
            </article>)}
        </div>}
        {request.data?.length === 0 && <p className={styles.loading}>{t('لا توجد خطط اشتراك متاحة حاليًا.')}</p>}
        <p className={styles.planFootnote}>{t('الاشتراك دفعة واحدة، ولا يتجدّد تلقائيًا.')}</p>
    </section>
}

function HowItWorks({ t }) {
    return <section className={styles.stepsSection} aria-labelledby="landing-steps">
        <div className={styles.section}>
            <SectionHeading id="landing-steps" kicker={t('خطوات بسيطة')} title={t('كيف تبدأ رحلتك؟')}
                text={t('من إنشاء الحساب إلى متابعة التقدّم، كل خطوة تقودك إلى درس يناسبك.')} />
            <ol className={styles.stepsGrid}>
                {steps.map(({ icon: Icon, title, text, to, action }, index) => <li className={styles.stepCard} key={title}>
                    <span className={styles.stepNumber}>{String(index + 1).padStart(2, '0')}</span>
                    <span className={styles.cardIcon}><Icon size={21} aria-hidden="true" /></span>
                    <h3>{t(title)}</h3>
                    <p>{t(text)}</p>
                    <Link className={styles.textLink} to={to}>{t(action)}</Link>
                </li>)}
            </ol>
        </div>
    </section>
}

const opportunities = [
    { icon: UsersRound, title: 'ابحث عن معلّم', text: 'قارن ملفات المعلّمين ودروسهم وأسعارهم ومواعيدهم المتاحة.', to: '/find-teachers', action: 'اكتشف المعلّمين' },
    { icon: BookOpenCheck, title: 'استكشف المنهج', text: 'تعرّف إلى مستويات التأسيس والتكميلي والمتقدم وموضوعاتها.', to: '/curriculum', action: 'عرض المنهج' },
    { icon: CalendarDays, title: 'ابدأ بدرس يناسبك', text: 'اختر المعلّم والعرض والموعد المناسب من الخيارات المنشورة.', to: '/how-it-works', action: 'اعرف خطوات البداية' },
]

function LearningOpportunities({ t }) {
    return <section className={styles.opportunitySection} aria-labelledby="landing-opportunities">
        <div className={styles.section}>
            <SectionHeading id="landing-opportunities" kicker={t('تعلّم على طريقتك')}
                title={t('اكتشف فرص التعلّم المتاحة')} text={t('ابدأ من هدفك: ابحث عن معلّم، تعرّف إلى المنهج، أو افهم خطوات الحجز.')} />
            <div className={styles.opportunityGrid}>
                {opportunities.map(({ icon: Icon, title, text, to, action }) => <article className={styles.opportunityCard} key={title}>
                    <span className={styles.opportunityIcon}><Icon size={23} aria-hidden="true" /></span>
                    <h3>{t(title)}</h3>
                    <p>{t(text)}</p>
                    <Link className={styles.textLink} to={to}>{t(action)}</Link>
                </article>)}
            </div>
        </div>
    </section>
}

function FeaturedTeacherCard({ teacher, t, locale }) {
    const number = new Intl.NumberFormat(locale)
    const credits = new Intl.NumberFormat(locale, { maximumFractionDigits: 2 })
    return <article className={styles.featuredTeacherCard}>
        <div className={styles.teacherIdentity}>
            {teacher.avatar_url ? <img src={teacher.avatar_url} alt="" width="72" height="72" loading="lazy" />
                : <span className={styles.teacherAvatarFallback} aria-hidden="true"><UserRound size={30} /></span>}
            <div className={styles.teacherNameBlock}>
                <h3><bdi>{teacher.name}</bdi></h3>
                <p>{teacher.rating === null
                    ? t('لا توجد تقييمات بعد')
                    : <><Star size={15} aria-hidden="true" /> <bdi>{number.format(teacher.rating)}</bdi> / 5 · <bdi>{number.format(teacher.reviews)}</bdi> {t('تقييم')}</>}</p>
            </div>
        </div>
        <div className={styles.teacherMeta}>
            {teacher.experience !== null && <span>{t('سنوات الخبرة')} · <bdi>{number.format(teacher.experience)}</bdi></span>}
            <span>{t('يبدأ من')} <bdi>{credits.format(Number(teacher.price))}</bdi> {t('رصيد تعلّم')}</span>
            <span><bdi>{number.format(teacher.duration)}</bdi> {t('دقيقة')}</span>
        </div>
        <Link className={styles.teacherAction} to={'/teachers/' + teacher.id}>{t('عرض الملف')}</Link>
    </article>
}

function FeaturedTeachers({ t, locale }) {
    const [nearViewport, setNearViewport] = useState(() => !('IntersectionObserver' in window))
    const section = useRef(null)
    const request = useRequest(loadFeaturedTeachers, nearViewport ? 'featured' : null)

    useEffect(() => {
        const element = section.current
        if (!element) return
        if (!('IntersectionObserver' in window)) return
        const observer = new IntersectionObserver(([entry]) => {
            if (entry.isIntersecting) {
                setNearViewport(true)
                observer.disconnect()
            }
        }, { rootMargin: '240px' })
        observer.observe(element)
        return () => observer.disconnect()
    }, [])

    const teachers = request.data?.data?.slice(0, 3) ?? []
    if (request.data && teachers.length === 0 && !request.error) return null

    return <section className={styles.featuredTeachersSection} aria-labelledby="landing-teachers" ref={section}>
        <div className={styles.section}>
            <SectionHeading id="landing-teachers" kicker={t('تعرّف إلى معلّمي المنصة')}
                title={t('اختر معلّمًا يناسب رحلتك')} text={t('اطّلع على معلومات المعلّمين وتقييماتهم وعروضهم المنشورة.')} />
            {request.loading ? <div className={styles.teacherSkeletons} role="status" aria-label={t('جارٍ تحميل المعلّمين')}>
                {[0, 1, 2].map((item) => <div className={styles.teacherSkeleton} key={item} />)}
            </div> : request.error ? <div className={styles.teacherLoadError} role="status">
                <span>{t('يمكنك استعراض جميع المعلّمين من صفحة البحث.')}</span>
                <Link className={styles.textLink} to="/find-teachers">{t('اكتشف المعلّمين')}</Link>
            </div> : <div className={styles.featuredTeacherGrid}>
                {teachers.map((teacher) => <FeaturedTeacherCard key={teacher.id} {...{ teacher, t, locale }} />)}
            </div>}
            <Link className={styles.teacherBrowseLink} to="/find-teachers">{t('عرض جميع المعلّمين')}</Link>
        </div>
    </section>
}

const faqSections = ['getting-started', 'teachers', 'trial', 'booking', 'subscriptions']

function FrequentlyAskedQuestions({ t, locale }) {
    const questions = faqSections.flatMap((id) => {
        const section = faqContent.find((item) => item.id === id)
        const article = section?.articles?.[0]
        return article ? [{ question: article[0], answer: article[1], to: article[2] }] : []
    })
    const textForLocale = (pair) => locale === 'en' ? pair?.[1] ?? pair?.[0] : pair?.[0]
    return <section className={styles.faqSection} aria-labelledby="landing-faq">
        <div className={styles.section}>
            <SectionHeading id="landing-faq" kicker={t('إجابات واضحة')}
                title={t('أسئلة شائعة عن التعلّم')} text={t('معلومات مختصرة عن المنصة والمعلّمين والحجز والاشتراكات.')} />
            <div className={styles.faqList}>
                {questions.map(({ question, answer, to }) => <details className={styles.faqItem} key={question[0]}>
                    <summary><span>{textForLocale(question)}</span><ChevronDown size={19} aria-hidden="true" /></summary>
                    <div className={styles.faqAnswer}><p>{textForLocale(answer)}</p>
                        {to && <Link className={styles.textLink} to={to}>{t('اعرف المزيد')}</Link>}
                    </div>
                </details>)}
            </div>
            <Link className={styles.faqAllLink} to="/faq">{t('عرض كل الأسئلة')}</Link>
        </div>
    </section>
}

function AssistantSection({ t }) {
    if (!aiAssistantEnabled) return null
    return <section className={styles.assistantSection} aria-labelledby="landing-assistant">
        <div className={styles.assistantInner}>
            <span className={styles.assistantMark} aria-hidden="true"><Sparkles size={25} /></span>
            <div>
                <p className={styles.missionKicker}>{t('مساندة في رحلة التعلّم')}</p>
                <h2 id="landing-assistant">{t('اسأل مساعد التجويد الذكي')}</h2>
                <p>{t('اطرح أسئلة نصية عن أحكام التجويد، وتابع الحوار باللغة العربية أو الإنجليزية.')}</p>
            </div>
            <Link className={styles.assistantAction} to="/assistant">{t('جرّب المساعد')}</Link>
        </div>
    </section>
}

export default function LandingPage({ account }) {
    const { t, locale } = useLocale()
    const curriculum = useRequest(loadCurriculum, 'landing-curriculum')
    const plans = useRequest(loadPlans, 'landing-plans')
    const student = account?.role === 'student' ? account : null
    const summary = useRequest(loadStudentState, student ? student.id + ':' + (student.can_book === true) : null)
    const visitor = !account
    const accountActions = student ? heroActions(summary.data ?? 'fallback')
        : roleDestinations[account?.role] && !roleFeatureUnavailable(account.role)
            ? [['انتقل إلى حسابك', roleDestinations[account.role]]]
            : []
    const firstName = account?.first_name?.trim() ?? ''
    const title = visitor ? t('ارتقِ بتلاوتك، خطوة بخطوة')
        : t(firstName ? 'أهلًا بك، {name}' : 'أهلًا بك')
    const description = student ? t('واصل رحلتك مع القرآن الكريم وطوّر تلاوتك خطوة بخطوة.')
        : t('تعلّم أحكام التجويد وطوّر تلاوتك في دروس فردية مباشرة مع معلمين مؤهلين، وفق مستواك والوقت الذي يناسبك.')
    const [titleBeforeName, titleAfterName] = title.split('{name}')

    return <main className={styles.page} id="landing-top">
        <section className={styles.hero} aria-labelledby="landing-title">
            <div className={styles.heroPattern} aria-hidden="true" />
            <div className={styles.heroInner}>
                <div className={styles.heroCopy}>
                    <p className={styles.heroEyebrow}><BookOpen size={17} aria-hidden="true" />{t('تعلّم القرآن مع معلمين مؤهلين')}</p>
                    <h1 id="landing-title">{titleBeforeName}{titleAfterName !== undefined && <><bdi>{firstName}</bdi>{titleAfterName}</>}</h1>
                    <p className={styles.heroText}>{description}</p>
                    <div className={styles.heroActions}>
                        {visitor ? <>
                            <Link className={styles.heroPrimary} to="/register?role=student">{t('ابدأ التعلّم كطالب')}</Link>
                            <Link className={styles.heroSecondary} to="/register?role=teacher">{t('انضم كمعلم')}</Link>
                        </> : accountActions.map(([label, path], index) => <Link key={path}
                            className={index ? styles.heroSecondary : styles.heroPrimary} to={path}>
                        {t(label)}
                        </Link>)}
                    </div>
                    {!visitor && student && <p className={styles.heroNote}><BadgeCheck size={17} aria-hidden="true" />{t('دروس فردية مع معلّمين معتمدين')}</p>}
                </div>
                <figure className={styles.heroVisual}>
                    <img src={learningImage} width="1199" height="1312" fetchPriority="high" decoding="async"
                        srcSet={[heroSmall + ' 480w', heroMedium + ' 800w', heroLarge + ' 1199w'].join(', ')}
                        sizes="(max-width: 767px) 100vw, (max-width: 1280px) 48vw, 600px"
                        alt={t('طالب يتعلّم التجويد عن بُعد وأمامه مصحف على حامل خشبي')} />
                    <figcaption><BookOpenCheck size={18} aria-hidden="true" /><span>{t('تعلّم مباشر ومنهج متدرّج')}</span></figcaption>
                </figure>
            </div>
        </section>

        <Benefits {...{ t }} />
        <LearningOpportunities {...{ t }} />
        <Programs request={curriculum} {...{ t, locale }} />
        <FeaturedTeachers {...{ t, locale }} />
        <Subscriptions request={plans} {...{ t, locale }} />

        <section className={styles.mission} aria-labelledby="landing-mission">
            <div className={styles.missionInner}>
                <div>
                    <p className={styles.missionKicker}>{t('رؤيتنا في التعليم')}</p>
                    <h2 id="landing-mission">{t('تلاوة أقرب، وتعلّم يستمر')}</h2>
                    <p>{t('نهيّئ مساحة للتعلّم الفردي تجمع بين التوجيه المباشر والمنهج المتدرّج ومتابعة التقدّم، لتواصل رحلتك مع القرآن بثقة.')}</p>
                    <Link className={styles.missionAction} to="/curriculum">{t('استكشف المنهج التعليمي')}</Link>
                </div>
                <div className={styles.missionMark} aria-hidden="true"><BookOpenCheck size={80} strokeWidth={1.2} /></div>
            </div>
        </section>

        <HowItWorks {...{ t }} />

        <AssistantSection {...{ t }} />
        <FrequentlyAskedQuestions {...{ t, locale }} />

        <section className={styles.finalCta}>
            <div className={styles.finalCtaInner}>
                <div>
                    <p className={styles.kicker}>{t('ابدأ اليوم')}</p>
                    <h2>{t('خطوتك الأولى تبدأ بدرس يناسبك')}</h2>
                    <p>{t('تصفّح المعلّمين أو استكشف المنهج، ثم اختر كيف تحب أن تبدأ.')}</p>
                </div>
                <div className={styles.finalActions}>
                    {visitor ? <>
                        <Link className={styles.finalPrimary} to="/register?role=student">{t('ابدأ التعلّم كطالب')}</Link>
                        <Link className={styles.finalSecondary} to="/register?role=teacher">{t('انضم كمعلم')}</Link>
                    </> : <>
                        <Link className={styles.finalPrimary} to="/find-teachers">{t('تصفّح المعلّمين')}</Link>
                        <Link className={styles.finalSecondary} to="/curriculum">{t('استكشف المنهج التعليمي')}</Link>
                    </>}
                </div>
            </div>
            <a className={styles.backToTop} href="#landing-top"><ArrowUp size={16} aria-hidden="true" />{t('العودة إلى الأعلى')}</a>
        </section>
    </main>
}
