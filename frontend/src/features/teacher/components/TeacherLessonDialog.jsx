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
    getTeacherLesson, getTeacherTopics, resubmitTeacherLesson, saveTeacherLesson, setTeacherLessonActivation,
} from '../api/teacherLessonsApi'

const validationMessages = {
    title: 'أدخل عنوانًا لا يتجاوز 255 حرفًا.',
    description: 'أدخل وصفًا للدرس ضمن الحجم المسموح.',
    topic_id: 'اختر موضوعًا متاحًا.',
    duration_minutes: 'أدخل عددًا صحيحًا من 1 إلى 255 دقيقة.',
    price_credits: 'أدخل سعرًا من 0.01 إلى 99,999,999.99 بمنزلتين عشريتين كحد أقصى.',
}

function LessonField({ label, name, error, children }) {
    const message = error ? validationMessages[name] : null
    return <label className="grid gap-1 text-sm font-bold">
        {label}
        {children({
            name,
            'aria-invalid': message ? true : undefined,
            'aria-describedby': message ? `lesson-error-${name}` : undefined,
        })}
        {message && <span id={`lesson-error-${name}`} className="sr-only">{message}</span>}
    </label>
}

function LessonForm({ record, busy, invalid, onSave, onCancel }) {
    const topics = useRequest(getTeacherTopics)
    const choices = [...(topics.data ?? [])]
    if (topics.data && record?.topic && !choices.some((topic) => topic.id === record.topic_id)) {
        choices.push({ ...record.topic, name: `${record.topic.name} (الموضوع الحالي متوقف)` })
    }

    return <>
        <SectionStatus request={topics} loadingText="جارٍ تحميل الموضوعات…" errorText="تعذّر تحميل الموضوعات." />
        {topics.data && choices.length === 0 && <p className="text-muted">لا توجد موضوعات متاحة لإضافة درس.</p>}
        {choices.length > 0 && <form className="mt-3 grid gap-4" onSubmit={(event) => {
            event.preventDefault()
            onSave(readFormValues(event.currentTarget))
        }}>
            <fieldset disabled={busy} className="grid min-w-0 gap-4">
                <LessonField name="title" label="عنوان الدرس" error={invalid.title}>{(props) => (
                    <input {...props} className={styles.select} required maxLength={255} defaultValue={record?.title} />
                )}</LessonField>
                <LessonField name="topic_id" label="الموضوع" error={invalid.topic_id}>{(props) => (
                    <select {...props} className={styles.select} required defaultValue={record?.topic_id ?? ''}>
                        <option value="" disabled>اختر موضوعًا</option>
                        {choices.map((topic) => <option key={topic.id} value={topic.id}>{topic.name} — {topic.level}</option>)}
                    </select>
                )}</LessonField>
                <LessonField name="description" label="وصف الدرس" error={invalid.description}>{(props) => (
                    <textarea {...props} className={styles.reason} required rows={4} defaultValue={record?.description} />
                )}</LessonField>
                <div className="grid gap-3 sm:grid-cols-2">
                    <LessonField name="duration_minutes" label="المدة بالدقائق" error={invalid.duration_minutes}>{(props) => (
                        <input {...props} className={styles.select} type="number" required min={1} max={255}
                            step={1} defaultValue={record?.duration_minutes ?? 30} />
                    )}</LessonField>
                    <LessonField name="price_credits" label="السعر (Credits)" error={invalid.price_credits}>{(props) => (
                        <input {...props} className={styles.select} type="number" required min="0.01" max="99999999.99"
                            step="0.01" defaultValue={record?.price_credits} />
                    )}</LessonField>
                </div>
            </fieldset>
            <div className="flex flex-wrap gap-2">
                <button type="submit" className={styles.primary} disabled={busy}>{busy ? 'جارٍ الحفظ…' : 'حفظ الدرس'}</button>
                {record && <button type="button" className={styles.secondary} disabled={busy} onClick={onCancel}>إلغاء التعديل</button>}
            </div>
        </form>}
    </>
}

