import { useEffect, useState } from 'react'

export default function useRequest(load, key, { refreshInterval = 0, channel } = {}) {
    const [result, setResult] = useState(null)
    const [attempt, setAttempt] = useState(0)

    useEffect(() => {
        const controller = new AbortController()
        const updates = channel && typeof BroadcastChannel === 'function' ? new BroadcastChannel(channel) : null
        let timeout
        let running = false
        let queued = false
        async function request(background = false) {
            if (running) {
                queued = true
                return
            }
            if (controller.signal.aborted) return
            clearTimeout(timeout)
            running = true
            try {
                const data = await load(controller.signal, key)
                if (!controller.signal.aborted) setResult({ key, attempt, data })
            } catch (error) {
                if (!controller.signal.aborted) setResult((previous) =>
                    background && previous?.key === key && previous.attempt === attempt && previous.data
                        ? previous : { key, attempt, error })
            } finally {
                running = false
                if (!controller.signal.aborted && queued) {
                    queued = false
                    void request(true)
                } else if (!controller.signal.aborted && refreshInterval > 0) {
                    timeout = setTimeout(() => {
                        if (document.visibilityState === 'visible') void request(true)
                    }, refreshInterval)
                }
            }
        }
        const refreshVisible = () => {
            if (document.visibilityState === 'visible') void request(true)
        }
        updates?.addEventListener('message', () => void request(true))
        if (refreshInterval > 0) document.addEventListener('visibilitychange', refreshVisible)
        request()
        return () => {
            controller.abort()
            clearTimeout(timeout)
            updates?.close()
            document.removeEventListener('visibilitychange', refreshVisible)
        }
    }, [load, key, attempt, refreshInterval, channel])

    const current = result && result.key === key && result.attempt === attempt ? result : null
    return { ...current, loading: current === null, refetch: () => setAttempt((value) => value + 1) }
}
