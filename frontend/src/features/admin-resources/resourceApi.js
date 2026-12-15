import axiosClient from '../../shared/api/axiosClient'
import { resourcePages } from './resourcePages'

export async function getResourceList(signal, key) {
    const [resource, query] = key.split('|')
    const { data } = await axiosClient.get('/api/admin/' + resource, { signal, params: new URLSearchParams(query) })
    const result = resourcePages[resource].adaptList?.(data.data) ?? { rows: data.data }
    if (!Array.isArray(result.rows)) throw new Error('Invalid list response')
    return result
}

export async function getResourceDetail(signal, key) {
    if (key === null) return null
    const [resource, id] = key.split('|')
    const { data } = await axiosClient.get('/api/admin/' + resource + '/' + id, { signal })
    const record = resourcePages[resource].adaptDetail?.(data) ?? data.data
    if (!record || typeof record !== 'object') throw new Error('Invalid detail response')
    return record
}

export function writeResource(resource, id, { method = 'patch', endpoint }, payload) {
    const path = ['/api/admin', resource, id, endpoint].filter((part) => part != null).join('/')
    return axiosClient.request({ url: path, method, data: payload })
}

export async function getRefundEligibility(id) {
    const { data } = await axiosClient.get('/api/admin/payments/' + id + '/refund-eligibility')
    return data.data
}

export async function getCurriculumLessons(signal, topicId) {
    const { data } = await axiosClient.get(`/api/admin/topics/${topicId}/curriculum-lessons`, { signal })
    return data.data
}
