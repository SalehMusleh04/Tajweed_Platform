import ProgressBar from '../progress/ProgressBar'
import { ArrowLeft, ArrowRight, BookOpen, GraduationCap, Layers3, Sprout } from 'lucide-react'
import { Link, useParams } from 'react-router-dom'
import api from '../../shared/api/axiosClient'
import useRequest from '../../shared/api/useRequest'
import { useLocale } from '../../shared/i18n/locale'

const root = '/curriculum'
const levels = {
    foundation: { index: 1, label: 'تأسيسي', icon: Sprout, theme: 'bg-soft-surface', purpose: 'ابدأ بقواعد التجويد الأساسية وأحكام التلاوة.' },
    intermediate: { index: 2, label: 'تكميلي', icon: Layers3, theme: 'bg-sand', purpose: 'استكشف مخارج الحروف وصفاتها وأحكام النطق.' },
    advanced: { index: 3, label: 'متقدم', icon: GraduationCap, theme: 'bg-forest text-white', purpose: 'تعمّق في الوقف والابتداء وأحكام الرسم القرآني.' },
}
const card = 'rounded-card border border-line bg-surface p-5'
const action = 'inline-flex min-h-11 w-fit items-center gap-2 rounded-control bg-forest px-4 py-2 font-bold text-white hover:bg-sidebar-active'
const outline = 'inline-flex min-h-11 w-fit items-center gap-2 rounded-control border border-line px-4 py-2 font-bold hover:bg-soft-surface'
const statuses = { not_started: 'لم يبدأ', in_progress: 'قيد التعلم', completed: 'مكتمل' }
const load = async (signal, path) => path ? (await api.get('/api/curriculum' + path, { signal, skipSessionCheck: true })).data.data : null
const loadProgress = (signal, key) => load(signal, key ? '/progress?topic_id=' + key.split(':')[0] : null)

function Stats({ topics, lessons, t, number }) {
    return <p className="flex flex-wrap gap-x-4 gap-y-1 text-sm font-bold text-muted">
        <span>{t('الموضوعات')} · <bdi>{number(topics)}</bdi></span>
        <span>{t('الدروس')} · <bdi>{number(lessons)}</bdi></span>
    </p>
}

function Outcomes({ values, t }) {
    if (!values.length) return null
    return <ul className="grid list-disc gap-1 ps-5 text-sm leading-6 text-heading">
        {values.map(value => <li key={value}><bdi>{t(value)}</bdi></li>)}
    </ul>
}

function LevelCards({ data, t, number }) {
    return <div className="grid items-stretch gap-4 md:grid-cols-3">
        {data.map(level => {
            const { icon: Icon, index, theme, purpose } = levels[level.key]
            return <article key={level.key} className="flex min-w-0 flex-col rounded-card border border-line bg-surface">
                <div className={'flex items-center justify-between rounded-t-card p-4 ' + theme}>
                    <Icon size={24} aria-hidden="true" /><bdi className="text-lg font-extrabold">{number(index)}</bdi>
                </div>
                <div className="flex flex-1 flex-col gap-3 p-5">
                    <h2 className="text-xl font-extrabold">{t(level.name)}</h2>
                    <p className="text-heading">{t(purpose)}</p>
                    <Outcomes values={level.outcomes} t={t} />
                    <div className="mt-auto grid gap-3">
                        <Stats topics={level.topic_count} lessons={level.lesson_count} {...{ t, number }} />
                        <Link className={action} to={root + '/' + level.key}>{t('استكشف المستوى')}</Link>
                    </div>
                </div>
            </article>
        })}
    </div>
}

function LevelDetails({ data, t, number }) {
    return <>
        <section className={card + ' grid gap-3'}>
            <h1 className="text-3xl font-extrabold">{t(data.name)}</h1>
            <p className="text-heading">{t(levels[data.key].purpose)}</p>
            <Stats topics={data.topic_count} lessons={data.lesson_count} {...{ t, number }} />
            {data.outcomes.length > 0 && <div className="grid gap-1"><h2 className="font-extrabold">{t('أمثلة على ما ستتعلّمه')}</h2><Outcomes values={data.outcomes} t={t} /></div>}
        </section>
        <section aria-labelledby="curriculum-topics">
            <h2 id="curriculum-topics" className="mb-3 text-xl font-extrabold">{t('الموضوعات')}</h2>
            {data.topics.length === 0 && <p className="text-muted">{t('لا توجد موضوعات منشورة في هذا المستوى.')}</p>}
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                {data.topics.map(topic => <article key={topic.id} className={card + ' flex min-w-0 flex-col gap-2'}>
                    <span className="grid size-10 place-items-center rounded-control bg-soft-surface"><BookOpen size={20} aria-hidden="true" /></span>
                    <h3 className="wrap-anywhere text-lg font-extrabold"><bdi>{t(topic.name)}</bdi></h3>
                    {topic.description && <p dir="auto" className="wrap-anywhere text-sm text-heading">{topic.description}</p>}
                    <div className="mt-auto grid gap-2">
                        <p className="text-sm text-muted">{t('الدروس')} · <bdi>{number(topic.curriculum_lessons_count)}</bdi></p>
                        <Link className={outline} to={root + '/' + data.key + '/topics/' + topic.id}>{t('استكشف الموضوع')}</Link>
                    </div>
                </article>)}
            </div>
        </section>
        <nav aria-label={t('مستويات أخرى')} className="flex flex-wrap items-center gap-2">
            {Object.entries(levels).filter(([key]) => key !== data.key).map(([key, value]) =>
                <Link key={key} to={root + '/' + key} className={outline}>{t(value.label)}</Link>)}
        </nav>
    </>
}

