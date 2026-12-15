import learningImage from '../../assets/tajweed-hero-learning.jpg'
import { BookOpen, ChevronLeft, ChevronRight, Clock3 } from 'lucide-react'
import { useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { loadProgress } from '../progress/progressApi'
import useRequest from '../../shared/api/useRequest'
import { useLocale } from '../../shared/i18n/locale'
import { heroActions, resolveStudentHero } from './heroActions'
import { roleFeatureUnavailable } from '../../config/features'
import styles from './HomeHero.module.css'

const roleDestinations = { admin: '/admin', teacher: '/teacher', parent: '/parent', child: '/child' }

const slides = [
    {
        title: 'ارتقِ بتلاوتك، خطوة بخطوة',
        description: 'تعلّم أحكام التجويد وطوّر تلاوتك في دروس فردية مباشرة مع معلمين مؤهلين، وفق مستواك والوقت الذي يناسبك.',
        note: 'ابدأ بحصة تجريبية مجانية لمدة 30 دقيقة حسب الأهلية.',
        badge: 'دروس فردية',
        crop: styles.learningCrop,
    },
    {
        title: 'ابدأ بحصة تجريبية مجانية',
        description: 'تعرّف على طريقة التعلّم في حصة مدتها 30 دقيقة مع أحد المعلمين المشاركين، حسب أهليتك.',
        note: 'تعرّف على أسلوب الدروس قبل اختيار معلمك.',
        badge: 'حصة لمدة 30 دقيقة',
        crop: styles.trialCrop,
    },
    {
        title: 'تعلّم على وتيرتك',
        description: 'اختر دروسًا تناسب مستواك ومواعيدك، وتابع تقدّمك في التلاوة مع كل درس.',
        note: 'ابدأ بحصة تجريبية مجانية لمدة 30 دقيقة حسب الأهلية.',
        badge: 'مواعيد مرنة',
        crop: styles.journeyCrop,
    },
]

function HeroVisual({ t, slide }) {
    return <div className={styles.visual}>
        <img className={styles.learningImage + ' ' + (slide?.crop ?? styles.learningCrop)} src={learningImage}
            alt={t('طالب يتعلّم التجويد عن بُعد وأمامه مصحف على حامل خشبي')}
            width={1199} height={1312} fetchPriority="high" />
        {slide && <span className={styles.badge}><BookOpen size={16} aria-hidden="true" />{t(slide.badge)}</span>}
    </div>
}

function HeroActions({ actions, t, loading, failed, retry }) {
    return <div className={styles.actions}>
        {actions.map(([label, path], index) => <Link key={path} to={path} className={index ? styles.secondary : styles.primary}>
            {t(label)}
        </Link>)}
        {loading && <p role="status">{t('جارٍ التحقق من الجلسة…')}</p>}
        {failed && <button className={styles.secondary} type="button" onClick={retry}>{t('إعادة التحقق من الجلسة')}</button>}
    </div>
}

function GuestHero({ t, rtl }) {
    const [index, setIndex] = useState(0)
    const swipe = useRef(null)
    const Previous = rtl ? ChevronRight : ChevronLeft
    const Next = rtl ? ChevronLeft : ChevronRight
    const actions = heroActions('guest')
    const move = (delta) => setIndex((current) => (current + delta + slides.length) % slides.length)

    function handleKey(event) {
        if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return
        if (event.key === 'Home' || event.key === 'End') {
            event.preventDefault()
            setIndex(event.key === 'Home' ? 0 : slides.length - 1)
        } else if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
            event.preventDefault()
            move((event.key === 'ArrowRight') !== rtl ? 1 : -1)
        }
    }

    function handleTouchEnd(event) {
        const start = swipe.current
        swipe.current = null
        if (!start || event.changedTouches.length !== 1) return
        const touch = event.changedTouches[0]
        const dx = touch.clientX - start.clientX
        const dy = touch.clientY - start.clientY
        if (Math.abs(dx) >= 48 && Math.abs(dx) > Math.abs(dy) * 1.5) move((dx < 0) !== rtl ? 1 : -1)
    }

    return <section className={styles.shell} aria-label={t('جولة في منصة تجويد')}>
        <div className={styles.deck}
            onTouchStart={(event) => { swipe.current = event.touches.length === 1 ? event.touches[0] : null }}
            onTouchEnd={handleTouchEnd} onTouchCancel={() => { swipe.current = null }}>
            {slides.map((slide, position) => {
                const active = position === index
                return <div key={slide.title} className={styles.panel} data-active={active}
                    inert={!active} aria-hidden={!active}>
                    <div className={styles.copy}>
                        <p className={styles.eyebrow}><BookOpen size={16} aria-hidden="true" />{t('تعلّم القرآن مع معلمين مؤهلين')}</p>
                        <h1>{t(slide.title)}</h1>
                        <p className={styles.description}>{t(slide.description)}</p>
                        <HeroActions {...{ actions, t }} />
                        <p className={styles.note}><Clock3 size={16} aria-hidden="true" />{t(slide.note)}</p>
                    </div>
                    <HeroVisual t={t} slide={slide} />
                </div>
            })}
        </div>
        <div className={styles.controls} role="group" aria-label={t('التنقل بين الشرائح')} onKeyDown={handleKey}>
            <button type="button" onClick={() => move(-1)} aria-label={t('الشريحة السابقة')}><Previous size={20} aria-hidden="true" /></button>
            {slides.map((slide, position) => <button key={slide.title} type="button"
                className={styles.dot} aria-current={position === index ? 'true' : undefined}
                onClick={() => setIndex(position)} aria-label={t(slide.title)}><span /></button>)}
            <button type="button" onClick={() => move(1)} aria-label={t('الشريحة التالية')}><Next size={20} aria-hidden="true" /></button>
        </div>
        <p className="sr-only" aria-live="polite" aria-atomic="true">{t(slides[index].title)}</p>
    </section>
}

