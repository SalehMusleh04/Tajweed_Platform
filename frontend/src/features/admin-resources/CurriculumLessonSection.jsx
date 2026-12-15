import { useRef, useState } from 'react'

import useRequest from '../../shared/api/useRequest'
import FormFeedback from '../../shared/components/FormFeedback'
import styles from '../../shared/styles/AdminDirectory.module.css'
import { readFormValues } from '../../shared/utils/formValues'
import SectionStatus from '../dashboard/components/SectionStatus'
import { getCurriculumLessons, getResourceList, writeResource } from './resourceApi'

export default function CurriculumLessonSection({ topic }) {
    const request = useRequest(getCurriculumLessons, topic.id)
    const topics = useRequest(getResourceList, 'topics|')
    const saving = useRef(false)
    const [operation, setOperation] = useState(null)
    const [busy, setBusy] = useState(false)
    const [error, setError] = useState('')
    const [notice, setNotice] = useState('')

    function choose(action) {
        setOperation(action)
        setError('')
        setNotice('')
    }

    async function save(method, id, values) {
        if (saving.current) return
        saving.current = true
        setBusy(true)
        setError('')
        setNotice('')
        try {
            await writeResource(`topics/${topic.id}/curriculum-lessons`, id, { method }, values)
            setOperation(null)
            setNotice(method === 'delete' ? 'تم حذف العنوان.' : 'تم حفظ العنوان.')
            request.refetch()
        } catch (failure) {
            const response = failure.response
            setError(response?.status === 409 ? 'العنوان مرتبط بعروض معلّمين.'
                : response?.status === 422 ? response.data?.errors?.title ? 'العنوان غير صالح أو مكرّر.' : 'تحقّق من الموضوع.'
                    : 'تعذّر حفظ التغيير.')
        } finally {
            saving.current = false
            setBusy(false)
        }
    }

    function submit(event) {
        event.preventDefault()
        if (operation?.deleting) {
            void save('delete', operation.record.id)
            return
        }
        const values = readFormValues(event.currentTarget)
        if (!values.title) {
            setError('أدخل عنوان الدرس.')
            return
        }
        void save(operation.record ? 'patch' : 'post', operation.record?.id, values)
    }

    return <section className="grid gap-3 border-t border-line pt-4">
        <div className="flex flex-wrap items-center justify-between gap-2">
            <h3 className="font-bold text-forest">عناوين المنهج</h3>
            <button type="button" className={styles.secondary} disabled={busy}
                onClick={() => choose({})}>إضافة عنوان</button>
        </div>
        <SectionStatus request={request} loadingText="جارٍ تحميل العناوين…" errorText="تعذّر تحميل العناوين." />
        {request.data?.length === 0 && <p className="text-sm text-muted">لا توجد عناوين لهذا الموضوع.</p>}
        {request.data?.length > 0 && <ul className="divide-y divide-line">
            {request.data.map((record) => <li key={record.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                <div className="min-w-0">
                    <p className="font-semibold wrap-anywhere">{record.title}</p>
                    <p className="text-xs text-muted">{record.is_active ? 'نشط' : 'غير نشط'}</p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <button type="button" className={styles.secondary} disabled={busy}
                        aria-label={`تعديل ${record.title}`} onClick={() => choose({ record })}>تعديل</button>
                    <button type="button" className={styles.secondary} disabled={busy}
                        aria-label={`${record.is_active ? 'تعطيل' : 'تفعيل'} ${record.title}`}
                        onClick={() => void save('patch', record.id, { is_active: !record.is_active })}>
                        {record.is_active ? 'تعطيل' : 'تفعيل'}
                    </button>
                    {!record.lessons_count && <button type="button" className={styles.secondary} disabled={busy}
                        aria-label={`حذف ${record.title}`} onClick={() => choose({ record, deleting: true })}>حذف</button>}
                </div>
            </li>)}
        </ul>}
        {operation && <form key={operation.deleting ? 'delete' : operation.record?.id ?? 'new'} onSubmit={submit}
            className="grid gap-3 rounded-control border border-line p-3">
            {operation.deleting ? <p>حذف «{operation.record.title}»؟</p> : <>
                <label className="grid gap-1 text-sm font-bold">عنوان المنهج
                    <input name="title" className={styles.select} maxLength={255} required disabled={busy}
                        readOnly={Boolean(operation.record?.lessons_count)} defaultValue={operation.record?.title} />
                </label>
                {operation.record?.lessons_count > 0 && <p className="text-sm text-muted">العنوان مرتبط بعروض معلّمين.</p>}
                {operation.record && !operation.record.lessons_count && <label className="grid gap-1 text-sm font-bold">الموضوع
                    <select name="topic_id" className={styles.select} defaultValue={topic.id} disabled={busy || !topics.data}>
                        {(topics.data?.rows ?? [topic]).map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                    </select>
                </label>}
            </>}
            <div className="flex flex-wrap gap-2">
                <button type="submit" className={operation.deleting ? styles.danger : styles.primary}
                    disabled={busy || (operation.record?.lessons_count > 0 && !operation.deleting)}>
                    {operation.deleting ? 'تأكيد الحذف' : 'حفظ العنوان'}
                </button>
                <button type="button" className={styles.secondary} disabled={busy} onClick={() => choose(null)}>إلغاء</button>
            </div>
        </form>}
        {notice && <p role="status" className="text-sm text-forest">{notice}</p>}
        <FormFeedback message={error} />
    </section>
}
