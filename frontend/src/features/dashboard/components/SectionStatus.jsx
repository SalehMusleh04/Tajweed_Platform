export default function SectionStatus({ request, loadingText, errorText }) {
    if (request.loading) return <p role="status" className="my-3 text-sm">{loadingText}</p>
    if (!request.error) return null

    return <div role="alert" className="my-3 text-sm">
        {errorText}
        <button type="button" onClick={request.refetch} className="ms-2 animated-underline">إعادة المحاولة</button>
    </div>
}
