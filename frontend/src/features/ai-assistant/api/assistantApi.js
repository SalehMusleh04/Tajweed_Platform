import axiosClient from '../../../shared/api/axiosClient'

const options = { skipSessionCheck: true }

export async function getAssistantQuota(signal) {
    const { data } = await axiosClient.get('/api/ai/quota', { ...options, signal })
    return data
}

export async function askAssistant({ question, locale, conversationId, idempotencyKey }) {
    await axiosClient.get('/sanctum/csrf-cookie', options)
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
    await axiosClient.get('/sanctum/csrf-cookie', options)
    const { data } = await axiosClient.post('/api/ai/conversations', { locale }, options)
    return data.data
}

export async function deleteConversation(id) {
    await axiosClient.get('/sanctum/csrf-cookie', options)
    await axiosClient.delete(`/api/ai/conversations/${id}`, options)
}

export async function deleteAllConversations() {
    await axiosClient.get('/sanctum/csrf-cookie', options)
    await axiosClient.delete('/api/ai/conversations', options)
}