function TopicDetails({ data, account, t, number }) {
    const progress = useRequest(loadProgress, account?.role === 'student' ? data.id + ':' + account.id : null)
    const saved = progress.data
    const byId = new Map(saved?.lessons.map(lesson => [lesson.id, lesson.status]))
    return <>
        <header className="grid gap-2">
            <h1 className="wrap-anywhere text-3xl font-extrabold"><bdi>{t(data.name)}</bdi></h1>
            {data.description && <p dir="auto" className="wrap-anywhere text-heading">{data.description}</p>}
        </header>
        {account?.role === 'student' && progress.error && <div role="status" className="flex flex-wrap items-center gap-2 text-sm text-muted">
            {t('تعذّر تحميل تقدّمك.')}{' '}<button type="button" className="min-h-11 font-bold underline" onClick={progress.refetch}>{t('إعادة المحاولة')}</button>
        </div>}
        {saved?.total > 0 && <div className="max-w-sm">
            <ProgressBar variant="curriculum" label={t('تقدّمك في الموضوع')}
                item={saved} />
        </div>}
        <section aria-labelledby="curriculum-lessons" className={card}>
            <h2 id="curriculum-lessons" className="mb-2 text-xl font-extrabold">{t('الدروس')}</h2>
            {data.lessons.length === 0 ? <p className="text-muted">{t('لا توجد دروس منشورة في هذا الموضوع.')}</p> :
                <ol className="divide-y divide-line">
                    {data.lessons.map((lesson, index) => <li key={lesson.id} className="flex flex-wrap items-center gap-3 py-3">
                        <span className="grid size-8 shrink-0 place-items-center rounded-control bg-soft-surface text-sm font-bold" aria-hidden="true">{number(index + 1)}</span>
                        <div className="min-w-0 flex-1 basis-40">
                            <h3 className="wrap-anywhere font-extrabold text-heading"><bdi>{t(lesson.title)}</bdi></h3>
                            {byId.has(lesson.id) && <p className="text-sm text-muted">{t(statuses[byId.get(lesson.id)])}</p>}
                            {!lesson.has_offers && <p className="text-sm text-muted">{t('لا توجد عروض معتمدة لهذا الدرس حاليًا.')}</p>}
                        </div>
                        <Link className={outline} to={'/find-teachers?' + new URLSearchParams({ curriculum_lesson_id: lesson.id })}>
                            {t('ابحث عن معلم')}
                        </Link>
                    </li>)}
                </ol>}
        </section>
    </>
}

export default function CurriculumPage({ account }) {
    const { level, topicId } = useParams()
    const { locale, t } = useLocale()
    const Arrow = locale === 'ar' ? ArrowLeft : ArrowRight
    const number = (value, options) => new Intl.NumberFormat(locale, options).format(value)
    const valid = (!level || Object.hasOwn(levels, level)) && (!topicId || /^[1-9][0-9]*$/.test(topicId))
    const path = !valid ? null : level ? '/levels/' + level + (topicId ? '/topics/' + topicId : '') : '/'
    const request = useRequest(load, path)
    const unavailable = !valid || request.error?.response?.status === 404
    const data = request.data
    return <main className="mx-auto grid max-w-7xl gap-5 px-3 py-6 sm:px-6">
        {level && <nav aria-label={t('مسار التنقل')} className="flex flex-wrap items-center gap-2 text-sm">
            <Link to={root} className="font-bold underline underline-offset-4">{t('المنهج التعليمي')}</Link>
            {valid && <><Arrow size={14} aria-hidden="true" />
                {topicId ? <Link to={root + '/' + level} className="font-bold underline underline-offset-4">{t(levels[level].label)}</Link>
                    : <span aria-current="page">{t(levels[level].label)}</span>}
                {topicId && data && <><Arrow size={14} aria-hidden="true" /><span aria-current="page"><bdi>{t(data.name)}</bdi></span></>}
            </>}
        </nav>}
        {unavailable ? <section className={card + ' grid gap-2'}>
            <h1 className="text-xl font-extrabold">{t(topicId ? 'هذا الموضوع غير متاح في المستوى المحدد.' : 'هذا المستوى غير متاح.')}</h1>
            <Link className={outline} to={root}>{t('العودة إلى المنهج')}</Link>
        </section> : request.loading ? <p role="status">{t('جارٍ التحميل…')}</p>
            : request.error ? <div role="alert" className={card + ' grid gap-2'}><p>{t('تعذّر تحميل البيانات.')}</p>
                <button type="button" className={outline} onClick={request.refetch}>{t('إعادة المحاولة')}</button></div>
                : data && (topicId ? <TopicDetails {...{ data, account, t, number }} />
                    : level ? <LevelDetails {...{ data, t, number }} /> : <>
                        <header className="grid gap-2">
                            <h1 className="text-3xl font-extrabold sm:text-4xl">{t('المنهج التعليمي')}</h1>
                            <p className="max-w-2xl text-heading">{t('استكشف موضوعات التجويد ودروسه، وابدأ من المستوى الذي يناسبك.')}</p>
                        </header>
                        <LevelCards {...{ data, t, number }} />
                        <section className="flex flex-wrap items-center justify-between gap-3 rounded-card bg-soft-surface p-4">
                            <div><h2 className="font-extrabold">{t('لست متأكدًا من المستوى المناسب؟')}</h2>
                                <p className="text-sm text-heading">{t('يمكن لمعلّم التجويد مساعدتك في اختيار نقطة البداية.')}</p></div>
                            <Link to="/find-teachers" className={outline}>{t('ابحث عن معلم')}</Link>
                        </section>
                    </>)}
    </main>
}
