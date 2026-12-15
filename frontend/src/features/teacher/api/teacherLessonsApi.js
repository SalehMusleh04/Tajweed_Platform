import axiosClient from '../../../shared/api/axiosClient'

const lessons = '/api/teacher/lessons'

export async function getTeacherLessons(signal, page) {
    const { data } = await axiosClient.get(lessons, { signal, params: { page } })
    return data
}

export async function getTeacherLesson(signal, id) {
    if (!id) return null
    const { data } = await axiosClient.get(`${lessons}/${id}`, { signal })
    return data.data
}

export async function getTeacherTopics(signal, level) {
    if (!level) return null
    const { data } = await axiosClient.get('/api/teacher/topics', { signal, params: { level } })
    return data.data
}

export async function getTeacherCurriculumLessons(signal, topicId) {
    if (!topicId) return null
    const { data } = await axiosClient.get(`/api/teacher/topics/${topicId}/curriculum-lessons`, { signal })
    return data.data
}

export function saveTeacherLesson(id, fields) {
    return id ? axiosClient.patch(`${lessons}/${id}`, fields) : axiosClient.post(lessons, fields)
}

export function setTeacherLessonActivation(id, active) {
    return axiosClient.patch(`${lessons}/${id}/activation`, { is_active: active })
}

export function resubmitTeacherLesson(id) {
    return axiosClient.post(`${lessons}/${id}/resubmit`)
}