function loadStudentState(signal, key) {
    if (!key) return null
    const [id, canBook] = key.split(':')
    return resolveStudentHero((path) => loadProgress(signal, path), Number(id), canBook === 'true')
}

export default function HomeHero({ account, loading, failed, retry }) {
    const { t, locale } = useLocale()
    const student = account?.role === 'student' ? account : null
    const summary = useRequest(loadStudentState, student ? student.id + ':' + (student.can_book === true) : null)
    const rtl = locale === 'ar'

    if (!loading && !failed && !account) return <main><GuestHero {...{ t, rtl }} /></main>

    const actions = student ? heroActions(summary.data ?? 'fallback')
        : roleDestinations[account?.role] && !roleFeatureUnavailable(account.role)
            ? [['انتقل إلى حسابك', roleDestinations[account.role]]] : []
    const firstName = student?.first_name?.trim() ?? ''
    const title = student ? t(firstName ? 'أهلًا بك، {name}' : 'أهلًا بك') : t(slides[0].title)
    const greetingSize = firstName.length > 16 ? styles.longGreeting : firstName.length > 10 ? styles.mediumGreeting : ''
    const [beforeName, afterName] = title.split('{name}')

    return <main>
        <section className={styles.shell} aria-labelledby="homepage-hero-title">
            <div className={styles.panel}>
                <div className={styles.copy}>
                    <p className={styles.eyebrow}><BookOpen size={16} aria-hidden="true" />{t('تعلّم القرآن مع معلمين مؤهلين')}</p>
                    <h1 id="homepage-hero-title" className={student ? styles.greeting + ' ' + greetingSize : undefined}
                        title={student && firstName ? title.replace('{name}', () => firstName) : undefined}>
                        {beforeName}{afterName !== undefined && <><bdi>{firstName}</bdi>{afterName}</>}
                    </h1>
                    <p className={styles.description}>{t(student ? 'واصل رحلتك مع القرآن الكريم وطوّر تلاوتك خطوة بخطوة.' : slides[0].description)}</p>
                    <HeroActions {...{ actions, t, loading, failed, retry }} />
                </div>
                <HeroVisual t={t} />
            </div>
        </section>
    </main>
}
