import { useLocale } from '../../../shared/i18n/locale'
import { useRef, useState } from 'react'
import { Info } from 'lucide-react'
import { Link } from 'react-router-dom'

import useRequest from '../../../shared/api/useRequest'
import ModalDialog from '../../../shared/components/ModalDialog'
import FormFeedback from '../../../shared/components/FormFeedback'
import styles from '../../../shared/styles/AdminDirectory.module.css'
import { lessonStatusLabels } from '../../../shared/utils/directoryLabels'
import { readFormValues } from '../../../shared/utils/formValues'
import SectionStatus from '../../dashboard/components/SectionStatus'
import {
    getTeacherCurriculumLessons, getTeacherLesson, getTeacherTopics, resubmitTeacherLesson,
    saveTeacherLesson, setTeacherLessonActivation,
} from '../api/teacherLessonsApi'

const validationMessages = {
    level: 'اختر المستوى الصحيح.',
    curriculum_lesson_id: 'اختر عنوانًا منهجيًا متاحًا.',
    description: 'تحقّق من وصف الدرس.',
    topic_id: 'اختر موضوعًا متاحًا.',
    duration_minutes: 'اختر 30 أو 45 أو 60 دقيقة.',
    price_credits: 'أدخل سعرًا موجبًا بمنزلتين عشريتين كحد أقصى.',
}

const levels = ['تأسيسي', 'تكميلي', 'متقدم']
const durations = [30, 45, 60]

function LessonField({ label, name, error, children }) {
    const { t } = useLocale()
    const message = error ? validationMessages[name] : null
    return <label className="grid gap-1 text-sm font-bold">
        {t(label)}
        {children({
            name,
            'aria-invalid': message ? true : undefined,
            'aria-describedby': message ? `lesson-error-${name}` : undefined,
        })}
        {message && <span id={`lesson-error-${name}`} className="sr-only">{message}</span>}
    </label>
}

