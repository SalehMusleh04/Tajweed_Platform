import { useEffect, useState } from 'react'

export default function useRequest(load, key) {
    const [result, setResult] = useState(null)
    const [attempt, setAttempt] = useState(0)

    useEffect(() => {
        const controller = new AbortController()
        async function request() {
            try {
                const data = await load(controller.signal, key)
                if (!controller.signal.aborted) setResult({ key, attempt, data })
            } catch (error) {
                if (!controller.signal.aborted) setResult({ key, attempt, error })
            }
        }
        request()
        return () => controller.abort()
    }, [load, key, attempt])

    const current = result && result.key === key && result.attempt === attempt ? result : null
    return { ...current, loading: current === null, refetch: () => setAttempt((value) => value + 1) }
}
