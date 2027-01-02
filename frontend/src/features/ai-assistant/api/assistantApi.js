import axiosClient from '../../../shared/api/axiosClient'

const options = { skipSessionCheck: true }
let csrfCookieRequest = null
let refreshRequired = false

axiosClient.interceptors.response.use(undefined, error => {
    if (error.response?.status === 419 && error.config?.url?.startsWith('/api/ai/')) {
        refreshRequired = true
    }
    return Promise.reject(error)
})

async function ensureCsrfCookie() {
    if (!refreshRequired && /(?:^|;\s*)XSRF-TOKEN=[^;]+/.test(document.cookie)) return
    if (!csrfCookieRequest) {
        csrfCookieRequest = axiosClient.get('/sanctum/csrf-cookie', options)
            .then(() => { refreshRequired = false })
            .finally(() => {
                csrfCookieRequest = null
            })
    }

    return csrfCookieRequest
}

export async function getAssistantQuota(signal) {
    const { data } = await axiosClient.get('/api/ai/quota', { ...options, signal })
    return data
}

export async function askAssistant({ question, locale, conversationId, idempotencyKey }) {
    await ensureCsrfCookie()
    const { data } = await axiosClient.post('/api/ai/assistant/query', {
        question,
        locale,
        input_mode: 'text',
        ...(conversationId ? { conversation_id: conversationId } : {}),
    }, { ...options, headers: { 'Idempotency-Key': idempotencyKey } })
    return data
}

export async function getConversations(signal) {
    const { data } = await axiosClient.get('/api/ai/conversations', { ...options, signal })
    return data.data ?? []
}

export async function getConversation(id, signal) {
    const { data } = await axiosClient.get(`/api/ai/conversations/${id}`, { ...options, signal })
    return data.data
}

export async function createConversation(locale) {
    await ensureCsrfCookie()
    const { data } = await axiosClient.post('/api/ai/conversations', { locale }, options)
    return data.data
}

export async function deleteConversation(id) {
    await ensureCsrfCookie()
    await axiosClient.delete(`/api/ai/conversations/${id}`, options)
}

export async function deleteAllConversations() {
    await ensureCsrfCookie()
    await axiosClient.delete('/api/ai/conversations', options)
}
