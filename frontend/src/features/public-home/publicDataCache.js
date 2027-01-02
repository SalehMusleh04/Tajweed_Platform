import api from '../../shared/api/axiosClient'

const CACHE_TTL_MS = 60_000
const memoryCache = new Map()

function readCache(key) {
    const memory = memoryCache.get(key)
    if (memory && memory.expiresAt > Date.now()) return memory.data

    try {
        const stored = JSON.parse(sessionStorage.getItem(key) ?? 'null')
        if (Array.isArray(stored?.data) && stored.expiresAt > Date.now()) {
            memoryCache.set(key, stored)
            return stored.data
        }
    } catch {
        // Storage may be unavailable; the in-memory cache and API remain usable.
    }

    return null
}

function writeCache(key, data, ttlMs) {
    const value = { data, expiresAt: Date.now() + ttlMs }
    memoryCache.set(key, value)
    try {
        sessionStorage.setItem(key, JSON.stringify(value))
    } catch {
        // Keep the in-memory cache when browser storage is full or blocked.
    }
}

export async function loadPublicCollection(key, endpoint, signal, ttlMs = CACHE_TTL_MS) {
    if (signal?.aborted) throw new DOMException('Request aborted', 'AbortError')
    const cacheKey = `tajweed:public:v1:${key}`
    const cached = readCache(cacheKey)
    if (cached !== null) return cached

    const response = await api.get(endpoint, { signal, skipSessionCheck: true })
    const data = response.data.data
    if (!Array.isArray(data)) throw new Error('Public collection response is invalid')
    writeCache(cacheKey, data, ttlMs)
    return data
}
