import axiosClient from '../../../shared/api/axiosClient'

export async function getTeachers(signal, query) {
    const { data } = await axiosClient.get('/api/admin/teachers', {
        signal,
        params: new URLSearchParams(query),
    })
    if (!Array.isArray(data?.data) || !data.summary || !data.pagination) {
        throw new Error('Invalid teachers response')
    }
    return data
}

export async function getTeacher(signal, id) {
    const { data } = await axiosClient.get(`/api/admin/teachers/${id}`, { signal })
    if (!data?.data?.id) throw new Error('Invalid teacher response')
    return data.data
}

export function reviewTeacher(id, decision, reason) {
    return axiosClient.patch(`/api/admin/teachers/${id}/${decision}`,
        decision === 'reject' ? { rejection_reason: reason } : {})
}
