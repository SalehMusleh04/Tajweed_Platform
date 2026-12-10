import { useEffect, useRef, useState } from 'react'
import { X } from 'lucide-react'

import useRequest from '../../shared/api/useRequest'
import styles from '../../shared/styles/AdminDirectory.module.css'
import { getRefundEligibility, getResourceDetail, writeResource } from './resourceApi'
import { readValue } from './resourcePages'

const refundReasons = {
    'Payment is not successful': 'الدفعة غير ناجحة.',
    'Refund period is invalid or has ended': 'انتهت مهلة الاسترداد أو تاريخ الدفع غير صالح.',
    'Subscription not found': 'لا يوجد اشتراك مرتبط بالدفعة.',
    'Subscription is not active': 'الاشتراك غير نشط.',
    'Subscription credits have been used': 'استُخدم جزء من رصيد الاشتراك.',
    'Subscription has reserved credits': 'يتضمن الاشتراك أرصدة محجوزة.',
    'Subscription has existing bookings': 'توجد حجوزات على الاشتراك.',
    'Subscription payment history requires review': 'سجل دفعات الاشتراك بحاجة إلى مراجعة.',
    'Invalid payment details': 'بيانات الدفعة غير صالحة.',
}

function InputField({ field, record, creating, invalid, disabled }) {
    const { name, label, type = 'text', options, required, maxLength, step, min, max } = field
    const value = record?.[name] ?? field.defaultValue ?? ''
    const props = { name, required, disabled, 'aria-invalid': invalid || undefined }
    const classes = styles.select + ' w-full'

    if (type === 'checkbox') {
        return <label className="flex items-center gap-2 text-sm font-bold">
            <input type="checkbox" name={name} defaultChecked={Boolean(value)} disabled={disabled} />{label}
        </label>
    }

    return (
        <label className="grid gap-1 text-sm font-bold">
            {label}
            {options ? <select className={classes} {...props} defaultValue={value}>
                <option value="" disabled>اختر</option>
                {options.map(([id, text]) => <option key={id} value={id}>{text}</option>)}
            </select> : type === 'textarea' ? (
                <textarea className={styles.reason} {...props} rows={3} defaultValue={value} maxLength={maxLength} />
            ) : (
                <input className={classes} {...props} type={type} defaultValue={value} maxLength={maxLength} step={step}
                    min={creating ? field.createMin ?? min : min} max={creating ? field.createMax ?? max : max} />
            )}
            {invalid && <span className="text-xs text-danger">تحقّق من القيمة المدخلة.</span>}
        </label>
    )
}