function LessonForm({ record, busy, invalid, onSave, onCancel }) {
    const { t } = useLocale()
    const legacy = Boolean(record && !record.curriculum_lesson_id)
    const [selection, setSelection] = useState(() => ({
        level: record?.topic?.level ?? '',
        topic: String(record?.topic_id ?? ''),
        title: String(record?.curriculum_lesson_id ?? ''),
    }))
    const topics = useRequest(getTeacherTopics, legacy ? null : selection.level)
    const topicChoices = [...(topics.data ?? [])]
    const currentTopic = record?.topic
    if (currentTopic?.level === selection.level && !topicChoices.some(({ id }) => id === currentTopic.id)) {
        topicChoices.push(currentTopic)
    }
    const topic = topicChoices.find(({ id }) => String(id) === selection.topic)
    const titles = useRequest(getTeacherCurriculumLessons, !legacy && topic?.is_active !== false ? topic?.id : null)
    const titleChoices = [...(titles.data ?? [])]
    const currentTitle = record?.curriculum_lesson
    if (topic?.id === currentTitle?.topic_id && currentTitle && !titleChoices.some(({ id }) => id === currentTitle.id)) {
        titleChoices.push(currentTitle)
    }

    const selectedTitle = titleChoices.some(({ id }) => String(id) === selection.title)

    return <form className="grid gap-4" onSubmit={(event) => {
        event.preventDefault()
        if (legacy || selectedTitle) onSave(readFormValues(event.currentTarget))
    }}>
        <fieldset disabled={busy} className="grid min-w-0 gap-3">
            {legacy ? <p className="text-sm text-muted">
                {record.title} · {record.duration_minutes} دقيقة · درس قديم بانتظار اعتماد الربط بالمنهج.
            </p> : <>
                <LessonField name="level" label="المستوى" error={invalid.level}>{(props) => (
                    <select {...props} className={styles.select} required value={selection.level}
                        onChange={(event) => setSelection({ level: event.target.value, topic: '', title: '' })}>
                        <option value="">{t('اختر المستوى')}</option>
                        {levels.map((level) => <option key={level} value={level}>{t(level)}</option>)}
                    </select>
                )}</LessonField>
                <LessonField name="topic_id" label="الموضوع" error={invalid.topic_id}>{(props) => (
                    <select {...props} className={styles.select} required disabled={!selection.level || !topicChoices.length}
                        value={selection.topic} onChange={(event) => setSelection({
                            level: selection.level, topic: event.target.value, title: '',
                        })}>
                        <option value="">{t('اختر الموضوع')}</option>
                        {topicChoices.map((item) => <option key={item.id} value={item.id}>
                            {item.name}{item.is_active === false ? ' (متوقف)' : ''}
                        </option>)}
                    </select>
                )}</LessonField>
                {selection.level && <SectionStatus request={topics} loadingText="جارٍ تحميل المواضيع…"
                    errorText="تعذّر تحميل المواضيع." />}
                {selection.level && topics.data && !topicChoices.length && <p className="text-sm text-muted">{t('لا توجد مواضيع نشطة.')}</p>}
                <LessonField name="curriculum_lesson_id" label="عنوان الدرس" error={invalid.curriculum_lesson_id}>{(props) => (
                    <select {...props} className={styles.select} required disabled={!topic || !titleChoices.length}
                        value={selection.title} onChange={(event) => setSelection({ ...selection, title: event.target.value })}>
                        <option value="">{t('اختر عنوان الدرس')}</option>
                        {titleChoices.map((item) => <option key={item.id} value={item.id}>
                            {item.title}{item.is_active === false || topic?.is_active === false ? ' (متوقف)' : ''}
                        </option>)}
                    </select>
                )}</LessonField>
                {topic && topic.is_active !== false && <SectionStatus request={titles} loadingText="جارٍ تحميل العناوين…"
                    errorText="تعذّر تحميل العناوين." />}
                {topic && titles.data && !titleChoices.length && <p className="text-sm text-muted">{t('لا توجد عناوين نشطة.')}</p>}
            </>}
            <div className="grid gap-3 sm:grid-cols-2">
                {!legacy && <LessonField name="duration_minutes" label="المدة بالدقائق" error={invalid.duration_minutes}>{(props) => (
                    <select {...props} className={styles.select} required disabled={!selectedTitle}
                        defaultValue={record?.duration_minutes ?? ''}>
                        <option value="">{t('اختر المدة')}</option>
                        {durations.map((minutes) => <option key={minutes} value={minutes}>{minutes} {t('دقيقة')}</option>)}
                    </select>
                )}</LessonField>}
                <LessonField name="price_credits" label="السعر (Credits)" error={invalid.price_credits}>{(props) => (
                    <input {...props} className={styles.select} type="number" required min="0.01" max="99999999.99"
                        step="0.01" defaultValue={record?.price_credits} />
                )}</LessonField>
            </div>
            <LessonField name="description" label="وصف الدرس" error={invalid.description}>{(props) => (
                <textarea {...props} className={styles.reason} required rows={4} defaultValue={record?.description} />
            )}</LessonField>
        </fieldset>
        <div className="flex flex-wrap gap-2">
            <button type="submit" className={styles.primary} disabled={busy || (!legacy && !selectedTitle)}>
                {t(busy ? 'جارٍ الحفظ…' : 'حفظ الدرس')}
            </button>
            {record && <button type="button" className={styles.secondary} disabled={busy} onClick={onCancel}>{t('إلغاء التعديل')}</button>}
        </div>
    </form>
}

function TeacherLessonApprovalNotice({ status, onContinue }) {
    const { t } = useLocale()
    const action = status === 'pending' ? 'متابعة طلب الاعتماد'
        : status === 'rejected' ? 'تعديل الطلب وإعادة إرساله'
            : 'إرسال طلب الاعتماد'

    return <ModalDialog compact title="اعتماد حساب المعلّم" closeLabel="إغلاق تنبيه الاعتماد" onClose={onContinue}>
        <div className="flex items-start gap-3 rounded-control bg-soft-surface p-4">
            <div className="grid size-9 shrink-0 place-items-center rounded-control bg-surface text-forest">
                <Info size={19} aria-hidden="true" />
            </div>
            <div className="space-y-2 text-sm leading-relaxed">
                <p className="font-bold text-forest">{t('يمكنك إنشاء درس قبل اعتماد حسابك')}</p>
                <p>{t('دروسك لن تظهر للطلاب طالما حسابك غير معتمد. بعد اعتماد الحساب، يلزم اعتماد كل درس وتفعيله حتى يصبح متاحًا للحجز.')}</p>
                {status === 'pending' && <p className="font-bold text-forest">{t('طلب اعتماد حسابك قيد المراجعة.')}</p>}
            </div>
        </div>
        <div className="flex flex-wrap gap-2">
            <button type="button" className={styles.primary} onClick={onContinue}>{t('متابعة إنشاء الدرس')}</button>
            <Link to="/teacher/profile#verification" className={styles.secondary}>{action}</Link>
        </div>
    </ModalDialog>
}

