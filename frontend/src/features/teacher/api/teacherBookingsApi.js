import axiosClient from '../../../shared/api/axiosClient'

const bookings = '/api/teacher/bookings'

export async function getTeacherBookings(signal, query) {
    const { data } = await axiosClient.get(bookings, { signal, params: new URLSearchParams(query) })
    return data
}

export async function getTeacherBooking(signal, id) {
    const { data } = await axiosClient.get(`${bookings}/${id}`, { signal })
    return data.data
}

export async function updateTeacherBooking(id, action, payload) {
    const { data } = await axiosClient.patch(`${bookings}/${id}/${action}`, payload)
    return data.data
}