function ResourceDialogContent({ resource, config, selection, onClose, onChanged }) {
    const creating = selection === 'create'
    const dialog = useRef(null)
    const saving = useRef(false)
    const request = useRequest(getResourceDetail, creating ? null : resource + '|' + selection)
    const record = request.data
    const [operation, setOperation] = useState(() => creating
        ? { label: 'إضافة ' + config.editor.item, method: 'post', fields: config.editor.fields, editor: true }
        : null)
    const [busy, setBusy] = useState(false)
    const [error, setError] = useState('')
    const [invalidFields, setInvalidFields] = useState({})
    const [eligibility, setEligibility] = useState(null)

    useEffect(() => {
        const element = dialog.current
        element.showModal()
        return () => element.close()
    }, [])

    async function submit(event) {
        event.preventDefault()
        if (saving.current || !operation) return

        const values = new FormData(event.currentTarget)
        const fields = operation.fields ?? []
        const payload = Object.fromEntries(fields.map(({ name, type }) => [
            name, type === 'checkbox' ? values.has(name) : values.get(name)?.trim(),
        ]))
        const missing = fields.find(({ name, required }) => required && !payload[name])
        if (missing) {
            setInvalidFields({ [missing.name]: true })
            setError('أكمل الحقول المطلوبة.')
            return
        }

        saving.current = true
        setBusy(true)
        setError('')
        setInvalidFields({})
        try {
            await writeResource(resource, creating ? null : selection, operation, payload)
            onChanged(operation.success ?? 'تم حفظ التغييرات.')
        } catch (requestError) {
            const response = requestError.response
            setInvalidFields(response?.data?.errors ?? {})
            setError(response?.status === 409 && operation.method === 'delete'
                ? 'يتعذّر الحذف لأن السجل مرتبط ببيانات أخرى.'
                : response?.status === 409
                    ? 'العملية غير متاحة في الحالة الحالية. أعد فتح التفاصيل للتحقق.'
                    : response?.status === 422 ? 'راجع الحقول المحددة وأعد المحاولة.'
                        : 'تعذّر حفظ العملية. حاول مرة أخرى.')
        } finally {
            saving.current = false
            setBusy(false)
        }
    }

    async function checkPayment() {
        if (saving.current) return
        saving.current = true
        setBusy(true)
        setError('')
        try {
            setEligibility(await getRefundEligibility(selection))
        } catch {
            setError('تعذّر فحص أهلية الاسترداد. حاول مرة أخرى.')
        } finally {
            saving.current = false
            setBusy(false)
        }
    }

    function choose(action) {
        setOperation(action)
        setError('')
        setInvalidFields({})
    }

    const commands = record ? [
        ...(config.editor ? [
            { label: 'تعديل', editor: true, fields: config.editor.fields },
            { label: 'حذف', method: 'delete', danger: true, success: 'تم حذف السجل.' },
        ] : []),
        ...(config.actions?.(record) ?? []),
    ] : []
    const heading = creating ? operation.label : record ? readValue(record, config.columns[0][1]) : null

    return (
        <dialog ref={dialog} dir="rtl" className={styles.dialog} aria-labelledby="resource-dialog-title"
            onCancel={(event) => {
                event.preventDefault()
                if (!saving.current) onClose()
            }}
            onClick={(event) => {
                if (event.target === event.currentTarget && !saving.current) onClose()
            }}>
            <section className={styles.dialogContent}>
                <header className="flex items-start justify-between gap-4 border-b border-line pb-4">
                    <h2 id="resource-dialog-title" className="wrap-anywhere text-2xl font-extrabold text-forest">{heading || 'التفاصيل'}</h2>
                    <button type="button" className={styles.iconButton} aria-label="إغلاق التفاصيل" disabled={busy}
                        onClick={onClose}><X size={20} aria-hidden="true" /></button>
                </header>

                {!creating && request.loading && <p role="status">جارٍ تحميل التفاصيل…</p>}
                {!creating && request.error && <p role="alert" className="text-danger">
                    تعذّر تحميل التفاصيل. <button type="button" className="underline" onClick={request.refetch}>إعادة المحاولة</button>
                </p>}
                {record && !operation?.editor && (
                    <>
                        <dl className={styles.detailsGrid}>
                            {config.columns.slice(1).map(([label, key]) => (
                                <div key={label}><dt>{label}</dt><dd className="wrap-anywhere">{readValue(record, key) ?? '—'}</dd></div>
                            ))}
                        </dl>
                        {config.details.map(([label, key]) => {
                            const value = readValue(record, key)
                            return value == null || value === '' ? null : (
                                <section className={styles.detailsText} key={label}><h3>{label}</h3><p dir="auto">{value}</p></section>
                            )
                        })}
                        {record.warning && <p role="status" className="text-warning">{record.warning}</p>}
                    </>
                )}

                {!operation && (commands.length > 0 || (config.check && record)) && (
                    <div className="flex flex-wrap gap-2 border-t border-line pt-4">
                        {commands.map((action) => <button type="button" key={action.label}
                            className={action.danger ? styles.secondary : styles.primary} onClick={() => choose(action)}>
                            {action.label}
                        </button>)}
                        {config.check && record && <button type="button" className={styles.secondary} disabled={busy}
                            onClick={checkPayment}>{busy ? 'جارٍ الفحص…' : 'فحص أهلية الاسترداد'}</button>}
                    </div>
                )}

                {eligibility && <p role="status" className="rounded-control bg-ivory p-3 text-sm">
                    {eligibility.eligible ? 'الدفعة مؤهلة للاسترداد حسب قواعد المنصة.'
                        : refundReasons[eligibility.reason] ?? 'الدفعة غير مؤهلة للاسترداد.'}
                </p>}

                {operation && <form key={operation.label} onSubmit={submit} className="grid gap-4">
                    {!operation.fields?.length && <p>
                        {operation.method === 'delete' ? 'هل تريد حذف هذا السجل؟' : 'هل تريد ' + operation.label + '؟'}
                    </p>}
                    {operation.fields?.map((field) => <InputField key={field.name} field={field}
                        record={operation.editor ? record : null} creating={creating}
                        invalid={Boolean(invalidFields[field.name])} disabled={busy} />)}
                    <div className="flex flex-wrap gap-2">
                        <button type="submit" className={operation.danger ? styles.danger : styles.primary} disabled={busy}>
                            {busy ? 'جارٍ الحفظ…' : operation.editor ? 'حفظ' : 'تأكيد ' + operation.label}
                        </button>
                        <button type="button" className={styles.secondary} disabled={busy}
                            onClick={creating ? onClose : () => choose(null)}>إلغاء</button>
                    </div>
                </form>}
                {error && <p role="alert" className="text-sm font-bold text-danger">{error}</p>}
            </section>
        </dialog>
    )
}

export default ResourceDialogContent