function TeacherLessonApprovalNotice({ status, onContinue }) {
    const action = status === 'pending' ? 'متابعة طلب الاعتماد'
        : status === 'rejected' ? 'تعديل الطلب وإعادة إرساله'
            : 'إرسال طلب الاعتماد'

    return <ModalDialog compact title="اعتماد حساب المعلّم" closeLabel="إغلاق تنبيه الاعتماد" onClose={onContinue}>
        <div className="flex items-start gap-3 rounded-control bg-soft-surface p-4">
            <div className="grid size-9 shrink-0 place-items-center rounded-control bg-surface text-forest">
                <Info size={19} aria-hidden="true" />
            </div>
            <div className="space-y-2 text-sm leading-relaxed">
                <p className="font-bold text-forest">يمكنك إنشاء درس قبل اعتماد حسابك</p>
                <p>دروسك لن تظهر للطلاب طالما حسابك غير معتمد. بعد اعتماد الحساب، يلزم اعتماد كل درس وتفعيله حتى يصبح متاحًا للحجز.</p>
                {status === 'pending' && <p className="font-bold text-forest">طلب اعتماد حسابك قيد المراجعة.</p>}
            </div>
        </div>
        <div className="flex flex-wrap gap-2">
            <button type="button" className={styles.primary} onClick={onContinue}>متابعة إنشاء الدرس</button>
            <Link to="/account" state={{ returnToTeacherLessons: true }} className={styles.secondary}>{action}</Link>
        </div>
    </ModalDialog>
}

export default function TeacherLessonDialog({ selection, approvalStatus, onClose, onChanged }) {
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
            setInvalid(failure.response?.data?.errors ?? {})
            setError(status === 409 ? 'تغيّرت حالة الدرس. أعد فتح التفاصيل قبل المحاولة مرة أخرى.'
                : status === 422 ? 'راجع الحقول المحددة.'
                    : 'تعذّر حفظ العملية. حاول مرة أخرى.')
        } finally {
            saving.current = false
            setBusy(false)
        }
    }

    if (creating && approvalStatus !== 'approved' && !noticeDismissed) {
        return <TeacherLessonApprovalNotice status={approvalStatus} onContinue={() => setNoticeDismissed(true)} />
    }

    return <ModalDialog title={creating ? 'إضافة درس' : editing ? 'تعديل الدرس' : 'تفاصيل الدرس'}
        busy={busy} onClose={onClose}>
        {!creating && <SectionStatus request={request} loadingText="جارٍ تحميل الدرس…"
            errorText={request.error?.response?.status === 404 ? 'الدرس غير متاح.' : 'تعذّر تحميل الدرس.'} />}
        <FormFeedback message={error} details={Object.keys(invalid).map((field) => validationMessages[field])} />
        {record?.status === 'rejected' && record.rejection_reason && <p className="mb-3 whitespace-pre-wrap wrap-anywhere text-sm text-danger">
            <strong>سبب الرفض</strong> {record.rejection_reason}
        </p>}
        {(creating || (record && editing)) && <LessonForm record={record} busy={busy} invalid={invalid}
            onCancel={() => startEditing(false)}
            onSave={(fields) => change(() => saveTeacherLesson(record?.id, fields),
                creating ? 'أُضيف الدرس وأُرسل للمراجعة.' : 'تم حفظ تعديلات الدرس.')} />}

        {record && !editing && <>
            <h3 className="wrap-anywhere font-bold text-forest">{record.title}</h3>
            <p className="my-3 whitespace-pre-wrap wrap-anywhere text-sm">{record.description}</p>
            <dl className="grid grid-cols-2 gap-3 text-sm">
                <div><dt className="text-muted">الموضوع</dt><dd>{record.topic?.name}</dd></div>
                <div><dt className="text-muted">حالة الاعتماد</dt><dd>{lessonStatusLabels[record.status]}</dd></div>
                <div><dt className="text-muted">المدة</dt><dd>{record.duration_minutes} دقيقة</dd></div>
                <div><dt className="text-muted">السعر</dt><dd>{record.price_credits} Credits</dd></div>
                {record.status === 'approved' && <div><dt className="text-muted">التفعيل</dt><dd>{record.is_active ? 'مفعّل' : 'متوقف'}</dd></div>}
            </dl>
            <div className="mt-4 flex flex-wrap gap-2">
                <button type="button" className={styles.primary} disabled={busy} onClick={() => startEditing(true)}>تعديل الدرس</button>
                {record.status === 'approved' && <button type="button" className={styles.secondary} disabled={busy}
                    onClick={() => change(() => setTeacherLessonActivation(record.id, !record.is_active),
                        record.is_active ? 'تم تعطيل الدرس.' : 'تم تفعيل الدرس.')}>
                    {record.is_active ? 'تعطيل الدرس' : 'تفعيل الدرس'}
                </button>}
                {record.status === 'rejected' && <button type="button" className={styles.secondary} disabled={busy}
                    onClick={() => change(() => resubmitTeacherLesson(record.id), 'أُعيد إرسال الدرس للمراجعة.')}>إعادة الإرسال للمراجعة</button>}
                {busy && <span role="status" className="self-center text-sm text-muted">جارٍ الحفظ…</span>}
            </div>
        </>}
    </ModalDialog>
}
