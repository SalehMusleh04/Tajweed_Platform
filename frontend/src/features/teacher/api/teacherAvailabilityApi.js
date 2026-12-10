import axiosClient from '../../../shared/api/axiosClient'

const availability = '/api/teacher/availability'

export async function getTeacherAvailability(signal) {
    const { data } = await axiosClient.get(availability, { signal })
    return data
}

export function saveTeacherAvailability(id, fields) {
    return id ? axiosClient.patch(`${availability}/${id}`, fields) : axiosClient.post(availability, fields)
}

export function removeTeacherAvailability(id) {
    return axiosClient.delete(`${availability}/${id}`)
}
