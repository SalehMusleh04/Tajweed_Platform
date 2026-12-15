import axiosClient from '../../../shared/api/axiosClient'

export async function getTeacherReviews(signal, query) {
    const { data } = await axiosClient.get('/api/teacher/reviews', { signal, params: new URLSearchParams(query) })
    return data
}
