import { CircleAlert } from 'lucide-react'

export default function FormFeedback({ message, details = [] }) {
    const error = details.find(Boolean) || message
    if (!error) return null

    return <div role="alert" className="pointer-events-none fixed end-4 bottom-4 z-50 w-max max-w-[calc(100%-2rem)] sm:max-w-sm">
        <div className="flex items-start gap-2 rounded-control border border-danger/30 bg-surface px-4 py-3 text-sm text-danger shadow-lg">
            <CircleAlert size={18} className="mt-0.5 shrink-0" aria-hidden="true" />
            <p className="wrap-anywhere">{error}</p>
        </div>
    </div>
}
