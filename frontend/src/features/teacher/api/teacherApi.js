import axiosClient from '../../../shared/api/axiosClient'

export async function getTeacher(signal) {
    const { data } = await axiosClient.get('/api/teacher/me', { signal, skipSessionCheck: true })
    return data.data
}

export async function getTeacherDashboard(signal) {
    const { data } = await axiosClient.get('/api/teacher/dashboard', { signal })
    return data.data
}

export async function getTeacherFinancial(signal, months) {
    const { data } = await axiosClient.get('/api/teacher/dashboard/financial', { signal, params: { months } })
    return data.data
}

export async function getTeacherCalendar(signal, month) {
    const { data } = await axiosClient.get('/api/teacher/dashboard/calendar', { signal, params: { month } })
    return data.data.counts
}

export async function getTeacherSchedule(signal, key) {
    const [date, page] = key.split(':')
    const { data } = await axiosClient.get('/api/teacher/dashboard/calendar', { signal, params: { date, page } })
    return data
}
