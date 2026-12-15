import axiosClient from '../../../shared/api/axiosClient'

export async function getTeacherEarnings(signal) {
    const { data } = await axiosClient.get('/api/teacher/earnings', { signal })
    return data.data
}

export async function getTeacherBookingEarnings(signal, query) {
    const { data } = await axiosClient.get('/api/teacher/earnings/bookings', { signal, params: new URLSearchParams(query) })
    return data
}
