import axiosClient from '../../../shared/api/axiosClient'

export const teacherProfilePath = '/api/teacher/profile'

export async function getTeacherProfile(signal) {
    const { data } = await axiosClient.get(teacherProfilePath, { signal })
    return data.data
}

export function saveTeacherProfile(section, fields) {
    const url = `${teacherProfilePath}/${section}`
    return ['avatar', 'documents', 'documents/submit'].includes(section)
        ? axiosClient.post(url, fields)
        : axiosClient.patch(url, fields)
}

export function removeTeacherDraft({ kind, draft_id }) {
    return axiosClient.delete(`${teacherProfilePath}/drafts/${kind}/${draft_id}`)
}