export default function TeacherLessonDialog({ selection, approvalStatus, onClose, onChanged }) {
    const { t } = useLocale()
    const creating = selection === 'create'
    const request = useRequest(getTeacherLesson, creating ? null : selection)
    const record = request.data
    const saving = useRef(false)
    const [editing, setEditing] = useState(creating)
    const [noticeDismissed, setNoticeDismissed] = useState(false)
    const [busy, setBusy] = useState(false)
    const [error, setError] = useState('')
    const [invalid, setInvalid] = useState({})

    function startEditing(value) {
        setEditing(value)
        setError('')
        setInvalid({})
    }

    async function change(operation, message) {
        if (saving.current) return
        saving.current = true
        setBusy(true)
        setError('')
        setInvalid({})
        try {
            await operation()
            onChanged(message)
        } catch (failure) {
            const status = failure.response?.status
            const errors = failure.response?.data?.errors ?? {}
            setInvalid(errors)
            const [field, messages] = Object.entries(errors)[0] ?? []
            setError(status === 409 ? 'تغيّرت حالة الدرس. أعد فتح التفاصيل قبل المحاولة مرة أخرى.'
                : status === 422 ? (/^[\u0600-\u06ff]/.test(messages?.[0] ?? '') ? messages[0]
                    : validationMessages[field] ?? 'راجع الحقول المحددة.')
                    : 'تعذّر حفظ العملية. حاول مرة أخرى.')
        } finally {
            saving.current = false
            setBusy(false)
        }
    }

    if (creating && approvalStatus !== 'approved' && !noticeDismissed) {
        return <TeacherLessonApprovalNotice status={approvalStatus} onContinue={() => setNoticeDismissed(true)} />
    }

    return <ModalDialog title={t(creating ? 'إضافة درس' : editing ? 'تعديل الدرس' : 'تفاصيل الدرس')}
        busy={busy} onClose={onClose}>
        {!creating && <SectionStatus request={request} loadingText="جارٍ تحميل الدرس…"
            errorText={request.error?.response?.status === 404 ? 'الدرس غير متاح.' : 'تعذّر تحميل الدرس.'} />}
        <FormFeedback message={error} />
        {record?.status === 'rejected' && record.rejection_reason && <p className="mb-3 whitespace-pre-wrap wrap-anywhere text-sm text-danger">
            <strong>{t('سبب الرفض')}</strong> {record.rejection_reason}
        </p>}
        {(creating || (record && editing)) && <LessonForm record={record} busy={busy} invalid={invalid}
            onCancel={() => startEditing(false)}
            onSave={(fields) => change(() => saveTeacherLesson(record?.id, fields),
                creating ? 'أُضيف الدرس وأُرسل للمراجعة.' : 'تم حفظ تعديلات الدرس.')} />}

        {record && !editing && <>
            <h3 className="wrap-anywhere font-bold text-forest">{record.title}</h3>
            <p className="my-3 whitespace-pre-wrap wrap-anywhere text-sm">{record.description}</p>
            <dl className="grid grid-cols-2 gap-3 text-sm">
                <div><dt className="text-muted">{t('الموضوع')}</dt><dd>{record.topic?.name}</dd></div>
                <div><dt className="text-muted">{t('حالة الاعتماد')}</dt><dd>{t(lessonStatusLabels[record.status])}</dd></div>
                <div><dt className="text-muted">{t('المدة')}</dt><dd>{record.duration_minutes} {t('دقيقة')}</dd></div>
                <div><dt className="text-muted">{t('السعر')}</dt><dd>{record.price_credits} {t('رصيد')}</dd></div>
                {record.status === 'approved' && <div><dt className="text-muted">{t('التفعيل')}</dt><dd>{t(record.is_active ? 'مفعّل' : 'متوقف')}</dd></div>}
            </dl>
            <div className="mt-4 flex flex-wrap gap-2">
                <button type="button" className={styles.primary} disabled={busy} onClick={() => startEditing(true)}>{t('تعديل الدرس')}</button>
                {record.status === 'approved' && <button type="button" className={styles.secondary} disabled={busy}
                    onClick={() => change(() => setTeacherLessonActivation(record.id, !record.is_active),
                        record.is_active ? 'تم تعطيل الدرس.' : 'تم تفعيل الدرس.')}>
                    {t(record.is_active ? 'تعطيل الدرس' : 'تفعيل الدرس')}
                </button>}
                {record.status === 'rejected' && <button type="button" className={styles.secondary} disabled={busy}
                    onClick={() => change(() => resubmitTeacherLesson(record.id), 'أُعيد إرسال الدرس للمراجعة.')}>{t('إعادة الإرسال للمراجعة')}</button>}
                {busy && <span role="status" className="self-center text-sm text-muted">{t('جارٍ الحفظ…')}</span>}
            </div>
        </>}
    </ModalDialog>
}
