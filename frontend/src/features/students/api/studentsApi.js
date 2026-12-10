import axiosClient from '../../../shared/api/axiosClient'

export async function getStudents(signal, query) {
    const { data } = await axiosClient.get('/api/admin/students', {
        signal,
        params: new URLSearchParams(query),
    })

    if (!Array.isArray(data?.data) || !data.summary || !data.pagination) {
        throw new Error('Invalid students response')
    }

    return data
}

export async function getStudent(signal, id) {
    const { data } = await axiosClient.get(`/api/admin/students/${id}`, { signal })
    if (!data?.data?.id) throw new Error('Invalid student response')
    return data.data
}

export function setStudentStatus(id, action) {
    return axiosClient.patch(`/api/admin/students/${id}/${action}`)
}
