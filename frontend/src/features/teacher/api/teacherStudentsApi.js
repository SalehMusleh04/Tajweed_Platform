import axiosClient from '../../../shared/api/axiosClient'

const base = '/api/teacher'

export async function getTeacherStudents(signal, query) {
    const { data } = await axiosClient.get(`${base}/students`, { signal, params: new URLSearchParams(query) })
    return data
}

export async function getTeacherStudentHistory(signal, key) {
    const [student, page] = key.split(':')
    const { data } = await axiosClient.get(`${base}/students/${student}/bookings`, { signal, params: { page } })
    return data
}

export function saveTeacherFeedback(booking, fields) {
    return axiosClient.patch(`${base}/bookings/${booking}/feedback`, fields)
}
